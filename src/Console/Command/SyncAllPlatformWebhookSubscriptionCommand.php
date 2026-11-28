<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\SyncTwitchWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\SyncTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class SyncAllPlatformWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private SyncTwitchWebhookSubscriptions $syncTwitchWebhookSubscriptions,
        private SyncTwitCastingWebhookSubscriptions $syncTwitCastingWebhookSubscriptions,
    ) {
    }

    public function execute(): int
    {
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchWebhooks,
            fn () => $this->syncTwitchWebhookSubscriptions->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingWebhooks,
            fn () => $this->syncTwitCastingWebhookSubscriptions->execute(),
        );

        return 0;
    }
}
