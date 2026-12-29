<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\PlatformVideoRetention;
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

    public function testDeletesOnlyMoviesConfirmedAsNotFound(): void
    {
        $calls = [];
        $movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $movies->method('findIds')->willReturn(['found', 'missing', 'forbidden']);
        $movies->expects(self::once())->method('deleteByMovieIds')->with(['missing', 'missing-target'])
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'delete';
            });
        $movies->expects(self::once())->method('saveAll')
            ->with(self::callback(static fn (array $saved): bool => count($saved) === 1 && $saved[0]->getId() === 'found'))
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'save';
            });
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn(['missing-target', 'failed-target']);
        $targets->expects(self::once())->method('deleteAllByPlatformIdAndVideoIds')
            ->with(PlatformId::TwitCasting, ['found', 'missing', 'missing-target'])
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'complete';
            });

        $this->refresh($movies, $targets)->executeUpdate();

        self::assertSame(['delete', 'save', 'complete'], $calls);
    }

    public function testKeepsUpdateTargetsWhenDeletionFails(): void
    {
        $movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $movies->method('findIds')->willReturn(['missing']);
        $movies->method('deleteByMovieIds')->willThrowException(new RuntimeException('削除失敗'));
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn(['missing']);
        $targets->expects(self::never())->method('deleteAllByPlatformIdAndVideoIds');

        $this->expectExceptionMessage('削除失敗');
        $this->refresh($movies, $targets)->executeUpdate();
    }

    public function testListedDoesNotSaveMoviesEndedBeforeRetentionBoundary(): void
    {
        $boundary = PlatformVideoRetention::expiredBefore();
        $before = self::movie('before', $boundary->modify('-61 seconds'));
        $equal = self::movie('equal', $boundary->modify('-60 seconds'));
        $after = self::movie('after', $boundary->modify('-59 seconds'));
        $live = self::movie('live', $boundary->modify('-30 days'), true);
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $client = $this->createMock(TwitCastingApiClientInterface::class);
        $client->method('findVideosByUserId')->with('user-1')->willReturn([$before, $equal, $after, $live]);
        $movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $movies->expects(self::once())->method('saveAll')->with([$equal, $after, $live]);
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->expects(self::once())->method('deleteAllByPlatformIdAndVideoIds')
            ->with(PlatformId::TwitCasting, ['before', 'equal', 'after', 'live']);

        (new RefreshTwitCastingPlatformVideos($users, $movies, $targets, $client, new NullLogger()))->executeAllVideos();
    }

    public function testUpdateSavesEndedMoviesEvenOutsideRetention(): void
    {
        $expired = self::movie('expired', PlatformVideoRetention::expiredBefore()->modify('-30 days'));
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $client = $this->createMock(TwitCastingApiClientInterface::class);
        $client->method('findVideoById')->with('expired')->willReturn($expired);
        $movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $movies->method('findIds')->willReturn(['expired']);
        $movies->expects(self::once())->method('saveAll')->with([$expired]);
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn([]);

        (new RefreshTwitCastingPlatformVideos($users, $movies, $targets, $client, new NullLogger()))->executeUpdate();
    }

    private function refresh(
        TwitCastingMovieRepositoryInterface $movies,
        PlatformVideoUpdateTargetRepositoryInterface $targets,
    ): RefreshTwitCastingPlatformVideos {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $client = $this->createMock(TwitCastingApiClientInterface::class);
        $client->method('findVideoById')->willReturnCallback(
            static fn (string $id): ?TwitCastingMovie => match ($id) {
                'found' => self::movie($id),
                'missing', 'missing-target' => null,
                default => throw new RuntimeException('取得失敗'),
            },
        );

        return new RefreshTwitCastingPlatformVideos($users, $movies, $targets, $client, new NullLogger());
    }

    private static function movie(
        string $id,
        DateTimeImmutable $created = new DateTimeImmutable('2026-01-01T00:00:00Z'),
        bool $isLive = false,
    ): TwitCastingMovie {
        return new TwitCastingMovie(
            id: $id,
            userId: 'user-1',
            title: 'title',
            subTitle: null,
            link: 'https://twitcasting.tv/user-1/movie/' . $id,
            isLive: $isLive,
            isRecorded: true,
            largeThumbnail: null,
            smallThumbnail: null,
            country: null,
            duration: 60,
            created: $created,
            isCollabo: false,
            isProtected: false,
            isMembership: false,
        );
    }
}
