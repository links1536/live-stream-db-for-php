<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use Psr\Log\LoggerInterface;

final class SyncTwitCastingWebhookSubscriptions
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        private TwitCastingWebhookClientInterface $webhookClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'webhook-subscription-sync',
        ]);
    }

    public function execute(): void
    {
        // 全ページの取得が完了するまではDBを変更しない。
        $remoteSubscriptions = $this->webhookClient->findAllSubscriptions();
        $userIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::TwitCasting);
        $knownUsers = array_fill_keys($userIds, true);
        $subscriptions = [];
        foreach ($remoteSubscriptions as $subscription) {
            if (!isset($knownUsers[$subscription->getPlatformUserId()])) {
                $this->logger->warning('[Webhook 購読同期] 未登録ユーザーを除外', [
                    'userId' => $subscription->getPlatformUserId(),
                    'eventType' => $subscription->getEventType(),
                ]);
                continue;
            }
            $subscriptions[] = $subscription;
        }

        $this->platformWebhookSubscriptionRepository->replaceAllByPlatformId(PlatformId::TwitCasting, $subscriptions);
        $this->logger->info('[Webhook 購読同期] 完了', [
            'remoteCount' => count($remoteSubscriptions),
            'savedCount' => count($subscriptions),
            'excludedCount' => count($remoteSubscriptions) - count($subscriptions),
        ]);
    }
}
