<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use App\Console\Command\DeleteExpiredPlatformVideosCommand;
use App\Infrastructure\Database\Connection;
use DI\ContainerBuilder;
use PHPUnit\Framework\TestCase;

final class DeleteExpiredPlatformVideosCommandWiringTest extends TestCase
{
    private const TWITCH_VARIABLES = ['TWITCH_CLIENT_ID', 'TWITCH_CLIENT_SECRET'];

    /**
     * @var array<string, string|false>
     */
    private array $savedEnvironment = [];

    protected function setUp(): void
    {
        foreach (self::TWITCH_VARIABLES as $name) {
            $this->savedEnvironment[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnvironment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
    }

    public function testCommandCanBeCreatedWithoutTwitchCredentials(): void
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions(require __DIR__ . '/../../../config/dependencies.php');
        // DBには接続しない（Connectionは最初の利用時に接続する）
        $builder->addDefinitions([
            Connection::class => new Connection('mysql:host=127.0.0.1;dbname=unused', 'unused', 'unused'),
        ]);
        $container = $builder->build();

        self::assertFalse(getenv('TWITCH_CLIENT_ID'));
        self::assertInstanceOf(
            DeleteExpiredPlatformVideosCommand::class,
            $container->get(DeleteExpiredPlatformVideosCommand::class),
        );
    }
}
