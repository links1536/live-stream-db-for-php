<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Infrastructure\Logging\ContextLogger;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use DateTimeZone;

// App\Application\PlatformVideo\DeleteExpiredPlatformVideos
final class DeleteExpiredPlatformVideos
{
    private const RETENTION_DAYS = 2;

    private LoggerInterface $logger;

    public function __construct(
        private YouTubeVideoRepositoryInterface $youTubeVideoRepository,
        private TwitCastingMovieRepositoryInterface $twitCastingMovieRepository,
        private TwitchStreamRepositoryInterface $twitchStreamRepository,
        private TwitchVideoRepositoryInterface $twitchVideoRepository,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'operation' => 'platform-video-expiration-delete',
        ]);
    }

    public function calculateExpiredBefore(): DateTimeImmutable
    {
        // 管理上の日付境界はJST 0:00
        // 2日前のJST 0:00より前に終了した配信を削除対象とする
        return (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))
            ->modify('-' . self::RETENTION_DAYS . ' days')
            ->setTimezone(new DateTimeZone('UTC'));
    }

    public function deleteYouTubeVideos(DateTimeImmutable $expiredBefore): void
    {
        $this->logDeleted('youtube_videos', $this->youTubeVideoRepository->deleteExpiredBefore($expiredBefore));
    }

    public function deleteTwitCastingMovies(DateTimeImmutable $expiredBefore): void
    {
        $this->logDeleted('twitcasting_movies', $this->twitCastingMovieRepository->deleteExpiredBefore($expiredBefore));
    }

    public function deleteTwitchStreams(DateTimeImmutable $expiredBefore): void
    {
        $this->logDeleted('twitch_streams', $this->twitchStreamRepository->deleteExpiredBefore($expiredBefore));
    }

    public function deleteTwitchVideos(DateTimeImmutable $expiredBefore): void
    {
        $this->logDeleted('twitch_videos', $this->twitchVideoRepository->deleteExpiredBefore($expiredBefore));
    }

    private function logDeleted(string $target, int $deletedCount): void
    {
        if ($deletedCount > 0) {
            $this->logger->debug(
                '期限切れ動画を削除',
                [
                    'target' => $target,
                    'deletedCount' => $deletedCount,
                ],
            );
        }
    }
}
