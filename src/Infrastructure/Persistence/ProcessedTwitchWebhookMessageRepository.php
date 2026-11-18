<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Twitch\ProcessedTwitchWebhookMessageRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;
use RuntimeException;

final class ProcessedTwitchWebhookMessageRepository implements ProcessedTwitchWebhookMessageRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function acquire(string $messageId): bool
    {
        $statement = $this->connection->getConnection()->prepare('SELECT GET_LOCK(:name, 0)');
        $statement->execute(['name' => $this->lockName($messageId)]);
        $result = $statement->fetchColumn();
        if ($result === null || $result === false) {
            throw new RuntimeException('Twitch Webhookのロック取得に失敗しました');
        }
        return (int) $result === 1;
    }

    public function release(string $messageId): void
    {
        $statement = $this->connection->getConnection()->prepare('SELECT RELEASE_LOCK(:name)');
        $statement->execute(['name' => $this->lockName($messageId)]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Twitch Webhookのロック解放に失敗しました');
        }
    }

    /** @return array{message_id: string, response_status: int, response_body: string}|null */
    public function find(string $messageId): ?array
    {
        $statement = $this->connection->getConnection()->prepare(
            'SELECT message_id, response_status, response_body
            FROM twitch_webhook_processed_messages WHERE message_id_hash = :hash',
        );
        $statement->execute(['hash' => hash('sha256', $messageId, true)]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        if ($row['message_id'] !== $messageId) {
            throw new RuntimeException('Twitch WebhookのMessage IDハッシュが衝突しました');
        }
        return [
            'message_id' => (string) $row['message_id'],
            'response_status' => (int) $row['response_status'],
            'response_body' => (string) $row['response_body'],
        ];
    }

    public function save(
        string $messageId,
        int $responseStatus,
        string $responseBody,
        DateTimeImmutable $processedAt,
        DateTimeImmutable $expiresAt,
    ): void {
        $statement = $this->connection->getConnection()->prepare(
            'INSERT INTO twitch_webhook_processed_messages
                (message_id_hash, message_id, response_status, response_body, processed_at, expires_at)
            VALUES (:hash, :id, :status, :body, :processed, :expires)',
        );
        $statement->execute([
            'hash' => hash('sha256', $messageId, true),
            'id' => $messageId,
            'status' => $responseStatus,
            'body' => $responseBody,
            'processed' => $this->formatDateTime($processedAt),
            'expires' => $this->formatDateTime($expiresAt),
        ]);
    }

    public function deleteExpiredBefore(DateTimeImmutable $now): int
    {
        $statement = $this->connection->getConnection()->prepare(
            'DELETE FROM twitch_webhook_processed_messages WHERE expires_at < :now',
        );
        $statement->execute(['now' => $this->formatDateTime($now)]);
        return $statement->rowCount();
    }

    private function lockName(string $messageId): string
    {
        $database = $this->connection->getConnection()->query('SELECT DATABASE()')->fetchColumn();
        return hash('sha256', 'twitch-eventsub:' . $database . ':' . $messageId);
    }

    private function formatDateTime(DateTimeImmutable $value): string
    {
        return DatabaseDateTime::format($value) . '.' . $value->format('u');
    }
}
