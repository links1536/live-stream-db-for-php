<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\Twitch\ProcessedTwitchWebhookMessageRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Http\Response;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookType;
use App\Infrastructure\Platform\Twitch\TwitchWebhookPolicy;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use JsonException;
use RuntimeException;
use Throwable;

final class ReceiveTwitchEventSubWebhook
{
    private LoggerInterface $logger;

    public function __construct(
        private TwitchWebhookConfig $webhookConfig,
        private TwitchWebhookClientInterface $twitchWebhookApiClient,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
        private TwitchStreamRepositoryInterface $twitchStreamRepository,
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        LoggerInterface $logger,
        private ProcessedTwitchWebhookMessageRepositoryInterface $processedMessages,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitch',
                'operation' => 'eventsub-receive',
            ],
        );
    }

    public function execute(
        string $rawBody,
        ?string $messageId,
        ?string $messageTimestamp,
        ?string $messageType,
        ?string $signature,
    ): ResponseInterface {

        if ($rawBody === '') {
            $this->logger->warning('[Twitch EventSub] ボディがありません');

            return Response::text('', 400);
        }

        if (
            $messageId === null
            || $messageTimestamp === null
            || $signature === null
        ) {
            $this->logger->warning('[Twitch EventSub] 署名情報がありません');

            return Response::text('', 400);
        }


        if (!$this->verifyMessage($rawBody, $messageId, $messageTimestamp, $signature)) {
            $this->logger->warning('[Twitch EventSub] 署名が一致しません');

            return Response::text('', 403);
        }

        $timestampAccepted = TwitchWebhookPolicy::acceptsTimestamp($messageTimestamp, new DateTimeImmutable());
        if ($timestampAccepted !== true) {
            return Response::text('', $timestampAccepted === null ? 400 : 403);
        }

        if ($messageType === null) {
            $this->logger->warning('[Twitch EventSub] メッセージタイプが不明です');

            return Response::text('', 400);
        }

        if (!$this->processedMessages->acquire($messageId)) {
            return Response::text('', 503);
        }
        try {
            $processed = $this->processedMessages->find($messageId);
            if ($processed !== null) {
                return Response::text($processed['response_body'], $processed['response_status']);
            }
            $response = $this->handleMessage($rawBody, $messageTimestamp, $messageType);
            if (in_array($response->getStatusCode(), [200, 204], true)) {
                $this->processedMessages->save(
                    $messageId,
                    $response->getStatusCode(),
                    (string) $response->getBody(),
                    new DateTimeImmutable(),
                    TwitchWebhookPolicy::expiresAt($messageTimestamp),
                );
            }
            return $response;
        } finally {
            $this->processedMessages->release($messageId);
        }
    }

    private function handleMessage(string $rawBody, string $messageTimestamp, string $messageType): ResponseInterface
    {
        try {
            $receiveData = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->logger->warning('[Twitch EventSub] JSON以外のレスポンスを受信');

            return Response::text('', 400);
        }

        if (!is_array($receiveData) || array_is_list($receiveData)) {
            return Response::text('', 400);
        }
        $subscription = $receiveData['subscription'] ?? null;
        if (!is_array($subscription) || !is_string($subscription['type'] ?? null) || $subscription['type'] === '') {
            return Response::text('', 400);
        }
        if ($messageType === 'webhook_callback_verification' || $messageType === 'revocation') {
            $condition = $subscription['condition'] ?? null;
            if (
                !is_array($condition)
                || !is_string($condition['broadcaster_user_id'] ?? null)
                || $condition['broadcaster_user_id'] === ''
                || ($messageType === 'webhook_callback_verification' && !is_string($receiveData['challenge'] ?? null))
            ) {
                return Response::text('', 400);
            }
        } elseif ($messageType === 'notification') {
            $event = $receiveData['event'] ?? null;
            if (!is_array($event)) {
                return Response::text('', 400);
            }
            if (TwitchWebhookType::tryFrom($subscription['type']) !== null) {
                if (
                    !is_string($event['id'] ?? null)
                    || $event['id'] === ''
                    || !is_string($event['broadcaster_user_id'] ?? null)
                    || $event['broadcaster_user_id'] === ''
                ) {
                    return Response::text('', 400);
                }
            }
        }
        if (TwitchWebhookType::tryFrom($subscription['type']) === null) {
            return Response::text('', 204);
        }

        // 購読検証
        if ($messageType == 'webhook_callback_verification') {
            return $this->onReceiveVerifyWebhook($receiveData);
        } elseif ($messageType == 'revocation') {
            return $this->onReceiveRevocation($receiveData);
        } elseif ($messageType == 'notification') {
            return $this->onReceiveNotification($receiveData, $messageTimestamp);
        }

        $this->logger->warning(
            '[Twitch EventSub] 未対応のメッセージです',
            [
                'messageType' => $messageType
            ],
        );

        return Response::text('', 204);
    }

    private function verifyMessage(
        string $rawBody,
        ?string $messageId,
        ?string $messageTimestamp,
        ?string $requestSignature,
    ): bool {
        $expectedSignature = $this->createHmac($rawBody, $messageId, $messageTimestamp);
        return hash_equals($expectedSignature, $requestSignature);
    }

    /** @param array<string, mixed> $receiveData */
    private function onReceiveVerifyWebhook(array $receiveData): ResponseInterface
    {
        /*
            {
                "challenge": "pogchamp-kappa-360noscope-vohiyo",
                "subscription": {
                    "id": "f1c2a387-161a-49f9-a165-0f21d7a4e1c4",
                    "status": "webhook_callback_verification_pending",
                    "type": "channel.follow",
                    "version": "1",
                    "cost": 1,
                    "condition": {
                        "broadcaster_user_id": "12826"
                    },
                    "transport": {
                        "method": "webhook",
                        "callback": "https://example.com/webhooks/callback"
                    },
                    "created_at": "2019-11-16T10:11:12.634234626Z"
                }
            }
        */
        $subscription = $receiveData['subscription'] ?? null;
        $condition = $subscription['condition'] ?? null;

        $eventType = $subscription['type'] ?? null;
        $userId = $condition['broadcaster_user_id'] ?? null;

        $this->platformWebhookSubscriptionRepository->save(
            new PlatformWebhookSubscription(
                platformId: PlatformId::Twitch,
                platformUserId: $userId,
                expiresAt: null,
                eventType: TwitchWebhookType::from($eventType)->value,
            )
        );

        $challenge = $receiveData['challenge'];
        return Response::text($challenge);
    }

    /** @param array<string, mixed> $receiveData */
    private function onReceiveRevocation(array $receiveData): ResponseInterface
    {
        /*
            {
                "subscription": {
                    "id": "f1c2a387-161a-49f9-a165-0f21d7a4e1c4",
                    "status": "authorization_revoked",
                    "type": "channel.follow",
                    "cost": 1,
                    "version": "1",
                    "condition": {
                        "broadcaster_user_id": "12826"
                    },
                    "transport": {
                        "method": "webhook",
                        "callback": "https://example.com/webhooks/callback"
                    },
                    "created_at": "2019-11-16T10:11:12.634234626Z"
                }
            }
        */
        $subscription = $receiveData['subscription'] ?? null;
        $condition = $subscription['condition'] ?? null;

        $eventType = $subscription['type'] ?? null;
        $userId = $condition['broadcaster_user_id'] ?? null;

        $this->logger->warning(
            '[Twitch EventSub] 購読が解除が通知されました',
            [
                'userId' => $userId,
                'eventType' => $eventType,
            ],
        );

        $event = TwitchWebhookType::from($eventType);
        $subscription = new PlatformWebhookSubscription(
            platformId: PlatformId::Twitch,
            platformUserId: $userId,
            expiresAt: null,
            eventType: $event->value,
        );

        // 再登録に失敗しても、通常の購読更新で再試行できるよう先に削除する。
        $this->platformWebhookSubscriptionRepository->delete($subscription);
        $this->twitchWebhookApiClient->registerWebhook(
            $userId,
            [
                $event,
            ],
        );

        $this->platformWebhookSubscriptionRepository->save($subscription);

        return Response::text('', 204);
    }

    /** @param array<string, mixed> $receiveData */
    private function onReceiveNotification(array $receiveData, string $messageTimestamp): ResponseInterface
    {
        /*
            {
                "subscription": {
                    "id": "f1c2a387-161a-49f9-a165-0f21d7a4e1c4",
                    "type": "stream.offline",
                    "version": "1",
                    "status": "enabled",
                    "cost": 0,
                    "condition": {
                        "broadcaster_user_id": "1337"
                    },
                    "created_at": "2019-11-16T10:11:12.634234626Z",
                    "transport": {
                        "method": "webhook",
                        "callback": "https://example.com/webhooks/callback"
                    }
                },
                "event": {
                }
            }
         */
        $subscription = $receiveData['subscription'];
        $event = $receiveData['event'];
        $eventType = $subscription['type'] ?? null;
        if ($eventType === "stream.online") {
            $this->onReceiveStreamOnline($event);
        } elseif ($eventType === "stream.offline") {
            $this->onReceiveStreamOffline($event, $messageTimestamp);
        }

        return Response::text('', 204);
    }

    /** @param array<string, mixed> $event */
    private function onReceiveStreamOnline(array $event): void
    {
        /*
            {
                "event": {
                    "id": "9001",
                    "broadcaster_user_id": "1337",
                    "broadcaster_user_login": "cool_user",
                    "broadcaster_user_name": "Cool_User",
                    "type": "live",
                    "started_at": "2020-10-11T10:11:12.123Z"
                }
            }
        */

        $streamId = $event['id'] ?? null;
        $userId = $event['broadcaster_user_id'] ?? null;

        foreach ($this->twitchHelixApiClient->findStreamsByUserIds([$userId]) as $stream) {
            if ($stream->getId() === $streamId && $stream->getUserId() === $userId) {
                $this->twitchStreamRepository->save($stream);
                return;
            }
        }
    }

    /** @param array<string, mixed> $event */
    private function onReceiveStreamOffline(array $event, string $messageTimestamp): void
    {
        /*
            {
                "event": {
                    "id": "9001",
                    "broadcaster_user_id": "1337",
                    "broadcaster_user_login": "cool_user",
                    "broadcaster_user_name": "Cool_User"
                }
            }
        */

        $streamId = $event['id'] ?? null;
        if (is_string($streamId)) {
            $this->twitchStreamRepository->end($streamId, new DateTimeImmutable($messageTimestamp));
        }
    }

    private function createHmac(
        string $rawBody,
        ?string $messageId,
        ?string $messageTimestamp,
    ): string {
        return 'sha256=' . hash_hmac(
            'sha256',
            $messageId . $messageTimestamp . $rawBody,
            $this->webhookConfig->getSecret(),
        );
    }
}
