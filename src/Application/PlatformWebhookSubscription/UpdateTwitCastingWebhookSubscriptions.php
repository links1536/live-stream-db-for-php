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
        // TwitCasting Webhook は有効期限を持たないため、未登録のチャンネルだけを対象にする。
        $platformUserIds = $this->platformWebhookSubscriptionRepository->findPlatformUserIdsBySubscriptionRequired(
            PlatformId::TwitCasting,
            null,
        );

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[Webhook 購読更新] 対象なし',
                [
                    'targetCount' => 0,
                ],
            );

            return;
        }

        $this->logger->info(
            '[Webhook 購読更新] 開始',
            [
                'targetCount' => count($platformUserIds),
            ],
        );

        $subscriptions = [];
        foreach ($platformUserIds as $platformUserId) {
            $this->logger->debug(
                '[Webhook 購読更新] 対象',
                [
                    'userId' => $platformUserId,
                ],
            );

            try {
                $this->twitCastingWebhookClient->registerWebhook(
                    $platformUserId,
                    [
                        TwitCastingWebhookType::LiveStart,
                        TwitCastingWebhookType::LiveEnd,
                        // 現状では未実装なので登録しない
                        //TwitCastingWebhookType::LiveScheduleCreate,
                        //TwitCastingWebhookType::LiveScheduleUpdate,
                        //TwitCastingWebhookType::LiveScheduleDelete,
                    ],
                );
                $subscriptions[] = new PlatformWebhookSubscription(
                    PlatformId::TwitCasting,
                    $platformUserId,
                    null,
                );
            } catch (Throwable $e) {
                $this->logger->error(
                    '[Webhook 購読更新] 失敗',
                    [
                        'userId' => $platformUserId,
                        'exception' => $e,
                    ],
                );
            }
        }

        $this->platformWebhookSubscriptionRepository->saveAll($subscriptions);
    }
}
