<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class DatabaseDateTime
{
    private const string DATABASE_FORMAT = 'Y-m-d H:i:s';
    private const string ISO_8601_UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    public static function parse(string $value): DateTimeImmutable
    {
        $dateTime = self::tryParse(self::DATABASE_FORMAT, $value);

        if ($dateTime !== null) {
            return $dateTime;
        }

        $dateTime = self::tryParse(self::ISO_8601_UTC_FORMAT, $value);

        if ($dateTime !== null) {
            return $dateTime;
        }

        throw new RuntimeException("Invalid database DATETIME: {$value}");
    }

    private static function tryParse(string $format, string $value): ?DateTimeImmutable
    {
        $dateTime = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $dateTime === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            return null;
        }

        return $dateTime;
    }

    public static function parseNullable(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        return self::parse($value);
    }

    public static function format(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(self::DATABASE_FORMAT);
    }

    public static function formatNullable(
        ?DateTimeInterface $value,
    ): ?string {
        if ($value === null) {
            return null;
        }

        return self::format(
            $value,
        );
    }
}
