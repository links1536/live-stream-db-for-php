<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\DiscoverYouTubeRssPlatformVideos;
use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class FetchYouTubeRssPlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private DiscoverYouTubeRssPlatformVideos $discoverYouTubeRssPlatformVideos,
        private RefreshYouTubePlatformVideos $refreshYouTubePlatformVideos,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateYouTubeVideos)) {
            return 1;
        }
        try {
            $successful = $this->discoverYouTubeRssPlatformVideos->execute();
            $refreshed = $this->refreshYouTubePlatformVideos->execute();
            return $successful && $refreshed ? 0 : 1;
        } finally {
            $this->jobLock->release();
        }
    }
}
