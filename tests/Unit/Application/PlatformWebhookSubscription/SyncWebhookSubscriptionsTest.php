<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\SyncTwitchWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\SyncTwitCastingWebhookSubscriptions;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class SyncWebhookSubscriptionsTest extends TestCase
{
    public static function scenarios(): array
    {
        $cases = [];
        foreach ([PlatformId::Twitch, PlatformId::TwitCasting] as $platform) {
            foreach (['normal', 'empty', 'failure'] as $scenario) {
                $cases[$platform->name . ' ' . $scenario] = [$platform, $scenario];
            }
        }
        return $cases;
    }

    #[DataProvider('scenarios')]
    public function testSyncUsesCompleteRemoteSnapshotAndNeverRegisters(PlatformId $platform, string $scenario): void
    {
        $event = $platform === PlatformId::Twitch ? 'stream.online' : 'livestart';
        $subscription = new PlatformWebhookSubscription($platform, 'user-1', null, $event);
        $client = $this->createMock(
            $platform === PlatformId::Twitch ? TwitchWebhookClientInterface::class : TwitCastingWebhookClientInterface::class,
        );
        $fetch = $client->expects(self::once())->method('findAllSubscriptions');
        if ($scenario === 'failure') {
            $fetch->willThrowException(new RuntimeException('fetch failed'));
        } else {
            $fetch->willReturn($scenario === 'empty' ? [] : [
                $subscription,
                new PlatformWebhookSubscription($platform, 'unknown-user', null, $event),
            ]);
        }
        $client->expects(self::never())->method('registerWebhook');
        if ($platform === PlatformId::TwitCasting) {
            $client->expects(self::never())->method('unregisterWebhook');
        }
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->expects($scenario === 'failure' ? self::never() : self::once())
            ->method('findPlatformUserIdsByPlatformId')->with($platform)->willReturn(['user-1']);
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects($scenario === 'failure' ? self::never() : self::once())
            ->method('replaceAllByPlatformId')->with($platform, $scenario === 'empty' ? [] : [$subscription]);
        $useCase = $platform === PlatformId::Twitch
            ? new SyncTwitchWebhookSubscriptions($users, $repository, $client, new NullLogger())
            : new SyncTwitCastingWebhookSubscriptions($users, $repository, $client, new NullLogger());
        if ($scenario === 'failure') {
            $this->expectException(RuntimeException::class);
        }
        $useCase->execute();
    }
}
