<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Twitch\ProcessedTwitchWebhookMessageRepositoryInterface;
use DateTimeImmutable;

final class DeleteExpiredTwitchWebhookMessages
{
    public function __construct(private ProcessedTwitchWebhookMessageRepositoryInterface $messages)
    {
    }

    public function execute(): int
    {
        return $this->messages->deleteExpiredBefore(new DateTimeImmutable());
    }
}
