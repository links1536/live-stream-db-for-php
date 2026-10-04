<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

interface TwitchHelixApiClientInterface
{
    /**
     * @param string[] $userLogins
     * @return array<string, TwitchUser>
     */
    public function findUsersByUserLogins(array $userLogins): array;

    /**
     * @param string[] $userIds
     * @return array<string, TwitchStream>
     */
    public function findStreamsByUserIds(array $userIds): array;

    /**
     * @param string[] $videoIds
     * @return TwitchVideo[]
     */
    public function findVideosById(array $videoIds): array;

    /**
     * @return TwitchVideo[]
     */
    public function findVideosByUserId(string $userId): array;
}
