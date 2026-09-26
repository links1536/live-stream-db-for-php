<?php

declare(strict_types=1);

namespace App\Domain\Talent;

use App\Domain\Platform\PlatformId;

interface TalentRepositoryInterface
{
    public function find(string $id): ?Talent;

    /**
     * @return Talent[]
     */
    public function findAllByAgencyId(string $agencyId): array;

    /**
     * @return TalentPlatformDisplayId[]
     */
    public function findAllPlatformDisplayIdsByTalentId(string $talentId): array;

    /**
     * @param string[] $talentIds,
     * @return array<string, TalentPlatformDisplayId[]>
     */
    public function findAllPlatformDisplayIdsByTalentIds(array $talentIds): array;

    /**
     * @return TalentPlatformDisplayId[]
     */
    public function findAllPlatformDisplayIdsByPlatformId(PlatformId $platformId): array;

    /**
     * @return Talent[]
     */
    public function findAll(): array;
}
