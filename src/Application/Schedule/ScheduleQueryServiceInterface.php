<?php

declare(strict_types=1);

namespace App\Application\Schedule;

use DateTimeImmutable;

// App\Application\Schedule\ScheduleQueryServiceInterface
/**
 * @phpstan-type ScheduleRow array{
 *     platform: string,
 *     streamer_name: string,
 *     streamer_icon: ?string,
 *     color: ?string,
 *     agency: string,
 *     video_id: string,
 *     title: string,
 *     thumbnail: string,
 *     status: string,
 *     start_time_iso: ?string,
 *     published_at_iso: ?string,
 *     display_time_iso: ?string,
 *     url: string,
 *     restrictions: list<'membership'|'password'>
 * }
 */
interface ScheduleQueryServiceInterface
{
    /** @return list<ScheduleRow> */
    public function findAllByDisplayTimeBetween(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array;

    /** @return list<ScheduleRow> */
    public function findAllByAgencyIdAndDisplayTimeBetween(string $agencyId, DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array;
}
