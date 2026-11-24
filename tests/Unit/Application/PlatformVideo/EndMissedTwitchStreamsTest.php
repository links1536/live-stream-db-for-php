<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\EndMissedTwitchStreams;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

final class EndMissedTwitchStreamsTest extends TestCase
{
    public function testEndsOnlyStreamsThatGetStreamsNoLongerReturns(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn([
            $this->stream('321946399322', '587291437'),
            $this->stream('still-live', '587291437'),
            $this->stream('missed-2', 'user-2'),
        ]);
        $client = $this->createMock(TwitchHelixApiClientInterface::class);
        $client->expects(self::exactly(2))
            ->method('findStreamsByUserIds')
            ->willReturnCallback(fn (array $userIds): array => match ($userIds) {
                ['587291437'] => [$this->stream('still-live', '587291437')],
                // 別の配信を始めている場合も、未終了の古い配信は終了にする
                ['user-2'] => [$this->stream('new-live', 'user-2')],
            });
        $ended = [];
        $before = new DateTimeImmutable('now');
        $repository->method('end')->willReturnCallback(
            function (string $streamId, DateTimeImmutable $endedAt) use (&$ended): void {
                $ended[] = [$streamId, $endedAt];
            },
        );

        (new EndMissedTwitchStreams($repository, static fn (): TwitchHelixApiClientInterface => $client, new NullLogger()))->execute();

        $after = new DateTimeImmutable('now');
        self::assertSame(['321946399322', 'missed-2'], array_column($ended, 0));
        foreach (array_column($ended, 1) as $endedAt) {
            // 終了日時は実行時刻（UTC）にする
            self::assertSame('UTC', $endedAt->getTimezone()->getName());
            self::assertGreaterThanOrEqual($before->getTimestamp(), $endedAt->getTimestamp());
            self::assertLessThanOrEqual($after->getTimestamp(), $endedAt->getTimestamp());
        }
    }

    public function testKeepsStreamsOfUserWhoseLiveStatusCouldNotBeFetched(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn([
            $this->stream('unknown', 'failing-user'),
            $this->stream('missed', 'next-user'),
        ]);
        $client = $this->createMock(TwitchHelixApiClientInterface::class);
        $client->method('findStreamsByUserIds')->willReturnCallback(
            static function (array $userIds): array {
                if ($userIds === ['failing-user']) {
                    throw new RuntimeException('Twitch API unavailable');
                }
                return [];
            },
        );
        $repository->expects(self::once())
            ->method('end')
            ->with('missed', self::isInstanceOf(DateTimeImmutable::class));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(
                'Twitch配信情報を取得できないため、未終了配信の確認を見送りました',
                [
                    'operation' => 'twitch-missed-stream-end',
                    'userId' => 'failing-user',
                    'exception' => RuntimeException::class,
                ],
            );

        (new EndMissedTwitchStreams($repository, static fn (): TwitchHelixApiClientInterface => $client, $logger))->execute();
    }

    public function testDoesNotCreateApiClientWhenEveryStreamHasEnded(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn([]);
        $repository->expects(self::never())->method('end');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        // Twitchの認証情報が無い環境を想定し、取り出されたら失敗させる
        $provider = static function (): TwitchHelixApiClientInterface {
            throw new RuntimeException('Environment variable is not set: TWITCH_CLIENT_ID');
        };

        (new EndMissedTwitchStreams($repository, $provider, $logger))->execute();
    }

    public function testSkipsWithoutThrowingWhenApiClientCannotBeCreated(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn([$this->stream('stream-1', 'user-1')]);
        $repository->expects(self::never())->method('end');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(
                'Twitch APIクライアントを用意できないため、未終了配信の確認を見送りました',
                [
                    'operation' => 'twitch-missed-stream-end',
                    'exception' => RuntimeException::class,
                ],
            );
        $provider = static function (): TwitchHelixApiClientInterface {
            throw new RuntimeException('Environment variable is not set: TWITCH_CLIENT_ID');
        };

        // 例外を外へ出さず、後続の期限切れ削除を止めない
        (new EndMissedTwitchStreams($repository, $provider, $logger))->execute();
    }

    public function testLogsEndedCountOnlyWhenSomethingWasEnded(): void
    {
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->method('findUnended')->willReturn([
            $this->stream('missed-1', 'user-1'),
            $this->stream('missed-2', 'user-1'),
        ]);
        $client = $this->createMock(TwitchHelixApiClientInterface::class);
        $client->method('findStreamsByUserIds')->willReturn([]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('debug')
            ->with('終了通知の無い配信を終了', [
                'operation' => 'twitch-missed-stream-end',
                'endedCount' => 2,
            ]);

        (new EndMissedTwitchStreams($repository, static fn (): TwitchHelixApiClientInterface => $client, $logger))->execute();
    }

    private function stream(string $id, string $userId): TwitchStream
    {
        return new TwitchStream($id, $userId, 'タイトル', 'https://example.com/{width}x{height}.jpg', new DateTimeImmutable('2026-10-21T11:58:00Z'));
    }
}
