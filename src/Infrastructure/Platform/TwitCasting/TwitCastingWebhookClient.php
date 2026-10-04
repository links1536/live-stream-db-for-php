<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Logging\ContextLogger;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitCastingWebhookClient implements TwitCastingWebhookClientInterface
{
    private LoggerInterface $logger;

    public function __construct(
        private TwitCastingWebhookConfig $config,
        private TwitCastingApiRequestExecutor $requestExecutor,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitcasting',
                'operation' => 'twitcasting-webhook',
            ],
        );
    }

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllSubscriptions(): array
    {
        $subscriptions = [];
        $offset = 0;
        $expectedCount = null;
        do {
            $response = $this->requestExecutor->get(
                '/webhooks',
                [
                    'limit' => 50,
                    'offset' => $offset
                ],
                $this->config->getApiBaseUrl(),
            );
            $rows = $response['webhooks'] ?? null;
            $allCount = $response['all_count'] ?? null;
            if (
                !is_array($rows)
                || !array_is_list($rows)
                || !is_int($allCount)
                || $allCount < 0
                || ($expectedCount !== null && $expectedCount !== $allCount)
                || count($rows) > 50
                || $offset + count($rows) > $allCount
                || ($rows === [] && $offset < $allCount)
            ) {
                throw new RuntimeException('TwitCastingの購読一覧が不正、または取得中に変更されました');
            }
            $expectedCount = $allCount;
            foreach ($rows as $row) {
                if (
                    !is_array($row)
                    || !is_string($row['user_id'] ?? null)
                    || $row['user_id'] === ''
                    || !is_string($row['event'] ?? null)
                    || $row['event'] === ''
                ) {
                    throw new RuntimeException('TwitCastingの購読情報の形式が不正です');
                }
                $key = $row['user_id'] . ':' . $row['event'];
                if (isset($subscriptions[$key])) {
                    throw new RuntimeException('TwitCastingの購読一覧に重複があります');
                }
                $subscriptions[$key] = new PlatformWebhookSubscription(
                    PlatformId::TwitCasting,
                    $row['user_id'],
                    null,
                    $row['event'],
                );
            }
            $offset += count($rows);
        } while ($offset < $expectedCount);

        return array_values($subscriptions);
    }

    /**
     * @param TwitCastingWebhookType[] $events
     */
    public function registerWebhook(string $userId, array $events): void
    {
        $requestedEvents = $this->mapEventValues($events);
        $response = $this->requestExecutor->post(
            '/webhooks',
            [
                'user_id' => $userId,
                'events' => $requestedEvents,
            ],
            $this->config->getApiBaseUrl(),
        );

        $this->logger->info(
            '[TwitCasting Webhook] 登録完了',
            [
                'userId' => $userId,
                'requestedEvents' => $requestedEvents,
                'addedEvents' => $response['added_events'] ?? [],
            ],
        );
    }

    /**
     * @param TwitCastingWebhookType[] $events
     */
    public function unregisterWebhook(string $userId, array $events): void
    {
        $requestedEvents = $this->mapEventValues($events);
        $response = $this->requestExecutor->delete(
            '/webhooks',
            [
                'user_id' => $userId,
                'events[]' => $requestedEvents,
            ],
            $this->config->getApiBaseUrl(),
        );

        $this->logger->info(
            '[TwitCasting Webhook] 解除完了',
            [
                'userId' => $userId,
                'requestedEvents' => $requestedEvents,
                'deletedEvents' => $response['deleted_events'] ?? [],
            ],
        );
    }

    /**
     * @param TwitCastingWebhookType[] $events
     * @return string[]
     */
    private function mapEventValues(array $events): array
    {
        return array_map(
            static fn (TwitCastingWebhookType $event): string => $event->value,
            $events,
        );
    }
}
