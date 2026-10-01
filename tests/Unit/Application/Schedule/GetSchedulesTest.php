<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Schedule;

use App\Application\Schedule\GetSchedules;
use App\Application\Schedule\ScheduleQueryServiceInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetSchedulesTest extends TestCase
{
    public function testReturnsSchedulesFromQueryService(): void
    {
        $startLimitAt = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $endLimitAt = new DateTimeImmutable('2026-01-08 00:00:00 UTC');
        $schedules = [['video_id' => 'video-1']];
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::once())
            ->method('findAllByDisplayTimeBetween')
            ->with($startLimitAt, $endLimitAt)
            ->willReturn($schedules);

        $actual = (new GetSchedules($queryService))->execute($startLimitAt, $endLimitAt);

        self::assertSame($schedules, $actual);
    }

    public function testReturnsSchedulesForAgencyFromQueryService(): void
    {
        $startLimitAt = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $endLimitAt = new DateTimeImmutable('2026-01-08 00:00:00 UTC');
        $schedules = [['video_id' => 'video-1']];
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::once())
            ->method('findAllByAgencyIdAndDisplayTimeBetween')
            ->with('hololive', $startLimitAt, $endLimitAt)
            ->willReturn($schedules);

        $actual = (new GetSchedules($queryService))->executeByAgencyId(
            'hololive',
            $startLimitAt,
            $endLimitAt,
        );

        self::assertSame($schedules, $actual);
    }
}
