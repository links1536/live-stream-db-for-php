<?php

declare(strict_types=1);

namespace App\Domain\PlatformUser;

use App\Domain\Platform\PlatformId;

interface PlatformUserRepositoryInterface
{
    public function find(
        PlatformId $platformId,
        string $platformUserId,
    ): ?PlatformUser;

    /**
     * @return string[]
     */
    public function findPlatformUserIdsByPlatformId(PlatformId $platformId): array;

    /**
     * @return PlatformUser[]
     */
    public function findAllByTalentId(string $talentId): array;

    /**
     * @return PlatformUser[]
     */
    public function findAllByPlatformId(PlatformId $platformId): array;

    /**
     * @return PlatformUser[]
     */
    public function findAll(): array;

    public function save(PlatformUser $user): void;

    /**
     * @param PlatformUser[] $users
     */
    public function saveAll(array $users): void;

    public function delete(PlatformUser $user): void;
}
