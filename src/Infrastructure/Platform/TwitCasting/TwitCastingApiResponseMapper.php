<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use DateTimeImmutable;
use RuntimeException;

final class TwitCastingApiResponseMapper
{
    /**
     * @param array<string, mixed> $item
     */
    public static function mapToUser(array $item): TwitCastingUser
    {
        $id = $item['id'] ?? null;
        $screenId = $item['screen_id'] ?? null;
        $name = $item['name'] ?? null;
        $iconUrl = $item['image'] ?? null;

        if (
            !is_string($id)
            || !is_string($screenId)
            || !is_string($name)
            || !is_string($iconUrl)
        ) {
            throw new RuntimeException(
                'TwitCastingユーザー情報が不正です',
            );
        }

        $lastMovieId = $item['last_movie_id'] ?? null;
        $isLive = $item['is_live'] ?? false;

        return new TwitCastingUser(
            id: $id,
            screenId: $screenId,
            name: $name,
            iconUrl: $iconUrl,
            lastMovieId: $lastMovieId,
            isLive: $isLive,
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function mapToMovie(array $item): TwitCastingMovie
    {
        $id = $item['id'] ?? null;
        $userId = $item['user_id'] ?? null;
        $title = $item['title'] ?? null;
        $link = $item['link'] ?? null;
        $isLive = $item['is_live'] ?? null;
        $isRecorded = $item['is_recorded'] ?? null;
        $duration = $item['duration'] ?? null;
        $created = $item['created'] ?? null;
        $largeThumbnail = $item['large_thumbnail'] ?? null;
        $smallThumbnail = $item['small_thumbnail'] ?? null;
        $country = $item['country'] ?? null;
        $isCollabo = $item['is_collabo'] ?? null;
        $isProtected = $item['is_protected'] ?? null;
        $isMembership = $item['is_membership'] ?? null;

        if (
            !is_string($id)
            || !is_string($userId)
            || !is_string($title)
            || !is_string($link)
            || !is_bool($isLive)
            || !is_bool($isRecorded)
            || ($largeThumbnail !== null && !is_string($largeThumbnail))
            || ($smallThumbnail !== null && !is_string($smallThumbnail))
            || ($country !== null && !is_string($country))
            || !is_int($duration)
            || !is_int($created)
            || !is_bool($isCollabo)
            || !is_bool($isProtected)
            || !is_bool($isMembership)
        ) {
            throw new RuntimeException(
                'TwitCasting動画情報が不正です',
            );
        }

        $subTitle = $item['subtitle'] ?? null;

        return new TwitCastingMovie(
            id: $id,
            userId: $userId,
            title: $title,
            subTitle: $subTitle,
            link: $link,
            isLive: $isLive,
            isRecorded: $isRecorded,
            largeThumbnail: $largeThumbnail,
            smallThumbnail: $smallThumbnail,
            country: $country,
            duration: $duration,
            created: new DateTimeImmutable('@' . $created),
            isCollabo: $isCollabo,
            isProtected: $isProtected,
            isMembership: $isMembership,
        );
    }
}
