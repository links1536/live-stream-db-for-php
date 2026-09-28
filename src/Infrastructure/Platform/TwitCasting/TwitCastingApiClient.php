<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use DateTimeImmutable;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitCastingApiClient implements TwitCastingApiClientInterface
{
    private const string BASE_URL = 'https://apiv2.twitcasting.tv';

    public function __construct(
        private TwitCastingAccessTokenProvider $accessTokenProvider,
        private HttpClientInterface $httpClient,
        LoggerInterface $logger,
        private TwitCastingApiRequestExecutor $requestExecutor,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitcasting',
                'operation' => 'twitcasting-api',
            ],
        );
    }

    private LoggerInterface $logger;

    public function findUserByUserId(string $userId): ?TwitCastingUser
    {
        return $this->findUserById($userId);
    }

    public function findUserByScreenId(string $screenId): ?TwitCastingUser
    {
        return $this->findUserById($screenId);
    }

    private function findUserById(string $id): ?TwitCastingUser
    {
        $response = $this->requestExecutor->get(
            '/users/' . rawurlencode($id),
        );

        $user = $response["user"] ?? null;

        if ($user === null) {
            return null;
        }

        return TwitCastingApiResponseMapper::mapToUser($user);
    }

    public function findVideoById(string $videoId): ?TwitCastingMovie
    {
        $response = $this->requestExecutor->get(
            '/movies/' . $videoId,
        );

        $movie = $response["movie"] ?? null;

        if ($movie === null) {
            return null;
        }

        return TwitCastingApiResponseMapper::mapToMovie($movie);
    }

    /**
     * @return TwitCastingMovie[]
     */
    public function findVideosByUserId(string $userId): array
    {
        $response = $this->requestExecutor->get(
            '/users/' . rawurlencode($userId) . '/movies',
        );

        $movies = $response["movies"] ?? null;

        if (!is_array($movies)) {
            throw new RuntimeException(
                'TwitCasting動画一覧のレスポンス形式が不正です'
            );
        }

        return array_map(
            fn (array $movie): TwitCastingMovie => TwitCastingApiResponseMapper::mapToMovie($movie),
            $movies,
        );
    }
}
