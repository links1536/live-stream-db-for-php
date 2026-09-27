<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PrivacyStatus;
use DateTimeImmutable;

final class PlatformVideo
{
    public function __construct(
        private PlatformId $platformId,
        private string $videoId,
        private string $platformUserId,
        private string $title,
        private string $thumbnailUrl,
        private PlatformVideoStatus $status,
        private PrivacyStatus $privacyStatus,
        private bool $isRequirePassPhrase,
        private ?DateTimeImmutable $publishedAt,
        private ?DateTimeImmutable $scheduledStartAt,
        private ?DateTimeImmutable $actualStartAt,
        private ?DateTimeImmutable $actualEndAt,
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

    public function getPlatformUserId(): string
    {
        return $this->platformUserId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getThumbnailUrl(): string
    {
        return $this->thumbnailUrl;
    }

    public function getStatus(): PlatformVideoStatus
    {
        return $this->status;
    }

    public function getPrivacyStatus(): PrivacyStatus
    {
        return $this->privacyStatus;
    }

    public function getIsRequirePassPhrase(): bool
    {
        return $this->isRequirePassPhrase;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getScheduledStartAt(): ?DateTimeImmutable
    {
        return $this->scheduledStartAt;
    }

    public function getActualStartAt(): ?DateTimeImmutable
    {
        return $this->actualStartAt;
    }

    public function getActualEndAt(): ?DateTimeImmutable
    {
        return $this->actualEndAt;
    }
}
