<?php

declare(strict_types=1);

use App\Infrastructure\Database\Connection;
use Benchmark\Configuration;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/Configuration.php';

try {
    if (getenv('DB_HOST') !== 'mysql' || getenv('DB_NAME') !== 'livestreamdb_benchmark_test') {
        throw new RuntimeException('Dedicated benchmark database required.');
    }
    $rows = Configuration::integer('BENCHMARK_ROWS', getenv('BENCHMARK_ROWS'), 250, 1, 25000);
    $sharedIds = Configuration::integer('BENCHMARK_SHARED_USER_IDS', getenv('BENCHMARK_SHARED_USER_IDS'), 0, 0, 1);
    $userId = static fn (int $platform, int $index): string
        => ($sharedIds === 1 ? 'benchmark-' : 'benchmark-' . $platform . '-') . $index;
    $pdo = (new Connection(
        'mysql:host=mysql;port=3306;dbname=livestreamdb_benchmark_test;charset=utf8mb4',
        'benchmark',
        'benchmark-only-password',
    ))->getConnection();
    $tables = ['talents', 'agencies', 'agency_talents', 'platform_users',
        'youtube_videos', 'twitcasting_movies', 'twitch_streams', 'twitch_videos'];
    foreach ($tables as $table) {
        if ((int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
            throw new RuntimeException('Benchmark tables must be empty.');
        }
    }
    if (in_array('--check', $_SERVER['argv'] ?? [], true)) {
        exit(0);
    }
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO agencies VALUES ('benchmark-even', 'Benchmark even', 'even'), "
        . "('benchmark-odd', 'Benchmark odd', 'odd')");
    $talent = $pdo->prepare('INSERT INTO talents VALUES (?, ?, ?)');
    $membership = $pdo->prepare('INSERT INTO agency_talents VALUES (?, ?)');
    $user = $pdo->prepare('INSERT INTO platform_users VALUES (?, ?, ?, ?, ?, NULL)');
    for ($index = 0; $index < 20; $index++) {
        $id = 'benchmark-' . $index;
        $talent->execute([$id, 'Benchmark talent ' . $index, '#123456']);
        $membership->execute([$index % 2 === 0 ? 'benchmark-even' : 'benchmark-odd', $id]);
        foreach ([1, 2, 3] as $platform) {
            $platformUserId = $userId($platform, $index);
            $user->execute([$platform, $platformUserId, $id, $platformUserId, 'Benchmark user ' . $index]);
        }
    }
    $youtube = $pdo->prepare('INSERT INTO youtube_videos '
        . '(video_id, channel_id, title, thumbnail_url, privacy_status, is_live_streaming, published_at) '
        . "VALUES (?, ?, ?, '', 'public', 0, UTC_TIMESTAMP())");
    $twitcasting = $pdo->prepare('INSERT INTO twitcasting_movies '
        . '(movie_id, user_id, title, link, is_live, is_recorded, duration, created_at, '
        . 'is_collabo, is_protected, is_membership) VALUES (?, ?, ?, ?, 0, 1, 60, UTC_TIMESTAMP(), 0, 0, 0)');
    $stream = $pdo->prepare('INSERT INTO twitch_streams '
        . '(stream_id, user_id, title, thumbnail_url, started_at, ended_at) '
        . "VALUES (?, ?, ?, '', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
    $video = $pdo->prepare('INSERT INTO twitch_videos '
        . '(video_id, stream_id, user_id, title, thumbnail_url, type, duration, created_at, published_at) '
        . "VALUES (?, ?, ?, ?, '', 'archive', 60, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
    for ($index = 0; $index < $rows; $index++) {
        $id = 'benchmark-' . $index;
        $owner = $index % 20;
        $title = 'Benchmark video ' . $index . ' ' . str_repeat('x', 64);
        $youtube->execute([$id, $userId(1, $owner), $title]);
        $twitcasting->execute([$id, $userId(2, $owner), $title, 'https://example.invalid/' . $id]);
        $stream->execute([$id, $userId(3, $owner), $title]);
        $video->execute(['archive-' . $id, 'archive-stream-' . $id, $userId(3, $owner), $title]);
    }
    $pdo->commit();
    $fixture = [
        'rows_per_kind' => $rows,
        'shared_platform_user_ids' => $sharedIds === 1,
        'total_rows' => $rows * 4,
        'talents' => 20,
        'agencies' => 2,
        'server_php' => PHP_VERSION,
        'database_version' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
        'pcov_enabled' => ini_get('pcov.enabled'),
    ];
    file_put_contents('/tmp/benchmark-fixture.json', json_encode($fixture, JSON_THROW_ON_ERROR));
    echo "Synthetic fixture ready.\n";
} catch (Throwable) {
    fwrite(STDERR, "Benchmark database is unavailable, nonempty, or not dedicated.\n");
    exit(1);
}
