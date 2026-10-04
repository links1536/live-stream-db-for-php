<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\UpdateTwitCastingWebhookSubscriptions;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookType;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class UpdateTwitCastingWebhookSubscriptionsTest extends TestCase
{
    public function testRegistersOnlySubscriptionRequiredUsers(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::exactly(2))
            ->method('findPlatformUserIdsBySubscriptionRequired')
            ->willReturnCallback(static function (PlatformId $platformId, ?\DateTimeImmutable $datetime, string $eventType): array {
                self::assertSame(PlatformId::TwitCasting, $platformId);
                self::assertNull($datetime);
                self::assertContains($eventType, ['livestart', 'liveend']);
                return ['user-1'];
            });
        $repository->expects(self::exactly(2))
            ->method('saveAll')
            ->with(self::callback(static function (array $subscriptions): bool {
                return count($subscriptions) === 1
                    && $subscriptions[0] instanceof PlatformWebhookSubscription
                    && $subscriptions[0]->getPlatformUserId() === 'user-1'
                    && in_array($subscriptions[0]->getEventType(), ['livestart', 'liveend'], true);
            }));
        $client = $this->createMock(TwitCastingWebhookClientInterface::class);
        $client->expects(self::exactly(2))
            ->method('registerWebhook')
            ->willReturnCallback(static function (string $userId, array $events): void {
                self::assertSame('user-1', $userId);
                self::assertCount(1, $events);
                self::assertContains($events[0], [TwitCastingWebhookType::LiveStart, TwitCastingWebhookType::LiveEnd]);
            });

        (new UpdateTwitCastingWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
    }
}
