<?php

declare(strict_types=1);

namespace App\Domain\Twitch;

use App\Infrastructure\Platform\Twitch\TwitchVideo;
use DateTimeImmutable;

interface TwitchVideoRepositoryInterface
{
    /** @param TwitchVideo[] $videos */
    public function saveAll(array $videos): void;
    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int;
}
