<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use App\Infrastructure\Platform\Twitch\TwitchVideoType;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ReceiveTwitchEventSubWebhookTest extends TestCase
{
    public function testRespondsWithChallengeAfterVerifyingSignature(): void
    {
        $rawBody = json_encode([
            'challenge' => 'challenge-value',
            'subscription' => [
                'type' => 'stream.online',
                'condition' => [
                    'broadcaster_user_id' => 'user-1',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $subscriptionRepository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptionRepository->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (PlatformWebhookSubscription $subscription): bool {
                return $subscription->getPlatformId() === PlatformId::Twitch
                    && $subscription->getPlatformUserId() === 'user-1'
                    && $subscription->getExpiresAt() === null;
            }));

        $response = $this->createReceiver(subscriptionRepository: $subscriptionRepository)->execute(
            $rawBody,
            'message-id',
            '2026-10-03T00:00:00Z',
            'webhook_callback_verification',
            $this->createSignature('message-id', '2026-10-03T00:00:00Z', $rawBody),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    public function testRejectsInvalidSignature(): void
    {
        $response = $this->createReceiver()->execute(
            '{"challenge":"challenge-value"}',
            'message-id',
            '2026-10-03T00:00:00Z',
            'webhook_callback_verification',
            'sha256=invalid',
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function testSavesStreamFromVerifiedOnlineNotification(): void
    {
        $apiClient = $this->createMock(TwitchHelixApiClientInterface::class);
        $apiClient->expects(self::once())
            ->method('findStreamsByUserIds')
            ->with(['user-1'])
            ->willReturn([
                new TwitchStream(
                    'stream-1',
                    'user-1',
                    '配信タイトル',
                    'https://example.com/{width}x{height}.jpg',
                    new DateTimeImmutable('2026-10-03T00:00:00Z'),
                ),
            ]);
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (TwitchStream $stream): bool {
                return $stream->getId() === 'stream-1'
                    && $stream->getUserId() === 'user-1';
            }));
        $rawBody = '{"subscription":{"type":"stream.online"},"event":{"id":"stream-1","broadcaster_user_id":"user-1"}}';

        $response = $this->createReceiver($apiClient, $repository)->execute(
            $rawBody,
            'message-id',
            '2026-10-03T00:00:00Z',
            'notification',
            $this->createSignature('message-id', '2026-10-03T00:00:00Z', $rawBody),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    public function testReplacesSavedStreamWithArchiveFromVerifiedOfflineNotification(): void
    {
        $apiClient = $this->createMock(TwitchHelixApiClientInterface::class);
        $repository = $this->createMock(TwitchStreamRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('end')
            ->with('stream-1', self::isInstanceOf(DateTimeImmutable::class));
        $rawBody = '{"subscription":{"type":"stream.offline"},"event":{"id":"stream-1","broadcaster_user_id":"user-1"}}';

        $response = $this->createReceiver(
            $apiClient,
            $repository,
        )->execute(
            $rawBody,
            'message-id',
            '2026-10-03T01:00:00Z',
            'notification',
            $this->createSignature('message-id', '2026-10-03T01:00:00Z', $rawBody),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    private function createReceiver(
        ?TwitchHelixApiClientInterface $apiClient = null,
        ?TwitchStreamRepositoryInterface $repository = null,
        ?PlatformWebhookSubscriptionRepositoryInterface $subscriptionRepository = null,
    ): ReceiveTwitchEventSubWebhook {
        return new ReceiveTwitchEventSubWebhook(
            new TwitchWebhookConfig(
                'https://example.com/api/webhooks/twitch',
                'eventsub-secret',
            ),
            $this->createMock(TwitchWebhookClientInterface::class),
            $apiClient ?? $this->createMock(TwitchHelixApiClientInterface::class),
            $repository ?? $this->createMock(TwitchStreamRepositoryInterface::class),
            $subscriptionRepository ?? $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class),
            new NullLogger(),
        );
    }

    private function createSignature(string $messageId, string $messageTimestamp, string $rawBody): string
    {
        return 'sha256=' . hash_hmac(
            'sha256',
            $messageId . $messageTimestamp . $rawBody,
            'eventsub-secret',
        );
    }
}
