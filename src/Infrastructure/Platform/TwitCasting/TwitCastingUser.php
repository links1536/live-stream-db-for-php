<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

final class TwitCastingUser
{
    public function __construct(
        private string $id,
        private string $screenId,
        private string $name,
        private string $iconUrl,
        private ?string $lastMovieId,
        private bool $isLive
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getScreenId(): string
    {
        return $this->screenId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getIconUrl(): string
    {
        return $this->iconUrl;
    }

    public function getLastMovieId(): ?string
    {
        return $this->lastMovieId;
    }

    public function getIsLive(): bool
    {
        return $this->isLive;
    }
}
