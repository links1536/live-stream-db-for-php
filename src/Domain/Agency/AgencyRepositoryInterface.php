<?php

declare(strict_types=1);

namespace App\Domain\Agency;

interface AgencyRepositoryInterface
{
	public function find(string $id): ?Agency;

	/**
	 * @return Agency[]
	 */
	public function findAll(): array;
}