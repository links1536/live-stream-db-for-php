<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class VerifyYouTubeWebhookSubscriptionTest extends TestCase
{
    public function testReturnsBadRequestWhenRequiredParametersAreMissing(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute([]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    public function testReturnsForbiddenWhenVerifyTokenDoesNotMatch(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository, 'expected-token')->execute(
            $this->validRequestParameters() + ['hub_verify_token' => 'invalid'],
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function testReturnsNotFoundWhenModeIsNotSubscribe(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute(array_replace(
            $this->validRequestParameters(),
            ['hub_mode' => 'unsubscribe'],
        ));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testReturnsBadRequestWhenLeaseSecondsIsInvalid(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute(array_replace(
            $this->validRequestParameters(),
            ['hub_lease_seconds' => '0'],
        ));

        self::assertSame(400, $response->getStatusCode());
    }

    public function testReturnsNotFoundWhenTopicIsNotYouTubeFeed(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute(array_replace(
            $this->validRequestParameters(),
            ['hub_topic' => 'https://example.com/feed'],
        ));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testSavesSubscriptionAndReturnsChallenge(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);

        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (PlatformWebhookSubscription $subscription): void {
                self::assertSame(PlatformId::YouTube, $subscription->getPlatformId());
                self::assertSame('UC123', $subscription->getPlatformUserId());
                self::assertNotNull($subscription->getExpiresAt());
            });

        $response = $this->createUseCase($repository, 'verify-token')->execute(
            $this->validRequestParameters() + ['hub_verify_token' => 'verify-token'],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    private function createUseCase(
        PlatformWebhookSubscriptionRepositoryInterface $repository,
        ?string $verifyToken = null,
    ): VerifyYouTubeWebhookSubscription {
        return new VerifyYouTubeWebhookSubscription(
            new YouTubeWebhookConfig(
                'https://hub.example.com/subscribe',
                'https://example.com/webhooks/youtube',
                86400,
                3600,
                $verifyToken,
                null,
            ),
            $repository,
            new NullLogger(),
        );
    }

    private function validRequestParameters(): array
    {
        return [
            'hub_mode' => 'subscribe',
            'hub_topic' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123',
            'hub_challenge' => 'challenge-value',
            'hub_lease_seconds' => '86400',
        ];
    }
}
