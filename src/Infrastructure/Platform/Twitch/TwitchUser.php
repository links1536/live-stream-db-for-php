<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

final class TwitchUser
{
    public function __construct(
        private string $id,
        private ?string $userLogin,
        private string $name,
        private string $iconUrl,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getUserLogin(): ?string
    {
        return $this->userLogin;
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
