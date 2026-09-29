<?php

declare(strict_types=1);

namespace App\Application\Schedule;

use App\Application\Schedule\ScheduleQueryServiceInterface;
use DateTimeImmutable;

final class GetSchedules
{
    public function __construct(
        private ScheduleQueryServiceInterface $scheduleQueryService,
    ) {
    }

    public function execute(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        $schedules = $this->scheduleQueryService->findAllByDisplayTimeBetween($startLimitAt, $endLimitAt);

        return $schedules;
    }
}
