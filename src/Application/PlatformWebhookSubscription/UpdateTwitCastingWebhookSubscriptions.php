<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookType;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformWebhookSubscription\UpdateTwitCastingWebhookSubscriptions
final class UpdateTwitCastingWebhookSubscriptions
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        private TwitCastingWebhookClientInterface $twitCastingWebhookClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'webhook-subscription-update',
        ]);
    }

    public function execute(): void
    {
        foreach ([TwitCastingWebhookType::LiveStart, TwitCastingWebhookType::LiveEnd] as $event) {
            $this->updateEvent($event);
        }
    }

    private function updateEvent(TwitCastingWebhookType $event): void
    {
        // TwitCasting Webhook は有効期限を持たないため、対象イベントが未登録のチャンネルだけを対象にする。
        $platformUserIds = $this->platformWebhookSubscriptionRepository->findPlatformUserIdsBySubscriptionRequired(
            PlatformId::TwitCasting,
            null,
            $event->value,
        );

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[Webhook 購読更新] 対象なし',
                [
                    'targetCount' => 0,
                    'eventType' => $event->value,
                ],
            );

            return;
        }

        $this->logger->info(
            '[Webhook 購読更新] 開始',
            [
                'targetCount' => count($platformUserIds),
                'eventType' => $event->value,
            ],
        );

        $subscriptions = [];
        foreach ($platformUserIds as $platformUserId) {
            $this->logger->debug(
                '[Webhook 購読更新] 対象',
                [
                    'userId' => $platformUserId,
                    'eventType' => $event->value,
                ],
            );

            try {
                $this->twitCastingWebhookClient->registerWebhook(
                    $platformUserId,
                    [$event],
                );
                $subscriptions[] = new PlatformWebhookSubscription(
                    PlatformId::TwitCasting,
                    $platformUserId,
                    null,
                    $event->value,
                );
            } catch (Throwable $e) {
                $this->logger->error(
                    '[Webhook 購読更新] 失敗',
                    [
                        'userId' => $platformUserId,
                        'eventType' => $event->value,
                        'exception' => $e,
                    ],
                );
            }
        }

        if ($subscriptions !== []) {
            $this->platformWebhookSubscriptionRepository->saveAll($subscriptions);
        }
    }
}
