<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookType;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformWebhookSubscription\UpdateTwitchWebhookSubscriptions
final class UpdateTwitchWebhookSubscriptions
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        private TwitchWebhookClientInterface $twitchWebhookClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitch',
            'operation' => 'webhook-subscription-update',
        ]);
    }

    public function execute(): void
    {
        // Twitch Webhook は有効期限を持たないため、未登録のチャンネルだけを対象にする。
        $platformUserIds = $this->platformWebhookSubscriptionRepository->findPlatformUserIdsBySubscriptionRequired(
            PlatformId::Twitch,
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
                $this->twitchWebhookClient->registerWebhook(
                    $platformUserId,
                    [
                        TwitchWebhookType::LiveStart,
                        TwitchWebhookType::LiveEnd,
                    ],
                );
                $subscriptions[] = new PlatformWebhookSubscription(
                    PlatformId::Twitch,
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
