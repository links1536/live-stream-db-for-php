<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\YouTube;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClient;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class YouTubeWebSubClientTest extends TestCase
{
    public function testSubscribesWithConfiguredVerificationValues(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('post')
            ->willReturnCallback(static function (string $url, string $body, array $headers): HttpResponse {
                parse_str($body, $parameters);

                self::assertSame('https://hub.example.com/subscribe', $url);
                self::assertSame('https://example.com/webhook', $parameters['hub_callback']);
                self::assertSame('subscribe', $parameters['hub_mode']);
                self::assertSame('https://www.youtube.com/xml/feeds/videos.xml?channel_id=channel-1', $parameters['hub_topic']);
                self::assertSame('verify-token', $parameters['hub_verify_token']);
                self::assertSame('secret', $parameters['hub_secret']);
                self::assertSame([
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: */*',
                ], $headers);

                return new HttpResponse(202, 'accepted');
            });

        $this->createClient($httpClient)->subscribe('channel-1');
    }

    public function testRejectsNonSuccessResponse(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('post')->willReturn(new HttpResponse(500, 'hub error'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 500: hub error');

        $this->createClient($httpClient)->subscribe('channel-1');
    }

    public function testRejectsTransportFailure(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('post')->willThrowException(new RuntimeException('connection timed out'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('connection timed out');

        $this->createClient($httpClient)->subscribe('channel-1');
    }

    private function createClient(HttpClientInterface $httpClient): YouTubeWebSubClient
    {
        return new YouTubeWebSubClient(
            new YouTubeWebhookConfig(
                'https://hub.example.com/subscribe',
                'https://example.com/webhook',
                86_400,
                3_600,
                'verify-token',
                'secret',
            ),
            $httpClient,
            new NullLogger(),
        );
    }
}
