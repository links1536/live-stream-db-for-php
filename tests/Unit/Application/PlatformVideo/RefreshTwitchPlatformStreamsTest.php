<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\RefreshTwitchPlatformStreams;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\RecordingLogger;

final class RefreshTwitchPlatformStreamsTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    public function testEndsUnendedStreamMissingFromGetStreamsAtCheckedTime(): void
    {
        $repository = $this->streamRepository([$this->stream('missed', 'user-1', 60)]);
        $ended = $this->recordEnds($repository);
        $api = $this->apiReturning(['user-1' => []]);
        $before = new DateTimeImmutable('now');

        $this->refresh(['user-1'], $repository, $api)->execute();

        $after = new DateTimeImmutable('now');
        self::assertSame(['missed'], array_keys($ended->getArrayCopy()));
        self::assertSame('UTC', $ended['missed']->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before->getTimestamp(), $ended['missed']->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $ended['missed']->getTimestamp());
    }

    public function testKeepsStreamThatIsStillLiveAndSavesIt(): void
    {
        $live = $this->stream('live', 'user-1', 60);
        $repository = $this->streamRepository([$live]);
        $repository->expects(self::never())->method('end');
        $repository->expects(self::once())->method('saveAll')->with(['live' => $live]);
        $api = $this->apiReturning(['user-1' => ['live' => $live]]);

        $this->refresh(['user-1'], $repository, $api)->execute();
    }

    public function testDoesNotEndStreamsStartedWithinTenMinutes(): void
    {
        $repository = $this->streamRepository([
            $this->stream('just-started', 'user-1', 9),
            $this->stream('started-earlier', 'user-1', 11),
        ]);
        $ended = $this->recordEnds($repository);
        $api = $this->apiReturning(['user-1' => []]);

        $this->refresh(['user-1'], $repository, $api)->execute();

        self::assertSame(['started-earlier'], array_keys($ended->getArrayCopy()));
        $debug = $this->logger->recordsOfLevel('debug');
        self::assertCount(1, $debug);
        self::assertSame(1, $debug[0]['context']['endedCount']);
    }

    public function testKeepsStreamsOfUserWhoseStreamsCouldNotBeFetched(): void
    {
        $repository = $this->streamRepository([
            $this->stream('unknown', 'failing-user', 60),
            $this->stream('missed', 'next-user', 60),
        ]);
        $ended = $this->recordEnds($repository);
        $repository->expects(self::once())->method('saveAll')->with([]);
        $failure = new RuntimeException('Twitch API unavailable');
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findStreamsByUserIds')->willReturnCallback(
            static function (array $userIds) use ($failure): array {
                if ($userIds === ['failing-user']) {
                    throw $failure;
                }
                return [];
            },
        );

        $this->refresh(['failing-user', 'next-user'], $repository, $api)->execute();

        self::assertSame(['missed'], array_keys($ended->getArrayCopy()));
        $errors = $this->logger->recordsOfLevel('error');
        self::assertCount(1, $errors);
        self::assertSame('[Twitch 配信更新] 取得に失敗', $errors[0]['message']);
        self::assertSame('failing-user', $errors[0]['context']['userId']);
        self::assertSame($failure, $errors[0]['context']['exception']);
    }

    public function testStillEndsMissingStreamsWhenSavingFails(): void
    {
        $repository = $this->streamRepository([$this->stream('missed', 'user-1', 60)]);
        $ended = $this->recordEnds($repository);
        $failure = new RuntimeException('DB unavailable');
        $repository->method('saveAll')->willThrowException($failure);
        $api = $this->apiReturning(['user-1' => ['new-live' => $this->stream('new-live', 'user-1', 1)]]);

        $this->refresh(['user-1'], $repository, $api)->execute();

        self::assertSame(['missed'], array_keys($ended->getArrayCopy()));
        $errors = $this->logger->recordsOfLevel('error');
        self::assertCount(1, $errors);
        self::assertSame('[Twitch 配信更新] 保存に失敗', $errors[0]['message']);
        self::assertSame('user-1', $errors[0]['context']['userId']);
        self::assertSame($failure, $errors[0]['context']['exception']);
    }

    public function testContinuesEndingOtherStreamsWhenOneEndFails(): void
    {
        $repository = $this->streamRepository([
            $this->stream('end-fails', 'user-1', 60),
            $this->stream('missed', 'user-1', 60),
        ]);
        $ended = [];
        $failure = new RuntimeException('DB unavailable');
        $repository->method('end')->willReturnCallback(
            static function (string $streamId, DateTimeImmutable $endedAt) use ($failure, &$ended): void {
                if ($streamId === 'end-fails') {
                    throw $failure;
                }
                $ended[] = $streamId;
            },
        );
        $api = $this->apiReturning(['user-1' => []]);

        $this->refresh(['user-1'], $repository, $api)->execute();

        self::assertSame(['missed'], $ended);
        $errors = $this->logger->recordsOfLevel('error');
        self::assertCount(1, $errors);
        self::assertSame('[Twitch 配信更新] 終了の記録に失敗', $errors[0]['message']);
        self::assertSame('end-fails', $errors[0]['context']['streamId']);
        self::assertSame($failure, $errors[0]['context']['exception']);
        self::assertSame(1, $this->logger->recordsOfLevel('debug')[0]['context']['endedCount']);
    }

    public function testOnlyEndsStreamsOfUnregisteredUserWithoutSavingThem(): void
    {
        // 数字だけのIDも文字列のまま扱う
        $repository = $this->streamRepository([
            $this->stream('registered-missed', '123', 60),
            $this->stream('unregistered-missed', '456', 60),
        ]);
        $ended = $this->recordEnds($repository);
        $registeredLive = $this->stream('registered-live', '123', 1);
        $repository->expects(self::once())->method('saveAll')->with(['registered-live' => $registeredLive]);
        $requests = [];
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findStreamsByUserIds')->willReturnCallback(
            function (array $userIds) use (&$requests, $registeredLive): array {
                $requests[] = $userIds;
                return $userIds === ['123']
                    ? ['registered-live' => $registeredLive]
                    : ['unregistered-live' => $this->stream('unregistered-live', '456', 1)];
            },
        );

        $this->refresh(['123'], $repository, $api)->execute();

        self::assertSame([['123'], ['456']], $requests);
        self::assertSame(['registered-missed', 'unregistered-missed'], array_keys($ended->getArrayCopy()));
    }

    public function testSkipsEndingButStillSavesWhenUnendedStreamsCannotBeRead(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $failure = new RuntimeException('DB unavailable');
        $repository->method('findUnended')->willThrowException($failure);
        $repository->expects(self::never())->method('end');
        $live = $this->stream('live', 'user-1', 60);
        $repository->expects(self::once())->method('saveAll')->with(['live' => $live]);
        $api = $this->apiReturning(['user-1' => ['live' => $live]]);

        $this->refresh(['user-1'], $repository, $api)->execute();

        $errors = $this->logger->recordsOfLevel('error');
        self::assertCount(1, $errors);
        self::assertSame('[Twitch 配信更新] 未終了配信の取得に失敗', $errors[0]['message']);
        self::assertSame($failure, $errors[0]['context']['exception']);
    }

    public function testEndsOnlyStreamsNotReturnedWhenUserHasSeveralUnendedStreams(): void
    {
        $stillLive = $this->stream('still-live', 'user-1', 60);
        $repository = $this->streamRepository([
            $this->stream('old-missed', 'user-1', 180),
            $stillLive,
        ]);
        $ended = $this->recordEnds($repository);
        $api = $this->apiReturning(['user-1' => ['still-live' => $stillLive]]);

        $this->refresh(['user-1'], $repository, $api)->execute();

        self::assertSame(['old-missed'], array_keys($ended->getArrayCopy()));
        self::assertSame([], $this->logger->recordsOfLevel('error'));
    }

    /**
     * @param list<string> $registeredUserIds
     */
    private function refresh(
        array $registeredUserIds,
        TwitchStreamRepositoryInterface $repository,
        TwitchHelixApiClientInterface $api,
    ): RefreshTwitchPlatformStreams {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->with(PlatformId::Twitch)->willReturn($registeredUserIds);

        return new RefreshTwitchPlatformStreams($users, $repository, $api, $this->logger);
    }

    /**
     * @param list<TwitchStream> $unendedStreams
     */
    private function streamRepository(array $unendedStreams): TwitchStreamRepositoryInterface&MockObject
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn($unendedStreams);

        return $repository;
    }

    /**
     * @return ArrayObject<string, DateTimeImmutable>
     */
    private function recordEnds(TwitchStreamRepositoryInterface&MockObject $repository): ArrayObject
    {
        /** @var ArrayObject<string, DateTimeImmutable> $ended */
        $ended = new ArrayObject();
        $repository->method('end')->willReturnCallback(
            static function (string $streamId, DateTimeImmutable $endedAt) use ($ended): void {
                $ended[$streamId] = $endedAt;
            },
        );

        return $ended;
    }

    /**
     * @param array<string, array<string, TwitchStream>> $streamsByUserId
     */
    private function apiReturning(array $streamsByUserId): TwitchHelixApiClientInterface
    {
        $api = $this->createMock(TwitchHelixApiClientInterface::class);
        $api->method('findStreamsByUserIds')->willReturnCallback(
            static fn (array $userIds): array => $streamsByUserId[$userIds[0]] ?? [],
        );

        return $api;
    }

    private function stream(string $id, string $userId, int $startedMinutesAgo): TwitchStream
    {
        return new TwitchStream(
            $id,
            $userId,
            'タイトル',
            'https://example.com/{width}x{height}.jpg',
            (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify("-{$startedMinutesAgo} minutes"),
        );
    }
}
