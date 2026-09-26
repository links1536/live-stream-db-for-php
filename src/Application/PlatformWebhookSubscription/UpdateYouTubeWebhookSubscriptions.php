<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use Throwable;

// App\Application\PlatformWebhookSubscription\UpdateYouTubeWebhookSubscriptions
final class UpdateYouTubeWebhookSubscriptions
{
    public function __construct(
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        private YouTubeWebhookConfig $youTubeWebSubConfig,
        private YouTubeWebSubClientInterface $youTubeWebSubClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
           'platform' => 'youtube',
           'operation' => 'webhook-subscription-update',
        ]);
    }

    private LoggerInterface $logger;
    public function execute(): void
    {
        // 既にDBへ登録されているYouTubeチャンネルを対象に、未登録か指定した日時に期限切れになっているチャンネルを探す
        $renewBeforeSeconds = $this->youTubeWebSubConfig->getRenewBeforeSeconds();
        $currentDateTime = new DateTimeImmutable();
        $subscriptionRequiredBefore = $currentDateTime->modify("+{$renewBeforeSeconds} seconds");
        $platformUserIds = $this->platformWebhookSubscriptionRepository->findPlatformUserIdsBySubscriptionRequired(PlatformId::YouTube, $subscriptionRequiredBefore);

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[WebSub 購読更新] 対象なし',
                [
                  'subscriptionRequiredBefore' => DatabaseDateTime::format($subscriptionRequiredBefore),
                 'targetCount' => 0,
                ],
            );

               return;
        }

        $this->logger->info(
            '[WebSub 購読更新] 開始',
            [
              'subscriptionRequiredBefore' => DatabaseDateTime::format($subscriptionRequiredBefore),
             'targetCount' => count($platformUserIds),
            ],
        );

        foreach ($platformUserIds as $platformUserId) {
            $this->logger->debug(
                '[WebSub 購読更新] 対象',
                [
                  'channelId' => $platformUserId,
                    'subscriptionRequiredBefore' => DatabaseDateTime::format($subscriptionRequiredBefore),
                ],
            );

            try {
                $this->youTubeWebSubClient->subscribe($platformUserId);
            } catch (Throwable $e) {
                           $this->logger->error(
                               '[WebSub 購読更新] 失敗',
                               [
                               'channelId' => $platformUserId,
                               'exception' => $e,
                               ],
                           );
            }
        }
    }
}
