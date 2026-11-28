<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformUser\RefreshYouTubePlatformUsers;
use App\Application\PlatformUser\RefreshTwitCastingPlatformUsers;
use App\Application\PlatformUser\RefreshTwitchPlatformUsers;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateAllPlatformUsersCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformUsers $refreshYouTubePlatformUsers,
        private RefreshTwitCastingPlatformUsers $refreshTwitCastingPlatformUsers,
        private RefreshTwitchPlatformUsers $refreshTwtichPlatformUsers,
    ) {
    }

    public function execute(): int
    {
        // アプリケーション層の更新処理を呼び出す
        $this->jobLock->runExclusive(
            JobLockName::UpdateYouTubeUsers,
            fn () => $this->refreshYouTubePlatformUsers->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingUsers,
            fn () => $this->refreshTwitCastingPlatformUsers->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchUsers,
            fn () => $this->refreshTwtichPlatformUsers->execute(),
        );

        return 0;
    }
}
