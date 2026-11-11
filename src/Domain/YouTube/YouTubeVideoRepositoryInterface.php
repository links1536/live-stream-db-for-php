<?php

declare(strict_types=1);

namespace App\Domain\YouTube;

use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use DateTimeImmutable;

interface YouTubeVideoRepositoryInterface
{
    /** @return string[] */
    public function findIds(): array;

    /** @return list<string> */
    public function findIdsForRefresh(YouTubeVideoRefreshGroup $group, DateTimeImmutable $now): array;

    /** @param YouTubeVideo[] $videos */
    public function saveAll(array $videos): void;

    /** @param string[] $videoIds */
    public function deleteByVideoIds(array $videoIds): void;

    public function deleteExpiredBefore(DateTimeImmutable $expiredBefore): int;
}
