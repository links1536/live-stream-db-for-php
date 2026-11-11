<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

interface TwitchWebhookClientInterface
{
    /**
     * @return \App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription[]
     */
    public function findAllSubscriptions(): array;

    /**
     * @param TwitchWebhookType[] $events
     */
    public function registerWebhook(string $userId, array $events): void;
}
