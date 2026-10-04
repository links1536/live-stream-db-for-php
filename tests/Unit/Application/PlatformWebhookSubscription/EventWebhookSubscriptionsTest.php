<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ForceUpdateTwitCastingWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\UpdateTwitchWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\UpdateTwitCastingWebhookSubscriptions;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class EventWebhookSubscriptionsTest extends TestCase
{
    public static function platforms(): array
    {
        return [
            'Twitch' => [PlatformId::Twitch, false],
            'TwitCasting' => [PlatformId::TwitCasting, false],
            'TwitCasting force' => [PlatformId::TwitCasting, true],
        ];
    }

    #[DataProvider('platforms')]
    public function testFailedEventDoesNotPreventOtherEventFromBeingSaved(PlatformId $platform, bool $force): void
    {
        $events = $platform === PlatformId::Twitch ? ['stream.online', 'stream.offline'] : ['livestart', 'liveend'];
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $queried = [];
        $repository->expects($force ? self::never() : self::exactly(2))
            ->method('findPlatformUserIdsBySubscriptionRequired')
            ->willReturnCallback(static function (PlatformId $id, ?DateTimeImmutable $date, string $event) use ($platform, &$queried): array {
                self::assertSame($platform, $id);
                self::assertNull($date);
                $queried[] = $event;
                return ['user-1'];
            });
        $repository->expects(self::once())->method('saveAll')
            ->willReturnCallback(static function (array $subscriptions) use ($platform, $events): void {
                self::assertCount(1, $subscriptions);
                self::assertSame($platform, $subscriptions[0]->getPlatformId());
                self::assertSame('user-1', $subscriptions[0]->getPlatformUserId());
                self::assertSame($events[1], $subscriptions[0]->getEventType());
            });
        $client = $this->createMock(
            $platform === PlatformId::Twitch ? TwitchWebhookClientInterface::class : TwitCastingWebhookClientInterface::class,
        );
        $registered = [];
        $client->expects(self::exactly(2))->method('registerWebhook')
            ->willReturnCallback(static function (string $user, array $requested) use ($events, &$registered): void {
                self::assertSame('user-1', $user);
                self::assertCount(1, $requested);
                $registered[] = $requested[0]->value;
                if ($requested[0]->value === $events[0]) {
                    throw new RuntimeException('registration failed');
                }
            });
        if ($force) {
            $users = $this->createMock(PlatformUserRepositoryInterface::class);
            $users->method('findPlatformUserIdsByPlatformId')->with($platform)->willReturn(['user-1']);
            (new ForceUpdateTwitCastingWebhookSubscriptions($users, $repository, $client, new NullLogger()))->execute();
        } elseif ($platform === PlatformId::Twitch) {
            (new UpdateTwitchWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
        } else {
            (new UpdateTwitCastingWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
        }
        self::assertSame($events, $registered);
        self::assertSame($force ? [] : $events, $queried);
    }

    public function testOnlyMissingEventIsRegistered(): void
    {
        foreach ([PlatformId::Twitch, PlatformId::TwitCasting] as $platform) {
            $event = $platform === PlatformId::Twitch ? 'stream.offline' : 'liveend';
            $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
            $repository->expects(self::exactly(2))->method('findPlatformUserIdsBySubscriptionRequired')
                ->willReturnCallback(static fn (PlatformId $id, ?DateTimeImmutable $date, string $type): array =>
                    $type === $event ? ['user-1'] : []);
            $repository->expects(self::once())->method('saveAll')
                ->with(self::callback(static fn (array $subscriptions): bool =>
                    count($subscriptions) === 1 && $subscriptions[0]->getEventType() === $event));
            $client = $this->createMock(
                $platform === PlatformId::Twitch ? TwitchWebhookClientInterface::class : TwitCastingWebhookClientInterface::class,
            );
            $client->expects(self::once())->method('registerWebhook')
                ->willReturnCallback(static function (string $user, array $events) use ($event): void {
                    self::assertSame('user-1', $user);
                    self::assertCount(1, $events);
                    self::assertSame($event, $events[0]->value);
                });
            if ($platform === PlatformId::Twitch) {
                (new UpdateTwitchWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
            } else {
                (new UpdateTwitCastingWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
            }
        }
    }
}
