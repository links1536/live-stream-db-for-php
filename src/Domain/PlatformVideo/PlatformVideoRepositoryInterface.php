<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

use App\Domain\Platform\PlatformId;

interface PlatformVideoRepositoryInterface
{
	public function find(
		PlatformId $platformId,
		string $videoId,
	): ?PlatformVideo;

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

	public function delete(PlatformVideo $video): void;
}