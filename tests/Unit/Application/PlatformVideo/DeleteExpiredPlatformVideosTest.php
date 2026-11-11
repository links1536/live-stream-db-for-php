<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class DeleteExpiredPlatformVideosTest extends TestCase
{
    public function testDeletesRecordsExpiredBeforeJstMidnightTwoDaysAgo(): void
    {
        $repository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $twitCastingRepository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $twitchStreamRepository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $twitchVideoRepository = $this->createMock(TwitchVideoRepositoryInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $expectedExpiredBefore = (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))
            ->modify('-2 days')
            ->setTimezone(new DateTimeZone('UTC'));

        $repository->expects(self::once())
            ->method('deleteExpiredBefore')
            ->willReturnCallback(function (DateTimeImmutable $videoExpiredBefore) use ($expectedExpiredBefore): int {
                self::assertSame($expectedExpiredBefore->format('Y-m-d H:i:s'), $videoExpiredBefore->format('Y-m-d H:i:s'));
                return 2;
            });
        $twitCastingRepository->method('deleteExpiredBefore')->willReturn(0);
        $twitchStreamRepository->method('deleteExpiredBefore')->willReturn(0);
        $twitchVideoRepository->method('deleteExpiredBefore')->willReturn(0);
        $logger->expects(self::once())
            ->method('debug')
            ->with('期限切れ動画を削除', [
                'operation' => 'platform-video-expiration-delete',
                'deletedCount' => 2,
            ]);

        (new DeleteExpiredPlatformVideos($repository, $twitCastingRepository, $twitchStreamRepository, $twitchVideoRepository, $logger))->execute();
    }

    public function testDoesNotLogWhenNothingWasDeleted(): void
    {
        $repository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $twitCastingRepository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $twitchStreamRepository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $twitchVideoRepository = $this->createMock(TwitchVideoRepositoryInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $repository->method('deleteExpiredBefore')->willReturn(0);
        $twitCastingRepository->method('deleteExpiredBefore')->willReturn(0);
        $twitchStreamRepository->method('deleteExpiredBefore')->willReturn(0);
        $twitchVideoRepository->method('deleteExpiredBefore')->willReturn(0);
        $logger->expects(self::never())->method('debug');

        (new DeleteExpiredPlatformVideos($repository, $twitCastingRepository, $twitchStreamRepository, $twitchVideoRepository, $logger))->execute();
    }
}
