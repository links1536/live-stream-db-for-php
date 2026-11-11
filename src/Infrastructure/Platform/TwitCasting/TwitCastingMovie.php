<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use DateTimeImmutable;

final class TwitCastingMovie
{
    public function __construct(
        private string $id,
        private string $userId,
        private string $title,
        private ?string $subTitle,
        private string $link,
        private bool $isLive,
        private bool $isRecorded,
        private ?string $largeThumbnail,
        private ?string $smallThumbnail,
        private ?string $country,
        private int $duration,
        private DateTimeImmutable $created,
        private bool $isCollabo,
        private bool $isProtected,
        private bool $isMembership,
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

    public function getSubTitle(): ?string
    {
        return $this->subTitle;
    }

    public function getLink(): string
    {
        return $this->link;
    }

    public function getIsLive(): bool
    {
        return $this->isLive;
    }

    public function getIsRecorded(): bool
    {
        return $this->isRecorded;
    }

    public function getLargeThumbnail(): ?string
    {
        return $this->largeThumbnail;
    }

    public function getSmallThumbnail(): ?string
    {
        return $this->smallThumbnail;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function getDuration(): int
    {
        return $this->duration;
    }

    public function getCreated(): DateTimeImmutable
    {
        return $this->created;
    }

    public function getIsCollabo(): bool
    {
        return $this->isCollabo;
    }

    public function getIsProtected(): bool
    {
        return $this->isProtected;
    }

    public function getIsMembership(): bool
    {
        return $this->isMembership;
    }
}
