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
        $expiredBefore = $this->deleteExpiredPlatformVideos->calculateExpiredBefore();

        // 更新中のテーブルは削除を見送る
        $this->jobLock->runExclusive(
            JobLockName::UpdateYouTubeVideos,
            fn () => $this->deleteExpiredPlatformVideos->deleteYouTubeVideos($expiredBefore),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingVideos,
            fn () => $this->deleteExpiredPlatformVideos->deleteTwitCastingMovies($expiredBefore),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchStreams,
            fn () => $this->deleteExpiredPlatformVideos->deleteTwitchStreams($expiredBefore),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchVideos,
            fn () => $this->deleteExpiredPlatformVideos->deleteTwitchVideos($expiredBefore),
        );

        return 0;
    }
}
