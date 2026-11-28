<?php

declare(strict_types=1);

namespace App\Infrastructure\Lock;

use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Database\Connection;
use Closure;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class JobLock
{
    private ?JobLockName $lockName = null;

    private LoggerInterface $logger;

    public function __construct(
        private Connection $connection,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'operation' => 'database-lock',
        ]);
    }

    public function acquire(JobLockName $lockName): bool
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
            'lockName' => $lockName->value,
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
                    'lockName' => $lockName->value,
                ],
            );
            throw new RuntimeException("Failed to acquire job lock: {$lockName->value}");
        }

        if ((int)$result !== 1) {
            $this->logger->error(
                'ロック取得に失敗',
                [
                    'lockName' => $lockName->value,
                ],
            );
            return false;
        }

        // 取得したロックの名前を覚える
        $this->lockName = $lockName;

        $this->logger->debug(
            'ロックを取得',
            [
                'lockName' => $lockName->value,
            ],
        );
        return true;
    }

    public function runExclusive(JobLockName $lockName, Closure $job): bool
    {
        if (!$this->acquire($lockName)) {
            return false;
        }

        try {
            $job();
        } finally {
            $this->release();
        }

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
            'lockName' => $lockName->value,
        ]);

        $result = $stmt->fetchColumn();

        if ($result === false || $result === null) {
            $this->logger->error(
                'ロック解放に失敗',
                [
                    'lockName' => $this->lockName->value,
                ],
            );
            throw new RuntimeException("Failed to release job lock: {$lockName->value}");
        }

        if ((int)$result !== 1) {
            $this->logger->error(
                'ロック解放に失敗',
                [
                    'lockName' => $this->lockName->value,
                ],
            );
            throw new RuntimeException("Job lock was not held by this connection: {$lockName->value}");
        }

        $this->logger->debug(
            'ロックを解放',
            [
                'lockName' => $this->lockName->value,
            ],
        );

        $this->lockName = null;
    }
}
