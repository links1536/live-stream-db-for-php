<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use DateTimeImmutable;

final class TwitchVideoRepository implements TwitchVideoRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function saveAll(array $videos): void
    {
        if ($videos === []) {
            return;
        }

        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO twitch_videos (
                video_id,
                stream_id,
                user_id,
                title,
                thumbnail_url,
                type,
                duration,
                created_at,
                published_at
            ) VALUES (
                :video_id,
                :stream_id,
                :user_id,
                :title,
                :thumbnail_url,
                :type,
                :duration,
                :created_at,
                :published_at
            )
            ON DUPLICATE KEY UPDATE
                stream_id = VALUES(stream_id),
                user_id = VALUES(user_id),
                title = VALUES(title),
                thumbnail_url = VALUES(thumbnail_url),
                type = VALUES(type),
                duration = VALUES(duration),
                created_at = VALUES(created_at),
                published_at = VALUES(published_at)',
        );

        foreach ($videos as $video) {
            $stmt->execute([
                'video_id' => $video->getId(),
                'stream_id' => $video->getStreamId(),
                'user_id' => $video->getUserId(),
                'title' => $video->getTitle(),
                'thumbnail_url' => $video->getThumbnailUrl(),
                'type' => $video->getType()->value,
                'duration' => $video->getDuration(),
                'created_at' => DatabaseDateTime::format($video->getCreatedAt()),
                'published_at' => DatabaseDateTime::format($video->getPublishedAt()),
            ]);
        }
    }

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'DELETE FROM twitch_videos
            WHERE DATE_ADD(created_at, INTERVAL duration SECOND) <= :expired_before',
        );

        $stmt->execute([
            'expired_before' => DatabaseDateTime::format($expiredBefore),
        ]);

        return $stmt->rowCount();
    }
}
