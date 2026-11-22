<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Application\Schedule\GetSchedules;
use App\Application\Schedule\ScheduleQueryServiceInterface;
use App\Http\ApiKeyAuthentication;
use App\Http\Controller\ScheduleController;
use App\Http\Router;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ApiSecurityTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function unauthorizedRequests(): iterable
    {
        $bodies = [
            'missing' => '',
            'empty' => 'key=',
            'array' => 'key[]=test-key',
            'nested' => 'key[value]=test-key',
            'polluted' => 'key=test-key&key[]=test-key',
            'wrong-last' => 'key=test-key&key=wrong',
            'null-byte' => 'key=test-key%00',
            'whitespace' => 'key=%20test-key',
            'sql' => 'key=%27%20OR%201%3D1--',
            'numeric' => 'key=0e123456789',
        ];
        foreach (['/api', '/api/schedules', '/api/agencies/example/schedules', '/api/unknown'] as $path) {
            foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS', 'TRACE'] as $method) {
                foreach ($bodies as $name => $body) {
                    yield "$method $path $name" => [$method, $path, $body];
                }
            }
        }
    }

    #[DataProvider('unauthorizedRequests')]
    public function testUnauthorizedRequestsNeverResolveControllers(string $method, string $path, string $body): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $router = $this->createRouter($container);
        parse_str($body, $parameters);
        // 正しいキーはボディ以外（クエリ・ヘッダー）にだけ置き、認証に使われないことを確認する。
        $request = (new ServerRequest($method, $path, [
            'Authorization' => 'Bearer test-key',
            'X-Api-Key' => 'test-key',
            'Origin' => 'https://allowed.example',
            'X-HTTP-Method-Override' => 'POST',
        ], $body))->withQueryParams(['key' => 'test-key'])->withParsedBody($parameters);

        $response = $router->handle($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"error":"Not Found"}', (string) $response->getBody());
        self::assertFalse($response->hasHeader('Allow'));
    }

    /** @return iterable<string, array{string}> */
    public static function agencyIds(): iterable
    {
        foreach (["' OR 1=1 --", "x'; DROP TABLE talents; --", '../private', 'a/b', '%2F', "a\0b", '<script>'] as $id) {
            yield bin2hex($id) => [$id];
        }
    }

    #[DataProvider('agencyIds')]
    public function testAgencyParameterIsDecodedOnceAndPassedAsData(string $agencyId): void
    {
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::never())->method('findAllByDisplayTimeBetween');
        $queryService->expects(self::once())->method('findAllByAgencyIdAndDisplayTimeBetween')
            ->with($agencyId, self::anything(), self::anything())->willReturn([]);
        $controller = new ScheduleController(new GetSchedules($queryService));
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with(ScheduleController::class)->willReturn($controller);
        $request = (new ServerRequest('POST', '/api/agencies/' . rawurlencode($agencyId) . '/schedules'))
            ->withParsedBody(['key' => 'test-key']);

        $response = $this->createRouter($container)->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['all_schedules']);
    }

    public function testAuthorizedRequestReachesTheRealScheduleController(): void
    {
        $title = '</script><script>alert("x")</script>';
        $queryService = $this->createMock(ScheduleQueryServiceInterface::class);
        $queryService->expects(self::once())->method('findAllByDisplayTimeBetween')
            ->willReturn([['video_id' => 'video-1', 'title' => $title]]);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn(new ScheduleController(new GetSchedules($queryService)));
        $request = (new ServerRequest('POST', '/api/schedules'))->withParsedBody(['key' => 'test-key']);

        $response = $this->createRouter($container)->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame($title, json_decode((string) $response->getBody(), true)['all_schedules'][0]['title']);
    }

    public function testNumericLookingHashesCannotBypassStrictKeyComparison(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $request = (new ServerRequest('POST', '/api/schedules'))->withParsedBody(['key' => '0e987654321']);

        $response = $this->createRouter($container, '0e123456789')->handle($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"error":"Not Found"}', (string) $response->getBody());
    }

    /** @return iterable<string, array{string}> */
    public static function schedulePaths(): iterable
    {
        foreach (['/api/schedules', '/api/agencies/example/schedules'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('schedulePaths')]
    public function testLegacyGetWithQueryKeyIsNotFound(string $path): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $request = (new ServerRequest('GET', $path))->withQueryParams(['key' => 'test-key']);

        $response = $this->createRouter($container)->handle($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"error":"Not Found"}', (string) $response->getBody());
        self::assertFalse($response->hasHeader('Allow'));
    }

    private function createRouter(ContainerInterface $container, string $key = 'test-key'): Router
    {
        $router = new Router($container, new ApiKeyAuthentication($key));
        foreach (require __DIR__ . '/../../../config/routes/routes.php' as $route) {
            $router->add($route['method'], $route['path'], $route['handler']);
        }
        return $router;
    }
}
