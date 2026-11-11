<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

final class YouTubeChannel
{
    public function __construct(
        private string $id,
        private ?string $handle,
        private string $name,
        private string $iconUrl,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getHandle(): ?string
    {
        return $this->handle;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getIconUrl(): string
    {
        return $this->iconUrl;
    }
}
