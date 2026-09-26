<?php

declare(strict_types=1);

namespace App\Infrastructure\Lock;

use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Database\Connection;
use Psr\Log\LoggerInterface;
use PDO;
use RuntimeException;

final class JobLock
{
    private ?string $lockName = null;

    public function __construct(
        private Connection $connection,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
           'operation' => 'database-lock',
        ]);
    }

    private LoggerInterface $logger;
    public function acquire(string $lockName): bool
    {
        if ($this->lockName !== null) {
            throw new RuntimeException(
                'This JobLock instance already holds a lock',
            );
        }

        $pdo = $this->connection->getConnection();

        // ロックを取得する
        $stmt = $pdo->prepare(
            'SELECT GET_LOCK(:lockName, 0)',
        );

        $stmt->execute([
            'lockName' => $lockName,
        ]);

        /*
            1 = ロック成功
            0 = タイムアウト
            null = エラー
        */
        $result = $stmt->fetchColumn();

        if ($result === false || $result === null) {
            $this->logger->error(
                'ロック取得に失敗',
                [
                  'lockName' => $this->lockName,
                ],
            );
            throw new RuntimeException(
                "Failed to acquire job lock: {$lockName}",
            );
        }

        if ((int)$result !== 1) {
            $this->logger->error(
                'ロック取得に失敗',
                [
                  'lockName' => $this->lockName,
                ],
            );
            return false;
        }

        // 取得したロックの名前を覚える
        $this->lockName = $lockName;

        $this->logger->debug(
            'ロックを取得',
            [
              'lockName' => $this->lockName,
            ],
        );
        return true;
    }

    public function release(): void
    {
        if ($this->lockName === null) {
            return;
        }

        $lockName = $this->lockName;

        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT RELEASE_LOCK(:lockName)',
        );

        $stmt->execute([
            'lockName' => $lockName,
        ]);

        $result = $stmt->fetchColumn();

        if ($result === false || $result === null) {
            $this->logger->error(
                'ロック解放に失敗',
                [
                  'lockName' => $this->lockName,
                ],
            );
            throw new RuntimeException("Failed to release job lock: {$lockName}");
        }

        if ((int)$result !== 1) {
            $this->logger->error(
                'ロック解放に失敗',
                [
                  'lockName' => $this->lockName,
                ],
            );
            throw new RuntimeException("Job lock was not held by this connection: {$lockName}");
        }

        $this->logger->debug(
            'ロックを解放',
            [
              'lockName' => $this->lockName,
            ],
        );

        $this->lockName = null;
    }
}
