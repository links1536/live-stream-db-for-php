<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class DatabaseDateTime
{
	private const string FORMAT = 'Y-m-d H:i:s';

	public static function parse(string $value): DateTimeImmutable
	{
		$dateTime = DateTimeImmutable::createFromFormat(
			self::FORMAT,
			$value,
			new DateTimeZone('UTC'),
		);

		$errors = DateTimeImmutable::getLastErrors();

		if ($dateTime === false
		 || (errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
		) {
			throw new RuntimeException("Invalid database DATETIME: {$value}");
		}

		return $dateTime;
	}

	public static function parseNullable(?string $value): ?DateTimeImmutable
	{
		if ($value === null) {
			return null;
		}

		return self::parse(
			$value,
		);
	}

	public static function format(DateTimeInterface $value): string
	{
		return DateTimeImmutable::createFromInterface($value)
			->setTimezone(new DateTimeZone('UTC'))
			->format(self::FORMAT);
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