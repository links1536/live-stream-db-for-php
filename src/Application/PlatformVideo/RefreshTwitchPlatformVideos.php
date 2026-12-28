<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshTwitchPlatformVideos
{
    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchVideoRepositoryInterface $twitchVideoRepository,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitch',
            'operation' => 'platform-video-refresh',
        ]);
    }

    public function execute(): void
    {
        $userIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::Twitch);
        $expiredBefore = PlatformVideoRetention::expiredBefore();

        foreach ($userIds as $userId) {
            // 動画情報取得 → アップサート
            try {
                $videos = $this->twitchHelixApiClient->findVideosByUserId($userId);

                // 一覧には過去の動画も含まれるため、保持期間外のものは保存しない
                $retainedVideos = array_values(array_filter(
                    $videos,
                    static fn (TwitchVideo $video): bool => !PlatformVideoRetention::isEndedBefore(
                        $video->getCreatedAt(),
                        $video->getDuration(),
                        $expiredBefore,
                    ),
                ));

                $this->twitchVideoRepository->saveAll($retainedVideos);

                $this->logger->debug(
                    '[Twitch 動画更新] 完了',
                    [
                        'userId' => $userId,
                        'savedCount' => count($retainedVideos),
                        'expiredSkippedCount' => count($videos) - count($retainedVideos),
                    ],
                );
            } catch (Throwable $e) {
                // 一人の取得失敗で他チャンネルのアーカイブ更新を止めない。
                $this->logger->error(
                    '[Twitch 動画更新] 更新に失敗',
                    [
                        'userId' => $userId,
                        'exception' => $e,
                    ],
                );
            }
        }
    }
}
