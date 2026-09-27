<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;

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
