<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class GetTwitCastingPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshTwitCastingPlatformVideos $refreshTwitCastingPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitCastingVideos)) {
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
