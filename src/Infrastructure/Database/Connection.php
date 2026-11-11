<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

final class Connection
{
    private ?PDO $connection = null;

    public function __construct(
        private string $dsn,
        private string $username,
        private string $password,
    ) {
    }

    /**
     * DBへの接続を取得
     *
     * 接続済みの場合は既存のPDOインスタンスを再利用する
     */
    public function getConnection(): PDO
    {
        if ($this->connection !== null) {
            return $this->connection;
        }

        $this->connection = new PDO(
            $this->dsn,
            $this->username,
            $this->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );

        return $this->connection;
    }
}
