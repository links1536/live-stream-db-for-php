<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use RuntimeException;

final class YouTubeDataApiResponseMapper
{
    /**
     * @param array<string, mixed> $item
     */
    public static function mapToChannel(array $item): YouTubeChannel
    {
        $id = $item['id'] ?? null;
        $snippet = $item['snippet'] ?? null;

        if (
            !is_string($id)
            || !is_array($snippet)
        ) {
            throw new RuntimeException(
                'YouTubeチャンネル情報が不正です',
            );
        }

        $name = $snippet['title'] ?? null;
        $handle = $snippet['customUrl'] ?? null;
        $thumbnails = $snippet['thumbnails'] ?? null;

        if (
            !is_string($name)
            || !is_array($thumbnails)
        ) {
            throw new RuntimeException(
                'YouTubeチャンネルのsnippetが不正です',
            );
        }

        $iconUrl = self::getThumbnailUrl(
            $thumbnails,
        );

        return new YouTubeChannel(
            id: $id,
            handle: $handle,
            name: $name,
            iconUrl: $iconUrl,
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function mapToVideo(array $item): YouTubeVideo
    {
        $id = $item['id'] ?? null;
        $snippet = $item['snippet'] ?? null;
        $status = $item['status'] ?? null;

        $channelId = $snippet['channelId'] ?? null;
        $title = $snippet['title'] ?? null;
        $thumbnails = $snippet['thumbnails'] ?? null;
        $privacyStatus = $status['privacyStatus'] ?? null;
        $publishedAt = $snippet['publishedAt'] ?? null;

        $thumbnailUrl = self::getThumbnailUrl(
            $thumbnails,
        );

        $isLiveStreaming = isset($item['liveStreamingDetails']);
        $liveStreamingDetails =  $item['liveStreamingDetails'] ?? [];
        $scheduledStartAt = $liveStreamingDetails["scheduledStartTime"] ?? null;
        $actualStartAt = $liveStreamingDetails["actualStartTime"] ?? null;
        $actualEndAt = $liveStreamingDetails["actualEndTime"] ?? null;

        return new YouTubeVideo(
            id: $id,
            channelId: $channelId,
            title: $title,
            thumbnailUrl: $thumbnailUrl,
            privacyStatus: $privacyStatus,
            isLiveStreaming: $isLiveStreaming,
            publishedAt: DatabaseDateTime::parseNullable($publishedAt),
            scheduledStartAt: DatabaseDateTime::parseNullable($scheduledStartAt),
            actualStartAt: DatabaseDateTime::parseNullable($actualStartAt),
            actualEndAt: DatabaseDateTime::parseNullable($actualEndAt),
        );
    }

    /**
     * @param array<string, mixed> $thumbnails
     */
    private static function getThumbnailUrl(array $thumbnails): string
    {
        foreach (['maxresdefault', 'high', 'medium', 'default'] as $size) {
            $thumbnail = $thumbnails[$size] ?? null;

            if (!is_array($thumbnail)) {
                continue;
            }

            $url = $thumbnail['url'] ?? null;

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        throw new RuntimeException(
            'YouTubeチャンネルのアイコンURLが存在しません',
        );
    }
}
