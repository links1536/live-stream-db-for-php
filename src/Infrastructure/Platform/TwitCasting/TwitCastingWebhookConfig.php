<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use InvalidArgumentException;

final class TwitCastingWebhookConfig
{
    public function __construct(
        private string $apiBaseUrl,
        private ?string $signature,
    ) {
        if ($this->apiBaseUrl === '') {
            throw new InvalidArgumentException('TwitCasting Webhook API base URL is empty');
        }
    }

    public function getApiBaseUrl(): string
    {
        return rtrim($this->apiBaseUrl, '/');
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }
}
