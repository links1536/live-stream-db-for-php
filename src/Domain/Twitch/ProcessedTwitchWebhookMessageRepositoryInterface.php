<?php

declare(strict_types=1);

namespace App\Domain\Twitch;

use DateTimeImmutable;

interface ProcessedTwitchWebhookMessageRepositoryInterface
{
    public function acquire(string $messageId): bool;

    public function release(string $messageId): void;

    /** @return array{message_id: string, response_status: int, response_body: string}|null */
    public function find(string $messageId): ?array;

    public function save(
        string $messageId,
        int $responseStatus,
        string $responseBody,
        DateTimeImmutable $processedAt,
        DateTimeImmutable $expiresAt,
    ): void;

    public function deleteExpiredBefore(DateTimeImmutable $now): int;
}
