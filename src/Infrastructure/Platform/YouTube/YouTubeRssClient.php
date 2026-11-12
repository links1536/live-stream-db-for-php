<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use App\Infrastructure\Http\HttpClientInterface;
use RuntimeException;

final class YouTubeRssClient implements YouTubeRssClientInterface
{
    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    public function findVideoIdsByChannelId(string $channelId): array
    {
        $response = $this->httpClient->get(
            'https://www.youtube.com/feeds/videos.xml?' . http_build_query(
                ['channel_id' => $channelId],
                '',
                '&',
                PHP_QUERY_RFC3986,
            ),
            ['Accept: application/atom+xml'],
        );
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('YouTube RSS HTTP ' . $response->getStatusCode());
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($response->getBody(), options: LIBXML_NONET);
            if (
                $xml === false || $xml->getName() !== 'feed' || $xml->xpath(
                    'self::*[namespace-uri()="http://www.w3.org/2005/Atom"]',
                ) === []
            ) {
                throw new RuntimeException('YouTube RSS の XML が不正です');
            }
            $xml->registerXPathNamespace('atom', 'http://www.w3.org/2005/Atom');
            $xml->registerXPathNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');
            $channels = $xml->xpath('/atom:feed/yt:channelId');
            if ($channels === false || count($channels) !== 1) {
                throw new RuntimeException('YouTube RSS のチャンネルが一致しません');
            }
            // フィード直下では UC 接頭辞が省略される場合がある。動画の ID は完全一致で検証する。
            $feedChannelId = trim((string)$channels[0]);
            $matchesWithoutPrefix = preg_match('/^UC[A-Za-z0-9_-]{22}$/D', $channelId) === 1
                && $feedChannelId === substr($channelId, 2);
            if ($feedChannelId !== $channelId && !$matchesWithoutPrefix) {
                throw new RuntimeException('YouTube RSS のチャンネルが一致しません');
            }

            $ids = [];
            foreach ($xml->xpath('/atom:feed/atom:entry') ?: [] as $entry) {
                $youtube = $entry->children('http://www.youtube.com/xml/schemas/2015');
                $id = trim((string)$youtube->videoId);
                if ($id === '' || (string)$youtube->channelId !== $channelId) {
                    throw new RuntimeException('YouTube RSS の動画情報が不正です');
                }
                $ids[] = $id;
            }
            return array_values(array_unique($ids));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
