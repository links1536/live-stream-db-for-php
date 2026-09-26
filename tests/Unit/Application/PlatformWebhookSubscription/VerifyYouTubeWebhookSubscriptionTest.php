<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Http\Response;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

final class VerifyYouTubeWebhookSubscriptionTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
    }

    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function testReturnsBadRequestWhenRequiredParametersAreMissing(): void
    {
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute();

        self::assertSame(400, $this->responseStatusCode($response));
        self::assertSame('', $this->responseBody($response));
    }

    public function testReturnsForbiddenWhenVerifyTokenDoesNotMatch(): void
    {
        $_GET = $this->validRequestParameters() + ['hub_verify_token' => 'invalid'];
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository, 'expected-token')->execute();

        self::assertSame(403, $this->responseStatusCode($response));
    }

    public function testSavesSubscriptionAndReturnsChallenge(): void
    {
        $_GET = $this->validRequestParameters() + ['hub_verify_token' => 'verify-token'];
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);

        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (PlatformWebhookSubscription $subscription): void {
                self::assertSame(PlatformId::YouTube, $subscription->getPlatformId());
                self::assertSame('UC123', $subscription->getPlatformUserId());
                self::assertNotNull($subscription->getExpiresAt());
            });

        $response = $this->createUseCase($repository, 'verify-token')->execute();

        self::assertSame(200, $this->responseStatusCode($response));
        self::assertSame('challenge-value', $this->responseBody($response));
    }

    private function createUseCase(
        PlatformWebhookSubscriptionRepositoryInterface $repository,
        ?string $verifyToken = null,
    ): VerifyYouTubeWebhookSubscription {
        return new VerifyYouTubeWebhookSubscription(
            new YouTubeWebhookConfig('https://example.com/webhooks/youtube', 86400, 3600, $verifyToken, null),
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

    private function responseStatusCode(Response $response): int
    {
        return $this->responseProperty($response, 'statusCode');
    }

    private function responseBody(Response $response): string
    {
        return $this->responseProperty($response, 'body');
    }

    private function responseProperty(Response $response, string $property): mixed
    {
        $reflectionProperty = new ReflectionProperty($response, $property);

        return $reflectionProperty->getValue($response);
    }
}
