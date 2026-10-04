<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\RefreshTwitchVideos;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use App\Infrastructure\Platform\Twitch\TwitchVideoType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RefreshTwitchVideosTest extends TestCase
{
    public static function scenarios(): array
    {
        return [
            ['normal'], ['offline'], ['stream-fetch'], ['stream-save'], ['video-fetch'], ['video-save'],
        ];
    }

    #[DataProvider('scenarios')]
    public function testUpdatesStreamsThenVideosAndContinuesAfterFailures(string $scenario): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->expects(self::once())->method('findPlatformUserIdsByPlatformId')
            ->with(PlatformId::Twitch)->willReturn(['user-1', 'user-2']);
        $streams = [];
        $videos = [];
        foreach (['user-1', 'user-2'] as $user) {
            $date = new DateTimeImmutable('2026-10-04T00:00:00Z');
            $streams[$user] = new TwitchStream('stream-' . $user, $user, '配信', 'https://example.com/stream.jpg', $date);
            $videos[$user] = new TwitchVideo(
                'video-' . $user,
                'stream-' . $user,
                $user,
                '動画',
                'https://example.com/video.jpg',
                TwitchVideoType::Archive,
                60,
                $date,
                $date,
            );
        }
        $operations = [];
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->expects(self::exactly(2))->method('findStreamsByUserIds')
            ->willReturnCallback(static function (array $ids) use ($scenario, $streams, &$operations): array {
                self::assertCount(1, $ids);
                $user = $ids[0];
                $operations[] = 'stream-fetch:' . $user;
                if ($user === 'user-1' && $scenario === 'stream-fetch') {
                    throw new RuntimeException('stream fetch failed');
                }
                return $scenario === 'offline' ? [] : [$streams[$user]];
            });
        $api->expects(self::exactly(2))->method('findVideosByUserId')
            ->willReturnCallback(static function (string $user) use ($scenario, $videos, &$operations): array {
                $operations[] = 'video-fetch:' . $user;
                if ($user === 'user-1' && $scenario === 'video-fetch') {
                    throw new RuntimeException('video fetch failed');
                }
                return [$videos[$user]];
            });
        $streamRepository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $streamSaveCount = $scenario === 'stream-fetch' ? 1 : 2;
        $streamRepository->expects(self::exactly($streamSaveCount))->method('saveAll')
            ->willReturnCallback(static function (array $items) use ($scenario, $streams, &$operations): void {
                if ($scenario === 'offline') {
                    self::assertSame([], $items);
                    return;
                }
                self::assertCount(1, $items);
                $stream = $items[0];
                self::assertSame($streams[$stream->getUserId()], $stream);
                $operations[] = 'stream-save:' . $stream->getUserId();
                if ($stream->getUserId() === 'user-1' && $scenario === 'stream-save') {
                    throw new RuntimeException('stream save failed');
                }
            });
        $streamRepository->expects(self::never())->method('end');
        $streamRepository->expects(self::never())->method('save');
        $videoRepository = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videoRepository->expects(self::exactly($scenario === 'video-fetch' ? 1 : 2))->method('saveAll')
            ->willReturnCallback(static function (array $items) use ($scenario, $videos, &$operations): void {
                self::assertCount(1, $items);
                $video = $items[0];
                self::assertSame($videos[$video->getUserId()], $video);
                $operations[] = 'video-save:' . $video->getUserId();
                if ($video->getUserId() === 'user-1' && $scenario === 'video-save') {
                    throw new RuntimeException('video save failed');
                }
            });

        (new RefreshTwitchVideos($users, $streamRepository, $videoRepository, $api))->execute();

        $expected = [];
        foreach (['user-1', 'user-2'] as $user) {
            $expected[] = 'stream-fetch:' . $user;
            if ($scenario !== 'offline' && !($user === 'user-1' && $scenario === 'stream-fetch')) {
                $expected[] = 'stream-save:' . $user;
            }
            $expected[] = 'video-fetch:' . $user;
            if (!($user === 'user-1' && $scenario === 'video-fetch')) {
                $expected[] = 'video-save:' . $user;
            }
        }
        self::assertSame($expected, $operations);
    }

    public function testPassesAllFetchedStreamsToOneBulkSave(): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $startedAt = new DateTimeImmutable('2026-10-04T00:00:00Z');
        $fetchedStreams = [
            new TwitchStream('stream-1', 'user-1', '配信1', 'https://example.com/1.jpg', $startedAt),
            new TwitchStream('stream-2', 'user-1', '配信2', 'https://example.com/2.jpg', $startedAt),
        ];
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findStreamsByUserIds')->with(['user-1'])->willReturn($fetchedStreams);
        $api->method('findVideosByUserId')->with('user-1')->willReturn([]);
        $streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $streams->expects(self::once())->method('saveAll')->with($fetchedStreams);
        $streams->expects(self::never())->method('save');
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videos->expects(self::once())->method('saveAll')->with([]);

        $refresh = new RefreshTwitchVideos($users, $streams, $videos, $api);
        $refresh->execute();
    }

    public function testNoUsersDoesNotCallApiOrRepositories(): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->with(PlatformId::Twitch)->willReturn([]);
        $streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $streams->expects(self::never())->method('save');
        $streams->expects(self::never())->method('saveAll');
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videos->expects(self::never())->method('saveAll');
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->expects(self::never())->method('findStreamsByUserIds');
        $api->expects(self::never())->method('findVideosByUserId');

        (new RefreshTwitchVideos($users, $streams, $videos, $api))->execute();
    }
}
