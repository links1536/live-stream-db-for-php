<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use Throwable;

final class RefreshTwitchPlatformStreams
{
    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchStreamRepositoryInterface $twitchStreamRepository,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
    ) {
    }

    public function execute(): void
    {
        $userIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::Twitch);

        foreach ($userIds as $userId) {
            // 配信情報取得 → アップサート
            try {
                $streams = $this->twitchHelixApiClient->findStreamsByUserIds([$userId]);

                $this->twitchStreamRepository->saveAll($streams);
            } catch (Throwable) {
                // 配信の更新失敗で動画や他チャンネルの更新を止めない。
            }
        }
    }
}
