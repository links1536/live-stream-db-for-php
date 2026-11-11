<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use App\Infrastructure\Logging\ContextLogger;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitchWebhookClient implements TwitchWebhookClientInterface
{
    private LoggerInterface $logger;

    public function __construct(
        private TwitchWebhookConfig $config,
        private TwitchApiRequestExecutor $requestExecutor,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitch',
                'operation' => 'twitch-webhook',
            ],
        );
    }

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllSubscriptions(): array
    {
        $subscriptions = [];
        $parameters = [];
        $cursors = [];
        do {
            $response = $this->requestExecutor->get('/eventsub/subscriptions', $parameters);
            $data = $response['data'] ?? null;
            $pagination = $response['pagination'] ?? null;
            if (!is_array($data) || !array_is_list($data) || !is_array($pagination)) {
                throw new RuntimeException('Twitchの購読一覧の形式が不正です');
            }

            foreach ($data as $row) {
                if (
                    !is_array($row)
                    || !is_string($row['type'] ?? null)
                    || !is_string($row['status'] ?? null)
                    || !is_string($row['version'] ?? null)
                    || !is_array($row['transport'] ?? null)
                ) {
                    throw new RuntimeException('Twitchの購読情報の形式が不正です');
                }
                if (
                    TwitchWebhookType::tryFrom($row['type']) === null
                    || $row['version'] !== '1'
                    || ($row['transport']['method'] ?? null) !== 'webhook'
                ) {
                    continue;
                }
                $callback = $row['transport']['callback'] ?? null;
                if (!is_string($callback)) {
                    throw new RuntimeException('Twitchの購読情報にcallbackがありません');
                }
                if (
                    $callback !== $this->config->getCallbackUrl()
                    || !in_array($row['status'], ['enabled', 'webhook_callback_verification_pending'], true)
                ) {
                    continue;
                }
                $condition = $row['condition'] ?? null;
                $userId = is_array($condition) ? ($condition['broadcaster_user_id'] ?? null) : null;
                if (!is_string($userId) || $userId === '') {
                    throw new RuntimeException('Twitchの購読情報にユーザーIDがありません');
                }
                $subscription = new PlatformWebhookSubscription(PlatformId::Twitch, $userId, null, $row['type']);
                $subscriptions[$userId . ':' . $row['type']] = $subscription;
            }

            $cursor = $pagination['cursor'] ?? null;
            if ($cursor !== null && (!is_string($cursor) || $cursor === '' || isset($cursors[$cursor]))) {
                throw new RuntimeException('Twitchの購読一覧のページ情報が不正です');
            }
            if ($cursor !== null) {
                $cursors[$cursor] = true;
                $parameters = ['after' => $cursor];
            }
        } while ($cursor !== null);

        return array_values($subscriptions);
    }

    /**
     * @param TwitchWebhookType[] $events
     */
    public function registerWebhook(string $userId, array $events): void
    {
        foreach ($events as $event) {
            $response = $this->requestExecutor->post(
                '/eventsub/subscriptions',
                [
                    'type' => $event->value,
                    'version' => '1',
                    'condition' => [
                        'broadcaster_user_id' => $userId,
                    ],
                    'transport' => [
                        'method' => 'webhook',
                        'callback' => $this->config->getCallbackUrl(),
                        'secret' => $this->config->getSecret(),
                    ],
                ],
            );

            $this->logger->info(
                '[Twitch EventSub] 購読登録完了',
                [
                    'userId' => $userId,
                    'eventType' => $event->value,
                    'subscriptionId' => $response['data'][0]['id'] ?? null,
                ],
            );
        }
    }
}
