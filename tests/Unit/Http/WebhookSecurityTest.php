<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use Tests\Support\InMemoryProcessedTwitchWebhookMessages;
use App\Application\PlatformWebhookSubscription\ReceiveTwitCastingWebhook;
use App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook;
use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Http\ApiKeyAuthentication;
use App\Http\Controller\TwitchWebhookController;
use App\Http\Controller\TwitCastingWebhookController;
use App\Http\Controller\YouTubeWebhookController;
use App\Http\Router;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use DateTimeImmutable;
use DateTimeZone;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

final class WebhookSecurityTest extends TestCase
{
    private PlatformVideoUpdateTargetRepositoryInterface&MockObject $targets;
    private PlatformWebhookSubscriptionRepositoryInterface&MockObject $subscriptions;
    private TwitchStreamRepositoryInterface&MockObject $streams;
    private TwitCastingMovieRepositoryInterface&MockObject $movies;
    private TwitchHelixApiClientInterface&MockObject $helix;
    private TwitchWebhookClientInterface&MockObject $webhooks;
    private Router $router;

    protected function setUp(): void
    {
        $this->targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $this->subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $this->streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $this->movies = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $this->helix = $this->createMock(TwitchHelixApiClientInterface::class);
        $this->webhooks = $this->createMock(TwitchWebhookClientInterface::class);
        $logger = new NullLogger();
        $youtubeConfig = new YouTubeWebhookConfig(
            'https://hub.example',
            'https://callback.example/api/webhooks/youtube',
            86400,
            3600,
            'verify-token',
            'youtube-secret',
        );
        $controllers = [
            YouTubeWebhookController::class => new YouTubeWebhookController(
                new VerifyYouTubeWebhookSubscription($youtubeConfig, $this->subscriptions, $logger),
                new ReceiveYouTubeWebhook($youtubeConfig, $this->targets, $logger),
            ),
            TwitCastingWebhookController::class => new TwitCastingWebhookController(
                new ReceiveTwitCastingWebhook(
                    new TwitCastingWebhookConfig('https://apiv2.twitcasting.tv', 'casting-signature'),
                    $this->movies,
                    $logger,
                ),
            ),
            TwitchWebhookController::class => new TwitchWebhookController(
                new ReceiveTwitchEventSubWebhook(
                    new TwitchWebhookConfig('https://callback.example/api/webhooks/twitch', 'eventsub-secret'),
                    $this->webhooks,
                    $this->helix,
                    $this->streams,
                    $this->subscriptions,
                    $logger,
                    new InMemoryProcessedTwitchWebhookMessages(),
                ),
            ),
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static fn (string $id): object => $controllers[$id]);
        $this->router = new Router($container, new ApiKeyAuthentication('test-key'));
        foreach (require __DIR__ . '/../../../config/routes/routes.php' as $route) {
            $this->router->add($route['method'], $route['path'], $route['handler']);
        }
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function youtubeSignatures(): iterable
    {
        yield 'missing' => ['<feed/>', null];
        yield 'empty' => ['<feed/>', ''];
        yield 'wrong' => ['<feed/>', 'sha1=' . str_repeat('0', 40)];
        yield 'algorithm' => ['<feed/>', 'sha256=' . str_repeat('0', 64)];
        yield 'duplicate' => ['<feed/>', 'sha1=invalid, sha1=invalid'];
        yield 'tampered' => ['<feed/> ', 'sha1=' . hash_hmac('sha1', '<feed/>', 'youtube-secret')];
        yield '不正XMLと不正署名' => ['<feed>', 'sha1=' . str_repeat('0', 40)];
    }

    #[DataProvider('youtubeSignatures')]
    public function testYoutubeRejectsForgedSignaturesBeforeParsing(string $body, ?string $signature): void
    {
        $this->expectNoSideEffects();
        $headers = $signature === null ? [] : ['X-Hub-Signature' => $signature];

        $response = $this->router->handle(new ServerRequest('POST', '/api/webhooks/youtube', $headers, $body));

        self::assertSame(403, $response->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidXml(): iterable
    {
        yield 'malformed' => ['<feed>'];
        $entities = '<!ENTITY a "text">';
        for ($level = 1; $level <= 8; $level++) {
            $previous = $level === 1 ? 'a' : 'a' . ($level - 1);
            $entities .= '<!ENTITY a' . $level . ' "' . str_repeat('&' . $previous . ';', 10) . '">';
        }
        yield 'entity-expansion' => ['<!DOCTYPE feed [' . $entities . ']><feed>&a8;</feed>'];
    }

    #[DataProvider('invalidXml')]
    public function testYoutubeRejectsMalformedXmlAndEntityExpansion(string $body): void
    {
        $this->expectNoSideEffects();

        self::assertSame(400, $this->router->handle($this->youtubeRequest($body))->getStatusCode());
    }

    public function testYoutubeRestoresTheLibxmlErrorMode(): void
    {
        $this->expectNoSideEffects();
        $previous = libxml_use_internal_errors(false);
        try {
            $response = $this->router->handle($this->youtubeRequest('<feed>'));
            self::assertSame(400, $response->getStatusCode());
            self::assertFalse(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
            libxml_clear_errors();
        }
    }

    public function testYoutubeExternalEntitiesNeverBecomeUpdateTargets(): void
    {
        $this->expectNoSideEffects();
        $body = '<!DOCTYPE feed [<!ENTITY xxe SYSTEM "file:///not-a-real-secret">]>'
            . '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . '<entry><yt:videoId>&xxe;</yt:videoId><updated>2026-01-01T00:00:00Z</updated></entry></feed>';

        self::assertContains($this->router->handle($this->youtubeRequest($body))->getStatusCode(), [200, 400]);
    }

    public function testYoutubeSkipsInvalidDatesWithoutDroppingOtherEntries(): void
    {
        $this->targets->expects(self::once())->method('save')
            ->with(self::callback(static fn ($target): bool => $target->getVideoId() === 'valid-video'));
        $this->targets->expects(self::never())->method('saveAll');
        $body = '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . '<entry><yt:videoId>invalid-video</yt:videoId><updated>not-a-date</updated></entry>'
            . '<entry><yt:videoId>valid-video</yt:videoId><updated>2026-01-01T00:00:00Z</updated></entry>'
            . '</feed>';

        self::assertSame(200, $this->router->handle($this->youtubeRequest($body))->getStatusCode());
    }

    /** @return iterable<string, array{int}> */
    public static function invalidEntryPositions(): iterable
    {
        yield '先頭' => [0];
        yield '途中' => [1];
        yield '末尾' => [2];
    }

    #[DataProvider('invalidEntryPositions')]
    public function testYoutubeSavesEveryValidEntryRegardlessOfTheInvalidDatePosition(int $position): void
    {
        $this->targets->expects(self::never())->method('save');
        $saved = [];
        $this->targets->expects(self::once())->method('saveAll')
            ->willReturnCallback(static function (array $targets) use (&$saved): void {
                $saved = $targets;
            });
        $entries = [
            '<entry><yt:videoId>first-valid</yt:videoId><updated>2026-01-01T00:00:00Z</updated></entry>',
            '<entry><yt:videoId>second-valid</yt:videoId><updated>2026-01-02T00:00:00Z</updated></entry>',
        ];
        array_splice($entries, $position, 0, [
            '<entry><yt:videoId>invalid</yt:videoId><updated>not-a-date</updated></entry>',
        ]);
        $body = '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . implode('', $entries) . '</feed>';

        $response = $this->router->handle($this->youtubeRequest($body));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['first-valid', 'second-valid'], array_map(
            static fn (PlatformVideoUpdateTarget $target): string => $target->getVideoId(),
            $saved,
        ));
    }

    public function testCastingRejectsWrongSignatureBeforeInspectingAnInvalidMovie(): void
    {
        $this->expectNoSideEffects();
        $body = json_encode(['signature' => 'wrong', 'movie' => true], JSON_THROW_ON_ERROR);

        $response = $this->router->handle(new ServerRequest('POST', '/api/webhooks/twitcasting', [], $body));

        self::assertSame(403, $response->getStatusCode());
    }

    /** @return iterable<string, array{string, int}> */
    public static function castingBodies(): iterable
    {
        foreach (['{', 'null', 'true', '123', '"text"', '[]'] as $body) {
            yield $body => [$body, 400];
        }
        foreach ([null, '', false, 0, ['casting-signature'], 'wrong'] as $signature) {
            yield 'signature-' . json_encode($signature) => [json_encode(['signature' => $signature]), 403];
        }
        foreach ([null, [], 'text', true, 123, ['id' => 'partial']] as $movie) {
            yield 'movie-' . json_encode($movie) => [json_encode([
                'signature' => 'casting-signature',
                'movie' => $movie,
            ]), 400];
        }
    }

    #[DataProvider('castingBodies')]
    public function testCastingRejectsInvalidJsonAndMovieTypes(string $body, int $expectedStatus): void
    {
        $this->expectNoSideEffects();

        $response = $this->router->handle(new ServerRequest('POST', '/api/webhooks/twitcasting', [], $body));

        self::assertSame($expectedStatus, $response->getStatusCode());
    }

    /** @return iterable<string, array{string, string}> */
    public static function twitchBodies(): iterable
    {
        foreach (['{', 'null', 'true', '123', '"text"', '[]', '{}'] as $body) {
            foreach (['webhook_callback_verification', 'revocation', 'notification'] as $type) {
                yield "$type $body" => [$body, $type];
            }
        }
        $payloads = [
            ['challenge' => ['array']],
            ['challenge' => 'ok', 'subscription' => 'text'],
            ['challenge' => 'ok', 'subscription' => ['type' => null]],
            ['challenge' => 'ok', 'subscription' => ['type' => ['stream.online']]],
            ['subscription' => ['type' => 'stream.online', 'condition' => ['broadcaster_user_id' => 'user-1']]],
            ['subscription' => ['type' => 'stream.online'], 'event' => 'text'],
            ['subscription' => ['type' => 'stream.online'], 'event' => []],
            ['subscription' => ['type' => 'stream.online'], 'event' => ['id' => 's', 'broadcaster_user_id' => []]],
            ['subscription' => ['type' => 'stream.offline'], 'event' => ['id' => []]],
        ];
        foreach ($payloads as $index => $payload) {
            foreach (['webhook_callback_verification', 'revocation', 'notification'] as $type) {
                if ($index === 4 && $type === 'revocation') {
                    continue;
                }
                yield "$type shape-$index" => [json_encode($payload, JSON_THROW_ON_ERROR), $type];
            }
        }
    }

    #[DataProvider('twitchBodies')]
    public function testTwitchValidatesSignedPayloadBeforeAnySideEffect(string $body, string $type): void
    {
        $this->expectNoSideEffects();

        $response = $this->router->handle($this->twitchRequest($body, $type));

        self::assertSame(400, $response->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function twitchHeaderNames(): iterable
    {
        foreach (['Id', 'Timestamp', 'Type', 'Signature'] as $suffix) {
            yield $suffix => ['Twitch-Eventsub-Message-' . $suffix];
        }
    }

    #[DataProvider('twitchHeaderNames')]
    public function testTwitchRejectsMissingAndDuplicateHeaders(string $header): void
    {
        $this->expectNoSideEffects();
        $request = $this->twitchRequest('{"challenge":"ok"}', 'webhook_callback_verification');
        self::assertSame(400, $this->router->handle($request->withoutHeader($header))->getStatusCode());
        $response = $this->router->handle($request->withAddedHeader($header, 'duplicate'));
        self::assertContains($response->getStatusCode(), [400, 403]);
    }

    public function testTwitchRejectsBodyTamperingBeforeParsing(): void
    {
        $this->expectNoSideEffects();
        $request = $this->twitchRequest('{}', 'notification');
        $request = $request->withBody(\Nyholm\Psr7\Stream::create('{'));

        self::assertSame(403, $this->router->handle($request)->getStatusCode());
    }

    /** @return iterable<string, array{string, int}> */
    public static function replayTimestamps(): iterable
    {
        yield '過去の許容範囲外' => ['-11 minutes', 403];
        yield '未来の許容範囲外' => ['+11 minutes', 403];
        yield '不正な日時形式' => ['not-a-timestamp', 400];
        yield '絶対日時でない文字列' => ['tomorrow', 400];
    }

    #[DataProvider('replayTimestamps')]
    public function testTwitchRejectsSignedMessagesOutsideTheTimeWindow(string $value, int $status): void
    {
        $this->expectNoSideEffects();
        $timestamp = $status === 403
            ? (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z')
            : $value;

        $response = $this->router->handle($this->twitchRequest(
            $this->twitchChallengeBody(),
            'webhook_callback_verification',
            $timestamp,
        ));

        self::assertSame($status, $response->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedTimeOffsets(): iterable
    {
        yield '過去9分' => ['-9 minutes'];
        yield '未来5分' => ['+5 minutes'];
        yield '未来9分' => ['+9 minutes'];
    }

    #[DataProvider('acceptedTimeOffsets')]
    public function testTwitchAcceptsSignedChallengesInsideTheDefaultTimeWindow(string $offset): void
    {
        $this->subscriptions->expects(self::once())->method('save');
        $this->helix->expects(self::never())->method('findStreamsByUserIds');
        $this->webhooks->expects(self::never())->method('registerWebhook');
        $timestamp = (new DateTimeImmutable($offset, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $response = $this->router->handle($this->twitchRequest(
            $this->twitchChallengeBody(),
            'webhook_callback_verification',
            $timestamp,
        ));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsupportedTwitchMessages(): iterable
    {
        $payload = [
            'challenge' => 'challenge-value',
            'subscription' => [
                'id' => 'subscription-id',
                'type' => 'future.event',
                'version' => '1',
                'status' => 'enabled',
                'condition' => ['broadcaster_user_id' => 'user-1'],
                'transport' => ['method' => 'webhook', 'callback' => 'https://callback.example/api/webhooks/twitch'],
            ],
            'event' => ['broadcaster_user_id' => 'user-1'],
        ];
        foreach (['future_message', 'notification', 'revocation', 'webhook_callback_verification'] as $type) {
            $payload['subscription']['status'] = match ($type) {
                'webhook_callback_verification' => 'webhook_callback_verification_pending',
                'revocation' => 'authorization_revoked',
                default => 'enabled',
            };
            yield $type => [json_encode($payload, JSON_THROW_ON_ERROR), $type];
        }
    }

    #[DataProvider('unsupportedTwitchMessages')]
    public function testTwitchAcknowledgesUnsupportedMessagesWithoutAnySideEffect(string $body, string $type): void
    {
        $this->expectNoSideEffects();

        $response = $this->router->handle($this->twitchRequest($body, $type));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    public function testTwitchAcceptsAFreshSignedChallengeWithoutAnApiKey(): void
    {
        $this->subscriptions->expects(self::once())->method('save')
            ->with(self::callback(static function (PlatformWebhookSubscription $subscription): bool {
                return $subscription->getPlatformUserId() === 'user-1'
                    && $subscription->getEventType() === 'stream.online';
            }));

        $response = $this->router->handle($this->twitchRequest(
            $this->twitchChallengeBody(),
            'webhook_callback_verification',
        ));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    public function testTwitchDoesNotResubscribeTwiceForTheSameRevocation(): void
    {
        $this->subscriptions->expects(self::once())->method('delete');
        $this->subscriptions->expects(self::once())->method('save');
        $this->webhooks->expects(self::once())->method('registerWebhook');
        $body = '{"subscription":{"type":"stream.online","condition":{"broadcaster_user_id":"user-1"}}}';
        $request = $this->twitchRequest($body, 'revocation');

        self::assertSame(204, $this->router->handle($request)->getStatusCode());
        // 同じ本文を新しいストリームで再送する。
        // 読み取り位置が末尾に到達したストリームを再利用しない。
        $retry = $request->withBody(\Nyholm\Psr7\Stream::create($body));
        self::assertSame(204, $this->router->handle($retry)->getStatusCode());
    }

    public function testTwitchRepeatsTheChallengeResponseWithoutSavingTheSubscriptionTwice(): void
    {
        $this->subscriptions->expects(self::once())->method('save');
        $this->helix->expects(self::never())->method('findStreamsByUserIds');
        $this->webhooks->expects(self::never())->method('registerWebhook');
        $body = $this->twitchChallengeBody();
        $request = $this->twitchRequest($body, 'webhook_callback_verification');

        $first = $this->router->handle($request);
        $second = $this->router->handle($request->withBody(\Nyholm\Psr7\Stream::create($body)));

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $second->getStatusCode());
        self::assertSame('challenge-value', (string) $first->getBody());
        self::assertSame('challenge-value', (string) $second->getBody());
    }

    public function testTwitchProcessesDifferentMessageIdsEvenWhenTheirBodiesAreIdentical(): void
    {
        $this->subscriptions->expects(self::exactly(2))->method('delete');
        $this->subscriptions->expects(self::exactly(2))->method('save');
        $this->webhooks->expects(self::exactly(2))->method('registerWebhook');
        $body = '{"subscription":{"type":"stream.online","condition":{"broadcaster_user_id":"user-1"}}}';
        $first = $this->twitchRequest($body, 'revocation', messageId: 'first-id');
        $second = $this->twitchRequest($body, 'revocation', messageId: 'second-id');

        self::assertSame(204, $this->router->handle($first)->getStatusCode());
        self::assertSame(204, $this->router->handle($second)->getStatusCode());
    }

    public function testTwitchRetriesTheSameMessageAfterAnUnsuccessfulAttempt(): void
    {
        $attempts = 0;
        $this->webhooks->expects(self::exactly(2))->method('registerWebhook')
            ->willReturnCallback(static function () use (&$attempts): void {
                $attempts++;
                if ($attempts === 1) {
                    throw new RuntimeException('登録の一時的な失敗');
                }
            });
        $this->subscriptions->expects(self::exactly(2))->method('delete');
        $this->subscriptions->expects(self::once())->method('save');
        $body = '{"subscription":{"type":"stream.online","condition":{"broadcaster_user_id":"user-1"}}}';
        $request = $this->twitchRequest($body, 'revocation');
        try {
            $failed = $this->router->handle($request);
            self::assertGreaterThanOrEqual(500, $failed->getStatusCode(), '外部APIの失敗を成功扱いにしてはいけません');
        } catch (RuntimeException $exception) {
            self::assertSame('登録の一時的な失敗', $exception->getMessage());
        }

        $response = $this->router->handle($request->withBody(\Nyholm\Psr7\Stream::create($body)));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame(2, $attempts);
    }

    /** @return iterable<string, array{array<string, mixed>, int}> */
    public static function youtubeVerificationQueries(): iterable
    {
        foreach (['hub_mode', 'hub_topic', 'hub_challenge', 'hub_lease_seconds'] as $key) {
            foreach ([null, [], ['value'], true, 123] as $index => $value) {
                yield "$key type-$index" => [[$key => $value], 400];
            }
        }
        foreach ([null, '', ['verify-token'], true, 'wrong', '0e12345'] as $index => $value) {
            yield "token-$index" => [['hub_verify_token' => $value], 403];
        }
        foreach (['0', '-1', '1.5', '1e3', ' 100', "100\n", '864001', '9223372036854775807', str_repeat('9', 1000)] as $index => $value) {
            yield "lease-$index" => [['hub_lease_seconds' => $value], 400];
        }
        $topics = [
            'http://www.youtube.com/feeds/videos.xml?channel_id=UC123',
            'https://www.youtube.com.evil.example/feeds/videos.xml?channel_id=UC123',
            'https://www.youtube.com@evil.example/feeds/videos.xml?channel_id=UC123',
            'https://www.youtube.com/feeds/videos.xml?channel_id[]=UC123',
            'https://www.youtube.com/feeds/videos.xml?channel_id=',
            'file:///feeds/videos.xml?channel_id=UC123',
        ];
        foreach ($topics as $index => $topic) {
            yield "topic-$index" => [['hub_topic' => $topic], 404];
        }
    }

    #[DataProvider('youtubeVerificationQueries')]
    public function testYoutubeVerificationRejectsPollutedQueriesBeforeSaving(array $changes, int $status): void
    {
        $this->expectNoSideEffects();
        $parameters = array_replace([
            'hub_mode' => 'subscribe',
            'hub_topic' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123',
            'hub_challenge' => 'challenge-value',
            'hub_lease_seconds' => '86400',
            'hub_verify_token' => 'verify-token',
        ], $changes);
        $request = (new ServerRequest('GET', '/api/webhooks/youtube'))->withQueryParams($parameters);

        self::assertSame($status, $this->router->handle($request)->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedLeaseSeconds(): iterable
    {
        yield '最小値' => ['1'];
        yield '上限の1秒前' => ['863999'];
        yield '上限ちょうど' => ['864000'];
    }

    #[DataProvider('acceptedLeaseSeconds')]
    public function testYoutubeAcceptsLeaseBoundariesAndSavesTheActualLease(string $lease): void
    {
        $saved = [];
        $this->subscriptions->expects(self::once())->method('save')
            ->willReturnCallback(static function (PlatformWebhookSubscription $subscription) use (&$saved): void {
                $saved[] = $subscription;
            });
        $before = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $request = (new ServerRequest('GET', '/api/webhooks/youtube'))->withQueryParams([
            'hub_mode' => 'subscribe',
            'hub_topic' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123',
            'hub_challenge' => 'challenge-value',
            'hub_lease_seconds' => $lease,
            'hub_verify_token' => 'verify-token',
        ]);

        $response = $this->router->handle($request);
        $after = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
        self::assertCount(1, $saved);
        self::assertSame('UC123', $saved[0]->getPlatformUserId());
        $expiresAt = $saved[0]->getExpiresAt();
        self::assertNotNull($expiresAt);
        self::assertGreaterThanOrEqual($before->getTimestamp() + (int) $lease, $expiresAt->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp() + (int) $lease, $expiresAt->getTimestamp());
    }

    private function twitchChallengeBody(): string
    {
        return json_encode([
            'challenge' => 'challenge-value',
            'subscription' => ['type' => 'stream.online', 'condition' => ['broadcaster_user_id' => 'user-1']],
        ], JSON_THROW_ON_ERROR);
    }

    private function youtubeRequest(string $body): ServerRequest
    {
        return new ServerRequest('POST', '/api/webhooks/youtube', [
            'X-Hub-Signature' => 'sha1=' . hash_hmac('sha1', $body, 'youtube-secret'),
        ], $body);
    }

    private function twitchRequest(
        string $body,
        string $type,
        ?string $timestamp = null,
        string $messageId = 'message-id',
    ): ServerRequest {
        $timestamp ??= (new DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        return new ServerRequest('POST', '/api/webhooks/twitch', [
            'Twitch-Eventsub-Message-Id' => $messageId,
            'Twitch-Eventsub-Message-Timestamp' => $timestamp,
            'Twitch-Eventsub-Message-Type' => $type,
            'Twitch-Eventsub-Message-Signature' => 'sha256=' . hash_hmac(
                'sha256',
                $messageId . $timestamp . $body,
                'eventsub-secret',
            ),
        ], $body);
    }

    private function expectNoSideEffects(): void
    {
        foreach (['save', 'saveAll', 'delete', 'replaceAllByPlatformId'] as $method) {
            $this->subscriptions->expects(self::never())->method($method);
        }
        foreach (['save', 'saveAll', 'deleteAllByPlatformIdAndVideoIds'] as $method) {
            $this->targets->expects(self::never())->method($method);
        }
        foreach (['save', 'saveAll', 'end'] as $method) {
            $this->streams->expects(self::never())->method($method);
        }
        $this->movies->expects(self::never())->method('saveAll');
        $this->helix->expects(self::never())->method('findStreamsByUserIds');
        $this->webhooks->expects(self::never())->method('registerWebhook');
    }
}
