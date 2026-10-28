<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeRssClientInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final class DiscoverYouTubeRssPlatformVideos
{
    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
        private YouTubeRssClientInterface $rssClient,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(): bool
    {
        $successful = true;
        foreach ($this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::YouTube) as $channelId) {
            try {
                $ids = $this->rssClient->findVideoIdsByChannelId($channelId);
                $targets = [];
                $detectedAt = new DateTimeImmutable();
                foreach ($ids as $id) {
                    $targets[] = new PlatformVideoUpdateTarget(PlatformId::YouTube, $id, $detectedAt);
                }
                if ($targets !== []) {
                    $this->platformVideoUpdateTargetRepository->saveAll($targets);
                }
            } catch (Throwable $e) {
                $successful = false;
                $this->logger->error('[YouTube RSS 更新] チャンネルの取得・登録に失敗', [
                    'channelId' => $channelId,
                    'exception' => $e,
                ]);
            }
        }
        return $successful;
    }
}
