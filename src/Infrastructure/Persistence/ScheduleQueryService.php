<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Schedule\ScheduleQueryServiceInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;

/** @phpstan-import-type ScheduleRow from ScheduleQueryServiceInterface */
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

    /** @return list<ScheduleRow> */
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
                platform_user.icon_url AS streamer_icon,
                talent.color_code AS color,
                COALESCE(agency_talent.agency_id, "independent") AS agency,
                item.video_id,
                item.title,
                item.thumbnail,
                item.status,
                DATE_FORMAT(item.start_at, "%Y-%m-%dT%H:%i:%sZ") AS start_time_iso,
                DATE_FORMAT(item.published_at, "%Y-%m-%dT%H:%i:%sZ") AS published_at_iso,
                DATE_FORMAT(item.display_at, "%Y-%m-%dT%H:%i:%sZ") AS display_time_iso,
                item.url,
                item.is_membership,
                item.is_protected
            FROM (' . $this->itemsSql() . ') AS item
            INNER JOIN platform_users AS platform_user
                ON platform_user.platform_id = item.platform_id
                AND platform_user.platform_user_id = item.platform_user_id
            INNER JOIN talents AS talent
                ON platform_user.talent_id = talent.id
            ' . $agencyJoin . '
            WHERE item.display_at IS NOT NULL
                ' . $agencyWhere . '
                AND (item.is_live = 1 OR item.display_at BETWEEN :start_limit_at AND :end_limit_at)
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
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(self::withRestrictions(...), $rows);
    }

    /**
     * 視聴制限の列を restrictions の配列に置き換える
     *
     * @param array<string, mixed> $row
     * @return ScheduleRow
     */
    private static function withRestrictions(array $row): array
    {
        $restrictions = [];
        if ((int) $row['is_membership'] === 1) {
            $restrictions[] = 'membership';
        }
        if ((int) $row['is_protected'] === 1) {
            $restrictions[] = 'password';
        }
        unset($row['is_membership'], $row['is_protected']);
        $row['restrictions'] = $restrictions;

        /** @var ScheduleRow $row */
        return $row;
    }

    private function itemsSql(): string
    {
        return
            'SELECT
                1 AS platform_id,
                "youtube" AS platform,
                video_id AS video_id,
                channel_id AS platform_user_id,
                title AS title,
                thumbnail_url AS thumbnail,
                CASE
                    WHEN is_live_streaming = 0 THEN "video"
                    WHEN actual_end_at IS NOT NULL THEN "archived"
                    WHEN actual_start_at IS NOT NULL THEN "live"
                    ELSE "upcoming"
                END AS status,
                actual_start_at AS start_at,
                published_at AS published_at,
                COALESCE(actual_start_at, scheduled_start_at, published_at) AS display_at,
                COALESCE(actual_end_at, actual_start_at, scheduled_start_at, published_at) AS end_at,
                actual_start_at IS NOT NULL AND actual_end_at IS NULL AS is_live,
                CONCAT("https://www.youtube.com/watch?v=", video_id) AS url,
                0 AS is_membership,
                0 AS is_protected
            FROM youtube_videos
            UNION ALL
            SELECT
                2 AS platform_id,
                "twitcasting" AS platform,
                movie_id AS video_id,
                user_id AS platform_user_id,
                title AS title,
                COALESCE(large_thumbnail_url, small_thumbnail_url, "") AS thumbnail,
                CASE
                    WHEN is_live = 1 THEN "live"
                    ELSE "archived"
                END AS status,
                created_at AS start_at,
                created_at AS published_at,
                created_at AS display_at,
                CASE
                    WHEN is_live = 1 THEN NULL
                    ELSE DATE_ADD(created_at, INTERVAL duration SECOND)
                END AS end_at,
                is_live AS is_live,
                link AS url,
                is_membership AS is_membership,
                is_protected AS is_protected
            FROM twitcasting_movies
            UNION ALL
            SELECT
                3 AS platform_id,
                "twitch" AS platform,
                twitch_streams.stream_id AS video_id,
                twitch_streams.user_id AS platform_user_id,
                twitch_streams.title AS title,
                REPLACE(REPLACE(twitch_streams.thumbnail_url, "{width}", "1280"), "{height}", "720") AS thumbnail,
                CASE
                    WHEN twitch_streams.ended_at IS NULL THEN "live"
                    ELSE "archived"
                END AS status,
                twitch_streams.started_at AS start_at,
                twitch_streams.started_at AS published_at,
                twitch_streams.started_at AS display_at,
                COALESCE(twitch_streams.ended_at, twitch_streams.started_at) AS end_at,
                twitch_streams.ended_at IS NULL AS is_live,
                CONCAT("https://www.twitch.tv/", twitch_users.display_id) AS url,
                0 AS is_membership,
                0 AS is_protected
            FROM twitch_streams
            INNER JOIN platform_users AS twitch_users
                ON twitch_streams.user_id = twitch_users.platform_user_id
                AND twitch_users.platform_id = 3
            LEFT JOIN twitch_videos archives
                ON twitch_streams.stream_id = archives.stream_id
            WHERE archives.stream_id IS NULL
            UNION ALL
            SELECT
                3 AS platform_id,
                "twitch" AS platform,
                video_id AS video_id,
                user_id AS platform_user_id,
                title AS title,
                REPLACE(REPLACE(thumbnail_url, "%{width}", "1280"), "%{height}", "720") AS thumbnail,
                "archived" AS status,
                created_at AS start_at,
                published_at AS published_at,
                created_at AS display_at,
                DATE_ADD(created_at, INTERVAL duration SECOND) AS end_at,
                0 AS is_live,
                CONCAT("https://www.twitch.tv/videos/", video_id) AS url,
                0 AS is_membership,
                0 AS is_protected
            FROM twitch_videos';
    }
}
