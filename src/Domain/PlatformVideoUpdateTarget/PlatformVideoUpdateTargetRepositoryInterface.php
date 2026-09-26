<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideoUpdateTarget;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;

interface PlatformVideoUpdateTargetRepositoryInterface
{
    public function find(
        PlatformId $platformId,
        string $videoId,
    ): ?PlatformVideoUpdateTarget;

    /**
     * @return string[]
     */
    public function findIdsByPlatformId(PlatformId $platformId): array;

    public function save(PlatformVideoUpdateTarget $video): void;

    /**
     * @param PlatformVideoUpdateTarget[] $videos
     */
    public function saveAll(array $videos): void;

    public function delete(PlatformVideoUpdateTarget $video): void;

    /**
     * @param PlatformId $platformId
     * @param string[] $videoIds
     */
    public function deleteAllByPlatformIdAndVideoIds(PlatformId $platformId, array $videoIds): void;
}
