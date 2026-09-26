<?php

declare(strict_types=1);

namespace App\Domain\Talent;

use App\Domain\Platform\PlatformId;

final class TalentPlatformDisplayId
{
    public function __construct(
        private string $talentId,
        private int $serial,
        private PlatformId $platformId,
        private string $displayId,
    ) {
    }

    public function getTalentId(): string
    {
        return $this->talentId;
    }

    public function getSerial(): int
    {
        return $this->serial;
    }

    public function getPlatformId(): PlatformId
    {
        return $this->platformId;
    }

    public function getDisplayId(): string
    {
        return $this->displayId;
    }
}
