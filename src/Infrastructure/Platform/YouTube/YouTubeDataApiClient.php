<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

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

    private LoggerInterface $logger;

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

        return YouTubeDataApiResponseMapper::mapToChannel($items[0]);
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
            $channel =  YouTubeDataApiResponseMapper::mapToChannel($item);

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
            $video =  YouTubeDataApiResponseMapper::mapToVideo($item);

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
}
