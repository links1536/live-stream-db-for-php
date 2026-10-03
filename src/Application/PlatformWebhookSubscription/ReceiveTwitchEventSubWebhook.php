<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Application\PlatformVideo\PlatformVideoMapper;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Http\Response;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use DateTimeImmutable;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class ReceiveTwitchEventSubWebhook
{
    private LoggerInterface $logger;

    public function __construct(
        private TwitchWebhookConfig $webhookConfig,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
        private PlatformVideoRepositoryInterface $platformVideoRepository,
        LoggerInterface $logger,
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

        if ($messageType === null) {
            $this->logger->warning('[Twitch EventSub] メッセージタイプが不明です');

            return Response::text('', 400);
        }

        try {
            $receiveData = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->logger->warning('[Twitch EventSub] JSON以外のレスポンスを受信');

            throw new RuntimeException('Twitch EventSub の通知をJSONとして解析できませんでした', previous: $e);
        }

        // 購読検証
        if ($messageType == 'webhook_callback_verification') {
            return $this->onReceiveVerifyWebhook($receiveData);
        }

        $this->logger->warning(
            '[Twitch EventSub] 未対応のメッセージです',
            [
                'messageType' => $messageType
            ],
        );

        return Response::text('', 400);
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
        $challenge = $receiveData['challenge'];
        return Response::text($challenge);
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
