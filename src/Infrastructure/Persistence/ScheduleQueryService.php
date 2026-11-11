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

    public function findAllByDisplayTimeBetween(DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        return $this->find(null, $startLimitAt, $endLimitAt);
    }

    public function findAllByAgencyIdAndDisplayTimeBetween(string $agencyId, DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        return $this->find($agencyId, $startLimitAt, $endLimitAt);
    }

    private function find(?string $agencyId, DateTimeImmutable $startLimitAt, DateTimeImmutable $endLimitAt): array
    {
        $agencyJoin = $agencyId === null
            ? 'LEFT JOIN agency_talents AS agency_talent ON talent.id = agency_talent.talent_id'
            : 'INNER JOIN agency_talents AS agency_talent ON talent.id = agency_talent.talent_id';
        $agencyWhere = $agencyId === null ? '' : 'AND agency_talent.agency_id = :agency_id';
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                item.platform,
                talent.name AS streamer_name,
                talent.color_code AS color,
                COALESCE(agency_talent.agency_id, "independent") AS agency,
                item.video_id,
                item.title,
                item.thumbnail,
                item.status,
                DATE_FORMAT(item.start_at, "%Y-%m-%dT%H:%i:%sZ") AS start_time_iso,
                DATE_FORMAT(item.published_at, "%Y-%m-%dT%H:%i:%sZ") AS published_at_iso,
                DATE_FORMAT(item.display_at, "%Y-%m-%dT%H:%i:%sZ") AS display_time_iso,
                item.url
            FROM (' . $this->itemsSql() . ') AS item
            INNER JOIN platform_users AS platform_user
                ON platform_user.platform_id = item.platform_id
                AND platform_user.platform_user_id = item.platform_user_id
            INNER JOIN talents AS talent
                ON platform_user.talent_id = talent.id
            ' . $agencyJoin . '
            WHERE item.display_at IS NOT NULL
                ' . $agencyWhere . '
                AND (item.is_live = 1 OR item.end_at BETWEEN :start_limit_at AND :end_limit_at)
            ORDER BY item.display_at DESC',
        );
        $parameters = [
            'start_limit_at' => DatabaseDateTime::format($startLimitAt),
            'end_limit_at' => DatabaseDateTime::format($endLimitAt),
        ];
        if ($agencyId !== null) {
            $parameters['agency_id'] = $agencyId;
        }
        $stmt->execute($parameters);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function itemsSql(): string
    {
        return 'SELECT
                1 AS platform_id,
                "youtube" AS platform,
                video_id,
                channel_id AS platform_user_id,
                title,
                thumbnail_url AS thumbnail,
                CASE WHEN is_live_streaming = 0 THEN "video" WHEN actual_end_at IS NOT NULL THEN "archived" WHEN actual_start_at IS NOT NULL THEN "live" ELSE "upcoming" END AS status,
                actual_start_at AS start_at,
                published_at,
                COALESCE(actual_start_at, scheduled_start_at, published_at) AS display_at,
                COALESCE(actual_end_at, actual_start_at, scheduled_start_at, published_at) AS end_at,
                actual_start_at IS NOT NULL AND actual_end_at IS NULL AS is_live,
                CONCAT("https://www.youtube.com/watch?v=", video_id) AS url
            FROM youtube_videos
            UNION ALL
            SELECT
                2, "twitcasting", movie_id, user_id, title,
                COALESCE(large_thumbnail_url, small_thumbnail_url, ""),
                CASE WHEN is_live = 1 THEN "live" ELSE "archived" END,
                created_at, created_at, created_at,
                CASE WHEN is_live = 1 THEN NULL ELSE DATE_ADD(created_at, INTERVAL duration SECOND) END,
                is_live, link
            FROM twitcasting_movies
            UNION ALL
            SELECT
                3, "twitch", stream_id, user_id, title,
                REPLACE(REPLACE(thumbnail_url, "{width}", "1280"), "{height}", "720"),
                CASE WHEN ended_at IS NULL THEN "live" ELSE "archived" END,
                started_at, started_at, started_at, COALESCE(ended_at, started_at),
                ended_at IS NULL, CONCAT("https://www.twitch.tv/", user_id)
            FROM twitch_streams
            UNION ALL
            SELECT
                3, "twitch", video_id, user_id, title,
                REPLACE(REPLACE(thumbnail_url, "%{width}", "1280"), "%{height}", "720"),
                "archived", created_at, published_at, created_at,
                DATE_ADD(created_at, INTERVAL duration SECOND), 0,
                CONCAT("https://www.twitch.tv/videos/", video_id)
            FROM twitch_videos';
    }
}
