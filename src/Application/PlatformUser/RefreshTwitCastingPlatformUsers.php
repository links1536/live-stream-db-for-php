<?php

declare(strict_types=1);

namespace App\Application\PlatformUser;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshTwitCastingPlatformUsers
{
    private const int MAX_CHANNEL_IDS_PER_REQUEST = 50;

    public function __construct(
        private TalentRepositoryInterface $talentRepository,
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitCastingApiClientInterface $twitCastingApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'platform-user-refresh',
        ]);
    }

    private LoggerInterface $logger;

    public function execute(): void
    {
        // マスターデータに登録されているTwitCastingの表示IDを取得
        $platformDisplayIds = $this->talentRepository->findAllPlatformDisplayIdsByPlatformId(PlatformId::TwitCasting);

        // 既にDBへ登録されているTwitCastingユーザーを取得
        $platformUsers = $this->platformUserRepository->findAllByPlatformId(PlatformId::TwitCasting);

        if ($platformDisplayIds === []) {
            $this->logger->debug(
                '[TwitCasting ユーザー更新] 対象なし',
                [
                    'displayIdCount' => 0,
                    'registeredUserCount' => count($platformUsers),
                    'requestCount' => 0,
                ],
            );
            return;
        }

        $this->logger->debug(
            '[TwitCasting ユーザー更新] 対象を取得',
            [
                'displayIdCount' => count($platformDisplayIds),
                'registeredUserCount' => count($platformUsers),
            ],
        );
        $platformUsersByDisplayId = [];

        foreach ($platformUsers as $platformUser) {
            $platformUsersByDisplayId[
                $platformUser->getDisplayId()
            ] = $platformUser;
        }

        foreach ($platformDisplayIds as $platformDisplayId) {
            $platformUser = $platformUsersByDisplayId[$platformDisplayId->getDisplayId()] ?? null;

            // platform_usersへ未登録の場合は表示IDからチャンネル情報を取得
            if ($platformUser === null) {
                $this->logger->debug(
                    '[TwitCasting ユーザー更新] 作成対象',
                    [
                        'talentId' => $platformDisplayId->getTalentId(),
                        'displayId' => $platformDisplayId->getDisplayId(),
                    ],
                );
            } else {
                $this->logger->debug(
                    '[TwitCasting ユーザー更新] 更新対象',
                    [
                        'talentId' => $platformDisplayId->getTalentId(),
                        'platformUserId' => $platformUser->getPlatformUserId(),
                        'displayId' => $platformUser->getDisplayId(),
                    ],
                );
            }

            $this->updatePlatformUser(
                $platformDisplayId,
            );
        }
    }

    private function updatePlatformUser(
        TalentPlatformDisplayId $platformDisplayId,
    ): void {
        try {
            $user = $this->twitCastingApiClient->findUserByScreenId(
                $platformDisplayId->getDisplayId(),
            );

            if ($user === null) {
                $this->logger->debug(
                    '[TwitCasting ユーザー更新] 表示IDから見つかりません',
                    [
                      'talentId' => $platformDisplayId->getTalentId(),
                       'displayId' => $platformDisplayId->getDisplayId(),
                    ],
                );
                return;
            }

            $this->platformUserRepository->save(
                new PlatformUser(
                    platformId: PlatformId::TwitCasting,
                    platformUserId: $user->getId(),
                    talentId: $platformDisplayId->getTalentId(),
                    displayId: $platformDisplayId->getDisplayId(),
                    name: $user->getName(),
                    iconUrl: $user->getIconUrl(),
                ),
            );

            $this->logger->debug(
                '[TwitCasting ユーザー更新] 作成',
                [
                    'talentId' => $platformDisplayId->getTalentId(),
                    'displayId' => $platformDisplayId->getDisplayId(),
                    'platformUserId' => $user->getId(),
                ],
            );
        } catch (Throwable $e) {
            $this->logger->error(
                '[TwitCasting ユーザー更新] 作成に失敗',
                [
                    'displayId' => $platformDisplayId->getDisplayId(),
                    'exception' => $e,
                ],
            );
        }
    }
}
