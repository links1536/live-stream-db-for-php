<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\TwitCasting\TwitCastingAccessTokenProvider;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiRequestExecutor;
use App\Infrastructure\Platform\TwitCasting\TwitCastingRateLimiter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class TwitCastingApiRequestExecutorTest extends TestCase
{
    private const int NOW = 1_000_000;

    private const string RATE_LIMIT_BODY = '{"error":{"code":2000,"message":"Execution count limitation"}}';

    /** @var list<int> */
    private array $slept = [];

    public function testRetriesSameRequestAfterRateLimit(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::exactly(2))
            ->method('get')
            ->with('https://apiv2.twitcasting.tv/movies/1', self::anything())
            ->willReturnOnConsecutiveCalls(
                new HttpResponse(403, self::RATE_LIMIT_BODY, self::headers('0', '1000030')),
                new HttpResponse(200, '{"movie":{"id":"1"}}', self::headers('59', '1000090')),
            );

        self::assertSame(['movie' => ['id' => '1']], $this->executor($http)->get('/movies/1'));
        self::assertSame([31], $this->slept);
    }

    public function testStopsAfterTwoRetries(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::exactly(3))
            ->method('get')
            ->willReturn(new HttpResponse(403, self::RATE_LIMIT_BODY));

        try {
            $this->executor($http)->get('/movies/1');
            self::fail('例外が発生していません');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('HTTP 403: (2000)', $e->getMessage());
        }

        self::assertSame([60, 60], $this->slept);
    }

    public function testDoesNotRetryOtherForbiddenErrors(): void
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::once())
            ->method('get')
            ->willReturn(new HttpResponse(403, '{"error":{"code":403,"message":"Forbidden"}}'));

        try {
            $this->executor($http)->get('/movies/1');
            self::fail('例外が発生していません');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('HTTP 403: (403)', $e->getMessage());
        }

        self::assertSame([], $this->slept);
    }

    public function testWaitsBeforeNextRequestWhenNoneRemain(): void
    {
        $sleptAtRequest = [];
        $responses = [
            new HttpResponse(200, '{}', self::headers('0', '1000010')),
            new HttpResponse(200, '{}', self::headers('59', '1000070')),
            new HttpResponse(200, '{}', self::headers('58', '1000070')),
        ];
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::exactly(3))
            ->method('get')
            ->willReturnCallback(function () use (&$responses, &$sleptAtRequest): HttpResponse {
                $sleptAtRequest[] = $this->slept;

                return array_shift($responses) ?? throw new RuntimeException('想定外のリクエスト');
            });

        $executor = $this->executor($http);
        $executor->get('/movies/1');
        $executor->get('/movies/2');
        $executor->get('/movies/3');

        self::assertSame([[], [11], [11]], $sleptAtRequest);
    }

    private function executor(HttpClientInterface $http): TwitCastingApiRequestExecutor
    {
        return new TwitCastingApiRequestExecutor(
            TwitCastingAccessTokenProvider::fromAccessToken('token'),
            $http,
            new NullLogger(),
            new TwitCastingRateLimiter(
                static fn (): int => self::NOW,
                function (int $seconds): void {
                    $this->slept[] = $seconds;
                },
            ),
        );
    }

    /** @return array<string, string> */
    private static function headers(string $remaining, string $reset): array
    {
        return ['X-RateLimit-Remaining' => $remaining, 'X-RateLimit-Reset' => $reset];
    }
}
