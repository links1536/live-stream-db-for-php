<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use DateTimeZone;

// App\Application\PlatformVideo\PlatformVideoMapper
final class PlatformVideoMapper
{

    public function __construct(
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'operation' => 'platform-video-expiration-delete',
        ]);
    }

    private LoggerInterface $logger;

    public static function fromYouTube(YouTubeVideo $video): PlatformVideo
    {
        // YouTubeVideo を変換
        $status = PlatformVideoStatus::Video;

        $privacyStatus = self::resolveYouTubePrivacyStatus(
            $video->getId(),
            $video->getPrivacyStatus(),
        );

        if ($video->getActualEndAt() !== null) {
            $status = PlatformVideoStatus::LiveEnded;
        } elseif ($video->getActualStartAt() !== null) {
            $status = PlatformVideoStatus::Live;
        } elseif ($video->getScheduledStartAt() !== null) {
            $status = PlatformVideoStatus::Upcoming;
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

    private function resolveYouTubePrivacyStatus(
        string $videoId,
        string $privacyStatus,
    ): PrivacyStatus {
        return match ($privacyStatus) {
            'unlisted' => PrivacyStatus::Unlisted,
            'private' => PrivacyStatus::Private,
            'public' => PrivacyStatus::Public,
            default => $this->resolveYouTubeUnknownPrivacyStatus($videoId, $privacyStatus),
        };
    }

    private function resolveYouTubeUnknownPrivacyStatus(
        string $videoId,
        string $privacyStatus,
    ): PrivacyStatus {
        $this->logger->warning(
            '[YouTubeVideo] 公開設定が未知です',
            [
                'videoId' => $videoId,
                'privacyStatus' => $privacyStatus,
            ],
        );

        return PrivacyStatus::Unknown;
    }

    
    private function resolveTwitCastingPrivacyStatus(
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
