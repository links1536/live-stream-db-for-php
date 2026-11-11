<?php

declare(strict_types=1);

namespace App\Domain\PlatformUser;

use App\Domain\Platform\PlatformId;

final class PlatformUser
{
    public function __construct(
        private PlatformId $platformId,
        private string $platformUserId,
        private string $talentId,
        private string $displayId,
        private string $name,
        private ?string $iconUrl,
    ) {
    }

    public function getPlatformId(): PlatformId
    {
        return $this->platformId;
    }

    public function getPlatformUserId(): string
    {
        return $this->platformUserId;
    }

    public function getTalentId(): string
    {
        return $this->talentId;
    }

    public function getDisplayId(): string
    {
        return $this->displayId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getIconUrl(): ?string
    {
        return $this->iconUrl;
    }
}
