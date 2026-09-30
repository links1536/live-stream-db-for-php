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
        $repository->expects(self::once())
            ->method('findPlatformUserIdsBySubscriptionRequired')
            ->with(PlatformId::TwitCasting, null)
            ->willReturn(['user-1']);
        $repository->expects(self::once())
            ->method('saveAll')
            ->with(self::callback(static function (array $subscriptions): bool {
                return count($subscriptions) === 1
                    && $subscriptions[0] instanceof PlatformWebhookSubscription
                    && $subscriptions[0]->getPlatformUserId() === 'user-1';
            }));
        $client = $this->createMock(TwitCastingWebhookClientInterface::class);
        $client->expects(self::once())
            ->method('registerWebhook')
            ->with('user-1', [TwitCastingWebhookType::LiveStart, TwitCastingWebhookType::LiveEnd]);

        (new UpdateTwitCastingWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
    }
}
