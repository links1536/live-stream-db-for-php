<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\YouTube;

use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class YouTubeWebhookConfigTest extends TestCase
{
    public function testReturnsConfiguredValues(): void
    {
        $config = new YouTubeWebhookConfig(
            'https://hub.example.com/subscribe',
            'https://example.com/webhooks/youtube',
            86400,
            3600,
            'verify-token',
            'secret',
        );

        self::assertSame('https://hub.example.com/subscribe', $config->getHubUrl());
        self::assertSame('https://example.com/webhooks/youtube', $config->getCallbackUrl());
        self::assertSame(86400, $config->getLeaseSeconds());
        self::assertSame(3600, $config->getRenewBeforeSeconds());
        self::assertSame('verify-token', $config->getVerifyToken());
        self::assertSame('secret', $config->getSecret());
    }

    public static function invalidConfigurations(): array
    {
        return [
            'Hub URLが空' => ['', 'https://example.com', 1, 0, 'Hub URL is empty'],
            'コールバックURLが空' => ['https://hub.example.com', '', 1, 0, 'callback URL is empty'],
            'リース時間が0' => ['https://hub.example.com', 'https://example.com', 0, 0, 'lease seconds must be greater than 0'],
            '更新猶予が負' => ['https://hub.example.com', 'https://example.com', 1, -1, 'renew before seconds must be 0 or greater'],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(
        string $hubUrl,
        string $callbackUrl,
        int $leaseSeconds,
        int $renewBeforeSeconds,
        string $message,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new YouTubeWebhookConfig($hubUrl, $callbackUrl, $leaseSeconds, $renewBeforeSeconds, null, null);
    }
}
