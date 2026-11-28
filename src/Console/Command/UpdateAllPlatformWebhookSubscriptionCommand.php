<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\UpdateYouTubeWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\UpdateTwitCastingWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\UpdateTwitchWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\UpdateAllPlatformWebhookSubscriptionCommand
final class UpdateAllPlatformWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private UpdateYouTubeWebhookSubscriptions $updateYouTubeWebhookSubscription,
        private UpdateTwitCastingWebhookSubscriptions $updateTwitCastingWebhookSubscription,
        private UpdateTwitchWebhookSubscriptions $updateTwitchWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        // アプリケーション層の更新処理を呼び出す
        $this->jobLock->runExclusive(
            JobLockName::UpdateYouTubeWebhooks,
            fn () => $this->updateYouTubeWebhookSubscription->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingWebhooks,
            fn () => $this->updateTwitCastingWebhookSubscription->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitchWebhooks,
            fn () => $this->updateTwitchWebhookSubscription->execute(),
        );

        return 0;
    }
}
