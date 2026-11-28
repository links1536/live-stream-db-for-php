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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\RecordingLogger;

final class DeleteExpiredPlatformVideosTest extends TestCase
{
    public function testExpiredBeforeIsJstMidnightTwoDaysAgoInUtc(): void
    {
        $useCase = new DeleteExpiredPlatformVideos(
            $this->createMock(YouTubeVideoRepositoryInterface::class),
            $this->createMock(TwitCastingMovieRepositoryInterface::class),
            $this->createMock(TwitchStreamRepositoryInterface::class),
            $this->createMock(TwitchVideoRepositoryInterface::class),
            new RecordingLogger(),
        );
        $expected = (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))->modify('-2 days');

        $expiredBefore = $useCase->calculateExpiredBefore();

        self::assertSame('UTC', $expiredBefore->getTimezone()->getName());
        self::assertSame($expected->getTimestamp(), $expiredBefore->getTimestamp());
        self::assertSame('15:00:00', $expiredBefore->format('H:i:s'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function targets(): iterable
    {
        yield 'YouTube' => ['deleteYouTubeVideos', 'youtube_videos'];
        yield 'TwitCasting' => ['deleteTwitCastingMovies', 'twitcasting_movies'];
        yield 'Twitch配信' => ['deleteTwitchStreams', 'twitch_streams'];
        yield 'Twitch動画' => ['deleteTwitchVideos', 'twitch_videos'];
    }

    #[DataProvider('targets')]
    public function testDeletesOnlyTheTargetTableWithGivenBoundaryAndLogsIt(string $method, string $target): void
    {
        $expiredBefore = new DateTimeImmutable('2026-11-26T15:00:00Z');
        $repositories = [
            'youtube_videos' => $this->createMock(YouTubeVideoRepositoryInterface::class),
            'twitcasting_movies' => $this->createMock(TwitCastingMovieRepositoryInterface::class),
            'twitch_streams' => $this->createMock(TwitchStreamRepositoryInterface::class),
            'twitch_videos' => $this->createMock(TwitchVideoRepositoryInterface::class),
        ];
        foreach ($repositories as $name => $repository) {
            if ($name === $target) {
                $repository->expects(self::once())
                    ->method('deleteExpiredBefore')
                    ->with(self::identicalTo($expiredBefore))
                    ->willReturn(2);
                continue;
            }
            $repository->expects(self::never())->method('deleteExpiredBefore');
        }
        $logger = new RecordingLogger();
        $useCase = new DeleteExpiredPlatformVideos(
            $repositories['youtube_videos'],
            $repositories['twitcasting_movies'],
            $repositories['twitch_streams'],
            $repositories['twitch_videos'],
            $logger,
        );

        $useCase->{$method}($expiredBefore);

        $debug = $logger->recordsOfLevel('debug');
        self::assertCount(1, $debug);
        self::assertSame('期限切れ動画を削除', $debug[0]['message']);
        self::assertSame('platform-video-expiration-delete', $debug[0]['context']['operation']);
        self::assertSame($target, $debug[0]['context']['target']);
        self::assertSame(2, $debug[0]['context']['deletedCount']);
    }

    public function testDoesNotLogWhenNothingWasDeleted(): void
    {
        $repository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $repository->method('deleteExpiredBefore')->willReturn(0);
        $logger = new RecordingLogger();
        $useCase = new DeleteExpiredPlatformVideos(
            $repository,
            $this->createMock(TwitCastingMovieRepositoryInterface::class),
            $this->createMock(TwitchStreamRepositoryInterface::class),
            $this->createMock(TwitchVideoRepositoryInterface::class),
            $logger,
        );

        $useCase->deleteYouTubeVideos(new DateTimeImmutable('2026-11-26T15:00:00Z'));

        self::assertSame([], $logger->records);
    }
}
