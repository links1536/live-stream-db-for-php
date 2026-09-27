<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controller;

use App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook;
use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Http\Controller\YouTubeWebhookController;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class YouTubeWebhookControllerTest extends TestCase
{
    public function testVerifyReadsQueryParametersFromPsr7Request(): void
    {
        $subscriptionRepository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $subscriptionRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (PlatformWebhookSubscription $subscription): void {
                self::assertSame(PlatformId::YouTube, $subscription->getPlatformId());
                self::assertSame('UC123', $subscription->getPlatformUserId());
            });

        $controller = $this->createController($subscriptionRepository);
        $request = (new ServerRequest('GET', '/webhooks/youtube'))
            ->withQueryParams([
                'hub_mode' => 'subscribe',
                'hub_topic' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123',
                'hub_challenge' => 'challenge-value',
                'hub_lease_seconds' => '86400',
                'hub_verify_token' => 'verify-token',
            ]);

        $response = $controller->verify($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('challenge-value', (string) $response->getBody());
    }

    public function testReceiveReadsHeaderAndBodyStreamFromPsr7Request(): void
    {
        $body = $this->feed('video-1');
        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $updateTargetRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (PlatformVideoUpdateTarget $target): void {
                self::assertSame('video-1', $target->getVideoId());
            });

        $controller = $this->createController(
            $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class),
            $updateTargetRepository,
            'secret',
        );
        $request = new ServerRequest(
            'POST',
            '/webhooks/youtube',
            [
                'X-Hub-Signature' => 'sha1=' . hash_hmac('sha1', $body, 'secret'),
            ],
            Stream::create($body),
        );

        $response = $controller->receive($request);

        self::assertSame(200, $response->getStatusCode());
    }

    private function createController(
        PlatformWebhookSubscriptionRepositoryInterface $subscriptionRepository,
        ?PlatformVideoUpdateTargetRepositoryInterface $updateTargetRepository = null,
        ?string $secret = null,
    ): YouTubeWebhookController {
        $config = new YouTubeWebhookConfig(
            'https://hub.example.com/subscribe',
            'https://example.com/webhook',
            86_400,
            3_600,
            'verify-token',
            $secret,
        );

        return new YouTubeWebhookController(
            new VerifyYouTubeWebhookSubscription(
                $config,
                $subscriptionRepository,
                new NullLogger(),
            ),
            new ReceiveYouTubeWebhook(
                $config,
                $updateTargetRepository ?? $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class),
                new NullLogger(),
            ),
        );
    }

    private function feed(string $videoId): string
    {
        return '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . '<entry><yt:videoId>' . $videoId . '</yt:videoId><updated>2026-01-01T00:00:00Z</updated></entry>'
            . '</feed>';
    }
}
