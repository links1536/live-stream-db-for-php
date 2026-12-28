<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class RefreshTwitCastingPlatformVideosTest extends TestCase
{
    public function testSavesEveryTwentyMoviesAndContinuesAfterFailure(): void
    {
        $ids = array_map(static fn (int $number): string => 'movie-' . $number, range(1, 21));

        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);

        $events = [];
        $client = $this->createMock(TwitCastingApiClientInterface::class);
        $client->expects(self::exactly(21))
            ->method('findVideoById')
            ->willReturnCallback(static function (string $id) use (&$events): TwitCastingMovie {
                $events[] = 'fetch:' . $id;
                if ($id === 'movie-3') {
                    throw new RuntimeException('取得失敗');
                }

                return self::movie($id);
            });

        $savedIds = [];
        $movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $movies->method('findIds')->willReturn($ids);
        $movies->method('saveAll')->willReturnCallback(
            static function (array $saved) use (&$events, &$savedIds): void {
                $events[] = 'save';
                $savedIds[] = array_map(static fn (TwitCastingMovie $movie): string => $movie->getId(), $saved);
            },
        );

        $completedIds = [];
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn([]);
        $targets->method('deleteAllByPlatformIdAndVideoIds')->willReturnCallback(
            static function (PlatformId $platformId, array $videoIds) use (&$completedIds): void {
                self::assertSame(PlatformId::TwitCasting, $platformId);
                $completedIds[] = $videoIds;
            },
        );

        (new RefreshTwitCastingPlatformVideos($users, $movies, $targets, $client, new NullLogger()))->executeUpdate();

        $firstChunk = array_values(array_diff(array_slice($ids, 0, 20), ['movie-3']));
        self::assertSame([$firstChunk, ['movie-21']], $savedIds);
        self::assertSame([$firstChunk, ['movie-21']], $completedIds);
        // 21件目を取得する前に、最初の20件が保存されている
        self::assertSame(['fetch:movie-20', 'save', 'fetch:movie-21', 'save'], array_slice($events, 19));
    }

    private static function movie(string $id): TwitCastingMovie
    {
        return new TwitCastingMovie(
            id: $id,
            userId: 'user-1',
            title: 'title',
            subTitle: null,
            link: 'https://twitcasting.tv/user-1/movie/' . $id,
            isLive: false,
            isRecorded: true,
            largeThumbnail: null,
            smallThumbnail: null,
            country: null,
            duration: 60,
            created: new DateTimeImmutable('2026-01-01T00:00:00Z'),
            isCollabo: false,
            isProtected: false,
            isMembership: false,
        );
    }
}
