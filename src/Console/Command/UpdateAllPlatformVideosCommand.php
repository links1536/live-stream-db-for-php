<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Application\PlatformVideo\RefreshTwitchPlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateAllPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformVideos $refreshYouTubePlatformVideos,
        private RefreshTwitCastingPlatformVideos $refreshTwitCastingPlatformVideos,
        private RefreshTwitchPlatformVideos $refreshTwitchPlatformVideos,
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
            $this->refreshTwitCastingPlatformVideos->executeUpdate();
            $this->refreshTwitchPlatformVideos->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
