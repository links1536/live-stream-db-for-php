<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Domain\YouTube\YouTubeVideoRefreshGroup;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class UpdateYouTubePlatformVideosCommand
{
    public function __construct(
        private JobLock $jobLock,
        private RefreshYouTubePlatformVideos $refreshYouTubePlatformVideos,
    ) {
    }

    /** @param list<string> $arguments */
    public function execute(array $arguments = []): int
    {
        $groups = [];
        foreach ($arguments as $argument) {
            $group = str_starts_with($argument, '--group=')
                ? YouTubeVideoRefreshGroup::tryFrom(substr($argument, 8))
                : null;
            if ($group === null) {
                fwrite(STDERR, "更新グループは --group=frequent|normal|slow で指定してください。\n");
                return 1;
            }
            $groups[$group->value] = $group;
        }

        if (!$this->jobLock->acquire(JobLockName::UpdateVideos)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->refreshYouTubePlatformVideos->execute(array_values($groups));

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
