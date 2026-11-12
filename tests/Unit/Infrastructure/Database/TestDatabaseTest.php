<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Database;

use App\Infrastructure\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabase;

final class TestDatabaseTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $previousEnvironment = [];

    protected function setUp(): void
    {
        foreach (['DB_NAME', 'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASSWORD'] as $name) {
            foreach ([$name, 'TEST_' . $name] as $key) {
                $this->previousEnvironment[$key] = getenv($key);
                putenv($key);
            }
        }
        putenv('DB_NAME=isolated');
        putenv('DB_HOST=127.0.0.1');
        putenv('DB_PORT=1');
        putenv('DB_USER=test-user');
        putenv('DB_PASSWORD=test-password');
    }

    protected function tearDown(): void
    {
        foreach ($this->previousEnvironment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeDatabaseNames(): iterable
    {
        yield '本番DB名' => ['production'];
        yield '開発DB名' => ['development'];
        yield '末尾以外に_testがある名前' => ['app_test_production'];
    }

    #[DataProvider('unsafeDatabaseNames')]
    public function testRejectsUnsafeExplicitDatabaseNamesBeforeOpeningAConnection(string $database): void
    {
        putenv('TEST_DB_NAME=' . $database);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('末尾が_testの専用DB');

        TestDatabase::connection();
    }

    public function testAcceptsAnExplicitTestDatabaseWithoutOpeningAConnection(): void
    {
        putenv('TEST_DB_NAME=isolated_test');

        self::assertInstanceOf(Connection::class, TestDatabase::connection());
    }

    public function testAppendsTheTestSuffixWhenOnlyTheFallbackDatabaseNameIsSet(): void
    {
        self::assertInstanceOf(Connection::class, TestDatabase::connection());
    }
}
