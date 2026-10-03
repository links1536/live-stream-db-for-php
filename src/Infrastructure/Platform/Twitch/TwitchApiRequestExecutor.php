<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Logging\ContextLogger;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class TwitchApiRequestExecutor
{
    private const string BASE_URL = 'https://api.twitch.tv/helix';

    private LoggerInterface $logger;

    public function __construct(
        private TwitchAccessTokenProvider $accessTokenProvider,
        private HttpClientInterface $httpClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'Twitch',
                'operation' => 'Twitch-api',
            ],
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public function get(string $path, array $parameters = [], ?string $apiBaseUrl = null): array
    {
        $url = $this->createUrl($path, $parameters, $apiBaseUrl);

        return $this->execute(
            $path,
            fn (): HttpResponse => $this->httpClient->get($url, $this->createHeaders()),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public function post(string $path, array $parameters, ?string $apiBaseUrl = null): array
    {
        $url = $this->createUrl($path, [], $apiBaseUrl);

        return $this->execute(
            $path,
            fn (): HttpResponse => $this->httpClient->post(
                $url,
                json_encode($parameters, JSON_THROW_ON_ERROR),
                $this->createHeaders('Content-Type: application/json'),
            ),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public function delete(string $path, array $parameters = [], ?string $apiBaseUrl = null): array
    {
        $url = $this->createUrl($path, $parameters, $apiBaseUrl);

        return $this->execute(
            $path,
            fn (): HttpResponse => $this->httpClient->delete($url, $this->createHeaders()),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function createUrl(string $path, array $parameters, ?string $apiBaseUrl): string
    {
        $url = rtrim($apiBaseUrl ?? self::BASE_URL, '/') . $path;

        if ($parameters !== []) {
            $url .= '?' . $this->buildQuery($parameters);
        }

        return $url;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function buildQuery(array $parameters): string
    {
        $queryParts = [];

        // 配列が渡されたときは api?login=xxxx&login=yyyy&login=zzzz といった形で組み立てる
        foreach ($parameters as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $queryParts[] = rawurlencode($name) . '=' . rawurlencode((string) $item);
                }

                continue;
            }

            $queryParts[] = http_build_query([$name => $value], '', '&', PHP_QUERY_RFC3986);
        }

        return implode('&', $queryParts);
    }

    /**
     * @return string[]
     */
    private function createHeaders(?string $contentType = null): array
    {
        $headers = [
            'Accept: application/json',
            'Client-Id: ' . $this->accessTokenProvider->getClientId(),
            'Authorization: Bearer ' . $this->accessTokenProvider->getAccessToken(),
        ];

        if ($contentType !== null) {
            array_unshift($headers, $contentType);
        }

        return $headers;
    }

    /**
     * @param callable(): HttpResponse $request
     * @return array<string, mixed>
     */
    private function execute(string $path, callable $request): array
    {
        $startedAt = hrtime(true);
        $this->logger->debug('[Twitch API] リクエスト開始', ['path' => $path]);

        try {
            $httpResponse = $request();
        } catch (Throwable $e) {
            $this->logger->warning(
                '[Twitch API] リクエスト失敗',
                [
                    'path' => $path,
                    'durationMs' => (hrtime(true) - $startedAt) / 1_000_000,
                    'errorMessage' => $e->getMessage(),
                ],
            );

            throw new RuntimeException(
                sprintf('Twitch APIへのリクエストに失敗しました: %s', $e->getMessage()),
                previous: $e,
            );
        }

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $this->logger->debug(
            '[Twitch API] レスポンス受信',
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
                '[Twitch API] JSON以外のレスポンスを受信',
                ['path' => $path, 'statusCode' => $statusCode],
            );

            throw new RuntimeException('Twitch APIのレスポンスをJSONとして解析できませんでした', previous: $e);
        }

        if (!is_array($response)) {
            $this->logger->warning(
                '[Twitch API] レスポンス形式が不正',
                ['path' => $path, 'statusCode' => $statusCode],
            );

            throw new RuntimeException('Twitch APIから不正なレスポンスが返されました');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $errorCode = $response['error']['code'] ?? 'Unknown Code';
            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $this->logger->warning(
                '[Twitch API] エラーレスポンスを受信',
                [
                    'path' => $path,
                    'statusCode' => $statusCode,
                    'errorCode' => $errorCode,
                    'errorMessage' => $errorMessage,
                ],
            );

            throw new RuntimeException(
                sprintf('Twitch APIからエラーが返されました HTTP %d: (%s) %s', $statusCode, $errorCode, $errorMessage),
            );
        }

        $this->logger->debug(
            '[Twitch API] リクエスト成功',
            ['path' => $path, 'statusCode' => $statusCode, 'durationMs' => $durationMs],
        );

        return $response;
    }
}
