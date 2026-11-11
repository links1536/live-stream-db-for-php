<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

interface TwitCastingWebhookClientInterface
{
    /**
     * @return \App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription[]
     */
    public function findAllSubscriptions(): array;

    /**
     * @param TwitCastingWebhookType[] $events
     */
    public function registerWebhook(string $userId, array $events): void;

    /**
     * @param TwitCastingWebhookType[] $events
     */
    public function unregisterWebhook(string $userId, array $events): void;
}
