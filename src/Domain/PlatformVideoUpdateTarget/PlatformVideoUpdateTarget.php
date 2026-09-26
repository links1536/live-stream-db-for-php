<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideoUpdateTarget;

use App\Domain\Platform\PlatformId;
use DateTimeImmutable;

final class PlatformVideoUpdateTarget
{
    public function __construct(
        private PlatformId $platformId,
        private string $videoId,
        private DateTimeImmutable $detectedAt,
    ) {
    }

    public function getPlatformId(): PlatformId
    {
        return $this->platformId;
    }

    public function getVideoId(): string
    {
        return $this->videoId;
    }

    public function getDetectedAt(): DateTimeImmutable
    {
        return $this->detectedAt;
    }
}
