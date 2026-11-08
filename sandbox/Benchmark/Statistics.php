<?php

declare(strict_types=1);

namespace Benchmark;

use InvalidArgumentException;

final class Statistics
{
    /**
     * @param list<float> $samples
     * @return array{min_ms: float, mean_ms: float, p50_ms: float, p95_ms: float, p99_ms: float, max_ms: float}
     */
    public static function summarize(array $samples): array
    {
        if ($samples === []) {
            throw new InvalidArgumentException('No successful samples.');
        }
        foreach ($samples as $sample) {
            if (!is_finite($sample) || $sample < 0) {
                throw new InvalidArgumentException('Invalid latency.');
            }
        }
        sort($samples, SORT_NUMERIC);
        $count = count($samples);
        return [
            'min_ms' => $samples[0],
            'mean_ms' => array_sum($samples) / $count,
            'p50_ms' => $samples[(int) ceil($count * 0.50) - 1],
            'p95_ms' => $samples[(int) ceil($count * 0.95) - 1],
            'p99_ms' => $samples[(int) ceil($count * 0.99) - 1],
            'max_ms' => $samples[$count - 1],
        ];
    }
}
