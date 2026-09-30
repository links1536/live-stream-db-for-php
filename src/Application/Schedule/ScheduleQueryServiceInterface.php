<?php

declare(strict_types=1);

namespace App\Application\Schedule;

use DateTimeImmutable;

// App\Application\Schedule\ScheduleQueryServiceInterface
interface ScheduleQueryServiceInterface
{
    /**
     * @return array{
     *      platform : string,
     *      streamer_name : string,
     *      color : string | null,
     *      agency : string,
     *      video_id : string,
     *      title : string,
     *      thumbnail : string,
     *      status : string,
     *      start_time_iso : string | null,
     *      published_at_iso : string | null,
     *      display_time_iso : string | null,
     *      url : string,
     * }
     */
    public function findAllByDisplayTimeBetween(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array;

    /**
     * @return array{
     *      platform : string,
     *      streamer_name : string,
     *      color : string | null,
     *      agency : string,
     *      video_id : string,
     *      title : string,
     *      thumbnail : string,
     *      status : string,
     *      start_time_iso : string | null,
     *      published_at_iso : string | null,
     *      display_time_iso : string | null,
     *      url : string,
     * }
     */
    public function findAllByAgencyIdAndDisplayTimeBetween(string $agencyId, DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array;
}
