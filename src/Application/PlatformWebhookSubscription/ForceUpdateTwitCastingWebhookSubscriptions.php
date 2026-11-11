<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookType;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformWebhookSubscription\ForceUpdateTwitCastingWebhookSubscriptions
final class ForceUpdateTwitCastingWebhookSubscriptions
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        private TwitCastingWebhookClientInterface $twitCastingWebhookClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'webhook-subscription-forceupdate',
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
        // 全IDに対して強制更新をかける
        $platformUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::TwitCasting);

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[Webhook 購読強制更新] 対象なし',
                [
                    'targetCount' => 0,
                    'eventType' => $event->value,
                ],
            );

            return;
        }

        $this->logger->info(
            '[Webhook 購読強制更新] 開始',
            [
                'targetCount' => count($platformUserIds),
                'eventType' => $event->value,
            ],
        );

        $subscriptions = [];
        foreach ($platformUserIds as $platformUserId) {
            $this->logger->debug(
                '[Webhook 購読強制更新] 対象',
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
                    '[Webhook 購読強制更新] 失敗',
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
