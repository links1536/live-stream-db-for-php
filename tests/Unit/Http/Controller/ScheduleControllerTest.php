<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controller;

use App\Application\Schedule\GetSchedules;
use App\Application\Schedule\ScheduleQueryServiceInterface;
use App\Http\Controller\ScheduleController;
use DateTimeImmutable;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class ScheduleControllerTest extends TestCase
{
    public function testReturnsSchedulesAsJson(): void
    {
        $schedules = [['video_id' => 'video-1', 'title' => '配信タイトル']];
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::once())
            ->method('findAllByDisplayTimeBetween')
            ->with(
                self::isInstanceOf(DateTimeImmutable::class),
                self::isInstanceOf(DateTimeImmutable::class),
            )
            ->willReturn($schedules);

        $response = (new ScheduleController(new GetSchedules($queryService)))
            ->index(new ServerRequest('GET', '/api/schedules'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsString($body['updated_at']);
        self::assertSame($schedules, $body['all_schedules']);
    }

    public function testReturnsSchedulesForAgencyAsJson(): void
    {
        $schedules = [['video_id' => 'video-1', 'agency' => 'hololive']];
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::once())
            ->method('findAllByAgencyIdAndDisplayTimeBetween')
            ->with(
                'hololive',
                self::isInstanceOf(DateTimeImmutable::class),
                self::isInstanceOf(DateTimeImmutable::class),
            )
            ->willReturn($schedules);

        $response = (new ScheduleController(new GetSchedules($queryService)))
            ->indexByAgencyId(
                new ServerRequest('GET', '/api/agencies/hololive/schedules'),
                'hololive',
            );

        self::assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($schedules, $body['all_schedules']);
    }
}
