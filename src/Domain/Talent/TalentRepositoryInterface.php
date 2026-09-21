<?php

declare(strict_types=1);

namespace App\Domain\Talent;

interface TalentRepositoryInterface
{
	public function find(string $id): ?Talent;

	/**
	 * @return Talent[]
	 */
	public function findAllByAgencyId(string $agencyId): array;

	/**
	 * @param string[]
	 * @return TalentPlatformDisplayId[]
	 */
	public function findAllPlatformDisplayIdsByTalentId(string $talentId): array;

	/**
	 * @param string[]
	 * @return array<string, TalentPlatformDisplayId[]>
	 */
	public function findAllPlatformDisplayIdsByTalentIds(array $talentIds): array;

	/**
	 * @return Talent[]
	 */
	public function findAll(): array;
}