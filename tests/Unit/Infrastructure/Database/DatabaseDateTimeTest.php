<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Database;

use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseDateTimeTest extends TestCase
{
    public static function validDateTimes(): array
    {
        return [
            'DB DATETIME形式' => [
                '2026-09-24 12:34:56',
                '2026-09-24 12:34:56',
            ],
            'ISO 8601 UTC形式' => [
                '2026-09-24T12:34:56Z',
                '2026-09-24 12:34:56',
            ],
        ];
    }

    #[DataProvider('validDateTimes')]
    public function testParseReturnsUtcDateTime(
        string $value,
        string $expected,
    ): void {
        $dateTime = DatabaseDateTime::parse($value);

        self::assertSame('UTC', $dateTime->getTimezone()->getName());
        self::assertSame($expected, $dateTime->format('Y-m-d H:i:s'));
    }

    public function testParseThrowsForInvalidDateTime(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid database DATETIME: invalid');

        DatabaseDateTime::parse('invalid');
    }

    public function testParseNullableReturnsNullForNull(): void
    {
        self::assertNull(DatabaseDateTime::parseNullable(null));
    }

    public function testFormatConvertsToUtc(): void
    {
        $dateTime = new DateTimeImmutable(
            '2026-09-24 21:34:56',
            new DateTimeZone('Asia/Tokyo'),
        );

        self::assertSame('2026-09-24 12:34:56', DatabaseDateTime::format($dateTime));
    }

    public function testFormatNullableReturnsNullForNull(): void
    {
        self::assertNull(DatabaseDateTime::formatNullable(null));
    }
}
