<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\TagProcessor;
use Psr\Log\LoggerInterface;

use RuntimeException;

final class LoggerFactory
{
    public function create(): LoggerInterface
    {
        $logger = new Logger('live-stream-db');

        $levelName = strtolower(
            getenv('LOG_LEVEL') ?: 'debug',
        );

        $level = match ($levelName) {
            'debug' => Level::Debug,
            'info' => Level::Info,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            'critical' => Level::Critical,
            'alert' => Level::Alert,
            'emergency' => Level::Emergency,
            default => throw new RuntimeException(
                "Unsupported LOG_LEVEL: {$levelName}",
            ),
        };

        $logger->pushProcessor(
            new TagProcessor([
                'app:live-stream-db',
            ]),
        );
        $logger->pushHandler(
            new StreamHandler(
                'php://stderr',
                $level,
            ),
        );

        return $logger;
    }
}
