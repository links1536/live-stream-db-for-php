<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshTwitCastingPlatformVideos
{
    // レートリミットの待機中にDB接続が長時間無通信にならないよう、小分けに保存する
    private const int SAVE_CHUNK_SIZE = 20;

    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitCastingMovieRepositoryInterface $twitCastingMovieRepository,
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
        $platformVideoIds = $this->twitCastingMovieRepository->findIds();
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

        // 一覧には過去の動画も含まれるため、保持期間外のものは保存しない
        $this->updatePlatformVideos(
            $registeredUserIds,
            $movies,
            skipEndedBefore: PlatformVideoRetention::expiredBefore(),
        );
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

        foreach (array_chunk($platformVideoIds, self::SAVE_CHUNK_SIZE) as $platformVideoIdChunk) {
            $movies = [];
            $deleteIds = [];
            foreach ($platformVideoIdChunk as $platformVideoId) {
                try {
                    $movie = $this->twitCastingApiClient->findVideoById($platformVideoId);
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

                if ($movie === null) {
                    $this->logger->info(
                        '[TwitCasting 動画更新] 動画が存在しないため削除',
                        [
                            'platformVideoId' => $platformVideoId,
                        ],
                    );
                    $deleteIds[] = $platformVideoId;
                    continue;
                }

                $movies[] = $movie;
            }

            $this->updatePlatformVideos($registeredUserIds, $movies, $deleteIds);
        }
    }

    /**
     * @param array<string, true> $registeredUserIds
     * @param TwitCastingMovie[] $movies
     * @param string[] $deleteIds 存在しないことを確認した動画ID
     * @param ?DateTimeImmutable $skipEndedBefore この日時より前に終了した動画を保存しない。
     *     登録済み動画の更新では、終了したことを保存するため指定しない
     */
    private function updatePlatformVideos(
        array $registeredUserIds,
        array $movies,
        array $deleteIds = [],
        ?DateTimeImmutable $skipEndedBefore = null,
    ): void {
        $skippedCount = 0;
        $platformVideos = [];
        $receivedIds = [];

        foreach ($movies as $movie) {
            $this->logger->debug(
                '[TwitCasting 動画更新] 処理',
                [
                    'videoId' => $movie->getId(),
                    'platformUserId' => $movie->getUserId(),
                    'isLive' => $movie->getIsLive(),
                ],
            );

            // とりあえず受信はできたので、DBから消す
            $receivedIds[] = $movie->getId();

            // 管理対象チェック
            $userId = $movie->getUserId();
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

            if (
                $skipEndedBefore !== null
                && !$movie->getIsLive()
                && PlatformVideoRetention::isEndedBefore($movie->getCreated(), $movie->getDuration(), $skipEndedBefore)
            ) {
                $skippedCount++;
                continue;
            }

            $platformVideos[] = $movie;
        }

        // 削除適用 → 更新適用 → 強制更新の対象から削除
        $this->twitCastingMovieRepository->deleteByMovieIds($deleteIds);
        $this->twitCastingMovieRepository->saveAll($platformVideos);
        $completedIds = array_merge($receivedIds, $deleteIds);
        $this->platformVideoUpdateTargetRepository->deleteAllByPlatformIdAndVideoIds(PlatformId::TwitCasting, $completedIds);

        $this->logger->debug(
            '[TwitCasting 動画更新] 一括完了',
            [
                'savedCount' => count($platformVideos),
                'expiredSkippedCount' => $skippedCount,
                'deletedCount' => count($deleteIds),
                'completedUpdateTargetCount' => count($completedIds),
            ],
        );
    }
}
