<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\ForceUpdateYouTubeWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\ForceUpdateYouTubeWebhookSubscriptionCommand
final class ForceUpdateYouTubeWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private ForceUpdateYouTubeWebhookSubscriptions $forceUpdateYouTubeWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateYouTubeWebhooks)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->forceUpdateYouTubeWebhookSubscription->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
