<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

interface TwitCastingApiClientInterface
{
    public function findUserByUserId(string $userId): ?TwitCastingUser;
    public function findUserByScreenId(string $screenId): ?TwitCastingUser;

    /**
     * 動画が存在しない（404）場合だけnullを返す。それ以外の取得失敗は例外とする
     */
    public function findVideoById(string $videoId): ?TwitCastingMovie;

    /**
     * @return TwitCastingMovie[]
     */
    public function findVideosByUserId(string $userId): array;
}
