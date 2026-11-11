<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TwitCastingWebhookConfigTest extends TestCase
{
    public function testReturnsConfiguredApiBaseUrlWithoutTrailingSlash(): void
    {
        $config = new TwitCastingWebhookConfig(
            'http://dummy.example.test/',
            null,
        );

        self::assertSame('http://dummy.example.test', $config->getApiBaseUrl());
    }

    public function testRejectsEmptyApiBaseUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TwitCasting Webhook API base URL is empty');

        new TwitCastingWebhookConfig('', null);
    }

    public function testReturnsConfiguredSignature(): void
    {
        $config = new TwitCastingWebhookConfig(
            'http://dummy.example.test',
            'signature',
        );

        self::assertSame('signature', $config->getSignature());
    }
}
