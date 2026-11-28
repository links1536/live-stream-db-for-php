<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshTwitchPlatformStreams;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateTwitchPlatformStreamsCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshTwitchPlatformStreams $refreshTwitchPlatformStreams,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitchStreams)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshTwitchPlatformStreams->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
