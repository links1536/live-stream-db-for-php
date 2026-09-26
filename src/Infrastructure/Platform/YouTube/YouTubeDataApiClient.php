<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use DateTimeImmutable;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class YouTubeDataApiClient implements YouTubeDataApiClientInterface
{
    private const string BASE_URL = 'https://www.googleapis.com/youtube/v3';

    private const int MAX_IDS_PER_REQUEST = 50;

    public function __construct(
        private string $apiKey,
        private HttpClientInterface $httpClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
              'platform' => 'youtube',
               'operation' => 'data-api',
            ],
        );
    }

    private LoggerInterface $logger;
    public function findChannelByHandle(string $handle): ?YouTubeChannel
    {
        $response = $this->get(
            '/channels',
            [
                'part' => 'snippet',
                'forHandle' => $handle,
                'maxResults' => 1,
            ],
        );

        $items = $this->getItems($response);

        if ($items === []) {
            return null;
        }

        return $this->mapToChannel(
            $items[0],
        );
    }

    /**
     * @param string[] $channelIds,
     * @return array<string, YouTubeChannel>
     */
    public function findChannelsByIds(array $channelIds): array
    {
        if ($channelIds === []) {
            return [];
        }

        if (count($channelIds) > self::MAX_IDS_PER_REQUEST) {
            throw new RuntimeException(
                sprintf(
                    'YouTube Data APIへの1リクエストで指定できるチャンネルIDは%d件までです',
                    self::MAX_IDS_PER_REQUEST,
                ),
            );
        }

        $response = $this->get(
            '/channels',
            [
                'part' => 'snippet',
                'id' => implode(',', $channelIds),
                'maxResults' => count($channelIds),
            ],
        );

        $items = $this->getItems($response);

        $channels = [];

        foreach ($items as $item) {
            $channel = $this->mapToChannel($item);

            $channels[$channel->getId()] = $channel;
        }

        return $channels;
    }

    /**
     * @param string[] $videoIds,
     * @return array<string, YouTubeVideo>
     */
    public function findVideosByIds(array $videoIds): array
    {
        if ($videoIds === []) {
            return [];
        }

        if (count($videoIds) > self::MAX_IDS_PER_REQUEST) {
            throw new RuntimeException(
                sprintf(
                    'YouTube Data APIへの1リクエストで指定できる動画IDは%d件までです',
                    self::MAX_IDS_PER_REQUEST,
                ),
            );
        }

        $response = $this->get(
            '/videos',
            [
                'part' => 'snippet,status,liveStreamingDetails',
                'id' => implode(',', $videoIds),
                'maxResults' => count($videoIds),
            ],
        );

        $items = $this->getItems($response);

        $videos = [];

        foreach ($items as $item) {
            $video =  $this->mapToVideo($item);

            $videos[$video->getId()] = $video;
        }

        return $videos;
    }

    /**
     * @param array<string, string | int> $parameters
     * @return array<string, mixed>
     */
    private function get(
        string $path,
        array $parameters,
    ): array {
        $startedAt = hrtime(true);

        $this->logger->debug(
            '[YouTube Data API] リクエスト開始',
            [
              'path' => $path,
            ],
        );

        $parameters['key'] = $this->apiKey;
        $url = self::BASE_URL . $path . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);

        try {
            $httpResponse = $this->httpClient->get(
                $url,
                ['Accept: application/json'],
            );
        } catch (\Throwable $e) {
                  $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

            $this->logger->warning(
                '[YouTube Data API] リクエスト失敗',
                [
                  'path' => $path,
                   'durationMs' => $durationMs,
                   'errorMessage' => $e->getMessage(),
                ],
            );

            throw new RuntimeException(
                sprintf(
                    'YouTube Data APIへのリクエストに失敗しました: %s',
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

        $this->logger->debug(
            '[YouTube Data API] レスポンス受信',
            [
              'path' => $path,
               'statusCode' => $statusCode,
               'durationMs' => $durationMs,
               'responseLength' => strlen($responseBody),
            ],
        );

        try {
            $response = json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
                   $this->logger->warning(
                       '[YouTube Data API] JSON以外のレスポンスを受信',
                       [
                       'path' => $path,
                       'statusCode' => $statusCode,
                       ],
                   );

            throw new RuntimeException('YouTube Data APIのレスポンスをJSONとして解析できませんでした', previous: $e);
        }

        if (!is_array($response)) {
            $this->logger->warning(
                '[YouTube Data API] レスポンス形式が不正',
                [
                  'path' => $path,
                   'statusCode' => $statusCode,
                  ],
            );

               throw new RuntimeException('YouTube Data APIから不正なレスポンスが返されました');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $errorMessage = $response['error']['message'] ?? null;

            if (!is_string($errorMessage)) {
                $errorMessage = 'Unknown error';
            }

            $this->logger->warning(
                '[YouTube Data API] エラーレスポンスを受信',
                [
                  'path' => $path,
                   'statusCode' => $statusCode,
                   'errorMessage' => $errorMessage,
                ],
            );

            throw new RuntimeException(
                sprintf(
                    'YouTube Data APIからエラーが返されました HTTP %d: %s',
                    $statusCode,
                    $errorMessage,
                ),
            );
        }

        $this->logger->debug(
            '[YouTube Data API] リクエスト成功',
            [
              'path' => $path,
               'statusCode' => $statusCode,
               'durationMs' => $durationMs,
            ],
        );

        return $response;
    }

    /**
     * @param array<string, mixed> $response
     * @return array<int, array<string, mixed>>
     */
    private function getItems(array $response): array
    {
        $items = $response['items'] ?? null;

        if (!is_array($items)) {
            throw new RuntimeException(
                'YouTube Data APIのレスポンスにitemsが存在しません',
            );
        }

        $result = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new RuntimeException(
                    'YouTube Data APIのitemsに不正なデータが含まれています',
                );
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function mapToChannel(array $item): YouTubeChannel
    {
        $id = $item['id'] ?? null;
        $snippet = $item['snippet'] ?? null;

        if (
            !is_string($id)
            || !is_array($snippet)
        ) {
            throw new RuntimeException(
                'YouTubeチャンネル情報が不正です',
            );
        }

        $name = $snippet['title'] ?? null;
        $handle = $snippet['customUrl'] ?? null;
        $thumbnails = $snippet['thumbnails'] ?? null;

        if (
            !is_string($name)
            || !is_array($thumbnails)
        ) {
            throw new RuntimeException(
                'YouTubeチャンネルのsnippetが不正です',
            );
        }

        $iconUrl = $this->getThumbnailUrl(
            $thumbnails,
        );

        return new YouTubeChannel(
            id: $id,
            handle: $handle,
            name: $name,
            iconUrl: $iconUrl,
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    private function mapToVideo(array $item): YouTubeVideo
    {
        $id = $item['id'] ?? null;
        $snippet = $item['snippet'] ?? null;
        $status = $item['status'] ?? null;

        $channelId = $snippet['channelId'] ?? null;
        $title = $snippet['title'] ?? null;
        $thumbnails = $snippet['thumbnails'] ?? null;
        $privacyStatus = $status['privacyStatus'] ?? null;
        $publishedAt = $snippet['publishedAt'] ?? null;

        $thumbnailUrl = $this->getThumbnailUrl(
            $thumbnails,
        );

        $liveStreamingDetails =  $item['liveStreamingDetails'] ?? [];
        $scheduledStartAt = $liveStreamingDetails["scheduledStartTime"] ?? null;
        $actualStartAt = $liveStreamingDetails["actualStartTime"] ?? null;
        $actualEndAt = $liveStreamingDetails["actualEndTime"] ?? null;

        return new YouTubeVideo(
            id: $id,
            channelId: $channelId,
            title: $title,
            thumbnailUrl: $thumbnailUrl,
            privacyStatus: $privacyStatus,
            publishedAt: DatabaseDateTime::parseNullable($publishedAt),
            scheduledStartAt: DatabaseDateTime::parseNullable($scheduledStartAt),
            actualStartAt: DatabaseDateTime::parseNullable($actualStartAt),
            actualEndAt: DatabaseDateTime::parseNullable($actualEndAt),
        );
    }

    /**
     * @param array<string, mixed> $thumbnails
     */
    private function getThumbnailUrl(array $thumbnails): string
    {
        foreach (['maxresdefault', 'high', 'medium', 'default'] as $size) {
            $thumbnail = $thumbnails[$size] ?? null;

            if (!is_array($thumbnail)) {
                continue;
            }

            $url = $thumbnail['url'] ?? null;

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        throw new RuntimeException(
            'YouTubeチャンネルのアイコンURLが存在しません',
        );
    }
}
