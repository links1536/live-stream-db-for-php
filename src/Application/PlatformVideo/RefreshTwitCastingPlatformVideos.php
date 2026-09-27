<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshTwitCastingPlatformVideos
{
    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private PlatformVideoRepositoryInterface $platformVideoRepository,
        private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
        private TwitCastingApiClientInterface $twitCastingApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
           'platform' => 'twitcasting',
           'operation' => 'platform-video-refresh',
        ]);
    }

    private LoggerInterface $logger;
    public function executeAllVideos(): void
    {
        // 既にDBへ登録されているTwitCastingユーザーを取得
        $platformUsers = $this->platformUserRepository->findAllByPlatformId(PlatformId::TwitCasting);

        if ($platformUsers === []) {
            $this->logger->debug(
                '[TwitCasting 動画更新] 対象なし',
                [
                    'requestCount' => 0,
                ],
            );

            return;
        }

        foreach ($platformUsers as $platformUser) {
            $this->updatePlatformVideosByPlatformUserIds($platformUser->getPlatformUserId());
        }
    }

    public function executeUpdate(): void
    {
        // 既にDBへ登録されている動画情報を取得
        $platformVideoIds = $this->platformVideoRepository->findIdsByPlatformId(PlatformId::TwitCasting);
        $updateTargetIds = $this->platformVideoUpdateTargetRepository->findIdsByPlatformId(PlatformId::TwitCasting);

        $requestIds = array_merge($platformVideoIds, $updateTargetIds);
        $requestIds = array_unique($requestIds);

        if ($requestIds === []) {
            $this->logger->debug(
                '[TwitCasting 動画更新] 対象なし',
                [
                    'registeredVideoCount' => count($platformVideoIds),
                    'updateTargetCount' => count($updateTargetIds),
                    'requestCount' => 0,
                ],
            );

              return;
        }

        foreach ($requestIds as $videoId) {
            $this->updatePlatformVideosByPlatformVideoIds($videoId);
        }
    }

    private function updatePlatformVideosByPlatformUserIds(string $userId): void
    {
        try {
            $movies = $this->twitCastingApiClient->findVideosByUserId($userId);
        } catch (Throwable $e) {
                $this->logger->error(
                    '[TwitCasting 動画更新] 一括更新に失敗',
                    [
                        'userId' => $userId,
                        'exception' => $e,
                    ],
                );
            return;
        }

        $this->updatePlatformVideos($movies);
    }

    /**
     * @param string[] $platformVideoIds
     */
    private function updatePlatformVideosByPlatformVideoIds(array $platformVideoIds): void
    {
        $this->logger->debug(
            '[TwitCasting 動画更新] 一括開始',
            [
                'requestCount' => count($platformVideoIds),
            ],
        );

        $movies = [];
        foreach ($platformVideoIds as $platformVideoId) {
            try {
                $movies[] = $this->twitCastingApiClient->findVideoById($platformVideoId);
            } catch (Throwable $e) {
                    $this->logger->error(
                        '[TwitCasting 動画更新] 更新に失敗',
                        [
                            'platformVideoId' => $platformVideoId,
                            'exception' => $e,
                        ],
                    );
                return;
            }
        }

        $this->updatePlatformVideos($movies);
    }
    
    /**
     * @param TwitCastingMovie[] $movies
     */
    private function updatePlatformVideos(array $movies): void
    {
        $platformVideos = [];
        $receivedIds = [];

        foreach ($movies as $movie) {

            $status = PlatformVideoStatus::LiveEnded;

            $privacyStatus = $this->resolvePrivacyStatus(
                $movie,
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

            $this->logger->debug(
                '[TwitCasting 動画更新] 処理',
                [
                    'videoId' => $movie->getId(),
                    'platformUserId' => $movie->getUserId(),
                    'status' => $status->name,
                    'privacyStatus' => $privacyStatus->name,
                ],
            );

            $receivedIds[] = $movie->getId();
            $platformVideos[] = new PlatformVideo(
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

        $this->platformVideoRepository->saveAll($platformVideos);
        $this->platformVideoUpdateTargetRepository->deleteAllByPlatformIdAndVideoIds(PlatformId::TwitCasting, $receivedIds);

        $this->logger->debug(
            '[TwitCasting 動画更新] 一括完了',
            [
                'savedCount' => count($platformVideos),
                'completedUpdateTargetCount' => count($receivedIds),
            ],
        );
    }

    private function resolvePrivacyStatus(
        TwitCastingMovie $movie,
    ): PrivacyStatus {
        $isLive = $movie->getIsLive();
        $isRecorded = $movie->getIsRecorded();
        if ($isLive === false) {
            if ($isRecorded === false) {
                return PrivacyStatus::Private;
            }
        }
        
        if ($movie->getIsMembership()) 
            return PrivacyStatus::MembershipOnly;

        return PrivacyStatus::Public;
    }
}
