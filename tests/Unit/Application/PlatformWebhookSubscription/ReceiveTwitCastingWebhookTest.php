<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveTwitCastingWebhook;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingMovie;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\RecordingLogger;

final class ReceiveTwitCastingWebhookTest extends TestCase
{
    public function testReturnsBadRequestForEmptyBody(): void
    {
        $repository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $repository->expects(self::never())->method('saveAll');

        $response = $this->createUseCase($repository)->execute('');

        self::assertSame(400, $response->getStatusCode());
    }

    public function testReturnsForbiddenForMismatchedSignature(): void
    {
        $repository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $repository->expects(self::never())->method('saveAll');

        $response = $this->createUseCase($repository, 'expected')->execute(
            json_encode(['signature' => 'invalid'], JSON_THROW_ON_ERROR),
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function testSavesMovieFromValidNotification(): void
    {
        $repository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('saveAll')
            ->with(self::callback(static function (array $movies): bool {
                return count($movies) === 1
                    && $movies[0] instanceof TwitCastingMovie
                    && $movies[0]->getId() === 'movie-1'
                    && $movies[0]->getUserId() === 'user-1'
                    && $movies[0]->getTitle() === '配信タイトル';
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

    public function testLogsWarningWhenMovieIsNotAnObject(): void
    {
        $repository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $repository->expects(self::never())->method('saveAll');
        $logger = new RecordingLogger();

        $response = $this->createUseCase($repository, 'signature', $logger)->execute(
            json_encode(['signature' => 'signature', 'movie' => ['movie-1']], JSON_THROW_ON_ERROR),
        );

        self::assertSame(400, $response->getStatusCode());
        $warnings = $logger->recordsOfLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame('[TwitCasting Webhook] movieがオブジェクトではない通知を受信', $warnings[0]['message']);
    }

    public function testLogsWarningWithExceptionWhenMovieCannotBeMapped(): void
    {
        $repository = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $repository->expects(self::never())->method('saveAll');
        $logger = new RecordingLogger();

        $response = $this->createUseCase($repository, 'signature', $logger)->execute(
            json_encode(['signature' => 'signature', 'movie' => ['title' => '配信タイトル']], JSON_THROW_ON_ERROR),
        );

        self::assertSame(400, $response->getStatusCode());
        $warnings = $logger->recordsOfLevel('warning');
        self::assertCount(1, $warnings);
        self::assertSame('[TwitCasting Webhook] movieの形式が不正な通知を受信', $warnings[0]['message']);
        self::assertInstanceOf(RuntimeException::class, $warnings[0]['context']['exception']);
    }

    private function createUseCase(
        TwitCastingMovieRepositoryInterface $repository,
        ?string $signature = null,
        ?LoggerInterface $logger = null,
    ): ReceiveTwitCastingWebhook {
        return new ReceiveTwitCastingWebhook(
            new TwitCastingWebhookConfig('https://apiv2.twitcasting.tv', $signature),
            $repository,
            $logger ?? new NullLogger(),
        );
    }
}
