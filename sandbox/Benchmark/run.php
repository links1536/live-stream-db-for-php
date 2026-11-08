<?php

declare(strict_types=1);

use Benchmark\Configuration;
use Benchmark\ScheduleResponse;
use Benchmark\Statistics;

require __DIR__ . '/Configuration.php';
require __DIR__ . '/Statistics.php';
require __DIR__ . '/ScheduleResponse.php';

$report = ['schema_version' => 1, 'status' => 'failed', 'scenarios' => []];
try {
    $iterations = Configuration::integer('BENCHMARK_ITERATIONS', getenv('BENCHMARK_ITERATIONS'), 200, 1, 100000);
    $warmup = Configuration::integer('BENCHMARK_WARMUP', getenv('BENCHMARK_WARMUP'), 20, 0, 10000);
    $fixture = json_decode(getenv('BENCHMARK_FIXTURE') ?: '', true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($fixture) || !is_int($fixture['rows_per_kind'] ?? null)) {
        throw new RuntimeException('Missing fixture metadata.');
    }
    $rows = Configuration::integer('rows_per_kind', (string) $fixture['rows_per_kind'], 250, 1, 25000);
    $report += [
        'started_at' => gmdate(DATE_ATOM),
        'commit' => getenv('BENCHMARK_COMMIT') ?: 'unknown',
        'client_php' => PHP_VERSION,
        'client_curl' => curl_version()['version'],
        'concurrency' => 1,
        'connection' => 'HTTP/1.1 keep-alive; reused per scenario',
        'warmup_per_scenario' => $warmup,
        'iterations_per_scenario' => $iterations,
        'percentile_method' => 'nearest-rank',
        'fixture' => $fixture,
    ];
    $cases = [
        'all' => [4 * $rows, null],
        'agency' => [4 * (int) ceil($rows / 2), 'benchmark-even'],
    ];
    foreach ($cases as $name => $case) {
        [$expectedRows, $agency] = $case;
        $path = $agency === null ? '/api/schedules' : '/api/agencies/' . $agency . '/schedules';
        // 接続先とキーは、専用ネットワーク内の合成環境に固定する。
        $curl = curl_init('http://nginx' . $path . '?key=benchmark-only-key');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 2000,
            CURLOPT_TIMEOUT_MS => 10000,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);
        $samples = [];
        $failures = 0;
        $bytes = 0;
        $started = 0;
        for ($index = -$warmup; $index < $iterations; $index++) {
            if ($index === 0) {
                $started = hrtime(true);
            }
            $body = curl_exec($curl);
            $valid = is_string($body)
                && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200
                && ScheduleResponse::isValid($body, $expectedRows, $agency);
            if ($index < 0) {
                if (!$valid) {
                    $report['error_context'] = [
                        'phase' => 'warmup', 'scenario' => $name,
                        'http_status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
                        'curl_error_code' => curl_errno($curl),
                    ];
                    throw new RuntimeException('Warmup failed: ' . $name);
                }
                continue;
            }
            if (!$valid) {
                $failures++;
                continue;
            }
            $samples[] = (float) curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000;
            $bytes += strlen($body);
        }
        $elapsed = (hrtime(true) - $started) / 1e9;
        $report['scenarios'][$name] = [
            'path' => $path,
            'expected_rows' => $expectedRows,
            'successes' => count($samples),
            'failures' => $failures,
            'elapsed_seconds' => $elapsed,
            'successful_requests_per_second' => count($samples) / $elapsed,
            'response_bytes_total' => $bytes,
            'latency' => $samples === [] ? null : Statistics::summarize($samples),
        ];
    }
    $report['status'] = array_sum(array_column($report['scenarios'], 'failures')) === 0 ? 'passed' : 'failed';
} catch (Throwable $exception) {
    // URL、レスポンス本文、環境変数を含む例外メッセージを成果物へ出さない。
    $report['error'] = $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Benchmark aborted.';
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
exit($report['status'] === 'passed' ? 0 : 1);
