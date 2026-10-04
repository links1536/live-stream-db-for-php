<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use DateTimeImmutable;

// App\Application\PlatformVideo\PlatformVideoMapper
final class PlatformVideoMapper
{
    public static function fromYouTube(YouTubeVideo $video): PlatformVideo
    {
        // YouTubeVideo を変換
        $status = PlatformVideoStatus::Video;

        $privacyStatus = self::resolveYouTubePrivacyStatus(
            $video->getPrivacyStatus(),
        );

        if ($video->getIsLiveStreaming() === true) {
            $status = PlatformVideoStatus::Upcoming;
            if ($video->getActualEndAt() !== null) {
                $status = PlatformVideoStatus::LiveEnded;
            } elseif ($video->getActualStartAt() !== null) {
                $status = PlatformVideoStatus::Live;
            }
        }

        return new PlatformVideo(
            platformId: PlatformId::YouTube,
            videoId: $video->getId(),
            platformUserId: $video->getChannelId(),
            title: $video->getTitle(),
            thumbnailUrl: $video->getThumbnailUrl(),
            status: $status,
            privacyStatus: $privacyStatus,
            isRequirePassPhrase: false,
            publishedAt: $video->getPublishedAt(),
            scheduledStartAt: $video->getScheduledStartAt(),
            actualStartAt: $video->getActualStartAt(),
            actualEndAt: $video->getActualEndAt(),
        );
    }

    public static function fromTwitCasting(TwitCastingMovie $movie): PlatformVideo
    {
        // TwitCastingMovie を変換
        $status = PlatformVideoStatus::LiveEnded;

        $privacyStatus = self::resolveTwitCastingPrivacyStatus(
            $movie->getIsLive(),
            $movie->getIsRecorded(),
            $movie->getIsMembership(),
        );

        $publishedAt = $movie->getCreated();
        $scheduledStartAt = null;
        $actualStartAt = $movie->getCreated();
        $actualEndAt = null;

        if ($movie->getIsLive() === true) {
            $status = PlatformVideoStatus::Live;
        } else {
            $actualEndAt = $actualStartAt->modify('+' . $movie->getDuration() . 'second');
            $status = PlatformVideoStatus::LiveEnded;
        }

        return new PlatformVideo(
            platformId: PlatformId::TwitCasting,
            videoId: $movie->getId(),
            platformUserId: $movie->getUserId(),
            title: $movie->getTitle(),
            thumbnailUrl: $movie->getLargeThumbnail() ?? $movie->getSmallThumbnail() ?? '',
            status: $status,
            privacyStatus: $privacyStatus,
            isRequirePassPhrase: $movie->getIsProtected(),
            publishedAt: $publishedAt,
            scheduledStartAt: $scheduledStartAt,
            actualStartAt: $actualStartAt,
            actualEndAt: $actualEndAt,
        );
    }

    public static function fromTwitchStream(TwitchStream $stream): PlatformVideo
    {
        $startedAt = $stream->getStartedAt();

        return new PlatformVideo(
            platformId: PlatformId::Twitch,
            videoId: $stream->getId(),
            platformUserId: $stream->getUserId(),
            title: $stream->getTitle(),
            thumbnailUrl: str_replace(
                ['{width}', '{height}'],
                ['1280', '720'],
                $stream->getThumbnailUrl(),
            ),
            status: PlatformVideoStatus::Live,
            privacyStatus: PrivacyStatus::Public,
            isRequirePassPhrase: false,
            publishedAt: $startedAt,
            scheduledStartAt: null,
            actualStartAt: $startedAt,
            actualEndAt: null,
        );
    }

    public static function markTwitchStreamEnded(
        PlatformVideo $platformVideo,
        DateTimeImmutable $endedAt,
    ): PlatformVideo {
        return new PlatformVideo(
            platformId: $platformVideo->getPlatformId(),
            videoId: $platformVideo->getVideoId(),
            platformUserId: $platformVideo->getPlatformUserId(),
            title: $platformVideo->getTitle(),
            thumbnailUrl: $platformVideo->getThumbnailUrl(),
            status: PlatformVideoStatus::LiveEnded,
            privacyStatus: $platformVideo->getPrivacyStatus(),
            isRequirePassPhrase: $platformVideo->getIsRequirePassPhrase(),
            publishedAt: $platformVideo->getPublishedAt(),
            scheduledStartAt: $platformVideo->getScheduledStartAt(),
            actualStartAt: $platformVideo->getActualStartAt(),
            actualEndAt: $endedAt,
        );
    }

    public static function fromTwitchVideo(TwitchVideo $video): PlatformVideo
    {
        $actualStartAt = $video->getCreatedAt();

        return new PlatformVideo(
            platformId: PlatformId::Twitch,
            videoId: $video->getId(),
            platformUserId: $video->getUserId(),
            title: $video->getTitle(),
            thumbnailUrl: str_replace(
                ['%{width}', '%{height}'],
                ['1280', '720'],
                $video->getThumbnailUrl(),
            ),
            status: PlatformVideoStatus::LiveEnded,
            privacyStatus: PrivacyStatus::Public,
            isRequirePassPhrase: false,
            publishedAt: $video->getPublishedAt(),
            scheduledStartAt: null,
            actualStartAt: $actualStartAt,
            actualEndAt: $actualStartAt->modify('+' . $video->getDuration() . 'second'),
        );
    }

    private static function resolveYouTubePrivacyStatus(
        string $privacyStatus,
    ): PrivacyStatus {
        return match ($privacyStatus) {
            'unlisted' => PrivacyStatus::Unlisted,
            'private' => PrivacyStatus::Private,
            'public' => PrivacyStatus::Public,
            default => PrivacyStatus::Unknown,
        };
    }


    private static function resolveTwitCastingPrivacyStatus(
        bool $isLive,
        bool $isRecorded,
        bool $isMembership,
    ): PrivacyStatus {
        if ($isLive === false) {
            if ($isRecorded === false) {
                return PrivacyStatus::Private;
            }
        }

        if ($isMembership) {
            return PrivacyStatus::MembershipOnly;
        }

        return PrivacyStatus::Public;
    }
}
