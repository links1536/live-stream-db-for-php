<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

use App\Domain\Platform\PlatformId;
use DateTimeImmutable;

interface PlatformVideoRepositoryInterface
{
    public function find(
        PlatformId $platformId,
        string $videoId,
    ): ?PlatformVideo;

    /**
     * @return string[]
     */
    public function findIdsByPlatformId(PlatformId $platformId): array;

    /**
     * @return PlatformVideo[]
     */
    public function findAllByPlatformUserId(
        PlatformId $platformId,
        string $platformUserId
    ): array;

    /**
     * @return PlatformVideo[]
     */
    public function findAll(): array;

    public function save(PlatformVideo $video): void;

    /**
     * @param PlatformVideo[] $videos,
     */
    public function saveAll(array $videos): void;

    public function delete(PlatformVideo $video): void;

    /**
     * @param string[] $videoIds,
     */
    public function deletByVideoIds(PlatformId $platformId, array $videoIds): void;

    public function deleteExpired(
        DateTimeImmutable $videoExpiredBefore,
        DateTimeImmutable $liveExpiredBefore,
    ): int;
}
