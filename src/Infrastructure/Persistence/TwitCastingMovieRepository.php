<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use DateTimeImmutable;
use PDO;

final class TwitCastingMovieRepository implements TwitCastingMovieRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function findIds(): array
    {
        $statement = $this->connection->getConnection()->query(
            'SELECT movie_id FROM twitcasting_movies',
        );

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function saveAll(array $movies): void
    {
        if ($movies === []) {
            return;
        }

        $statement = $this->connection->getConnection()->prepare(
            'INSERT INTO twitcasting_movies (
                movie_id, user_id, title, subtitle, link, is_live, is_recorded,
                large_thumbnail_url, small_thumbnail_url, country, duration, created_at,
                is_collabo, is_protected, is_membership
            ) VALUES (
                :movie_id, :user_id, :title, :subtitle, :link, :is_live, :is_recorded,
                :large_thumbnail_url, :small_thumbnail_url, :country, :duration, :created_at,
                :is_collabo, :is_protected, :is_membership
            )
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                title = VALUES(title),
                subtitle = VALUES(subtitle),
                link = VALUES(link),
                is_live = VALUES(is_live),
                is_recorded = VALUES(is_recorded),
                large_thumbnail_url = VALUES(large_thumbnail_url),
                small_thumbnail_url = VALUES(small_thumbnail_url),
                country = VALUES(country),
                duration = VALUES(duration),
                created_at = VALUES(created_at),
                is_collabo = VALUES(is_collabo),
                is_protected = VALUES(is_protected),
                is_membership = VALUES(is_membership)'
        );

        foreach ($movies as $movie) {
            $statement->execute([
                'movie_id' => $movie->getId(),
                'user_id' => $movie->getUserId(),
                'title' => $movie->getTitle(),
                'subtitle' => $movie->getSubTitle(),
                'link' => $movie->getLink(),
                'is_live' => (int) $movie->getIsLive(),
                'is_recorded' => (int) $movie->getIsRecorded(),
                'large_thumbnail_url' => $movie->getLargeThumbnail(),
                'small_thumbnail_url' => $movie->getSmallThumbnail(),
                'country' => $movie->getCountry(),
                'duration' => $movie->getDuration(),
                'created_at' => DatabaseDateTime::format($movie->getCreated()),
                'is_collabo' => (int) $movie->getIsCollabo(),
                'is_protected' => (int) $movie->getIsProtected(),
                'is_membership' => (int) $movie->getIsMembership(),
            ]);
        }
    }

    public function deleteByMovieIds(array $movieIds): void
    {
        if ($movieIds === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($movieIds), '?'));
        $statement = $this->connection->getConnection()->prepare(
            "DELETE FROM twitcasting_movies WHERE movie_id IN ({$placeholders})",
        );
        $statement->execute($movieIds);
    }

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int
    {
        $statement = $this->connection->getConnection()->prepare(
            'DELETE FROM twitcasting_movies
            WHERE is_live = 0
                AND DATE_ADD(created_at, INTERVAL duration SECOND) < :expired_before',
        );
        $statement->execute(['expired_before' => DatabaseDateTime::format($expiredBefore)]);
        return $statement->rowCount();
    }
}
