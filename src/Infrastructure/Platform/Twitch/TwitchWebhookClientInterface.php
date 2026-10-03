<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

interface TwitchWebhookClientInterface
{
    /**
     * @param TwitchWebhookType[] $events
     */
    public function registerWebhook(string $userId, array $events): void;
}
