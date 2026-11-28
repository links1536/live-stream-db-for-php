<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformUser\RefreshYouTubePlatformUsers;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateYouTubePlatformUsersCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformUsers $refreshYouTubePlatformUsers,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateYouTubeUsers)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshYouTubePlatformUsers->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
