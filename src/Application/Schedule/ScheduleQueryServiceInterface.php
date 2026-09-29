<?php

declare(strict_types=1);

namespace App\Application\Schedule;

use DateTimeImmutable;

// App\Application\Schedule\ScheduleQueryServiceInterface
interface ScheduleQueryServiceInterface
{
    /**
     * @return array{
     *      
     * }
     */
    public function findAllByDisplayTimeBetween(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array;
}
