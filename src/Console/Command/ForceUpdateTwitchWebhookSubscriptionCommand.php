<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\ForceUpdateTwitchWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\ForceUpdateTwitchWebhookSubscriptionCommand
final class ForceUpdateTwitchWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private ForceUpdateTwitchWebhookSubscriptions $forceUpdateTwitchWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitchWebhooks)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->forceUpdateTwitchWebhookSubscription->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
