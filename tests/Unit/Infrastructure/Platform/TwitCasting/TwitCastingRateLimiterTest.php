<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\TwitCasting\TwitCastingRateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TwitCastingRateLimiterTest extends TestCase
{
    private const int NOW = 1_000_000;

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('waitCases')]
    public function testWaitSeconds(array $headers, int $expectedWait, int $expectedRetryWait): void
    {
        $limiter = new TwitCastingRateLimiter(static fn (): int => self::NOW);
        $limiter->update(new HttpResponse(200, '{}', $headers));

        self::assertSame($expectedWait, $limiter->getWaitSeconds());
        self::assertSame($expectedRetryWait, $limiter->getRetryWaitSeconds());
    }

    /** @return iterable<string, array{array<string, string>, int, int}> */
    public static function waitCases(): iterable
    {
        yield '残り1は待たない' => [self::headers('1', '1000045'), 0, 46];
        yield '残り0はリセットの1秒後まで待つ' => [self::headers('0', '1000045'), 46, 46];
        yield 'リセット時刻ちょうどは1秒待つ' => [self::headers('0', '1000000'), 1, 1];
        yield 'リセット時刻が過去' => [self::headers('0', '999999'), 0, 60];
        yield '待機は65秒まで' => [self::headers('0', '1003600'), 65, 65];
        yield 'ヘッダーなし' => [[], 0, 60];
        yield 'ヘッダーが数値でない' => [self::headers('abc', '-1'), 0, 60];
    }

    public function testInitialStateDoesNotWait(): void
    {
        self::assertSame(0, (new TwitCastingRateLimiter())->getWaitSeconds());
    }

    public function testWaitDiscardsPreviousLimit(): void
    {
        $slept = [];
        $limiter = new TwitCastingRateLimiter(
            static fn (): int => self::NOW,
            static function (int $seconds) use (&$slept): void {
                $slept[] = $seconds;
            },
        );
        $limiter->update(new HttpResponse(200, '{}', self::headers('0', '1000045')));

        $limiter->wait(46);

        self::assertSame([46], $slept);
        self::assertSame(0, $limiter->getWaitSeconds());
    }

    /** @return array<string, string> */
    private static function headers(string $remaining, string $reset): array
    {
        return ['x-ratelimit-remaining' => $remaining, 'x-ratelimit-reset' => $reset];
    }
}
