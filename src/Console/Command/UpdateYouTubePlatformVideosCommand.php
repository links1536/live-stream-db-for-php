<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateYouTubePlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformVideos $refreshYouTubePlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateVideos)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshYouTubePlatformVideos->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
