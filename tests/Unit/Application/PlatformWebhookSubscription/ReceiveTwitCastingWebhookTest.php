<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveTwitCastingWebhook;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ReceiveTwitCastingWebhookTest extends TestCase
{
    public function testReturnsBadRequestForEmptyBody(): void
    {
        $repository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute('');

        self::assertSame(400, $response->getStatusCode());
    }

    public function testReturnsForbiddenForMismatchedSignature(): void
    {
        $repository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository, 'expected')->execute(
            json_encode(['signature' => 'invalid'], JSON_THROW_ON_ERROR),
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function testSavesMovieFromValidNotification(): void
    {
        $repository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (PlatformVideo $video): bool {
                return $video->getPlatformId() === PlatformId::TwitCasting
                    && $video->getVideoId() === 'movie-1'
                    && $video->getPlatformUserId() === 'user-1'
                    && $video->getTitle() === '配信タイトル';
            }));

        $response = $this->createUseCase($repository, 'signature')->execute(
            json_encode([
                'signature' => 'signature',
                'movie' => [
                    'id' => 'movie-1',
                    'user_id' => 'user-1',
                    'title' => '配信タイトル',
                    'link' => 'https://twitcasting.tv/user-1/movie/movie-1',
                    'is_live' => true,
                    'is_recorded' => false,
                    'duration' => 0,
                    'created' => 1_704_067_200,
                    'large_thumbnail' => null,
                    'small_thumbnail' => null,
                    'country' => null,
                    'is_collabo' => false,
                    'is_protected' => false,
                    'is_membership' => false,
                ],
            ], JSON_THROW_ON_ERROR),
        );

        self::assertSame(200, $response->getStatusCode());
    }

    private function createUseCase(
        PlatformVideoRepositoryInterface $repository,
        ?string $signature = null,
    ): ReceiveTwitCastingWebhook {
        return new ReceiveTwitCastingWebhook(
            new TwitCastingWebhookConfig('https://apiv2.twitcasting.tv', $signature),
            $repository,
            new NullLogger(),
        );
    }
}
