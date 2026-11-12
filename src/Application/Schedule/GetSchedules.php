<?php

declare(strict_types=1);

namespace App\Application\Schedule;

use App\Application\Schedule\ScheduleQueryServiceInterface;
use DateTimeImmutable;

/** @phpstan-import-type ScheduleRow from ScheduleQueryServiceInterface */
final class GetSchedules
{
    public function __construct(
        private ScheduleQueryServiceInterface $scheduleQueryService,
    ) {
    }

    /** @return list<ScheduleRow> */
    public function execute(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        $schedules = $this->scheduleQueryService->findAllByDisplayTimeBetween($startLimitAt, $endLimitAt);

        return $schedules;
    }

    /** @return list<ScheduleRow> */
    public function executeByAgencyId(
        string $agencyId,
        DateTimeImmutable $startLimitAt,
        DateTimeImmutable $endLimitAt,
    ): array {
        return $this->scheduleQueryService->findAllByAgencyIdAndDisplayTimeBetween(
            $agencyId,
            $startLimitAt,
            $endLimitAt,
        );
    }
}
