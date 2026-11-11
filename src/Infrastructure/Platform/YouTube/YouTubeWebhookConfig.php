<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use InvalidArgumentException;

final class YouTubeWebhookConfig
{
    public function __construct(
        private string $hubUrl,
        private string $callbackUrl,
        private int $leaseSeconds,
        private int $renewBeforeSeconds,
        private ?string $verifyToken,
        private ?string $secret,
    ) {
        if ($this->hubUrl === '') {
            throw new InvalidArgumentException('YouTube WebSub Hub URL is empty');
        }

        if ($this->callbackUrl === '') {
            throw new InvalidArgumentException('YouTube Webhook callback URL is empty');
        }

        if ($this->leaseSeconds <= 0) {
            throw new InvalidArgumentException('YouTube Webhook lease seconds must be greater than 0');
        }

        if ($this->renewBeforeSeconds < 0) {
            throw new InvalidArgumentException('YouTube Webhook renew before seconds must be 0 or greater');
        }

        // Verify Token と Secret はオプション
    }

    public function getHubUrl(): string
    {
        return $this->hubUrl;
    }

    public function getCallbackUrl(): string
    {
        return $this->callbackUrl;
    }

    public function getLeaseSeconds(): int
    {
        return $this->leaseSeconds;
    }

    public function getRenewBeforeSeconds(): int
    {
        return $this->renewBeforeSeconds;
    }

    public function getVerifyToken(): ?string
    {
        return $this->verifyToken;
    }

    public function getSecret(): ?string
    {
        return $this->secret;
    }
}
