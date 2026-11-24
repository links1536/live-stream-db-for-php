<?php

declare(strict_types=1);

namespace App\Domain\Twitch;

use App\Infrastructure\Platform\Twitch\TwitchStream;
use DateTimeImmutable;

interface TwitchStreamRepositoryInterface
{
    public function find(string $streamId): ?TwitchStream;
    /**
     * @return list<TwitchStream>
     */
    public function findUnended(): array;
    public function save(TwitchStream $stream, ?DateTimeImmutable $endedAt = null): void;
    /**
     * @param TwitchStream[] $streams
     */
    public function saveAll(array $streams, ?DateTimeImmutable $endedAt = null): void;
    public function end(string $streamId, DateTimeImmutable $endedAt): void;
    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int;
}
