<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use InvalidArgumentException;

final class TwitchWebhookConfig
{
    public function __construct(
        private string $callbackUrl,
        private string $secret,
    ) {
        if (
            filter_var($this->callbackUrl, FILTER_VALIDATE_URL) === false
            || str_starts_with($this->callbackUrl, 'https://') === false
        ) {
            throw new InvalidArgumentException('Twitch EventSub callback URL must use HTTPS');
        }

        if (preg_match('/^[\x20-\x7E]{10,100}$/', $this->secret) !== 1) {
            throw new InvalidArgumentException('Twitch EventSub secret must be an ASCII string between 10 and 100 characters');
        }
    }

    public function getCallbackUrl(): string
    {
        return $this->callbackUrl;
    }

    public function getSecret(): string
    {
        return $this->secret;
    }
}
