<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Infrastructure\Lock\JobLock;

// App\Console\Command\DeleteExpiredPlatformVideosCommand
final class DeleteExpiredPlatformVideosCommand
{
    // ジョブが使用するロック名
    // アップデートど同時に走らないようにする
    private const string LOCK_NAME = 'update_youtube_videos';

    public function __construct(
        private JobLock $jobLock,
        private DeleteExpiredPlatformVideos $deleteExpiredPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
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
