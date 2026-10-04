<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\Twitch;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\Twitch\TwitchAccessTokenProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class TwitchAccessTokenProviderTest extends TestCase
{
    public function testRequestsAndCachesAppAccessToken(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('post')
            ->willReturnCallback(static function (string $url, string $body, array $headers): HttpResponse {
                parse_str($body, $parameters);

                self::assertSame('https://id.twitch.tv/oauth2/token', $url);
                self::assertSame('client-id', $parameters['client_id']);
                self::assertSame('client-secret', $parameters['client_secret']);
                self::assertSame('client_credentials', $parameters['grant_type']);
                self::assertSame([
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ], $headers);

                return new HttpResponse(
                    200,
                    '{"access_token":"access-token","expires_in":3600,"token_type":"bearer"}',
                );
            });

        $provider = $this->createProvider($httpClient);

        self::assertSame('client-id', $provider->getClientId());
        self::assertSame('access-token', $provider->getAccessToken());
        self::assertSame('access-token', $provider->getAccessToken());
    }

    public function testRequestsNewTokenAfterInvalidation(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::exactly(2))
            ->method('post')
            ->willReturnOnConsecutiveCalls(
                new HttpResponse(200, '{"access_token":"first-token","expires_in":3600,"token_type":"bearer"}'),
                new HttpResponse(200, '{"access_token":"second-token","expires_in":3600,"token_type":"bearer"}'),
            );

        $provider = $this->createProvider($httpClient);

        self::assertSame('first-token', $provider->getAccessToken());
        $provider->invalidateAccessToken();
        self::assertSame('second-token', $provider->getAccessToken());
    }

    public function testRejectsNonSuccessTokenResponse(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('post')->willReturn(new HttpResponse(400, '{"message":"invalid client"}'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 400');

        $this->createProvider($httpClient)->getAccessToken();
    }

    public function testRejectsMalformedTokenResponse(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('post')->willReturn(new HttpResponse(200, '{"access_token":"access-token"}'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('レスポンス形式が不正');

        $this->createProvider($httpClient)->getAccessToken();
    }

    private function createProvider(HttpClientInterface $httpClient): TwitchAccessTokenProvider
    {
        return new TwitchAccessTokenProvider(
            'client-id',
            'client-secret',
            $httpClient,
            new NullLogger(),
        );
    }
}
