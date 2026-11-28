<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformUser\RefreshTwitchPlatformUsers;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateTwitchPlatformUsersCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshTwitchPlatformUsers $refreshTwitchPlatformUsers,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitchUsers)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshTwitchPlatformUsers->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
