<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Http\ApiSecurityTest as ApiSecurityUnitTest;

final class ApiSecurityTest extends TestCase
{
    private string $baseUrl;
    private string $apiKey;

    protected function setUp(): void
    {
        $baseUrl = getenv('SECURITY_TEST_BASE_URL');
        if ($baseUrl === false || $baseUrl === '') {
            self::markTestSkipped('実行条件: SECURITY_TEST_BASE_URLを指定してください。');
        }
        self::assertContains(parse_url($baseUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', 'nginx']);
        self::assertSame('http', parse_url($baseUrl, PHP_URL_SCHEME));
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $this->environment('SECURITY_TEST_API_KEY');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function unauthorizedRequests(): iterable
    {
        // HTTPテストでは、PHPに到達するメソッドを検証する。
        foreach (ApiSecurityUnitTest::unauthorizedRequests() as $name => [$method, $path, $body]) {
            if ($method === 'TRACE') {
                continue;
            }
            yield $name => [$method, $path, $body];
        }
    }

    #[DataProvider('unauthorizedRequests')]
    public function testAuthenticationCannotBeBypassedOverHttp(string $method, string $path, string $body): void
    {
        // 正しいキーはボディ以外（クエリ・ヘッダー）にだけ置く。
        $body = str_replace('test-key', rawurlencode($this->apiKey), $body);
        $response = $this->request($method, $path . '?' . http_build_query(['key' => $this->apiKey]), $body, [
            'Content-Type: application/x-www-form-urlencoded',
            'Authorization: Bearer ' . $this->apiKey,
            'X-Api-Key: ' . $this->apiKey,
            'Origin: https://allowed.example',
            'X-HTTP-Method-Override: POST',
        ]);

        self::assertSame(404, $response['status']);
        if ($method !== 'HEAD') {
            self::assertSame('{"error":"Not Found"}', $response['body']);
        }
        self::assertArrayNotHasKey('allow', $response['headers']);
        self::assertArrayNotHasKey('access-control-allow-methods', $response['headers']);
    }

    public function testPreflightIsNotFoundEvenWithQueryKey(): void
    {
        // プリフライトにはボディが無いため認証できず、常に404となる。
        $response = $this->request('OPTIONS', '/api/schedules?' . http_build_query(['key' => $this->apiKey]), '', [
            'Origin: https://allowed.example',
            'Access-Control-Request-Method: POST',
        ]);

        self::assertSame(404, $response['status']);
        self::assertSame('{"error":"Not Found"}', $response['body']);
        self::assertArrayNotHasKey('access-control-allow-methods', $response['headers']);
    }

    public function testLegacyGetWithQueryKeyIsNotFound(): void
    {
        $response = $this->request('GET', '/api/schedules?' . http_build_query(['key' => $this->apiKey]));

        self::assertSame(404, $response['status']);
        self::assertSame('{"error":"Not Found"}', $response['body']);
    }

    public function testPostWithBodyKeyUsesTheActualHttpEntrypoint(): void
    {
        $response = $this->request('POST', '/api/schedules', http_build_query(['key' => $this->apiKey]), [
            'Content-Type: application/x-www-form-urlencoded',
        ]);

        self::assertSame(200, $response['status']);
        self::assertIsArray(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['all_schedules']);
    }

    /** @return iterable<string, array{string}> */
    public static function suspiciousPaths(): iterable
    {
        $paths = [
            '/api%2Fschedules',
            '//api/schedules',
            '/api/webhooks/../schedules',
            '/api/webhooks/%2e%2e/schedules',
            '/api/webhooks-other/schedules',
            '/api/schedules/',
        ];
        foreach ($paths as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('suspiciousPaths')]
    public function testPathNormalizationCannotBypassAuthentication(string $path): void
    {
        $response = $this->request('GET', $path);

        self::assertSame(404, $response['status']);
        self::assertSame('{"error":"Not Found"}', $response['body']);
    }

    /** @return iterable<string, array{string}> */
    public static function untrustedOrigins(): iterable
    {
        foreach (['null', 'https://allowed.example.evil.example', 'https://evil.example', 'http://allowed.example'] as $origin) {
            yield $origin => [$origin];
        }
    }

    #[DataProvider('untrustedOrigins')]
    public function testCorsDoesNotReflectUntrustedOrigins(string $origin): void
    {
        $response = $this->request('OPTIONS', '/api/schedules?' . http_build_query(['key' => $this->apiKey]), '', [
            'Origin: ' . $origin,
        ]);

        self::assertSame(404, $response['status']);
        self::assertArrayNotHasKey('access-control-allow-origin', $response['headers']);
    }

    public function testSqlPayloadsCannotEscapeAgencyFilteringOrDeleteData(): void
    {
        $pdo = $this->connection();
        $prefix = 'security-' . bin2hex(random_bytes(8));
        $title = '<script>alert("test")</script>\' OR 1=1 --';
        try {
            foreach (['a', 'b'] as $suffix) {
                $id = $prefix . '-' . $suffix;
                $pdo->prepare('INSERT INTO talents (id, name) VALUES (?, ?)')->execute([$id, $id]);
                $pdo->prepare('INSERT INTO agencies (id, name, short_name) VALUES (?, ?, ?)')->execute([$id, $id, $id]);
                $pdo->prepare('INSERT INTO agency_talents (agency_id, talent_id) VALUES (?, ?)')->execute([$id, $id]);
                $pdo->prepare(
                    'INSERT INTO platform_users (platform_id, platform_user_id, talent_id, display_id, name)
                    VALUES (1, ?, ?, ?, ?)',
                )->execute([$id, $id, $id, $id]);
                $pdo->prepare(
                    'INSERT INTO youtube_videos
                    (video_id, channel_id, title, thumbnail_url, privacy_status, is_live_streaming, published_at)
                    VALUES (?, ?, ?, ?, ?, 0, UTC_TIMESTAMP())',
                )->execute([$id, $id, $title, '', 'public']);
            }
            $response = $this->requestSchedules($this->agencyPath($prefix . '-a'));
            self::assertSame(200, $response['status']);
            self::assertStringStartsWith('application/json', $response['headers']['content-type'] ?? '');
            $schedules = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['all_schedules'];
            self::assertCount(1, $schedules);
            self::assertSame($prefix . '-a', $schedules[0]['video_id']);
            self::assertSame($title, $schedules[0]['title']);

            foreach (["' OR 1=1 --", "x'; DELETE FROM talents; --", "' UNION SELECT NULL --", $prefix . '%'] as $id) {
                $response = $this->requestSchedules($this->agencyPath($id));
                self::assertSame(200, $response['status']);
                self::assertSame([], json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['all_schedules']);
            }
            $statement = $pdo->prepare('SELECT COUNT(*) FROM talents WHERE id IN (?, ?)');
            $statement->execute([$prefix . '-a', $prefix . '-b']);
            self::assertSame(2, (int) $statement->fetchColumn());
        } finally {
            // 検証用に追加した行だけを削除する。
            foreach (['a', 'b'] as $suffix) {
                $id = $prefix . '-' . $suffix;
                $pdo->prepare('DELETE FROM youtube_videos WHERE video_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM platform_users WHERE platform_id = 1 AND platform_user_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM agency_talents WHERE agency_id = ? AND talent_id = ?')->execute([$id, $id]);
                $pdo->prepare('DELETE FROM agencies WHERE id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$id]);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function malformedCastingBodies(): iterable
    {
        yield 'invalid-json' => ['{'];
        yield 'invalid-movie' => ['{"signature":"casting-signature","movie":true}'];
    }

    #[DataProvider('malformedCastingBodies')]
    public function testMalformedWebhookReturnsClientErrorWithoutChangingMovies(string $body): void
    {
        $pdo = $this->connection();
        $before = $pdo->query('SELECT * FROM twitcasting_movies ORDER BY movie_id')->fetchAll(PDO::FETCH_ASSOC);

        $response = $this->request('POST', '/api/webhooks/twitcasting', $body, ['Content-Type: application/json']);

        self::assertSame($before, $pdo->query('SELECT * FROM twitcasting_movies ORDER BY movie_id')->fetchAll(PDO::FETCH_ASSOC));
        self::assertSame(400, $response['status']);
    }

    /** @return iterable<string, array{string|list<string>, string, int, int}> */
    public static function twitchChallenges(): iterable
    {
        yield 'invalid-array' => [['invalid-array'], 'now', 400, 0];
        yield 'stale' => ['challenge-value', '-11 minutes', 403, 0];
        yield 'fresh' => ['challenge-value', 'now', 200, 1];
    }

    /** @param string|list<string> $challenge */
    #[DataProvider('twitchChallenges')]
    public function testTwitchValidatesTheChallengeBeforeSaving(
        string|array $challenge,
        string $time,
        int $expectedStatus,
        int $expectedSaved,
    ): void {
        $pdo = $this->connection();
        $id = 'security-' . bin2hex(random_bytes(8));
        try {
            $pdo->prepare('INSERT INTO talents (id, name) VALUES (?, ?)')->execute([$id, $id]);
            $pdo->prepare(
                'INSERT INTO platform_users (platform_id, platform_user_id, talent_id, display_id, name)
                VALUES (3, ?, ?, ?, ?)',
            )->execute([$id, $id, $id, $id]);
            $body = json_encode([
                'challenge' => $challenge,
                'subscription' => ['type' => 'stream.online', 'condition' => ['broadcaster_user_id' => $id]],
            ], JSON_THROW_ON_ERROR);
            $timestamp = (new DateTimeImmutable($time, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
            $response = $this->request('POST', '/api/webhooks/twitch', $body, [
                'Content-Type: application/json',
                'Twitch-Eventsub-Message-Id: security-test-message',
                'Twitch-Eventsub-Message-Timestamp: ' . $timestamp,
                'Twitch-Eventsub-Message-Type: webhook_callback_verification',
                'Twitch-Eventsub-Message-Signature: sha256=' . hash_hmac(
                    'sha256',
                    'security-test-message' . $timestamp . $body,
                    'eventsub-secret',
                ),
            ]);
            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM platform_webhook_subscriptions WHERE platform_id = 3 AND platform_user_id = ?',
            );
            $statement->execute([$id]);

            self::assertSame(
                $expectedSaved,
                (int) $statement->fetchColumn(),
                'HTTP ' . $response['status'] . ': challengeの検証結果と購読の保存状態が一致しません。',
            );
            self::assertSame($expectedStatus, $response['status']);
            if ($expectedStatus === 200) {
                self::assertSame($challenge, $response['body']);
            }
        } finally {
            $pdo->prepare('DELETE FROM platform_webhook_subscriptions WHERE platform_id = 3 AND platform_user_id = ?')
                ->execute([$id]);
            $pdo->prepare('DELETE FROM platform_users WHERE platform_id = 3 AND platform_user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$id]);
        }
    }

    public function testYoutubeLeaseOverflowIsRejectedWithoutSaving(): void
    {
        $pdo = $this->connection();
        $id = 'security-' . bin2hex(random_bytes(8));
        $delete = $pdo->prepare(
            'DELETE FROM platform_webhook_subscriptions WHERE platform_id = 1 AND platform_user_id = ?',
        );
        try {
            $pdo->prepare('INSERT INTO talents (id, name) VALUES (?, ?)')->execute([$id, $id]);
            $pdo->prepare(
                'INSERT INTO platform_users (platform_id, platform_user_id, talent_id, display_id, name)
                VALUES (1, ?, ?, ?, ?)',
            )->execute([$id, $id, $id, $id]);
            $query = [
                'hub.mode' => 'subscribe',
                'hub.topic' => 'https://www.youtube.com/feeds/videos.xml?channel_id=' . $id,
                'hub.challenge' => 'challenge-value',
                'hub.lease_seconds' => '86400',
                'hub.verify_token' => 'verify-token',
            ];
            $valid = $this->request('GET', '/api/webhooks/youtube?' . http_build_query($query));
            self::assertSame(200, $valid['status']);
            self::assertSame('challenge-value', $valid['body']);
            $delete->execute([$id]);

            $query['hub.lease_seconds'] = '9223372036854775807';
            $response = $this->request('GET', '/api/webhooks/youtube?' . http_build_query($query));
            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM platform_webhook_subscriptions WHERE platform_id = 1 AND platform_user_id = ?',
            );
            $statement->execute([$id]);
            self::assertSame(
                0,
                (int) $statement->fetchColumn(),
                'HTTP ' . $response['status'] . ': 過大なリース期間の購読が保存されています。',
            );
            self::assertSame(400, $response['status']);
        } finally {
            $delete->execute([$id]);
            $pdo->prepare('DELETE FROM platform_users WHERE platform_id = 1 AND platform_user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$id]);
        }
    }

    private function agencyPath(string $id): string
    {
        return '/api/agencies/' . rawurlencode($id) . '/schedules';
    }

    /**
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function requestSchedules(string $path): array
    {
        return $this->request('POST', $path, http_build_query(['key' => $this->apiKey]), [
            'Content-Type: application/x-www-form-urlencoded',
        ]);
    }

    private function connection(): PDO
    {
        $database = $this->environment('TEST_DB_NAME');
        self::assertStringEndsWith('_test', $database, '実行条件: HTTPテストには専用のテストDBを指定してください。');
        return new PDO(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $this->databaseEnvironment('DB_HOST'),
                $this->databaseEnvironment('DB_PORT'),
                $database,
            ),
            $this->databaseEnvironment('DB_USER'),
            $this->databaseEnvironment('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private function databaseEnvironment(string $name): string
    {
        $value = getenv('TEST_' . $name);
        return is_string($value) && $value !== '' ? $value : $this->environment($name);
    }

    private function environment(string $name): string
    {
        $value = getenv($name);
        self::assertIsString($value, "実行条件: 環境変数{$name}を指定してください。");
        self::assertNotSame('', $value, "環境変数{$name}が空です。");
        return $value;
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function request(string $method, string $path, string $body = '', array $headers = []): array
    {
        $curl = curl_init($this->baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PATH_AS_IS => true,
        ]);
        $raw = curl_exec($curl);
        self::assertIsString($raw, '検証用HTTPサーバーから応答を取得できません。');
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $responseHeaders = [];
        foreach (explode("\r\n", substr($raw, 0, $headerSize)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower($name)] = trim($value);
            }
        }
        return [
            'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'body' => substr($raw, $headerSize),
            'headers' => $responseHeaders,
        ];
    }
}
