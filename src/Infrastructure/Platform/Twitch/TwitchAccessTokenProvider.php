<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use App\Infrastructure\Http\HttpClientInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use JsonException;
use RuntimeException;
use Throwable;

final class TwitchAccessTokenProvider
{
    private const string TOKEN_URL = 'https://id.twitch.tv/oauth2/token';

    private ?string $accessToken = null;

    private ?DateTimeImmutable $expiresAt = null;

    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
    ) {
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getAccessToken(): string
    {
        $this->refreshAccessToken();

        if ($this->accessToken === null) {
            throw new RuntimeException('Twitchアクセストークンを取得できませんでした');
        }

        return $this->accessToken;
    }

    public function invalidateAccessToken(): void
    {
        $this->accessToken = null;
        $this->expiresAt = null;
    }

    private function refreshAccessToken(): void
    {
        $now = new DateTimeImmutable();
        if ($this->accessToken !== null && $this->expiresAt !== null && $now < $this->expiresAt) {
            return;
        }

        try {
            $httpResponse = $this->httpClient->post(
                self::TOKEN_URL,
                http_build_query(
                    [
                        'client_id' => $this->clientId,
                        'client_secret' => $this->clientSecret,
                        'grant_type' => 'client_credentials',
                    ],
                    '',
                    '&',
                    PHP_QUERY_RFC3986,
                ),
                [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ],
            );
        } catch (Throwable $e) {
            $this->logger->warning(
                '[Twitch OAuth] アクセストークンの取得に失敗',
                ['errorMessage' => $e->getMessage()],
            );

            throw new RuntimeException('Twitchアクセストークンの取得に失敗しました', previous: $e);
        }

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();

        if ($statusCode < 200 || $statusCode >= 300) {
            $this->logger->warning(
                '[Twitch OAuth] アクセストークンの取得に失敗',
                ['statusCode' => $statusCode],
            );

            throw new RuntimeException(
                sprintf('Twitchアクセストークンの取得に失敗しました: HTTP %d', $statusCode),
            );
        }

        try {
            $response = json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->logger->warning(
                '[Twitch OAuth] JSON以外のレスポンスを受信',
                ['statusCode' => $statusCode],
            );

            throw new RuntimeException('TwitchアクセストークンのレスポンスをJSONとして解析できませんでした', previous: $e);
        }

        if (!is_array($response)) {
            throw new RuntimeException('Twitchアクセストークンのレスポンス形式が不正です');
        }

        $accessToken = $response['access_token'] ?? null;
        $expiresIn = $response['expires_in'] ?? null;
        $tokenType = $response['token_type'] ?? null;

        if (
            !is_string($accessToken) || $accessToken === ''
            || !is_int($expiresIn) || $expiresIn <= 0
            || !is_string($tokenType) || strtolower($tokenType) !== 'bearer'
        ) {
            throw new RuntimeException('Twitchアクセストークンのレスポンス形式が不正です');
        }

        $this->accessToken = $accessToken;
        $this->expiresAt = $now->modify(sprintf('+%d seconds', $expiresIn));
    }
}
