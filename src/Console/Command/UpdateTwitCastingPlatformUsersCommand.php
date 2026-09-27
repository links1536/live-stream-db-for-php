<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformUser\RefreshTwitCastingPlatformUsers;
use App\Infrastructure\Lock\JobLock;

final class UpdateTwitCastingPlatformUsersCommand
{
    // ジョブが使用するロック名
    private const string LOCK_NAME = 'update_twitcasting_user';

    public function __construct(
        private JobLock $jobLock,
        private RefreshTwitCastingPlatformUsers $refreshTwitCastingPlatformUsers,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshTwitCastingPlatformUsers->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
