<?php

declare(strict_types=1);

namespace App\Domain\Talent;

interface TalentRepositoryInterface
{
	public function find(int $id): ?Talent;

	/**
	 * @return Talent[]
	 */
	public function findAllByAgencyId(int $agencyId): array;

	/**
	 * @return TalentPlatformDisplayId[]
	 */
	public function findAllPlatformDisplayIdsByTalentId(int $talentId): array;

	/**
	 * @return Talent[]
	 */
	public function findAll(): array;
}