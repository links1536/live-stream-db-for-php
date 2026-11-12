<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Twitch\ProcessedTwitchWebhookMessageRepositoryInterface;
use DateTimeImmutable;
use RuntimeException;

final class InMemoryProcessedTwitchWebhookMessages implements ProcessedTwitchWebhookMessageRepositoryInterface
{
    /** @var array<string, array{message_id: string, response_status: int, response_body: string}> */
    public array $messages = [];
    public bool $available = true;
    public bool $failSave = false;
    public int $acquisitions = 0;
    public int $releases = 0;
    public ?DateTimeImmutable $expiresAt = null;

    public function acquire(string $messageId): bool
    {
        $this->acquisitions++;
        return $this->available;
    }

    public function release(string $messageId): void
    {
        $this->releases++;
    }

    public function find(string $messageId): ?array
    {
        return $this->messages[$messageId] ?? null;
    }

    public function save(
        string $messageId,
        int $responseStatus,
        string $responseBody,
        DateTimeImmutable $processedAt,
        DateTimeImmutable $expiresAt,
    ): void {
        if ($this->failSave) {
            throw new RuntimeException('処理済み記録の保存失敗');
        }
        $this->messages[$messageId] = [
            'message_id' => $messageId,
            'response_status' => $responseStatus,
            'response_body' => $responseBody,
        ];
        $this->expiresAt = $expiresAt;
    }

    public function deleteExpiredBefore(DateTimeImmutable $now): int
    {
        throw new RuntimeException('このテスト用実装では削除を使用しません');
    }
}
