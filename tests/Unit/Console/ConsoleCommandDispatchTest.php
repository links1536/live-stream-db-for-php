<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use App\Console\Command\ForceUpdateAllPlatformWebhookSubscriptionCommand;
use App\Console\Command\UpdateAllPlatformWebhookSubscriptionCommand;
use App\Console\Command\SyncTwitchWebhookSubscriptionCommand;
use App\Console\Command\SyncTwitCastingWebhookSubscriptionCommand;
use App\Console\Command\SyncAllPlatformWebhookSubscriptionCommand;
use App\Console\Command\UpdateTwitchPlatformStreamsCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class ConsoleCommandDispatchTest extends TestCase
{
    public static function webhookCommands(): array
    {
        return [
            'Twitch message cleanup' => [
                'twitch:webhook-messages:delete-expired',
                \App\Console\Command\DeleteExpiredTwitchWebhookMessagesCommand::class,
            ],
            'all sync' => ['all:webhook-subscriptions:sync', SyncAllPlatformWebhookSubscriptionCommand::class],
            'Twitch sync' => ['twitch:webhook-subscriptions:sync', SyncTwitchWebhookSubscriptionCommand::class],
            'TwitCasting sync' => ['twitcasting:webhook-subscriptions:sync', SyncTwitCastingWebhookSubscriptionCommand::class],
            'normal update' => ['all:webhook-subscriptions:update', UpdateAllPlatformWebhookSubscriptionCommand::class],
            'force update' => ['all:webhook-subscriptions:force-update', ForceUpdateAllPlatformWebhookSubscriptionCommand::class],
            'Twitch streams update' => ['twitch:platform-streams:update', UpdateTwitchPlatformStreamsCommand::class],
        ];
    }

    #[DataProvider('webhookCommands')]
    public function testExecutesOnlySelectedCommandAndReturnsItsExitCode(string $name, string $class): void
    {
        $command = new class {
            public int $executionCount = 0;

            public function execute(): int
            {
                ++$this->executionCount;
                return 37;
            }
        };
        $testContainer = $this->createMock(ContainerInterface::class);
        $testContainer->expects(self::once())->method('get')->with($class)->willReturn($command);

        $source = file_get_contents(__DIR__ . '/../../../bin/console');
        self::assertIsString($source);
        $source = substr($source, strpos($source, '<?php') + strlen('<?php'));

        // 実際のエントリーポイントを使い、DB/APIに接続する起動処理とプロセス終了だけを置き換える。
        $source = str_replace(
            '$container = require dirname(__DIR__) . \'/bootstrap/app.php\';',
            '$container = $testContainer;',
            $source,
            $bootstrapReplacements,
        );
        self::assertSame(1, $bootstrapReplacements);
        $source = str_replace('exit(', '$terminate(', $source);
        $argv = ['bin/console', $name];
        $termination = new RuntimeException('console terminated', 37);
        $terminate = static function (int $code) use ($termination): never {
            self::assertSame(37, $code);
            throw $termination;
        };

        try {
            eval($source);
            self::fail('The console command did not terminate');
        } catch (RuntimeException $exception) {
            self::assertSame($termination, $exception);
        }

        self::assertSame(1, $command->executionCount);
    }
}
