<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\UpdateYouTubeWebhookSubscriptions;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class UpdateYouTubeWebhookSubscriptionsTest extends TestCase
{
    public function testLogsNoTargets(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findPlatformUserIdsBySubscriptionRequired')
            ->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('debug')
            ->with('[Webhook 購読更新] 対象なし', self::callback(
                static function (array $context): bool {
                    return $context['platform'] === 'youtube'
                        && $context['operation'] === 'webhook-subscription-update'
                        && $context['targetCount'] === 0
                        && is_string($context['subscriptionRequiredBefore']);
                },
            ));

        $config = new YouTubeWebhookConfig(
            hubUrl: 'https://hub.example.com/subscribe',
            callbackUrl: 'https://example.com/webhook',
            leaseSeconds: 86_400,
            renewBeforeSeconds: 3_600,
            verifyToken: null,
            secret: null,
        );

        (new UpdateYouTubeWebhookSubscriptions(
            $repository,
            $config,
            $this->createMock(YouTubeWebSubClientInterface::class),
            $logger,
        ))->execute();
    }

    public function testSubscribesToAllTargets(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->method('findPlatformUserIdsBySubscriptionRequired')
            ->willReturn(['channel-1', 'channel-2']);
        $client = $this->createMock(YouTubeWebSubClientInterface::class);
        $client->expects(self::exactly(2))
            ->method('subscribe')
            ->with(self::callback(static fn (string $channelId): bool => in_array($channelId, ['channel-1', 'channel-2'], true)));

        (new UpdateYouTubeWebhookSubscriptions(
            $repository,
            $this->config(),
            $client,
            new \Psr\Log\NullLogger(),
        ))->execute();
    }

    private function config(): YouTubeWebhookConfig
    {
        return new YouTubeWebhookConfig(
            hubUrl: 'https://hub.example.com/subscribe',
            callbackUrl: 'https://example.com/webhook',
            leaseSeconds: 86_400,
            renewBeforeSeconds: 3_600,
            verifyToken: null,
            secret: null,
        );
    }
}
