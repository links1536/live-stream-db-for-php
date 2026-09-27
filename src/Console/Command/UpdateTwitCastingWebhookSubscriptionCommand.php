<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\UpdateTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;

// App\Console\Command\UpdateTwitCastingWebhookSubscriptionCommand
final class UpdateTwitCastingWebhookSubscriptionCommand
{
    // ジョブが使用するロック名
    private const string LOCK_NAME = 'update_twitcasting_websub';

    public function __construct(
        private JobLock $jobLock,
        private UpdateTwitCastingWebhookSubscriptions $updateTwitCastingWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->updateTwitCastingWebhookSubscription->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
