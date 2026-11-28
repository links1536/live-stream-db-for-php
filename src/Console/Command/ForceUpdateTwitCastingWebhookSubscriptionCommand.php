<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\ForceUpdateTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\ForceUpdateTwitCastingWebhookSubscriptionCommand
final class ForceUpdateTwitCastingWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private ForceUpdateTwitCastingWebhookSubscriptions $forceUpdateTwitCastingWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::UpdateTwitCastingWebhooks)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->forceUpdateTwitCastingWebhookSubscription->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
