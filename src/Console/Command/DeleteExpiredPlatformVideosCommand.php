<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\DeleteExpiredPlatformVideosCommand
final class DeleteExpiredPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private DeleteExpiredPlatformVideos $deleteExpiredPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateVideos)) {
            return 0;
        }

        try {
            // アプリケーション層の削除処理を呼び出す
            $this->deleteExpiredPlatformVideos->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
