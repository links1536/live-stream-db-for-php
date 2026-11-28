<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\SyncTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class SyncTwitCastingWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private SyncTwitCastingWebhookSubscriptions $syncWebhookSubscriptions,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitCastingWebhooks)) {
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
