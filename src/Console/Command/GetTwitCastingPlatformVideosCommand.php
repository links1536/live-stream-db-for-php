<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Infrastructure\Lock\JobLock;

final class GetTwitCastingPlatformVideosCommand
{
    // ジョブが使用するロック名
    private const string LOCK_NAME = 'update_twitcasintg_videos';

    public function __construct(
        private JobLock $jobLock,
        private RefreshTwitCastingPlatformVideos $refreshTwitCastingPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshTwitCastingPlatformVideos->executeAllVideos();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
