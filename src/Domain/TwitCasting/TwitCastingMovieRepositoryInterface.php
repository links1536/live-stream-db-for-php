<?php

declare(strict_types=1);

namespace App\Domain\TwitCasting;

use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use DateTimeImmutable;

interface TwitCastingMovieRepositoryInterface
{
    /** @return string[] */
    public function findIds(): array;

    /** @param TwitCastingMovie[] $movies */
    public function saveAll(array $movies): void;

    /** @param string[] $movieIds */
    public function deleteByMovieIds(array $movieIds): void;

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int;
}
