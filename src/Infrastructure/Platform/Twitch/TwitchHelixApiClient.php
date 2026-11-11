<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitchHelixApiClient implements TwitchHelixApiClientInterface
{
    public function __construct(
        private TwitchApiRequestExecutor $requestExecutor,
    ) {
    }

    /**
     * @param string[] $userLogins
     * @return array<string, TwitchUser>
     */
    public function findUsersByUserLogins(array $userLogins): array
    {
        // https://dev.twitch.tv/docs/api/reference#get-users
        $response = $this->requestExecutor->get(
            '/users',
            [
                'login' => $userLogins
            ],
        );

        $users = $response["data"] ?? null;

        if ($users === null) {
            return [];
        }

        return array_map(
            fn (array $user): TwitchUser => TwitchApiResponseMapper::mapToUser($user),
            $users,
        );
    }

    /**
     * @param string[] $userIds
     * @return array<string, TwitchStream>
     */
    public function findStreamsByUserIds(array $userIds): array
    {
        // https://dev.twitch.tv/docs/api/reference#get-streams
        $response = $this->requestExecutor->get(
            '/streams',
            [
                'user_id' => $userIds
            ],
        );

        $items = $response["data"] ?? null;

        if ($items === null || $items == []) {
            return [];
        }

        return array_map(
            fn (array $user): TwitchStream => TwitchApiResponseMapper::mapToStream($user),
            $items,
        );
    }

    /**
     * @param string[] $videoIds
     * @return TwitchVideo[]
     */
    public function findVideosById(array $videoIds): array
    {
        // https://dev.twitch.tv/docs/api/reference#get-videos
        $response = $this->requestExecutor->get(
            '/videos',
            [
                'id' => $videoIds,
            ]
        );

        $items = $response["data"] ?? null;

        if (!is_array($items)) {
            throw new RuntimeException(
                'Twitch動画一覧のレスポンス形式が不正です'
            );
        }

        return array_map(
            fn (array $movie): TwitchVideo => TwitchApiResponseMapper::mapToVideo($movie),
            $items,
        );
    }

    /**
     * @return TwitchVideo[]
     */
    public function findVideosByUserId(string $userId): array
    {
        $response = $this->requestExecutor->get(
            '/videos',
            [
                'user_id' => $userId,
                'type' => TwitchVideoType::All->value,
            ],
        );

        $items = $response['data'] ?? null;

        if (!is_array($items)) {
            throw new RuntimeException(
                'Twitchアーカイブ動画一覧のレスポンス形式が不正です',
            );
        }

        return array_map(
            fn (array $movie): TwitchVideo => TwitchApiResponseMapper::mapToVideo($movie),
            $items,
        );
    }
}
