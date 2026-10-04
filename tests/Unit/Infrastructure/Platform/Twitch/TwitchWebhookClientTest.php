<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\Twitch;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\Twitch\TwitchAccessTokenProvider;
use App\Infrastructure\Platform\Twitch\TwitchApiRequestExecutor;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClient;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Infrastructure\Platform\Twitch\TwitchWebhookType;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TwitchWebhookClientTest extends TestCase
{
    public function testRegistersEventSubSubscriptionsForEachEvent(): void
    {
        $requestCount = 0;
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::exactly(3))
            ->method('post')
            ->willReturnCallback(static function (string $url, string $body, array $headers) use (&$requestCount): HttpResponse {
                if ($requestCount === 0) {
                    self::assertSame('https://id.twitch.tv/oauth2/token', $url);
                    $requestCount++;

                    return new HttpResponse(
                        200,
                        '{"access_token":"access-token","expires_in":3600,"token_type":"bearer"}',
                    );
                }

                self::assertSame('https://api.twitch.tv/helix/eventsub/subscriptions', $url);
                self::assertSame([
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'Client-Id: client-id',
                    'Authorization: Bearer access-token',
                ], $headers);

                $parameters = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame('1', $parameters['version']);
                self::assertSame(['broadcaster_user_id' => 'user-1'], $parameters['condition']);
                self::assertSame([
                    'method' => 'webhook',
                    'callback' => 'https://example.com/api/webhooks/twitch',
                    'secret' => 'eventsub-secret',
                ], $parameters['transport']);
                self::assertSame(
                    $requestCount === 1 ? 'stream.online' : 'stream.offline',
                    $parameters['type'],
                );
                $requestCount++;

                return new HttpResponse(202, '{"data":[{"id":"subscription-id"}]}');
            });

        $provider = new TwitchAccessTokenProvider(
            'client-id',
            'client-secret',
            $httpClient,
            new NullLogger(),
        );
        $requestExecutor = new TwitchApiRequestExecutor(
            $provider,
            $httpClient,
            new NullLogger(),
        );
        $client = new TwitchWebhookClient(
            new TwitchWebhookConfig(
                'https://example.com/api/webhooks/twitch',
                'eventsub-secret',
            ),
            $requestExecutor,
            new NullLogger(),
        );

        $client->registerWebhook(
            'user-1',
            [
                TwitchWebhookType::LiveStart,
                TwitchWebhookType::LiveEnd,
            ],
        );
    }
}
