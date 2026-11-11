<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ForceUpdateYouTubeWebhookSubscriptions;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ForceUpdateYouTubeWebhookSubscriptionsTest extends TestCase
{
    public function testDoesNotSubscribeWhenThereAreNoPlatformUsers(): void
    {
        $repository = $this->createMock(PlatformUserRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findPlatformUserIdsByPlatformId')
            ->with(PlatformId::YouTube)
            ->willReturn([]);
        $client = $this->createMock(YouTubeWebSubClientInterface::class);
        $client->expects(self::never())->method('subscribe');

        (new ForceUpdateYouTubeWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
    }

    public function testSubscribesToEveryYouTubePlatformUser(): void
    {
        $repository = $this->createMock(PlatformUserRepositoryInterface::class);
        $repository->method('findPlatformUserIdsByPlatformId')
            ->with(PlatformId::YouTube)
            ->willReturn(['channel-1', 'channel-2']);
        $client = $this->createMock(YouTubeWebSubClientInterface::class);
        $client->expects(self::exactly(2))
            ->method('subscribe')
            ->with(self::callback(
                static fn (string $channelId): bool => in_array($channelId, ['channel-1', 'channel-2'], true),
            ));

        (new ForceUpdateYouTubeWebhookSubscriptions($repository, $client, new NullLogger()))->execute();
    }
}
