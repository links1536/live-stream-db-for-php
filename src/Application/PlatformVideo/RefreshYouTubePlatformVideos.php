<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshYouTubePlatformVideos
{
    private const int MAX_CHANNEL_IDS_PER_REQUEST = 50;

    public function __construct(
        private PlatformVideoRepositoryInterface $platformVideoRepository,
        private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
        private YouTubeDataApiClientInterface $youTubeDataApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
           'platform' => 'youtube',
           'operation' => 'platform-video-refresh',
        ]);
    }

    private LoggerInterface $logger;
    public function execute(): void
    {
        // 既にDBへ登録されている動画情報を取得
        $platformVideoIds = $this->platformVideoRepository->findIdsByPlatformId(PlatformId::YouTube);
        $updateTargetIds = $this->platformVideoUpdateTargetRepository->findIdsByPlatformId(PlatformId::YouTube);

        $requestIds = array_merge($platformVideoIds, $updateTargetIds);
        $requestIds = array_unique($requestIds);

        if ($requestIds === []) {
            $this->logger->debug(
                '[YouTube 動画更新] 対象なし',
                [
                  'registeredVideoCount' => count($platformVideoIds),
                    'updateTargetCount' => count($updateTargetIds),
                    'requestCount' => 0,
                ],
            );

              return;
        }

     // platform_user_idが判明しているものはまとめて取得
        $chunks = array_chunk(
            $requestIds,
            self::MAX_CHANNEL_IDS_PER_REQUEST,
        );

        foreach ($chunks as $videoIdChunk) {
            $this->updatePlatformVideos($videoIdChunk);
        }
    }

    /**
     * @param string[] $platformVideoIds
     */
    private function updatePlatformVideos(array $platformVideoIds): void
    {

        $this->logger->debug(
            '[YouTube 動画更新] 一括開始',
            [
              'requestCount' => count($platformVideoIds),
            ],
        );

        try {
            $videos = $this->youTubeDataApiClient->findVideosByIds($platformVideoIds);
        } catch (Throwable $e) {
               $this->logger->error(
                   '[YouTube 動画更新] 一括更新に失敗',
                   [
                   'requestCount' => count($platformVideoIds),
                    'exception' => $e,
                   ],
               );
            return;
        }

        $platformVideos = [];
        $receivedIds = [];

        foreach ($platformVideoIds as $platformVideoId) {
              $video = $videos[$platformVideoId] ?? null;

            if ($video === null) {
                $this->logger->debug(
                    '[YouTube 動画更新] API応答にありません',
                    [
                    'videoId' => $platformVideoId,
                    ],
                );

                continue;
            }

            $status = PlatformVideoStatus::Video;

            $privacyStatus = $this->resolvePrivacyStatus(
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

             $this->logger->debug(
                 '[YouTube 動画更新] 処理',
                 [
                  'videoId' => $video->getId(),
                  'platformUserId' => $video->getChannelId(),
                    'status' => $status->name,
                 'privacyStatus' => $privacyStatus->name,
                 ],
             );

                $receivedIds[] = $video->getId();
            $platformVideos[] = new PlatformVideo(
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

        $this->platformVideoRepository->saveAll($platformVideos);
        $this->platformVideoUpdateTargetRepository->deleteAllByPlatformIdAndVideoIds(PlatformId::YouTube, $receivedIds);

        $this->logger->debug(
            '[YouTube 動画更新] 一括完了',
            [
              'requestCount' => count($platformVideoIds),
                'savedCount' => count($platformVideos),
                'completedUpdateTargetCount' => count($receivedIds),
            ],
        );
    }

    private function resolvePrivacyStatus(
        string $videoId,
        string $privacyStatus,
    ): PrivacyStatus {
        return match ($privacyStatus) {
            'unlisted' => PrivacyStatus::Unlisted,
            'private' => PrivacyStatus::Private,
              'public' => PrivacyStatus::Public,
            default => $this->resolveUnknownPrivacyStatus($videoId, $privacyStatus),
        };
    }

    private function resolveUnknownPrivacyStatus(
        string $videoId,
        string $privacyStatus,
    ): PrivacyStatus {
        $this->logger->warning(
            '[YouTube 動画更新] 公開設定が未知です',
            [
              'videoId' => $videoId,
             'privacyStatus' => $privacyStatus,
            ],
        );

        return PrivacyStatus::Unknown;
    }
}
