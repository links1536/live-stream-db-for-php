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
                CASE platform_video.platform_id
                    WHEN 1 THEN "youtube"
                    WHEN 2 THEN "twitcasting"
                    WHEN 3 THEN "twitch"
                    ELSE "unknown"
                END AS platform,
                talent.name AS streamer_name,
                talent.color_code AS color,
                COALESCE(agency_talent.agency_id, "independent") AS agency,
                platform_video.video_id AS video_id,
                platform_video.title AS title,
                platform_video.thumbnail_url AS thumbnail,
                CASE platform_video.status
                    WHEN 1 THEN "video"
                    WHEN 2 THEN "upcoming"
                    WHEN 3 THEN "live"
                    WHEN 4 THEN "archived"
                    ELSE "unknown"
                END AS status,
                DATE_FORMAT(
                    COALESCE(
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at
                    ),
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS start_time_iso,
                DATE_FORMAT(
                    platform_video.published_at,
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS published_at_iso,
                DATE_FORMAT(
                    COALESCE(
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at,
                        platform_video.published_at
                    ),
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS display_time_iso,
                CASE platform_video.platform_id
                    WHEN 1 THEN CONCAT("https://www.youtube.com/watch?v=", platform_video.video_id)
                    WHEN 2 THEN CONCAT("https://twitcasting.tv/", platform_user.display_id, "/movie/", platform_video.video_id)
                    WHEN 3 THEN CONCAT("https://www.twitch.tv/videos/", platform_video.video_id)
                    ELSE ""
                END AS url
            FROM platform_videos AS platform_video
            INNER JOIN platform_users AS platform_user
                ON platform_video.platform_id = platform_user.platform_id
                AND platform_video.platform_user_id = platform_user.platform_user_id
            INNER JOIN talents AS talent
                ON platform_user.talent_id = talent.id
            LEFT JOIN agency_talents AS agency_talent
                ON talent.id = agency_talent.talent_id
            WHERE
                COALESCE(
                    platform_video.actual_start_at,
                    platform_video.scheduled_start_at,
                    platform_video.published_at
                ) IS NOT NULL
                AND (
                    platform_video.status = 3 -- 配信中
                    OR COALESCE(
                        platform_video.actual_end_at,
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at,
                        platform_video.published_at
                    ) BETWEEN :start_limit_at AND :end_limit_at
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
                CASE platform_video.platform_id
                    WHEN 1 THEN "youtube"
                    WHEN 2 THEN "twitcasting"
                    WHEN 3 THEN "twitch"
                    ELSE "unknown"
                END AS platform,
                talent.name AS streamer_name,
                talent.color_code AS color,
                agency_talent.agency_id AS agency,
                platform_video.video_id AS video_id,
                platform_video.title AS title,
                platform_video.thumbnail_url AS thumbnail,
                CASE platform_video.status
                    WHEN 1 THEN "video"
                    WHEN 2 THEN "upcoming"
                    WHEN 3 THEN "live"
                    WHEN 4 THEN "archived"
                    ELSE "unknown"
                END AS status,
                DATE_FORMAT(
                    COALESCE(
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at
                    ),
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS start_time_iso,
                DATE_FORMAT(
                    platform_video.published_at,
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS published_at_iso,
                DATE_FORMAT(
                    COALESCE(
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at,
                        platform_video.published_at
                    ),
                    "%Y-%m-%dT%H:%i:%sZ"
                ) AS display_time_iso,
                CASE platform_video.platform_id
                    WHEN 1 THEN CONCAT("https://www.youtube.com/watch?v=", platform_video.video_id)
                    WHEN 2 THEN CONCAT("https://twitcasting.tv/", platform_user.display_id, "/movie/", platform_video.video_id)
                    WHEN 3 THEN CONCAT("https://www.twitch.tv/videos/", platform_video.video_id)
                    ELSE ""
                END AS url
            FROM agency_talents AS agency_talent
            INNER JOIN talents AS talent
                ON agency_talent.talent_id = talent.id
            INNER JOIN platform_users AS platform_user
                ON talent.id = platform_user.talent_id
            INNER JOIN platform_videos AS platform_video
                ON platform_user.platform_id = platform_video.platform_id
                AND platform_user.platform_user_id = platform_video.platform_user_id
            WHERE
                agency_talent.agency_id = :agency_id
                AND COALESCE(
                    platform_video.actual_start_at,
                    platform_video.scheduled_start_at,
                    platform_video.published_at
                ) IS NOT NULL
                AND (
                    platform_video.status = 3 -- 配信中
                    OR COALESCE(
                        platform_video.actual_end_at,
                        platform_video.actual_start_at,
                        platform_video.scheduled_start_at,
                        platform_video.published_at
                    ) BETWEEN :start_limit_at AND :end_limit_at
                );'
        );

        $stmt->execute([
            'agency_id' => $agencyId,
            'start_limit_at' => DatabaseDateTime::format($startLimitAt),
            'end_limit_at' => DatabaseDateTime::format($endLimitAt),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
