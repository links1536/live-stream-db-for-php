<?php

declare(strict_types=1);

namespace App\Domain\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use DateTimeImmutable;

interface PlatformWebhookSubscriptionRepositoryInterface
{
    public function find(
        PlatformId $platformId,
        string $platformUserId,
    ): ?PlatformWebhookSubscription;

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllByPlatformId(PlatformId $platformId): array;

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllByExpired(PlatformId $platformId, DateTimeImmutable $datetime): array;

    /**
     * @return string[]
     */
    public function findPlatformUserIdsBySubscriptionRequired(PlatformId $platformId, ?DateTimeImmutable $datetime): array;

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAll(): array;

    public function save(PlatformWebhookSubscription $subscription): void;

    public function delete(PlatformWebhookSubscription $subscription): void;
}
