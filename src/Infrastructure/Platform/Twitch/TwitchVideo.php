<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use DateTimeImmutable;

final class TwitchVideo
{
    public function __construct(
        private string $id,
        private ?string $streamId,
        private string $userId,
        private string $title,
        private string $thumbnailUrl,
        private TwitchVideoType $type,
        private int $duration,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $publishedAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * 元配信のID。ハイライトとアップロード動画ではnull
     */
    public function getStreamId(): ?string
    {
        return $this->streamId;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getThumbnailUrl(): string
    {
        return $this->thumbnailUrl;
    }

    public function getType(): TwitchVideoType
    {
        return $this->type;
    }

    public function getDuration(): int
    {
        return $this->duration;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPublishedAt(): DateTimeImmutable
    {
        return $this->publishedAt;
    }
}
