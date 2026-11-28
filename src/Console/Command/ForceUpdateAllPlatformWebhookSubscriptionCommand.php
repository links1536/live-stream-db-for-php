<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\ForceUpdateYouTubeWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\ForceUpdateTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

// App\Console\Command\ForceUpdateAllPlatformWebhookSubscriptionCommand
final class ForceUpdateAllPlatformWebhookSubscriptionCommand
{
    public function __construct(
        private JobLock $jobLock,
        private ForceUpdateYouTubeWebhookSubscriptions $forceUpdateYouTubeWebhookSubscription,
        private ForceUpdateTwitCastingWebhookSubscriptions $forceUpdateTwitCastingWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        // アプリケーション層の更新処理を呼び出す
        $this->jobLock->runExclusive(
            JobLockName::UpdateYouTubeWebhooks,
            fn () => $this->forceUpdateYouTubeWebhookSubscription->execute(),
        );
        $this->jobLock->runExclusive(
            JobLockName::UpdateTwitCastingWebhooks,
            fn () => $this->forceUpdateTwitCastingWebhookSubscription->execute(),
        );

        return 0;
    }
}
