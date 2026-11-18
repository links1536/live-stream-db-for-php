<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Application\PlatformWebhookSubscription\DeleteExpiredTwitchWebhookMessages;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;

final class DeleteExpiredTwitchWebhookMessagesCommand
{
    public function __construct(
        private JobLock $jobLock,
        private DeleteExpiredTwitchWebhookMessages $deleteExpiredTwitchWebhookMessages,
    ) {
    }

    public function execute(): int
    {
        if (!$this->jobLock->acquire(JobLockName::DeleteTwitchWebhookMessages)) {
            return 0;
        }
        try {
            $this->deleteExpiredTwitchWebhookMessages->execute();
            return 0;
        } finally {
            $this->jobLock->release();
        }
    }
}
