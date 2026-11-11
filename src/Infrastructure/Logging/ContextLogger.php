<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Psr\Log\LoggerInterface;
use Stringable;

final class ContextLogger implements LoggerInterface
{
    /**
     * @param array<string, mixed> $baseContext
     */
    public function __construct(
        private LoggerInterface $logger,
        private array $baseContext,
    ) {
    }

    public function emergency(string|Stringable $message, array $context = []): void
    {
        $this->logger->emergency($message, $this->mergeContext($context));
    }

    public function alert(string|Stringable $message, array $context = []): void
    {
        $this->logger->alert($message, $this->mergeContext($context));
    }

    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->logger->critical($message, $this->mergeContext($context));
    }

    public function error(string|Stringable $message, array $context = []): void
    {
        $this->logger->error($message, $this->mergeContext($context));
    }

    public function warning(string|Stringable $message, array $context = []): void
    {
        $this->logger->warning($message, $this->mergeContext($context));
    }

    public function notice(string|Stringable $message, array $context = []): void
    {
        $this->logger->notice($message, $this->mergeContext($context));
    }

    public function info(string|Stringable $message, array $context = []): void
    {
        $this->logger->info($message, $this->mergeContext($context));
    }

    public function debug(string|Stringable $message, array $context = []): void
    {
        $this->logger->debug($message, $this->mergeContext($context));
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logger->log(
            $level,
            $message,
            $this->mergeContext($context),
        );
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function mergeContext(array $context): array
    {
        return array_merge($this->baseContext, $context);
    }
}
