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
    private LoggerInterface $logger;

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

    public function executeAllVideos(): void
    {
        // 既にDBへ登録されているTwitCastingユーザーを取得
        $platformUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::TwitCasting);
        $registeredUserIds = array_fill_keys(
            $platformUserIds,
            true,
        );

        if ($platformUserIds === []) {
            $this->logger->debug(
                '[TwitCasting 動画更新] 対象なし',
                [
                    'requestCount' => 0,
                ],
            );

            return;
        }

        foreach ($platformUserIds as $platformUserId) {
            $this->updatePlatformVideosByPlatformUserIds($registeredUserIds, $platformUserId);
        }
    }

    public function executeUpdate(): void
    {
        // 判定用にユーザーIDを取得
        $platformUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::TwitCasting);
        $registeredUserIds = array_fill_keys(
            $platformUserIds,
            true,
        );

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

        $this->updatePlatformVideosByPlatformVideoIds($registeredUserIds, $requestIds);
    }

    /**
     * @param array<string, true> $registeredUserIds
     */
    private function updatePlatformVideosByPlatformUserIds(array $registeredUserIds, string $userId): void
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

        $this->updatePlatformVideos($registeredUserIds, $movies);
    }

    /**
     * @param array<string, true> $registeredUserIds
     * @param string[] $platformVideoIds
     */
    private function updatePlatformVideosByPlatformVideoIds(array $registeredUserIds, array $platformVideoIds): void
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
                continue;
            }
        }

        $this->updatePlatformVideos($registeredUserIds, $movies);
    }

    /**
     * @param array<string, true> $registeredUserIds
     * @param TwitCastingMovie[] $movies
     */
    private function updatePlatformVideos(array $registeredUserIds, array $movies): void
    {
        $platformVideos = [];
        $receivedIds = [];

        foreach ($movies as $movie) {
            $platformVideo = PlatformVideoMapper::fromTwitCasting($movie);

            $this->logger->debug(
                '[TwitCasting 動画更新] 処理',
                [
                    'videoId' => $platformVideo->getVideoId(),
                    'platformUserId' => $platformVideo->getPlatformUserId(),
                    'status' => $platformVideo->getStatus()->name,
                    'privacyStatus' => $platformVideo->getPrivacyStatus()->name,
                ],
            );

            // とりあえず受信はできたので、DBから消す
            $receivedIds[] = $movie->getId();

            // 管理対象チェック
            $userId = $platformVideo->getPlatformUserId();
            if (!isset($registeredUserIds[$userId])) {
                $this->logger->warning(
                    '[TwitCasting 動画更新] 管理対象外のユーザーです',
                    [
                        'videoId' => $movie->getId(),
                        'userId' => $userId,
                    ],
                );
                continue;
            }

            $platformVideos[] = $platformVideo;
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
}
