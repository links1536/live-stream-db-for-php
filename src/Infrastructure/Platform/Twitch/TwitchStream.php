<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

use DateTimeImmutable;

final class TwitchStream
{
    public function __construct(
        private string $id,
        private string $userId,
        private string $title,
        private string $thumbnailUrl,
        private DateTimeImmutable $startedAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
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

    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }
}
