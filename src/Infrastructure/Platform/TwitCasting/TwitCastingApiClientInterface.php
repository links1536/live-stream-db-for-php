<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;


interface TwitCastingApiClientInterface
{
    public function findUserByUserId(string $userId): ?TwitCastingUser;
    public function findUserByScreenId(string $screenId): ?TwitCastingUser;

    public function findVideoById(string $videoId): ?TwitCastingMovie;
    
    /**
     * @return TwitCastingMovie[]
     */
    public function findVideosByUserId(string $userId): array;
}
