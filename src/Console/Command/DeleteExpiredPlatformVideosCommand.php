<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Application\PlatformVideo\EndMissedTwitchStreams;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\DeleteExpiredPlatformVideosCommand
final class DeleteExpiredPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private EndMissedTwitchStreams $endMissedTwitchStreams,
        private DeleteExpiredPlatformVideos $deleteExpiredPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateVideos)) {
            return 0;
        }

        try {
            // 終了通知を取りこぼしたTwitch配信を先に終了にし、保持期間の判定対象にする
            $this->endMissedTwitchStreams->execute();
            // アプリケーション層の削除処理を呼び出す
            $this->deleteExpiredPlatformVideos->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
