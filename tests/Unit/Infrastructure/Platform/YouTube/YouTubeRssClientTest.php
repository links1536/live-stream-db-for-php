<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\YouTube;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\YouTube\YouTubeRssClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class YouTubeRssClientTest extends TestCase
{
    public function testFindsUniqueIdsFromNamespacedFeed(): void
    {
        $body = '<feed xmlns="http://www.w3.org/2005/Atom"'
            . ' xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . '<yt:channelId>channel</yt:channelId>';
        $entry = '<entry><yt:videoId>video</yt:videoId><yt:channelId>channel</yt:channelId></entry>';
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::once())->method('get')->with(
            'https://www.youtube.com/feeds/videos.xml?channel_id=channel',
            ['Accept: application/atom+xml'],
        )->willReturn(new HttpResponse(200, $body . $entry . $entry . '</feed>'));
        self::assertSame(['video'], (new YouTubeRssClient($http))->findVideoIdsByChannelId('channel'));
    }

    public function testAcceptsFeedChannelIdWithoutUcPrefix(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('get')->willReturn(new HttpResponse(
            200,
            '<feed xmlns="http://www.w3.org/2005/Atom"'
                . ' xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
                . '<yt:channelId>xvlgkpP5z98LsRudHN_Ucg</yt:channelId>'
                . '<entry><yt:videoId>Tyjk2-nRZo0</yt:videoId>'
                . '<yt:channelId>UCxvlgkpP5z98LsRudHN_Ucg</yt:channelId></entry></feed>',
        ));
        self::assertSame(
            ['Tyjk2-nRZo0'],
            (new YouTubeRssClient($http))->findVideoIdsByChannelId('UCxvlgkpP5z98LsRudHN_Ucg'),
        );
    }

    public function testRejectsEntryFromDifferentChannel(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('get')->willReturn(new HttpResponse(
            200,
            '<feed xmlns="http://www.w3.org/2005/Atom"'
                . ' xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
                . '<yt:channelId>xvlgkpP5z98LsRudHN_Ucg</yt:channelId>'
                . '<entry><yt:videoId>video</yt:videoId><yt:channelId>other</yt:channelId></entry></feed>',
        ));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('YouTube RSS の動画情報が不正です');
        (new YouTubeRssClient($http))->findVideoIdsByChannelId('UCxvlgkpP5z98LsRudHN_Ucg');
    }

    public function testRejectsInvalidResponses(): void
    {
        $bodies = [
            '<broken',
            '<html/>',
            '<feed xmlns="http://www.w3.org/2005/Atom"/>',
            '<feed xmlns="http://www.w3.org/2005/Atom"'
                . ' xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
                . '<yt:channelId>other</yt:channelId></feed>',
        ];
        foreach ($bodies as $body) {
            $http = $this->createMock(HttpClientInterface::class);
            $http->method('get')->willReturn(new HttpResponse(200, $body));
            try {
                (new YouTubeRssClient($http))->findVideoIdsByChannelId('channel');
                self::fail('不正な RSS は失敗として扱う必要があります');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAcceptsEmptyFeed(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('get')->willReturn(new HttpResponse(
            200,
            '<feed xmlns="http://www.w3.org/2005/Atom"'
                . ' xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
                . '<yt:channelId>channel</yt:channelId></feed>',
        ));
        self::assertSame([], (new YouTubeRssClient($http))->findVideoIdsByChannelId('channel'));
    }

    public function testRejectsHttpFailure(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('get')->willReturn(new HttpResponse(503, 'unavailable'));
        $this->expectException(RuntimeException::class);
        (new YouTubeRssClient($http))->findVideoIdsByChannelId('channel');
    }
}
