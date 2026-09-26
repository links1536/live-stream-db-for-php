<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformUser\RefreshYouTubePlatformUsers;
use App\Infrastructure\Lock\JobLock;

final class UpdateYouTubePlatformUsersCommand
{
    // ジョブが使用するロック名
    private const string LOCK_NAME = 'update_youtube_channel';

    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformUsers $refreshYouTubePlatformUsers,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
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
