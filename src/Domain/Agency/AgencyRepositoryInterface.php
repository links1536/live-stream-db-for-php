<?php

declare(strict_types=1);

namespace App\Domain\Agency;

interface AgencyRepositoryInterface
{
    public function find(string $id): ?Agency;

    /**
     * @param string $talentId,
     * @return Agency[]
     */
    public function findAllByTalentId(string $talentId): array;

    /**
     * @param string[] $talentIds,
     * @return array<string, string[]>
     */
    public function findIdsByTalentIds(array $talentIds): array;

    /**
     * @return Agency[]
     */
    public function findAll(): array;
}
