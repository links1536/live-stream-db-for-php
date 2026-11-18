<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\Database\Connection;
use RuntimeException;

final class TestDatabase
{
    public static function connection(): Connection
    {
        $database = self::environment('DB_NAME');
        if (!str_ends_with($database, '_test')) {
            throw new RuntimeException('結合テストには末尾が_testの専用DBを指定してください');
        }

        return new Connection(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                self::environment('DB_HOST'),
                self::environment('DB_PORT'),
                $database,
            ),
            self::environment('DB_USER'),
            self::environment('DB_PASSWORD'),
        );
    }

    private static function environment(string $name): string
    {
        $testValue = getenv('TEST_' . $name);
        if (is_string($testValue) && $testValue !== '') {
            return $testValue;
        }
        $value = getenv($name);
        if (!is_string($value) || $value === '') {
            throw new RuntimeException('テスト用の環境変数が必要です: TEST_' . $name . ' または ' . $name);
        }

        return $name === 'DB_NAME' ? $value . '_test' : $value;
    }
}
