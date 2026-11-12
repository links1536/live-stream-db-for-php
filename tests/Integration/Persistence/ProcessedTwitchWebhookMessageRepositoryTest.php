<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Infrastructure\Database\Connection;
use App\Infrastructure\Persistence\ProcessedTwitchWebhookMessageRepository;
use DateTimeImmutable;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabase;

final class ProcessedTwitchWebhookMessageRepositoryTest extends TestCase
{
    private Connection $connection;
    private ProcessedTwitchWebhookMessageRepository $repository;
    private string $messageId;

    protected function setUp(): void
    {
        $this->connection = TestDatabase::connection();
        $this->connection->getConnection()->beginTransaction();
        $this->repository = new ProcessedTwitchWebhookMessageRepository($this->connection);
        $this->messageId = 'dedup-' . bin2hex(random_bytes(12));
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->getConnection()->inTransaction()) {
            $this->connection->getConnection()->rollBack();
        }
    }

    public function testRoundTripsOriginalResponseWithoutOverwritingSuccessfulRecords(): void
    {
        $now = new DateTimeImmutable('2030-01-01T00:00:00.123456Z');
        self::assertNull($this->repository->find($this->messageId));
        $this->repository->save($this->messageId, 200, 'original challenge', $now, $now->modify('+10 minutes'));
        self::assertSame([
            'message_id' => $this->messageId,
            'response_status' => 200,
            'response_body' => 'original challenge',
        ], $this->repository->find($this->messageId));
        $statement = $this->connection->getConnection()->prepare(
            'SELECT processed_at FROM twitch_webhook_processed_messages WHERE message_id_hash = :hash',
        );
        $statement->execute(['hash' => hash('sha256', $this->messageId, true)]);
        self::assertSame('2030-01-01 00:00:00.123456', $statement->fetchColumn());
        try {
            $this->repository->save($this->messageId, 204, '', $now, $now->modify('+1 day'));
            self::fail('成功済み記録を上書きしてはいけません');
        } catch (PDOException) {
            self::assertSame('original challenge', $this->repository->find($this->messageId)['response_body']);
        }
    }

    public function testCleanupKeepsExactBoundaryAndDeletesEarlierRecords(): void
    {
        $now = new DateTimeImmutable('2030-01-01T00:00:00.000001Z');
        foreach (['before' => '-1 microsecond', 'equal' => '+0 seconds', 'after' => '+1 microsecond'] as $suffix => $offset) {
            $this->repository->save($this->messageId . $suffix, 204, '', $now, $now->modify($offset));
        }
        $this->repository->deleteExpiredBefore($now);
        self::assertNull($this->repository->find($this->messageId . 'before'));
        self::assertNotNull($this->repository->find($this->messageId . 'equal'));
        self::assertNotNull($this->repository->find($this->messageId . 'after'));
    }

    public function testIndependentConnectionsExcludeOnlySameMessageIdAndReleaseForRetry(): void
    {
        $other = new ProcessedTwitchWebhookMessageRepository(TestDatabase::connection());
        self::assertTrue($this->repository->acquire($this->messageId));
        try {
            self::assertFalse($other->acquire($this->messageId));
            self::assertTrue($other->acquire($this->messageId . '-different'));
            $other->release($this->messageId . '-different');
        } finally {
            $this->repository->release($this->messageId);
        }
        self::assertTrue($other->acquire($this->messageId));
        $other->release($this->messageId);
    }

    public function testHashCollisionNeverReturnsAnotherMessagesResponse(): void
    {
        $now = new DateTimeImmutable();
        $this->repository->save($this->messageId, 200, 'challenge', $now, $now);
        $statement = $this->connection->getConnection()->prepare(
            'UPDATE twitch_webhook_processed_messages SET message_id = :other WHERE message_id_hash = :hash',
        );
        $statement->execute(['other' => 'another-message', 'hash' => hash('sha256', $this->messageId, true)]);
        $this->expectException(RuntimeException::class);
        $this->repository->find($this->messageId);
    }
}
