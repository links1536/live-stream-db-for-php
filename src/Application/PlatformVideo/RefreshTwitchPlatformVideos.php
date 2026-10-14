<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use Throwable;

final class RefreshTwitchPlatformVideos
{
    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchVideoRepositoryInterface $twitchVideoRepository,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
    ) {
    }

    public function execute(): void
    {
        $userIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::Twitch);

        foreach ($userIds as $userId) {
            // 動画情報取得 → アップサート
            try {
                $videos = $this->twitchHelixApiClient->findVideosByUserId($userId);

                $this->twitchVideoRepository->saveAll($videos);
            } catch (Throwable) {
                // 一人の取得失敗で他チャンネルのアーカイブ更新を止めない。
            }
        }
    }
}
