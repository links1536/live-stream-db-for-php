<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\DiscoverYouTubeRssPlatformVideos;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeRssClientInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class DiscoverYouTubeRssPlatformVideosTest extends TestCase
{
    public function testContinuesAfterFailureAndQueuesSuccessfulChannel(): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->with(PlatformId::YouTube)
            ->willReturn(['failed', 'successful', 'empty']);
        $rss = $this->createMock(YouTubeRssClientInterface::class);
        $rss->expects(self::exactly(3))->method('findVideoIdsByChannelId')->willReturnCallback(
            static function (string $channelId): array {
                if ($channelId === 'failed') {
                    throw new RuntimeException('通信失敗');
                }
                return $channelId === 'successful' ? ['video'] : [];
            },
        );
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->expects(self::once())->method('saveAll')->with(self::callback(static function (array $items): bool {
            return count($items) === 1 && $items[0]->getVideoId() === 'video'
                && $items[0]->getPlatformId() === PlatformId::YouTube;
        }));
        $targets->expects(self::never())->method('deleteAllByPlatformIdAndVideoIds');
        self::assertFalse((new DiscoverYouTubeRssPlatformVideos($users, $targets, $rss, new NullLogger()))->execute());
    }
}
