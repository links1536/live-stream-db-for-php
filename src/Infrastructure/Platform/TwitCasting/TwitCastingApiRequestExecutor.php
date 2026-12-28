<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Logging\ContextLogger;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class TwitCastingApiRequestExecutor
{
    private const string BASE_URL = 'https://apiv2.twitcasting.tv';

    private const int RATE_LIMIT_ERROR_CODE = 2000;

    private const int NOT_FOUND_ERROR_CODE = 404;

    private const int MAX_RATE_LIMIT_RETRIES = 2;

    private LoggerInterface $logger;

    public function __construct(
        private TwitCastingAccessTokenProvider $accessTokenProvider,
        private HttpClientInterface $httpClient,
        LoggerInterface $logger,
        private TwitCastingRateLimiter $rateLimiter = new TwitCastingRateLimiter(),
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitcasting',
                'operation' => 'twitcasting-api',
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

        foreach ($parameters as $name => $value) {
            if (str_ends_with($name, '[]') && is_array($value)) {
                foreach ($value as $item) {
                    $queryParts[] = rawurlencode($name) . '=' . rawurlencode((string)$item);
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
            'X-Api-Version: 2.0',
            'Authorization: ' . $this->accessTokenProvider->getAuthorization(),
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
        $retryCount = 0;

        while (true) {
            $this->waitForRateLimit($path, $this->rateLimiter->getWaitSeconds());

            try {
                return $this->executeOnce($path, $request);
            } catch (TwitCastingRateLimitException $e) {
                if ($retryCount >= self::MAX_RATE_LIMIT_RETRIES) {
                    throw $e;
                }

                $retryCount++;
                $this->waitForRateLimit($path, $this->rateLimiter->getRetryWaitSeconds());
            }
        }
    }

    private function waitForRateLimit(string $path, int $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }

        $this->logger->info(
            '[TwitCasting API] レートリミットのリセットまで待機',
            ['path' => $path, 'waitSeconds' => $seconds],
        );
        $this->rateLimiter->wait($seconds);
    }

    /**
     * @param callable(): HttpResponse $request
     * @return array<string, mixed>
     */
    private function executeOnce(string $path, callable $request): array
    {
        $startedAt = hrtime(true);
        $this->logger->debug('[TwitCasting API] リクエスト開始', ['path' => $path]);

        try {
            $httpResponse = $request();
        } catch (Throwable $e) {
            $this->logger->warning(
                '[TwitCasting API] リクエスト失敗',
                [
                    'path' => $path,
                    'durationMs' => (hrtime(true) - $startedAt) / 1_000_000,
                    'errorMessage' => $e->getMessage(),
                ],
            );

            throw new RuntimeException(
                sprintf('TwitCasting APIへのリクエストに失敗しました: %s', $e->getMessage()),
                previous: $e,
            );
        }

        $this->rateLimiter->update($httpResponse);

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $this->logger->debug(
            '[TwitCasting API] レスポンス受信',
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
                '[TwitCasting API] JSON以外のレスポンスを受信',
                ['path' => $path, 'statusCode' => $statusCode],
            );

            throw new RuntimeException('TwitCasting APIのレスポンスをJSONとして解析できませんでした', previous: $e);
        }

        if (!is_array($response)) {
            $this->logger->warning(
                '[TwitCasting API] レスポンス形式が不正',
                ['path' => $path, 'statusCode' => $statusCode],
            );

            throw new RuntimeException('TwitCasting APIから不正なレスポンスが返されました');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $errorCode = $response['error']['code'] ?? 'Unknown Code';
            $errorMessage = $response['error']['message'] ?? 'Unknown error';
            $this->logger->warning(
                '[TwitCasting API] エラーレスポンスを受信',
                [
                    'path' => $path,
                    'statusCode' => $statusCode,
                    'errorCode' => $errorCode,
                    'errorMessage' => $errorMessage,
                ],
            );

            $message = sprintf(
                'TwitCasting APIからエラーが返されました HTTP %d: (%s) %s',
                $statusCode,
                $errorCode,
                $errorMessage,
            );

            if ($statusCode === 403 && $errorCode === self::RATE_LIMIT_ERROR_CODE) {
                throw new TwitCastingRateLimitException($message);
            }

            if ($statusCode === 404 && $errorCode === self::NOT_FOUND_ERROR_CODE) {
                throw new TwitCastingNotFoundException($message);
            }

            throw new RuntimeException($message);
        }

        $this->logger->debug(
            '[TwitCasting API] リクエスト成功',
            ['path' => $path, 'statusCode' => $statusCode, 'durationMs' => $durationMs],
        );

        return $response;
    }
}
