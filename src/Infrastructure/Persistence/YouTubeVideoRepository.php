<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use App\Domain\YouTube\YouTubeVideoRefreshGroup;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use DateTimeImmutable;
use PDO;

final class YouTubeVideoRepository implements YouTubeVideoRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function findIds(): array
    {
        $statement = $this->connection->getConnection()->query(
            'SELECT video_id FROM youtube_videos',
        );

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findIdsForRefresh(YouTubeVideoRefreshGroup $group, DateTimeImmutable $now): array
    {
        $statement = $this->connection->getConnection()->prepare(
            'SELECT video_id FROM youtube_videos
            WHERE (CASE
                WHEN is_live_streaming = 0 OR actual_end_at IS NOT NULL THEN :slow
                WHEN actual_start_at IS NOT NULL OR scheduled_start_at IS NULL
                    OR scheduled_start_at <= :near_start THEN :frequent
                WHEN scheduled_start_at <= :day_start THEN :normal
                ELSE :far_future
            END) = :refresh_group',
        );
        $statement->execute([
            'slow' => YouTubeVideoRefreshGroup::Slow->value,
            'frequent' => YouTubeVideoRefreshGroup::Frequent->value,
            'normal' => YouTubeVideoRefreshGroup::Normal->value,
            'far_future' => YouTubeVideoRefreshGroup::Slow->value,
            'near_start' => DatabaseDateTime::format($now->modify('+1 hour')),
            'day_start' => DatabaseDateTime::format($now->modify('+24 hours')),
            'refresh_group' => $group->value,
        ]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function saveAll(array $videos): void
    {
        if ($videos === []) {
            return;
        }

        $statement = $this->connection->getConnection()->prepare(
            'INSERT INTO youtube_videos (
                video_id,
                channel_id,
                title,
                thumbnail_url,
                privacy_status,
                is_live_streaming,
                published_at,
                scheduled_start_at,
                actual_start_at,
                actual_end_at
            ) VALUES (
                :video_id,
                :channel_id,
                :title,
                :thumbnail_url,
                :privacy_status,
                :is_live_streaming,
                :published_at,
                :scheduled_start_at,
                :actual_start_at,
                :actual_end_at
            )
            ON DUPLICATE KEY UPDATE
                channel_id = VALUES(channel_id),
                title = VALUES(title),
                thumbnail_url = VALUES(thumbnail_url),
                privacy_status = VALUES(privacy_status),
                is_live_streaming = VALUES(is_live_streaming),
                published_at = VALUES(published_at),
                scheduled_start_at = VALUES(scheduled_start_at),
                actual_start_at = VALUES(actual_start_at),
                actual_end_at = VALUES(actual_end_at)'
        );

        foreach ($videos as $video) {
            $statement->execute($this->parameters($video));
        }
    }

    public function deleteByVideoIds(array $videoIds): void
    {
        if ($videoIds === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($videoIds), '?'));
        $statement = $this->connection->getConnection()->prepare(
            "DELETE FROM youtube_videos WHERE video_id IN ({$placeholders})",
        );
        $statement->execute($videoIds);
    }

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int
    {
        $statement = $this->connection->getConnection()->prepare(
            'DELETE FROM youtube_videos
            WHERE actual_end_at <= :expired_before
                OR (is_live_streaming = 0 AND published_at <= :expired_before)',
        );
        $statement->execute(['expired_before' => DatabaseDateTime::format($expiredBefore)]);
        return $statement->rowCount();
    }

    /** @return array<string, int|string|null> */
    private function parameters(YouTubeVideo $video): array
    {
        return [
            'video_id' => $video->getId(),
            'channel_id' => $video->getChannelId(),
            'title' => $video->getTitle(),
            'thumbnail_url' => $video->getThumbnailUrl(),
            'privacy_status' => $video->getPrivacyStatus(),
            'is_live_streaming' => $video->getIsLiveStreaming() ? 1 : 0,
            'published_at' => DatabaseDateTime::formatNullable($video->getPublishedAt()),
            'scheduled_start_at' => DatabaseDateTime::formatNullable($video->getScheduledStartAt()),
            'actual_start_at' => DatabaseDateTime::formatNullable($video->getActualStartAt()),
            'actual_end_at' => DatabaseDateTime::formatNullable($video->getActualEndAt()),
        ];
    }
}
