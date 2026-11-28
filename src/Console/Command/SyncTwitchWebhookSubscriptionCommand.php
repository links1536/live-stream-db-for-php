<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\SyncTwitchWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class SyncTwitchWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private SyncTwitchWebhookSubscriptions $syncWebhookSubscriptions,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitchWebhooks)) {
            return 0;
        }

        try {
            $this->syncWebhookSubscriptions->execute();
            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
