<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Logging;

use App\Infrastructure\Logging\LoggerFactory;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

final class LoggerFactoryTest extends TestCase
{
    public function testCreatesApplicationLogger(): void
    {
        $logger = (new LoggerFactory())->create();

        self::assertInstanceOf(Logger::class, $logger);
        self::assertSame('live-stream-db', $logger->getName());
    }
}
