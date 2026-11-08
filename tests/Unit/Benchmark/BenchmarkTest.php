<?php

declare(strict_types=1);

namespace Tests\Unit\Benchmark;

use Benchmark\Configuration;
use Benchmark\ScheduleResponse;
use Benchmark\Statistics;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BenchmarkTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/sandbox/Benchmark/Configuration.php';
        require_once dirname(__DIR__, 3) . '/sandbox/Benchmark/Statistics.php';
        require_once dirname(__DIR__, 3) . '/sandbox/Benchmark/ScheduleResponse.php';
    }

    public function testNearestRankPercentilesAndMeanUseKnownDistribution(): void
    {
        $samples = array_map(static fn (int $value): float => (float) $value, range(100, 1));
        self::assertSame([
            'min_ms' => 1.0, 'mean_ms' => 50.5, 'p50_ms' => 50.0,
            'p95_ms' => 95.0, 'p99_ms' => 99.0, 'max_ms' => 100.0,
        ], Statistics::summarize($samples));
        self::assertSame(100.0, $samples[0]);
    }

    public function testOneSampleAndDuplicatesHaveExactPercentiles(): void
    {
        self::assertSame(0.0, Statistics::summarize([0.0])['p99_ms']);
        self::assertSame(2.0, Statistics::summarize([2.0, 2.0, 2.0])['p50_ms']);
    }

    public function testSmallUnevenDistributionRoundsPercentileRankUp(): void
    {
        $statistics = Statistics::summarize([100.0, 1.0, 2.0]);
        self::assertSame(2.0, $statistics['p50_ms']);
        self::assertSame(100.0, $statistics['p95_ms']);
        self::assertSame(100.0, $statistics['p99_ms']);
    }

    /** @return iterable<string, array{list<float>}> */
    public static function invalidSamples(): iterable
    {
        yield 'empty' => [[]];
        yield 'negative' => [[-0.001]];
        yield 'nan' => [[NAN]];
        yield 'infinity' => [[INF]];
    }

    /** @param list<float> $samples */
    #[DataProvider('invalidSamples')]
    public function testInvalidSamplesAreRejected(array $samples): void
    {
        $this->expectException(InvalidArgumentException::class);
        Statistics::summarize($samples);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIntegers(): iterable
    {
        foreach (['', '-1', '0', '101', '1.5', '1e2', '01', ' 1', '1 ', '999999999999999999999'] as $value) {
            yield 'value:' . $value => [$value];
        }
    }

    #[DataProvider('invalidIntegers')]
    public function testInvalidConfigurationIsRejected(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Configuration::integer('iterations', $value, 20, 1, 100);
    }

    public function testConfigurationBoundariesAndUnsetDefault(): void
    {
        self::assertSame(20, Configuration::integer('iterations', false, 20, 1, 100));
        self::assertSame(1, Configuration::integer('iterations', '1', 20, 1, 100));
        self::assertSame(100, Configuration::integer('iterations', '100', 20, 1, 100));
        self::assertSame(0, Configuration::integer('warmup', '0', 20, 0, 100));
    }

    /** @return array<string, mixed> */
    private static function row(): array
    {
        return ['video_id' => 'v1', 'platform' => 'youtube', 'title' => 'Fixture', 'agency' => 'benchmark-even'];
    }

    public function testValidResponseMustMatchCountAndAgency(): void
    {
        $body = json_encode(['updated_at' => '2026-01-01T00:00:00Z', 'all_schedules' => [self::row()]]);
        self::assertIsString($body);
        self::assertTrue(ScheduleResponse::isValid($body, 1, 'benchmark-even'));
        self::assertFalse(ScheduleResponse::isValid($body, 2, null));
        self::assertFalse(ScheduleResponse::isValid($body, 1, 'benchmark-odd'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function invalidResponses(): iterable
    {
        yield 'html' => ['<html>Error</html>', 1];
        yield 'malformed json' => ['{', 1];
        yield 'scalar' => ['false', 1];
        yield 'missing timestamp' => ['{"all_schedules":[]}', 0];
        yield 'invalid timestamp type' => ['{"updated_at":[],"all_schedules":[]}', 0];
        yield 'map instead of list' => ['{"updated_at":"x","all_schedules":{"a":{}}}', 1];
        yield 'wrong row type' => ['{"updated_at":"x","all_schedules":[null]}', 1];
        $row = self::row();
        $cases = ['duplicate' => [$row, $row], 'missing title' => [array_diff_key($row, ['title' => true])],
            'invalid platform' => [array_replace($row, ['platform' => 'unknown'])]];
        foreach ($cases as $name => $items) {
            yield $name => [
                json_encode(['updated_at' => 'x', 'all_schedules' => $items], JSON_THROW_ON_ERROR),
                count($items),
            ];
        }
    }

    #[DataProvider('invalidResponses')]
    public function testMalformedOrIncompleteResponsesFail(string $body, int $count): void
    {
        self::assertFalse(ScheduleResponse::isValid($body, $count, null));
    }
}
