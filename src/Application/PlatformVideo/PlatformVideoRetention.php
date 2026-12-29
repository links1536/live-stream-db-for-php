<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use DateTimeImmutable;
use DateTimeZone;

/**
 * 動画・配信の保持期間
 */
final class PlatformVideoRetention
{
    private const int RETENTION_DAYS = 2;

    /**
     * この日時より前に終了した動画・配信を保持期間外とする。境界ちょうどは保持する
     */
    public static function expiredBefore(): DateTimeImmutable
    {
        // 管理上の日付境界はJST 0:00
        // 2日前のJST 0:00より前に終了した配信を削除対象とする
        return (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))
            ->modify('-' . self::RETENTION_DAYS . ' days')
            ->setTimezone(new DateTimeZone('UTC'));
    }

    public static function isEndedBefore(
        DateTimeImmutable $startedAt,
        int $durationSeconds,
        DateTimeImmutable $expiredBefore,
    ): bool {
        return $startedAt->getTimestamp() + $durationSeconds < $expiredBefore->getTimestamp();
    }
}
