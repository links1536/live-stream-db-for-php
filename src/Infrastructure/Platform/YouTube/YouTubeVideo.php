<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use DateTimeImmutable;

final class YouTubeVideo
{
    public function __construct(
        private string $id,
        private string $channelId,
        private string $title,
        private string $thumbnailUrl,
        private string $privacyStatus,
        private bool $isLiveStreaming,
        private ?DateTimeImmutable $publishedAt,
        private ?DateTimeImmutable $scheduledStartAt,
        private ?DateTimeImmutable $actualStartAt,
        private ?DateTimeImmutable $actualEndAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getChannelId(): string
    {
        return $this->channelId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getThumbnailUrl(): string
    {
        return $this->thumbnailUrl;
    }

    public function getPrivacyStatus(): string
    {
        return $this->privacyStatus;
    }

    public function getIsLiveStreaming(): bool
    {
        return $this->isLiveStreaming;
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
