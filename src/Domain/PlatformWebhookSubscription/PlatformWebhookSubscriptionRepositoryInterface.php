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
        string $eventType = '',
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
    public function findPlatformUserIdsBySubscriptionRequired(
        PlatformId $platformId,
        ?DateTimeImmutable $datetime,
        string $eventType = '',
    ): array;

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAll(): array;

    public function save(PlatformWebhookSubscription $subscription): void;

    /**
     * @param PlatformWebhookSubscription[] $subscriptions
     */
    public function saveAll(array $subscriptions): void;

    public function delete(PlatformWebhookSubscription $subscription): void;

    /**
     * @param PlatformWebhookSubscription[] $subscriptions
     */
    public function replaceAllByPlatformId(PlatformId $platformId, array $subscriptions): void;
}
