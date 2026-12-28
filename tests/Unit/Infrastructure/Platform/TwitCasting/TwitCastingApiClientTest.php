<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\TwitCasting\TwitCastingAccessTokenProvider;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClient;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiRequestExecutor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class TwitCastingApiClientTest extends TestCase
{
    public function testFindVideoByIdReturnsNullOnlyWhenNotFound(): void
    {
        $client = $this->client(new HttpResponse(404, '{"error":{"code":404,"message":"Not Found"}}'));

        self::assertNull($client->findVideoById('1'));
    }

    #[DataProvider('failures')]
    public function testFindVideoByIdThrowsOnOtherFailures(int $statusCode, string $body): void
    {
        $client = $this->client(new HttpResponse($statusCode, $body));

        $this->expectException(RuntimeException::class);
        $client->findVideoById('1');
    }

    /** @return iterable<string, array{int, string}> */
    public static function failures(): iterable
    {
        yield '権限エラー' => [403, '{"error":{"code":403,"message":"Forbidden"}}'];
        yield 'サーバーエラー' => [500, '{"error":{"code":500,"message":"Internal Server Error"}}'];
        yield 'エラーコードのない404' => [404, '{}'];
        yield 'JSONではない404' => [404, '<html>Not Found</html>'];
        yield '動画情報のない200' => [200, '{}'];
        yield '動画情報がnullの200' => [200, '{"movie":null}'];
    }

    private function client(HttpResponse $response): TwitCastingApiClient
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->expects(self::once())->method('get')->willReturn($response);

        return new TwitCastingApiClient(new TwitCastingApiRequestExecutor(
            TwitCastingAccessTokenProvider::fromAccessToken('token'),
            $http,
            new NullLogger(),
        ));
    }
}
