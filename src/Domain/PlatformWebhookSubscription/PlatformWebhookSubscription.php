<?php

declare(strict_types=1);

namespace App\Domain\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use DateTimeImmutable;

final class PlatformWebhookSubscription
{
    public function __construct(
        private PlatformId $platformId,
        private string $platformUserId,
        private ?DateTimeImmutable $expiresAt,
        private string $eventType = '',
    ) {
    }

    public function getPlatformId(): PlatformId
    {
        return $this->platformId;
    }

    public function getPlatformUserId(): string
    {
        return $this->platformUserId;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }
}
