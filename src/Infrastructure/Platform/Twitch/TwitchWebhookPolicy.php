<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use DateTimeImmutable;

final class TwitchWebhookPolicy
{
    public const int MAX_PAST_SECONDS = 600;
    public const int MAX_FUTURE_SECONDS = 600;

    /** 検証済みの通知日時から、保持期限を秒単位で切り上げて求める。 */
    public static function expiresAt(string $timestamp): DateTimeImmutable
    {
        $date = new DateTimeImmutable($timestamp);
        $hasFraction = preg_match('/\.[0-9]*[1-9][0-9]*(?:Z|[+-])/', $timestamp) === 1;
        return $date->setTimestamp($date->getTimestamp() + self::MAX_PAST_SECONDS + (int) $hasFraction);
    }

    /** 形式不正はnull、許容範囲内はtrue、範囲外はfalseを返す。 */
    public static function acceptsTimestamp(string $value, DateTimeImmutable $now): ?bool
    {
        if (preg_match('/\A(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d{1,9}))?(Z|[+-]\d{2}:\d{2})\z/', $value, $parts) !== 1) {
            return null;
        }
        $timestamp = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $parts[1] . $parts[3]);
        $errors = DateTimeImmutable::getLastErrors();
        if ($timestamp === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }
        if ($parts[3] !== 'Z') {
            $offset = substr($parts[3], 1);
            if ((int) substr($offset, 0, 2) > 23 || (int) substr($offset, 3, 2) > 59) {
                return null;
            }
        }
        $seconds = $timestamp->getTimestamp() - $now->getTimestamp();
        $nanoseconds = (int) str_pad($parts[2], 9, '0') - (int) $now->format('u') * 1000;

        return $seconds >= -self::MAX_PAST_SECONDS
            && $seconds <= self::MAX_FUTURE_SECONDS
            && ($seconds !== -self::MAX_PAST_SECONDS || $nanoseconds >= 0)
            && ($seconds !== self::MAX_FUTURE_SECONDS || $nanoseconds <= 0);
    }
}
