<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use Throwable;

final class RefreshTwitchVideos
{
    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchVideoRepositoryInterface $twitchVideoRepository,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
    ) {
    }

    public function execute(): void
    {
        foreach ($this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::Twitch) as $userId) {
            try {
                $this->twitchVideoRepository->saveAll($this->twitchHelixApiClient->findVideosByUserId($userId));
            } catch (Throwable) {
                // 一人の取得失敗で他チャンネルのアーカイブ更新を止めない。
            }
        }
    }
}
