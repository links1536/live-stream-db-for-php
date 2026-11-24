<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use DateTimeImmutable;
use PDO;

final class TwitchStreamRepository implements TwitchStreamRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $streamId): ?TwitchStream
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                stream_id,
                user_id,
                title,
                thumbnail_url,
                started_at
            FROM twitch_streams
            WHERE stream_id = :stream_id
            LIMIT 1',
        );

        $stmt->execute([
            'stream_id' => $streamId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false
            ? null
            : new TwitchStream(
                id: (string) $row['stream_id'],
                userId: (string) $row['user_id'],
                title: (string) $row['title'],
                thumbnailUrl: (string) $row['thumbnail_url'],
                startedAt: DatabaseDateTime::parse($row['started_at']),
            );
    }

    /**
     * @return list<TwitchStream>
     */
    public function findUnended(): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->query(
            'SELECT
                stream_id,
                user_id,
                title,
                thumbnail_url,
                started_at
            FROM twitch_streams
            WHERE ended_at IS NULL
            ORDER BY user_id, stream_id',
        );

        $streams = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $streams[] = new TwitchStream(
                id: (string) $row['stream_id'],
                userId: (string) $row['user_id'],
                title: (string) $row['title'],
                thumbnailUrl: (string) $row['thumbnail_url'],
                startedAt: DatabaseDateTime::parse($row['started_at']),
            );
        }

        return $streams;
    }

    public function save(TwitchStream $stream, ?DateTimeImmutable $endedAt = null): void
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO twitch_streams (
                stream_id,
                user_id,
                title,
                thumbnail_url,
                started_at,
                ended_at
            ) VALUES (
                :stream_id,
                :user_id,
                :title,
                :thumbnail_url,
                :started_at,
                :ended_at
            )
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                title = VALUES(title),
                thumbnail_url = VALUES(thumbnail_url),
                started_at = VALUES(started_at),
                ended_at = COALESCE(VALUES(ended_at), ended_at)',
        );

        $stmt->execute([
            'stream_id' => $stream->getId(),
            'user_id' => $stream->getUserId(),
            'title' => $stream->getTitle(),
            'thumbnail_url' => $stream->getThumbnailUrl(),
            'started_at' => DatabaseDateTime::format($stream->getStartedAt()),
            'ended_at' => DatabaseDateTime::formatNullable($endedAt),
        ]);
    }

    /**
     * @param TwitchStream[] $streams
     */
    public function saveAll(array $streams, ?DateTimeImmutable $endedAt = null): void
    {
        if ($streams === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($streams), '(?, ?, ?, ?, ?, ?)'));
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            sprintf(
                'INSERT INTO twitch_streams (
                    stream_id,
                    user_id,
                    title,
                    thumbnail_url,
                    started_at,
                    ended_at
                )
                VALUES %s
                ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id),
                    title = VALUES(title),
                    thumbnail_url = VALUES(thumbnail_url),
                    started_at = VALUES(started_at),
                    ended_at = COALESCE(VALUES(ended_at), ended_at)',
                $placeholders,
            )
        );

        $params = [];
        $formattedEndedAt = DatabaseDateTime::formatNullable($endedAt);
        foreach ($streams as $stream) {
            $params[] = $stream->getId();
            $params[] = $stream->getUserId();
            $params[] = $stream->getTitle();
            $params[] = $stream->getThumbnailUrl();
            $params[] = DatabaseDateTime::format($stream->getStartedAt());
            $params[] = $formattedEndedAt;
        }

        $stmt->execute($params);
    }

    public function end(string $streamId, DateTimeImmutable $endedAt): void
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'UPDATE twitch_streams
            SET ended_at = :ended_at
            WHERE stream_id = :stream_id',
        );

        $stmt->execute([
            'stream_id' => $streamId,
            'ended_at' => DatabaseDateTime::format($endedAt),
        ]);
    }

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'DELETE FROM twitch_streams
            WHERE ended_at < :expired_before',
        );

        $stmt->execute([
            'expired_before' => DatabaseDateTime::format($expiredBefore),
        ]);

        return $stmt->rowCount();
    }
}
