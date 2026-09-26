<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\TagProcessor;
use Psr\Log\LoggerInterface;

final class LoggerFactory
{
    public function create(): LoggerInterface
    {
        $logger = new Logger('live-stream-db');

        $logger->pushProcessor(
            new TagProcessor([
                'app:live-stream-db',
            ]),
        );
        $logger->pushHandler(
            new StreamHandler(
                'php://stderr',
                Level::Debug,
            ),
        );

        return $logger;
    }
}
