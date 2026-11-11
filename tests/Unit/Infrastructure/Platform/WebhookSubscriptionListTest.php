<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform;

use App\Domain\Platform\PlatformId;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\Twitch\TwitchAccessTokenProvider;
use App\Infrastructure\Platform\Twitch\TwitchApiRequestExecutor;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClient;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Infrastructure\Platform\TwitCasting\TwitCastingAccessTokenProvider;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiRequestExecutor;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClient;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class WebhookSubscriptionListTest extends TestCase
{
    public function testTwitchReadsEveryPageAndFiltersCallbackStatusTransportAndEvent(): void
    {
        $online = self::twitchRow('stream.online', 'enabled');
        $offline = self::twitchRow('stream.offline', 'webhook_callback_verification_pending');
        $http = $this->createMock(HttpClientInterface::class);
        $page = 0;
        $http->expects(self::exactly(2))->method('get')
            ->willReturnCallback(static function (string $url, array $headers) use (&$page, $online, $offline): HttpResponse {
                self::assertContains('Authorization: Bearer access-token', $headers);
                if ($page++ === 0) {
                    self::assertSame('https://api.twitch.tv/helix/eventsub/subscriptions', $url);
                    return self::response([
                        'data' => [
                            $online,
                            self::twitchRow('stream.offline', 'notification_failures_exceeded'),
                            self::twitchRow('stream.offline', 'enabled', ['transport' => ['method' => 'webhook', 'callback' => 'https://other.example.com']]),
                            self::twitchRow('stream.offline', 'enabled', ['transport' => ['method' => 'websocket']]),
                            self::twitchRow('channel.follow', 'enabled'),
                            self::twitchRow('stream.online', 'enabled', ['version' => '2']),
                        ],
                        'pagination' => ['cursor' => 'next-page'],
                    ]);
                }
                self::assertSame('https://api.twitch.tv/helix/eventsub/subscriptions?after=next-page', $url);
                return self::response(['data' => [$online, $offline], 'pagination' => []]);
            });
        $subscriptions = $this->twitchClient($http)->findAllSubscriptions();
        self::assertCount(2, $subscriptions);
        self::assertSame(['stream.online', 'stream.offline'], array_map(static fn ($row) => $row->getEventType(), $subscriptions));
        self::assertSame(PlatformId::Twitch, $subscriptions[0]->getPlatformId());
        self::assertSame('user-1', $subscriptions[0]->getPlatformUserId());
        self::assertNull($subscriptions[0]->getExpiresAt());
    }

    public function testTwitCastingReadsEveryPageIncludingUnimplementedEventTypes(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $page = 0;
        $http->expects(self::exactly(2))->method('get')
            ->willReturnCallback(static function (string $url, array $headers) use (&$page): HttpResponse {
                self::assertContains('Authorization: Basic ' . base64_encode('client-id:client-secret'), $headers);
                if ($page++ === 0) {
                    self::assertSame('https://apiv2.twitcasting.tv/webhooks?limit=50&offset=0', $url);
                    return self::response(['all_count' => 3, 'webhooks' => [
                        ['user_id' => 'user-1', 'event' => 'livestart'],
                        ['user_id' => 'user-1', 'event' => 'liveend'],
                    ]]);
                }
                self::assertSame('https://apiv2.twitcasting.tv/webhooks?limit=50&offset=2', $url);
                return self::response(['all_count' => 3, 'webhooks' => [
                    ['user_id' => 'user-2', 'event' => 'liveschedulecreate'],
                ]]);
            });
        $subscriptions = $this->twitCastingClient($http)->findAllSubscriptions();
        self::assertCount(3, $subscriptions);
        self::assertSame(PlatformId::TwitCasting, $subscriptions[0]->getPlatformId());
        self::assertSame('liveschedulecreate', $subscriptions[2]->getEventType());
        self::assertSame('user-2', $subscriptions[2]->getPlatformUserId());
    }

    public static function invalidSnapshots(): array
    {
        $twitchPage = ['data' => [self::twitchRow('stream.online', 'enabled')], 'pagination' => ['cursor' => 'next']];
        $twitCastingPage = ['all_count' => 2, 'webhooks' => [['user_id' => 'user-1', 'event' => 'livestart']]];
        return [
            'Twitch missing data' => [true, [[]]],
            'Twitch missing pagination' => [true, [['data' => []]]],
            'Twitch missing condition' => [true, [['data' => [self::twitchRow('stream.online', 'enabled', ['condition' => []])], 'pagination' => []]]],
            'Twitch missing callback' => [true, [['data' => [self::twitchRow('stream.online', 'enabled', ['transport' => ['method' => 'webhook']])], 'pagination' => []]]],
            'Twitch repeated cursor' => [true, [$twitchPage, $twitchPage]],
            'Twitch invalid cursor' => [true, [['data' => [], 'pagination' => ['cursor' => 42]]]],
            'Twitch malformed second page' => [true, [$twitchPage, []]],
            'TwitCasting missing list' => [false, [[]]],
            'TwitCasting incomplete list' => [false, [$twitCastingPage, ['all_count' => 2, 'webhooks' => []]]],
            'TwitCasting changed total' => [false, [$twitCastingPage, ['all_count' => 1, 'webhooks' => []]]],
            'TwitCasting duplicate entries' => [false, [$twitCastingPage, $twitCastingPage]],
            'TwitCasting invalid row' => [false, [['all_count' => 1, 'webhooks' => [['user_id' => 'user-1']]]]],
        ];
    }

    #[DataProvider('invalidSnapshots')]
    public function testIncompleteOrMalformedSnapshotIsRejected(bool $twitch, array $responses): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::exactly(count($responses)))->method('get')
            ->willReturnOnConsecutiveCalls(...array_map(self::response(...), $responses));
        $client = $twitch ? $this->twitchClient($http) : $this->twitCastingClient($http);
        $this->expectException(RuntimeException::class);
        $client->findAllSubscriptions();
    }

    public static function platforms(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('platforms')]
    public function testEmptyListIsValid(bool $twitch): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('get')->willReturn(self::response(
            $twitch ? ['data' => [], 'pagination' => []] : ['all_count' => 0, 'webhooks' => []],
        ));
        $client = $twitch ? $this->twitchClient($http) : $this->twitCastingClient($http);
        self::assertSame([], $client->findAllSubscriptions());
    }

    #[DataProvider('platforms')]
    public function testHttpFailureOnLaterPageDoesNotReturnPartialList(bool $twitch): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $first = $twitch
            ? ['data' => [self::twitchRow('stream.online', 'enabled')], 'pagination' => ['cursor' => 'next']]
            : ['all_count' => 2, 'webhooks' => [['user_id' => 'user-1', 'event' => 'livestart']]];
        $http->expects(self::exactly(2))->method('get')->willReturnOnConsecutiveCalls(
            self::response($first),
            new HttpResponse(500, '{"error":{"code":500,"message":"failure"}}'),
        );
        $client = $twitch ? $this->twitchClient($http) : $this->twitCastingClient($http);
        $this->expectException(RuntimeException::class);
        $client->findAllSubscriptions();
    }

    private static function twitchRow(string $type, string $status, array $overrides = []): array
    {
        return array_replace([
            'type' => $type,
            'status' => $status,
            'version' => '1',
            'condition' => ['broadcaster_user_id' => 'user-1'],
            'transport' => ['method' => 'webhook', 'callback' => 'https://example.com/api/webhooks/twitch'],
        ], $overrides);
    }

    private static function response(array $body): HttpResponse
    {
        return new HttpResponse(200, json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function twitchClient(HttpClientInterface $http): TwitchWebhookClient
    {
        $http->expects(self::once())->method('post')->willReturn(self::response([
            'access_token' => 'access-token', 'expires_in' => 3600, 'token_type' => 'bearer',
        ]));
        $provider = new TwitchAccessTokenProvider('client-id', 'client-secret', $http, new NullLogger());
        return new TwitchWebhookClient(
            new TwitchWebhookConfig('https://example.com/api/webhooks/twitch', 'eventsub-secret'),
            new TwitchApiRequestExecutor($provider, $http, new NullLogger()),
            new NullLogger(),
        );
    }

    private function twitCastingClient(HttpClientInterface $http): TwitCastingWebhookClient
    {
        return new TwitCastingWebhookClient(
            new TwitCastingWebhookConfig('https://apiv2.twitcasting.tv', null),
            new TwitCastingApiRequestExecutor(
                TwitCastingAccessTokenProvider::fromClientCredentials('client-id', 'client-secret'),
                $http,
                new NullLogger(),
            ),
            new NullLogger(),
        );
    }
}
