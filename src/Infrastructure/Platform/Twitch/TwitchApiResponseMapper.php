<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use App\Infrastructure\Database\DatabaseDateTime;
use DateInterval;
use RuntimeException;

final class TwitchApiResponseMapper
{
    /**
     * @param array<string, mixed> $item
     */
    public static function mapToUser(array $item): TwitchUser
    {
        $id = $item['id'] ?? null;
        $userLogin = $item['login'] ?? null;
        $name = $item['display_name'] ?? null;
        $iconUrl = $item['profile_image_url'] ?? null;

        if (
            !is_string($id)
            || !is_string($userLogin)
            || !is_string($name)
            || !is_string($iconUrl)
        ) {
            throw new RuntimeException(
                'Twitchユーザー情報が不正です',
            );
        }

        return new TwitchUser(
            id: $id,
            userLogin: $userLogin,
            name: $name,
            iconUrl: $iconUrl,
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function mapToStream(array $item): TwitchStream
    {
        $id = $item['id'] ?? null;
        $userId = $item['user_id'] ?? null;
        $title = $item['title'] ?? null;
        $thumbnail = $item['thumbnail_url'] ?? null;
        $startedAt = $item['started_at'] ?? null;

        if (
            !is_string($id)
            || !is_string($userId)
            || !is_string($title)
            || !is_string($thumbnail)
            || !is_string($startedAt)
        ) {
            throw new RuntimeException(
                'Twitch配信情報が不正です',
            );
        }

        return new TwitchStream(
            id: $id,
            userId: $userId,
            title: $title,
            thumbnailUrl: $thumbnail,
            startedAt: DatabaseDateTime::parse($startedAt),
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function mapToVideo(array $item): TwitchVideo
    {
        $id = $item['id'] ?? null;
        $streamId = $item['stream_id'] ?? null;
        $userId = $item['user_id'] ?? null;
        $title = $item['title'] ?? null;
        $thumbnail = $item['thumbnail_url'] ?? null;
        $type = $item['type'] ?? null;
        $duration = $item['duration'] ?? null;
        $createdAt = $item['created_at'] ?? null;
        $publishedAt = $item['published_at'] ?? null;

        if (
            !is_string($id)
            || ($streamId !== null && !is_string($streamId))
            || !is_string($userId)
            || !is_string($title)
            || !is_string($thumbnail)
            || !is_string($type)
            || !is_string($duration)
            || !is_string($createdAt)
            || !is_string($publishedAt)
        ) {
            throw new RuntimeException(
                'Twitch動画情報が不正です',
            );
        }

        $durationValue = strtoupper($duration);
        $interval = new DateInterval(
            str_contains($durationValue, 'D')
                ? 'P' . str_replace('D', 'DT', $durationValue)
                : 'PT' . $durationValue,
        );
        $seconds = $interval->d * 86400 + $interval->h * 3600 + $interval->i * 60 + $interval->s;

        return new TwitchVideo(
            id: $id,
            streamId: $streamId,
            userId: $userId,
            title: $title,
            thumbnailUrl: $thumbnail,
            type: TwitchVideoType::from($type),
            duration: $seconds,
            createdAt: DatabaseDateTime::parse($createdAt),
            publishedAt: DatabaseDateTime::parse($publishedAt),
        );
    }
}
