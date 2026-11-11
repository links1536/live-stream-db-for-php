<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;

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
