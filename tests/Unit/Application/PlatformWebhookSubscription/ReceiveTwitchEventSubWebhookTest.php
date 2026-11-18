<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use Tests\Support\InMemoryProcessedTwitchWebhookMessages;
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
        $messageTimestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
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
                    && $subscription->getEventType() === 'stream.online'
                    && $subscription->getExpiresAt() === null;
            }));

        $response = $this->createReceiver(subscriptionRepository: $subscriptionRepository)->execute(
            $rawBody,
            'message-id',
            $messageTimestamp,
            'webhook_callback_verification',
            $this->createSignature('message-id', $messageTimestamp, $rawBody),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    public function testRejectsInvalidSignature(): void
    {
        $messageTimestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
        $response = $this->createReceiver()->execute(
            '{"challenge":"challenge-value"}',
            'message-id',
            $messageTimestamp,
            'webhook_callback_verification',
            'sha256=invalid',
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function testSavesStreamFromVerifiedOnlineNotification(): void
    {
        $messageTimestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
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
            $messageTimestamp,
            'notification',
            $this->createSignature('message-id', $messageTimestamp, $rawBody),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    public function testReplacesSavedStreamWithArchiveFromVerifiedOfflineNotification(): void
    {
        $messageTimestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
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
            $messageTimestamp,
            'notification',
            $this->createSignature('message-id', $messageTimestamp, $rawBody),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    public function testDeletesRevokedEventBeforeResubscribing(): void
    {
        $this->assertRevocationHandling(false);
    }

    public function testFailedResubscriptionLeavesEventDeletedForRetry(): void
    {
        $this->assertRevocationHandling(true);
    }

    private function assertRevocationHandling(bool $fail): void
    {
        $messageTimestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
        $deleted = false;
        $registered = false;
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::once())->method('delete')
            ->willReturnCallback(static function (PlatformWebhookSubscription $subscription) use (&$deleted): void {
                self::assertSame(PlatformId::Twitch, $subscription->getPlatformId());
                self::assertSame('user-1', $subscription->getPlatformUserId());
                self::assertSame('stream.offline', $subscription->getEventType());
                $deleted = true;
            });
        $repository->expects($fail ? self::never() : self::once())->method('save')
            ->willReturnCallback(static function (PlatformWebhookSubscription $subscription) use (&$registered): void {
                self::assertTrue($registered);
                self::assertSame('stream.offline', $subscription->getEventType());
            });
        $client = $this->createMock(TwitchWebhookClientInterface::class);
        $client->expects(self::once())->method('registerWebhook')
            ->willReturnCallback(static function (string $userId, array $events) use (&$deleted, &$registered, $fail): void {
                self::assertTrue($deleted);
                self::assertSame('user-1', $userId);
                self::assertSame([\App\Infrastructure\Platform\Twitch\TwitchWebhookType::LiveEnd], $events);
                if ($fail) {
                    throw new \RuntimeException('registration failed');
                }
                $registered = true;
            });
        $rawBody = '{"subscription":{"type":"stream.offline","condition":{"broadcaster_user_id":"user-1"}}}';
        if ($fail) {
            $this->expectException(\RuntimeException::class);
        }

        $response = $this->createReceiver(subscriptionRepository: $repository, webhookClient: $client)->execute(
            $rawBody,
            'message-id',
            $messageTimestamp,
            'revocation',
            $this->createSignature('message-id', $messageTimestamp, $rawBody),
        );

        self::assertSame(204, $response->getStatusCode());
    }

    private function createReceiver(
        ?TwitchHelixApiClientInterface $apiClient = null,
        ?TwitchStreamRepositoryInterface $repository = null,
        ?PlatformWebhookSubscriptionRepositoryInterface $subscriptionRepository = null,
        ?TwitchWebhookClientInterface $webhookClient = null,
    ): ReceiveTwitchEventSubWebhook {
        return new ReceiveTwitchEventSubWebhook(
            new TwitchWebhookConfig(
                'https://example.com/api/webhooks/twitch',
                'eventsub-secret',
            ),
            $webhookClient ?? $this->createMock(TwitchWebhookClientInterface::class),
            $apiClient ?? $this->createMock(TwitchHelixApiClientInterface::class),
            $repository ?? $this->createMock(TwitchStreamRepositoryInterface::class),
            $subscriptionRepository ?? $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class),
            new NullLogger(),
            new InMemoryProcessedTwitchWebhookMessages(),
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
