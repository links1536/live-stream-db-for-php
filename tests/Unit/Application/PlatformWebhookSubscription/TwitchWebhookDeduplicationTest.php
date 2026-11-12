<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\InMemoryProcessedTwitchWebhookMessages;

final class TwitchWebhookDeduplicationTest extends TestCase
{
    public function testLockConflictReturns503WithoutSideEffects(): void
    {
        $messages = new InMemoryProcessedTwitchWebhookMessages();
        $messages->available = false;
        $subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptions->expects(self::never())->method('save');
        $response = $this->receive($messages, $subscriptions);
        self::assertSame(503, $response);
        self::assertSame([], $messages->messages);
        self::assertSame(0, $messages->releases);
    }

    public function testFailedSaveReleasesLockAndAllowsRetry(): void
    {
        $messages = new InMemoryProcessedTwitchWebhookMessages();
        $messages->failSave = true;
        $subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptions->expects(self::exactly(2))->method('save');
        try {
            $this->receive($messages, $subscriptions);
            self::fail('記録の保存失敗を成功扱いにしてはいけません');
        } catch (RuntimeException $exception) {
            self::assertSame('処理済み記録の保存失敗', $exception->getMessage());
        }
        self::assertSame([], $messages->messages);
        self::assertSame(1, $messages->releases);
        $messages->failSave = false;
        self::assertSame(200, $this->receive($messages, $subscriptions));
        self::assertSame(200, $this->receive($messages, $subscriptions));
        self::assertSame(3, $messages->releases);
        self::assertCount(1, $messages->messages);
    }

    public function testInvalidSignatureNeverAccessesProcessedRecords(): void
    {
        $messages = new InMemoryProcessedTwitchWebhookMessages();
        $subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptions->expects(self::never())->method('save');
        self::assertSame(403, $this->receive($messages, $subscriptions, invalidSignature: true));
        self::assertSame(0, $messages->acquisitions);
    }

    public function testExpiredTimestampNeverAccessesProcessedRecords(): void
    {
        $messages = new InMemoryProcessedTwitchWebhookMessages();
        $subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptions->expects(self::never())->method('save');
        self::assertSame(403, $this->receive($messages, $subscriptions, timestamp: '2020-01-01T00:00:00Z'));
        self::assertSame(0, $messages->acquisitions);
    }

    public function testMalformedPayloadIsNotMarkedSuccessfulAndReleasesLock(): void
    {
        $messages = new InMemoryProcessedTwitchWebhookMessages();
        $subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptions->expects(self::never())->method('save');
        self::assertSame(400, $this->receive($messages, $subscriptions, body: '{'));
        self::assertSame([], $messages->messages);
        self::assertSame(1, $messages->releases);
    }

    private function receive(
        InMemoryProcessedTwitchWebhookMessages $messages,
        PlatformWebhookSubscriptionRepositoryInterface $subscriptions,
        bool $invalidSignature = false,
        ?string $timestamp = null,
        ?string $body = null,
    ): int {
        $receiver = new ReceiveTwitchEventSubWebhook(
            new TwitchWebhookConfig('https://callback.example', 'eventsub-secret'),
            $this->createMock(TwitchWebhookClientInterface::class),
            $this->createMock(TwitchHelixApiClientInterface::class),
            $this->createMock(TwitchStreamRepositoryInterface::class),
            $subscriptions,
            new NullLogger(),
            $messages,
        );
        $timestamp ??= (new DateTimeImmutable())->format('Y-m-d\TH:i:sP');
        $body ??= '{"challenge":"original","subscription":{"type":"stream.online",'
            . '"condition":{"broadcaster_user_id":"user"}}}';
        $signature = 'sha256=' . hash_hmac('sha256', 'id' . $timestamp . $body, 'eventsub-secret');
        return $receiver->execute(
            $body,
            'id',
            $timestamp,
            'webhook_callback_verification',
            $invalidSignature ? 'sha256=invalid' : $signature,
        )->getStatusCode();
    }
}
