<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Schedule\ScheduleQueryServiceInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;

final class ScheduleQueryService implements ScheduleQueryServiceInterface
{
    public function __construct(private Connection $connection)
    {
    }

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
    public function findAllByDisplayTimeBetween(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'SELECT
                *
            FROM display_schedules AS schedule
            WHERE
                schedule.display_time_iso  IS NOT NULL
                AND (
                    schedule.status = "live" -- 配信中
                    OR schedule.display_time_iso BETWEEN :start_limit_at AND :end_limit_at
                );'
        );

        $stmt->execute([
            'start_limit_at' => DatabaseDateTime::format($startLimitAt),
            'end_limit_at' => DatabaseDateTime::format($endLimitAt),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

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
    public function findAllByAgencyIdAndDisplayTimeBetween(string $agencyId, DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'SELECT
                *
            FROM display_schedules AS schedule
            WHERE
                schedule.display_time_iso  IS NOT NULL
                AND schedule.agency = :agency
                AND (
                    schedule.status = "live" -- 配信中
                    OR schedule.display_time_iso BETWEEN :start_limit_at AND :end_limit_at
                );'
        );

        $stmt->execute([
            'agency' => $agencyId,
            'start_limit_at' => DatabaseDateTime::format($startLimitAt),
            'end_limit_at' => DatabaseDateTime::format($endLimitAt),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
