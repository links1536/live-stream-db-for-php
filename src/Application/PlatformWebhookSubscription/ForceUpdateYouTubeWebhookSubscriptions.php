<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformWebhookSubscription\ForceUpdateYouTubeWebhookSubscriptions
final class ForceUpdateYouTubeWebhookSubscriptions
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private YouTubeWebSubClientInterface $youTubeWebSubClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'youtube',
            'operation' => 'webhook-subscription-forceupdate',
        ]);
    }

    public function execute(): void
    {
        // 全IDに対して強制更新をかける
        $platformUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::YouTube);

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[Webhook 購読強制更新] 対象なし',
                [
                    'targetCount' => 0,
                ],
            );

            return;
        }

        $this->logger->info(
            '[Webhook 購読強制更新] 開始',
            [
                'targetCount' => count($platformUserIds),
            ],
        );

        foreach ($platformUserIds as $platformUserId) {
            $this->logger->debug(
                '[Webhook 購読強制更新] 対象',
                [
                    'channelId' => $platformUserId,
                ],
            );

            try {
                $this->youTubeWebSubClient->subscribe($platformUserId);
            } catch (Throwable $e) {
                $this->logger->error(
                    '[Webhook 購読強制更新] 失敗',
                    [
                        'channelId' => $platformUserId,
                        'exception' => $e,
                    ],
                );
            }
        }
    }
}
