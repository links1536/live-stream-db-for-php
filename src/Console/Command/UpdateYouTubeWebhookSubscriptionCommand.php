<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\UpdateYouTubeWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;

// App\Console\Command\UpdateYouTubeWebhookSubscriptionCommand
final class UpdateYouTubeWebhookSubscriptionCommand
{
    // ジョブが使用するロック名
    private const string LOCK_NAME = 'update_youtube_websub';

    public function __construct(
        private JobLock $jobLock,
        private UpdateYouTubeWebhookSubscriptions $updateYouTubeWebhookSubscription,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(self::LOCK_NAME)) {
            return 0;
        }

        try {
            // アプリケーション層の更新処理を呼び出す
            $this->updateYouTubeWebhookSubscription->execute();

            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
