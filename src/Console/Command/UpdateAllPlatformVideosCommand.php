<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Application\PlatformVideo\RefreshTwitchPlatformStreams;
use App\Application\PlatformVideo\RefreshTwitchPlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateAllPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformVideos $refreshYouTubePlatformVideos,
        private RefreshTwitCastingPlatformVideos $refreshTwitCastingPlatformVideos,
        private RefreshTwitchPlatformStreams $refreshTwitchPlatformStreams,
        private RefreshTwitchPlatformVideos $refreshTwitchPlatformVideos,
    ) {
    }

    public function execute(): int
    {
        // アプリケーション層の更新処理を呼び出す
        $this->jobLock->runExclusive(
            JobLockName::UpdateYouTubeVideos,
            fn () => $this->refreshYouTubePlatformVideos->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingVideos,
            fn () => $this->refreshTwitCastingPlatformVideos->executeUpdate(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchStreams,
            fn () => $this->refreshTwitchPlatformStreams->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchVideos,
            fn () => $this->refreshTwitchPlatformVideos->execute(),
        );

        return 0;
    }
}
