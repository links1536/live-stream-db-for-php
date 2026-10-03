<?php

declare(strict_types=1);

namespace App\Application\PlatformUser;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshTwitchPlatformUsers
{
    private const int MAX_CHANNEL_IDS_PER_REQUEST = 100;

    private LoggerInterface $logger;

    public function __construct(
        private TalentRepositoryInterface $talentRepository,
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchHelixApiClientInterface $twitchApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'youtube',
            'operation' => 'platform-user-refresh',
        ]);
    }

    public function execute(): void
    {
        // マスターデータに登録されているTwitchの表示IDを取得
        $platformDisplayIds = $this->talentRepository->findAllPlatformDisplayIdsByPlatformId(PlatformId::Twitch);

        if ($platformDisplayIds === []) {
            $this->logger->debug(
                '[Twitch ユーザー更新] 対象なし',
                [
                    'displayIdCount' => 0,
                    'requestCount' => 0,
                ],
            );
            return;
        }

        $this->logger->debug(
            '[Twitch ユーザー更新] 対象を取得',
            [
                'displayIdCount' => count($platformDisplayIds),
            ],
        );

        // platform_user_idが判明しているものはまとめて取得
        $chunks = array_chunk(
            $platformDisplayIds,
            self::MAX_CHANNEL_IDS_PER_REQUEST,
        );

        foreach ($chunks as $platformUserChunk) {
            $this->updatePlatformUsers(
                $platformUserChunk,
            );
        }
    }

    /**
     * @param TalentPlatformDisplayId[] $talentDisplayIds
     */
    private function updatePlatformUsers(
        array $talentDisplayIds,
    ): void {
        $userLogins = [];
        $userLoginsToTalentIds = [];
        foreach ($talentDisplayIds as $talentDisplayId) {
            $userLogins[] = $talentDisplayId->getDisplayId();
            $userLoginsToTalentIds[$talentDisplayId->getDisplayId()] = $talentDisplayId->getTalentId();
        }

        try {
            $users = $this->twitchApiClient->findUsersByUserLogins(
                $userLogins,
            );
        } catch (Throwable $e) {
            $this->logger->error(
                '[Twitch ユーザー更新] 一括更新に失敗',
                [
                    'requestCount' => count($userLogins),
                    'exception' => $e,
                ],
            );

            return;
        }

        $platformUsers = [];
        foreach ($users as $twitchUser) {
            $displayId =  $twitchUser->getUserLogin();
            $talentId = $userLoginsToTalentIds[$displayId];

            $platformUsers[] = new PlatformUser(
                platformId: PlatformId::Twitch,
                platformUserId: $twitchUser->getId(),
                talentId: $talentId,
                displayId: $displayId,
                name: $twitchUser->getName(),
                iconUrl: $twitchUser->getIconUrl(),
            );

            $this->logger->debug(
                '[Twitch ユーザー更新] 更新',
                [
                    'platformUserId' => $twitchUser->getId(),
                    'displayId' => $displayId,
                ],
            );
        }

        $this->platformUserRepository->saveAll($platformUsers);
    }
}
