<?php

declare(strict_types=1);

namespace Tests\Integration\Application;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use App\Application\PlatformWebhookSubscription\DeleteExpiredTwitchWebhookMessages;
use App\Console\Command\DeleteExpiredTwitchWebhookMessagesCommand;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Persistence\ProcessedTwitchWebhookMessageRepository;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\TestDatabase;

final class TwitchWebhookDatabaseTest extends TestCase
{
    private string $messageId;
    private string $timestamp;
    private PlatformWebhookSubscriptionRepositoryInterface&MockObject $subscriptions;
    private TwitchWebhookClientInterface&MockObject $webhooks;
    private TwitchHelixApiClientInterface&MockObject $helix;

    protected function setUp(): void
    {
        $this->messageId = 'webhook-db-' . bin2hex(random_bytes(12));
        $this->timestamp = (new DateTimeImmutable())->format('Y-m-d\TH:i:s.uP');
        $this->subscriptions = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $this->webhooks = $this->createMock(TwitchWebhookClientInterface::class);
        $this->helix = $this->createMock(TwitchHelixApiClientInterface::class);
    }

    protected function tearDown(): void
    {
        $statement = TestDatabase::connection()->getConnection()->prepare(
            'DELETE FROM twitch_webhook_processed_messages WHERE message_id_hash IN (:hash, :future_hash)',
        );
        $statement->execute([
            'hash' => hash('sha256', $this->messageId, true),
            'future_hash' => hash('sha256', $this->messageId . '-future', true),
        ]);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function messageTypes(): iterable
    {
        yield '購読検証' => ['webhook_callback_verification', 200, 'original challenge'];
        yield '通常通知' => ['notification', 204, ''];
        yield '購読解除' => ['revocation', 204, ''];
    }

    #[DataProvider('messageTypes')]
    public function testNewConnectionReplaysCommittedResponseWithoutRepeatingSideEffects(
        string $type,
        int $expectedStatus,
        string $expectedBody,
    ): void {
        $this->subscriptions->expects($type === 'notification' ? self::never() : self::once())->method('save');
        $this->subscriptions->expects($type === 'revocation' ? self::once() : self::never())->method('delete');
        $this->webhooks->expects($type === 'revocation' ? self::once() : self::never())->method('registerWebhook');
        $this->helix->expects($type === 'notification' ? self::once() : self::never())
            ->method('findStreamsByUserIds')->willReturn([]);

        $first = $this->send($this->receiver(), $type);
        $firstRecord = $this->repository()->find($this->messageId);
        $second = $this->send($this->receiver(), $type);

        self::assertSame($expectedStatus, $first->getStatusCode());
        self::assertSame($expectedStatus, $second->getStatusCode());
        self::assertSame($expectedBody, (string) $first->getBody());
        self::assertSame($expectedBody, (string) $second->getBody());
        self::assertSame([
            'message_id' => $this->messageId,
            'response_status' => $expectedStatus,
            'response_body' => $expectedBody,
        ], $firstRecord);
        self::assertSame($firstRecord, $this->repository()->find($this->messageId));
    }

    public function testLockHeldByAnotherConnectionReturns503AndCanBeRetriedAfterRelease(): void
    {
        $this->subscriptions->expects(self::once())->method('save');
        $this->webhooks->expects(self::never())->method('registerWebhook');
        $this->helix->expects(self::never())->method('findStreamsByUserIds');
        $other = $this->repository();
        self::assertTrue($other->acquire($this->messageId));
        try {
            $response = $this->send($this->receiver(), 'webhook_callback_verification');
            self::assertSame(503, $response->getStatusCode());
            self::assertNull($this->repository()->find($this->messageId));
        } finally {
            $other->release($this->messageId);
        }
        self::assertSame(200, $this->send($this->receiver(), 'webhook_callback_verification')->getStatusCode());
        self::assertNotNull($this->repository()->find($this->messageId));
        self::assertTrue($other->acquire($this->messageId));
        $other->release($this->messageId);
    }

    public function testFailedBusinessOperationLeavesNoSuccessRecordAndReleasesLockForRetry(): void
    {
        $this->subscriptions->expects(self::exactly(2))->method('delete');
        $this->subscriptions->expects(self::once())->method('save');
        $this->helix->expects(self::never())->method('findStreamsByUserIds');
        $attempts = 0;
        $this->webhooks->expects(self::exactly(2))->method('registerWebhook')
            ->willReturnCallback(static function () use (&$attempts): void {
                if (++$attempts === 1) {
                    throw new RuntimeException('外部APIの一時的な失敗');
                }
            });
        try {
            $this->send($this->receiver(), 'revocation');
            self::fail('失敗した処理を成功済みにしてはいけません');
        } catch (RuntimeException $exception) {
            self::assertSame('外部APIの一時的な失敗', $exception->getMessage());
        }
        self::assertNull($this->repository()->find($this->messageId));
        $other = $this->repository();
        self::assertTrue($other->acquire($this->messageId));
        $other->release($this->messageId);
        self::assertSame(204, $this->send($this->receiver(), 'revocation')->getStatusCode());
        self::assertSame(204, $this->send($this->receiver(), 'revocation')->getStatusCode());
        self::assertNotNull($this->repository()->find($this->messageId));
    }

    private function repository(): ProcessedTwitchWebhookMessageRepository
    {
        return new ProcessedTwitchWebhookMessageRepository(TestDatabase::connection());
    }

    public function testCleanupCommandDeletesExpiredRecordsAndReleasesItsOwnJobLock(): void
    {
        $now = new DateTimeImmutable();
        $repository = $this->repository();
        $repository->save($this->messageId, 204, '', $now, $now->modify('-1 hour'));
        $repository->save($this->messageId . '-future', 204, '', $now, $now->modify('+1 hour'));
        $command = new DeleteExpiredTwitchWebhookMessagesCommand(
            new JobLock(TestDatabase::connection(), new NullLogger()),
            new DeleteExpiredTwitchWebhookMessages($repository),
        );

        self::assertSame(0, $command->execute());

        self::assertNull($repository->find($this->messageId));
        self::assertNotNull($repository->find($this->messageId . '-future'));
        $otherLock = new JobLock(TestDatabase::connection(), new NullLogger());
        self::assertTrue($otherLock->acquire(JobLockName::DeleteTwitchWebhookMessages));
        $otherLock->release();
    }

    public function testCleanupCommandDoesNotDeleteWhileAnotherConnectionHoldsItsJobLock(): void
    {
        $now = new DateTimeImmutable();
        $repository = $this->repository();
        $repository->save($this->messageId, 204, '', $now, $now->modify('-1 hour'));
        $otherLock = new JobLock(TestDatabase::connection(), new NullLogger());
        self::assertTrue($otherLock->acquire(JobLockName::DeleteTwitchWebhookMessages));
        try {
            $command = new DeleteExpiredTwitchWebhookMessagesCommand(
                new JobLock(TestDatabase::connection(), new NullLogger()),
                new DeleteExpiredTwitchWebhookMessages($repository),
            );
            self::assertSame(0, $command->execute());
            self::assertNotNull($repository->find($this->messageId));
        } finally {
            $otherLock->release();
        }
    }

    private function receiver(): ReceiveTwitchEventSubWebhook
    {
        return new ReceiveTwitchEventSubWebhook(
            new TwitchWebhookConfig('https://callback.example', 'eventsub-secret'),
            $this->webhooks,
            $this->helix,
            $this->createMock(TwitchStreamRepositoryInterface::class),
            $this->subscriptions,
            new NullLogger(),
            $this->repository(),
        );
    }

    private function send(ReceiveTwitchEventSubWebhook $receiver, string $type): ResponseInterface
    {
        $body = json_encode([
            'challenge' => 'original challenge',
            'subscription' => ['type' => 'stream.online', 'condition' => ['broadcaster_user_id' => 'user']],
            'event' => ['id' => 'stream', 'broadcaster_user_id' => 'user'],
        ], JSON_THROW_ON_ERROR);
        return $receiver->execute(
            $body,
            $this->messageId,
            $this->timestamp,
            $type,
            'sha256=' . hash_hmac('sha256', $this->messageId . $this->timestamp . $body, 'eventsub-secret'),
        );
    }
}
