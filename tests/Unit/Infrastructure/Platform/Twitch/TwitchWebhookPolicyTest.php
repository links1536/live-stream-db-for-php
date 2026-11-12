<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\Twitch;

use App\Infrastructure\Platform\Twitch\TwitchWebhookPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TwitchWebhookPolicyTest extends TestCase
{
    public function testExpirationRoundsUpEvenOneNanosecondAndKeepsIntegralSeconds(): void
    {
        foreach (['' => '12:10:00', '.000000000' => '12:10:00', '.000000001' => '12:10:01', '.999999999' => '12:10:01'] as $fraction => $expected) {
            self::assertSame('2026-01-01 ' . $expected, TwitchWebhookPolicy::expiresAt(
                '2026-01-01T12:00:00' . $fraction . 'Z',
            )->format('Y-m-d H:i:s'));
        }
        self::assertSame(1767268800 + 600, TwitchWebhookPolicy::expiresAt(
            '2026-01-01T21:00:00+09:00',
        )->getTimestamp());
    }

    /** @return iterable<string, array{string, ?bool}> */
    public static function timestamps(): iterable
    {
        yield '過去境界' => ['2026-01-01T11:50:00.123456000Z', true];
        yield '過去境界の1ns前' => ['2026-01-01T11:50:00.123455999Z', false];
        yield '過去境界の1ns後' => ['2026-01-01T11:50:00.123456001Z', true];
        yield '未来境界' => ['2026-01-01T12:10:00.123456000Z', true];
        yield '未来境界の1ns後' => ['2026-01-01T12:10:00.123456001Z', false];
        yield '未来境界の1ns前' => ['2026-01-01T12:10:00.123455999Z', true];
        yield '過去範囲外' => ['2026-01-01T11:49:59Z', false];
        yield '未来範囲外' => ['2026-01-01T12:10:01Z', false];
        yield '日本時間' => ['2026-01-01T21:00:00.123456+09:00', true];
        yield '小数秒なし' => ['2026-01-01T12:00:00Z', true];
        yield '1桁の小数秒' => ['2026-01-01T12:00:00.1Z', true];
        foreach (
            ['', 'tomorrow', '2026-02-30T12:00:00Z', '2026-01-01T25:00:00Z',
            '2026-01-01T12:00:00+24:00', '2026-01-01T12:00:00+00:60',
            '2026-01-01T12:00:00', '2026-01-01T12:00:00.1234567890Z'] as $value
        ) {
            yield '不正形式:' . $value => [$value, null];
        }
    }

    #[DataProvider('timestamps')]
    public function testTimestampAcceptance(string $timestamp, ?bool $expected): void
    {
        self::assertSame($expected, TwitchWebhookPolicy::acceptsTimestamp(
            $timestamp,
            new DateTimeImmutable('2026-01-01T12:00:00.123456Z'),
        ));
    }
}
