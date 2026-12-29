<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\PlatformVideoRetention;
use App\Application\PlatformVideo\RefreshTwitchPlatformStreams;
use App\Application\PlatformVideo\RefreshTwitchPlatformVideos;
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
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\RecordingLogger;

final class RefreshTwitchVideosTest extends TestCase
{
    public function testLogsVideoRefreshFailureAndContinuesWithNextUser(): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['failing-user', 'next-user']);
        $failure = new RuntimeException('Twitch API unavailable');
        $next = $this->createItem('video', 'next-user');
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findVideosByUserId')->willReturnCallback(
            static function (string $userId) use ($failure, $next): array {
                if ($userId === 'failing-user') {
                    throw $failure;
                }
                return [$next];
            },
        );
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videos->expects(self::once())->method('saveAll')->with([$next]);
        $logger = new RecordingLogger();

        (new RefreshTwitchPlatformVideos($users, $videos, $api, $logger))->execute();

        $errors = $logger->recordsOfLevel('error');
        self::assertCount(1, $errors);
        self::assertSame('[Twitch 動画更新] 更新に失敗', $errors[0]['message']);
        self::assertSame('failing-user', $errors[0]['context']['userId']);
        self::assertSame($failure, $errors[0]['context']['exception']);
    }

    /** @return iterable<string, array{string}> */
    public static function resourceKinds(): iterable
    {
        yield '配信' => ['stream'];
        yield '動画' => ['video'];
    }

    /** @return iterable<string, array{string, string}> */
    public static function refreshScenarios(): iterable
    {
        foreach (['stream', 'video'] as $kind) {
            foreach (['normal', 'empty', 'fetch-failure', 'save-failure'] as $scenario) {
                yield $kind . ':' . $scenario => [$kind, $scenario];
            }
        }
    }

    #[DataProvider('refreshScenarios')]
    public function testUpdatesEveryUserAndPreservesDataOnFailure(string $kind, string $scenario): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->expects(self::once())->method('findPlatformUserIdsByPlatformId')
            ->with(PlatformId::Twitch)->willReturn(['user-1', 'user-2']);
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $streams->expects(self::never())->method('end');
        $streams->expects(self::never())->method('save');
        $streams->expects(self::never())->method('deleteExpiredBefore');
        $videos->expects(self::never())->method('deleteExpiredBefore');
        $first = $this->createItem($kind, 'user-1');
        $second = $this->createItem($kind, 'user-2');
        $requests = [];
        $saved = [];
        $fetch = static function (array|string $argument) use ($scenario, $first, $second, &$requests): array {
            $requests[] = $argument;
            if (count($requests) === 1 && $scenario === 'fetch-failure') {
                throw new RuntimeException('取得失敗');
            }
            if ($scenario === 'empty') {
                return [];
            }
            return [count($requests) === 1 ? $first : $second];
        };
        $save = static function (array $items) use ($scenario, &$saved): void {
            $saved[] = $items;
            if (count($saved) === 1 && $scenario === 'save-failure') {
                throw new RuntimeException('保存失敗');
            }
        };
        $saveCount = $scenario === 'fetch-failure' ? 1 : 2;
        if ($kind === 'stream') {
            $api->expects(self::exactly(2))->method('findStreamsByUserIds')->willReturnCallback($fetch);
            $api->expects(self::never())->method('findVideosByUserId');
            $streams->expects(self::exactly($saveCount))->method('saveAll')->willReturnCallback($save);
            $videos->expects(self::never())->method('saveAll');
            $refresh = new RefreshTwitchPlatformStreams($users, $streams, $api, new NullLogger());
        } else {
            $api->expects(self::exactly(2))->method('findVideosByUserId')->willReturnCallback($fetch);
            $api->expects(self::never())->method('findStreamsByUserIds');
            $videos->expects(self::exactly($saveCount))->method('saveAll')->willReturnCallback($save);
            $streams->expects(self::never())->method('saveAll');
            $refresh = new RefreshTwitchPlatformVideos($users, $videos, $api, new NullLogger());
        }

        $refresh->execute();

        self::assertSame($kind === 'stream' ? [['user-1'], ['user-2']] : ['user-1', 'user-2'], $requests);
        self::assertSame(match ($scenario) {
            'empty' => [[], []],
            'fetch-failure' => [[$second]],
            default => [[$first], [$second]],
        }, $saved);
    }

    #[DataProvider('resourceKinds')]
    public function testPassesEveryFetchedItemToBulkSave(string $kind): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $items = [$this->createItem($kind, 'user-1', 'first'), $this->createItem($kind, 'user-1', 'second')];
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $saved = [];
        $save = static function (array $received) use (&$saved): void {
            $saved[] = $received;
        };
        if ($kind === 'stream') {
            $api->expects(self::once())->method('findStreamsByUserIds')->with(['user-1'])->willReturn($items);
            $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
            $repository->expects(self::once())->method('saveAll')->willReturnCallback($save);
            $refresh = new RefreshTwitchPlatformStreams($users, $repository, $api, new NullLogger());
        } else {
            $api->expects(self::once())->method('findVideosByUserId')->with('user-1')->willReturn($items);
            $repository = $this->createMock(TwitchVideoRepositoryInterface::class);
            $repository->expects(self::once())->method('saveAll')->willReturnCallback($save);
            $refresh = new RefreshTwitchPlatformVideos($users, $repository, $api, new NullLogger());
        }

        $refresh->execute();

        self::assertSame([$items], $saved);
    }

    public function testDoesNotSaveVideosEndedBeforeRetentionBoundary(): void
    {
        $boundary = PlatformVideoRetention::expiredBefore();
        $video = static fn (string $id, int $endOffset): TwitchVideo => new TwitchVideo(
            $id,
            null,
            'user-1',
            '動画',
            'https://example.com/video.jpg',
            TwitchVideoType::Highlight,
            60,
            $boundary->modify(sprintf('%+d seconds', $endOffset - 60)),
            $boundary,
        );
        $equal = $video('equal', 0);
        $after = $video('after', 1);
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn(['user-1']);
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findVideosByUserId')->willReturn([$video('before', -1), $equal, $after]);
        $repository = $this->createMock(TwitchVideoRepositoryInterface::class);
        $repository->expects(self::once())->method('saveAll')->with([$equal, $after]);

        (new RefreshTwitchPlatformVideos($users, $repository, $api, new NullLogger()))->execute();
    }

    #[DataProvider('resourceKinds')]
    public function testNoUsersDoesNotCallApiOrRepositories(string $kind): void
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->with(PlatformId::Twitch)->willReturn([]);
        $streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $streams->expects(self::never())->method('save');
        $streams->expects(self::never())->method('saveAll');
        $streams->expects(self::never())->method('end');
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videos->expects(self::never())->method('saveAll');
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->expects(self::never())->method('findStreamsByUserIds');
        $api->expects(self::never())->method('findVideosByUserId');
        $refresh = $kind === 'stream'
            ? new RefreshTwitchPlatformStreams($users, $streams, $api, new NullLogger())
            : new RefreshTwitchPlatformVideos($users, $videos, $api, new NullLogger());

        $refresh->execute();
    }

    private function createItem(string $kind, string $userId, string $suffix = 'item'): TwitchStream|TwitchVideo
    {
        // 保持期間外の動画は保存されないため、実行日を基準にする
        $date = new DateTimeImmutable('now');
        return $kind === 'stream'
            ? new TwitchStream('stream-' . $userId . $suffix, $userId, '配信', 'https://example.com/stream.jpg', $date)
            : new TwitchVideo(
                'video-' . $userId . $suffix,
                'stream-' . $userId . $suffix,
                $userId,
                '動画',
                'https://example.com/video.jpg',
                TwitchVideoType::Archive,
                60,
                $date,
                $date,
            );
    }
}
