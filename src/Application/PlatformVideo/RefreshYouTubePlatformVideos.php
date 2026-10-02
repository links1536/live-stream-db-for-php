<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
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

    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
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

    public function execute(): void
    {
        // 判定用にユーザーIDを取得
        $platformUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::YouTube);
        $registeredChannelIds = array_fill_keys(
            $platformUserIds,
            true,
        );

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
            $this->updatePlatformVideos($registeredChannelIds, $videoIdChunk);
        }
    }

    /**
     * @param array<string, true> $registeredChannelIds
     * @param string[] $platformVideoIds
     */
    private function updatePlatformVideos(array $registeredChannelIds, array $platformVideoIds): void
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
        $deleteIds = [];

        foreach ($platformVideoIds as $platformVideoId) {
            $video = $videos[$platformVideoId] ?? null;

            if ($video === null) {
                $this->logger->debug(
                    '[YouTube 動画更新] API応答にありません',
                    [
                        'videoId' => $platformVideoId,
                    ],
                );
                $deleteIds[] = $platformVideoId;
                continue;
            }

            // とりあえず受信はできたので、DBから消す
            $receivedIds[] = $video->getId();

            // 管理対象チェック
            $channelId = $video->getChannelId();
            if (!isset($registeredChannelIds[$channelId])) {
                $this->logger->warning(
                    '[YouTube 動画更新] 管理対象外のチャンネルです',
                    [
                        'videoId' => $platformVideoId,
                        'channelId' => $channelId,
                    ],
                );
                continue;
            }

            $platformVideo = PlatformVideoMapper::fromYouTube($video);

            if ($platformVideo->getPrivacyStatus() == PrivacyStatus::Unknown) {
                $this->logger->warning(
                    '[YouTube 動画更新] 公開設定が未知です',
                    [
                        'videoId' => $video->getId(),
                        'privacyStatus' => $video->getPrivacyStatus(),
                    ],
                );
            }

            $this->logger->debug(
                '[YouTube 動画更新] 処理',
                [
                    'videoId' => $platformVideo->getVideoId(),
                    'platformUserId' => $platformVideo->getPlatformUserId(),
                    'status' => $platformVideo->getStatus()->name,
                    'privacyStatus' => $platformVideo->getPrivacyStatus()->name,
                ],
            );

            $platformVideos[] = $platformVideo;
        }

        // 削除適用 → 更新適用 → 強制更新の対象から削除
        // YouTubeは削除されたらなるべく早く適用する必要があるため
        $this->platformVideoRepository->deletByVideoIds(PlatformId::YouTube, $deleteIds);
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
}
