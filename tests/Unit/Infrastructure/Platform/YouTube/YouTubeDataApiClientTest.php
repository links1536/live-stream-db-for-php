<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\YouTube;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class YouTubeDataApiClientTest extends TestCase
{
    public function testFindsVideoAndBuildsExpectedRequest(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('get')
            ->willReturnCallback(static function (string $url, array $headers): HttpResponse {
                parse_str((string)parse_url($url, PHP_URL_QUERY), $parameters);

                self::assertSame('https://www.googleapis.com/youtube/v3/videos', strtok($url, '?'));
                self::assertSame('snippet,status,liveStreamingDetails', $parameters['part']);
                self::assertSame('video-1', $parameters['id']);
                self::assertSame('test-api-key', $parameters['key']);
                self::assertSame(['Accept: application/json'], $headers);

                return new HttpResponse(200, json_encode([
                    'items' => [[
                        'id' => 'video-1',
                        'snippet' => [
                            'channelId' => 'channel-1',
                            'title' => '動画タイトル',
                            'publishedAt' => '2026-01-01T00:00:00Z',
                            'thumbnails' => [
                                'high' => ['url' => 'https://example.com/thumbnail.jpg'],
                            ],
                        ],
                        'status' => ['privacyStatus' => 'public'],
                        'liveStreamingDetails' => [
                            'scheduledStartTime' => '2026-01-02T00:00:00Z',
                        ],
                    ]],
                ], JSON_THROW_ON_ERROR));
            });

        $videos = $this->createClient($httpClient)->findVideosByIds(['video-1']);

        self::assertArrayHasKey('video-1', $videos);
        self::assertSame('channel-1', $videos['video-1']->getChannelId());
        self::assertSame('動画タイトル', $videos['video-1']->getTitle());
        self::assertSame('https://example.com/thumbnail.jpg', $videos['video-1']->getThumbnailUrl());
        self::assertSame('public', $videos['video-1']->getPrivacyStatus());
        self::assertSame('2026-01-02 00:00:00', $videos['video-1']->getScheduledStartAt()?->format('Y-m-d H:i:s'));
    }

    public function testReturnsNullWhenHandleDoesNotMatchAnyChannel(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('get')
            ->willReturn(new HttpResponse(200, '{"items":[]}'));

        self::assertNull($this->createClient($httpClient)->findChannelByHandle('@missing'));
    }

    public function testRejectsErrorResponse(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('get')
            ->willReturn(new HttpResponse(403, '{"error":{"message":"API key not valid"}}'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 403: API key not valid');

        $this->createClient($httpClient)->findChannelsByIds(['channel-1']);
    }

    public function testRejectsInvalidJsonResponse(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('get')->willReturn(new HttpResponse(200, '<html>error</html>'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('JSONとして解析できませんでした');

        $this->createClient($httpClient)->findChannelsByIds(['channel-1']);
    }

    public function testRejectsTransportFailure(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('get')->willThrowException(new RuntimeException('connection timed out'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('connection timed out');

        $this->createClient($httpClient)->findChannelsByIds(['channel-1']);
    }

    public function testDoesNotRequestApiForEmptyIds(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::never())->method('get');
        $client = $this->createClient($httpClient);

        self::assertSame([], $client->findChannelsByIds([]));
        self::assertSame([], $client->findVideosByIds([]));
    }

    private function createClient(HttpClientInterface $httpClient): YouTubeDataApiClient
    {
        return new YouTubeDataApiClient('test-api-key', $httpClient, new NullLogger());
    }
}
