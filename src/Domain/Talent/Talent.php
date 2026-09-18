<?php

declare(strict_types=1);

namespace App\Domain\Talent;

final class Talent
{
	public function __construct(
		private int $id,
		private string $name,
		private string $colorCode,
	) {
	}

	public function getId(): int
	{
		return $this->id;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getColorCode(): string
	{
		return $this->colorCode;
	}
}