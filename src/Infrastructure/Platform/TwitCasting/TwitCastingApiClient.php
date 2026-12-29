<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitCastingApiClient implements TwitCastingApiClientInterface
{
    public function __construct(
        private TwitCastingApiRequestExecutor $requestExecutor,
    ) {
    }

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
        try {
            $response = $this->requestExecutor->get(
                '/movies/' . $videoId,
            );
        } catch (TwitCastingNotFoundException) {
            return null;
        }

        $movie = $response["movie"] ?? null;

        // 呼び出し側はnullの動画を削除するため、不正なレスポンスを404と混同しない
        if (!is_array($movie)) {
            throw new RuntimeException(
                'TwitCasting動画情報のレスポンス形式が不正です',
            );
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
