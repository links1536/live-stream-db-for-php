<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\ApiKeyAuthentication;
use App\Http\Response;
use App\Http\Router;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RouterTest extends TestCase
{
    public function testAuthenticationFailureDoesNotDispatchOrRevealAllowedMethods(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $router = new Router($container, new ApiKeyAuthentication('test-key'));
        $router->add('POST', '/api/schedules', [self::class, 'unusedAction']);

        foreach (['GET', 'POST', 'OPTIONS'] as $method) {
            $response = $router->handle(new ServerRequest($method, '/api/schedules'));

            self::assertSame(404, $response->getStatusCode());
            self::assertSame('{"error":"Not Found"}', (string) $response->getBody());
            self::assertFalse($response->hasHeader('Allow'));
        }
    }

    public function testAuthenticatedRequestDispatchesAndWebhookNeedsNoApiKey(): void
    {
        $controller = new class {
            public function index(ServerRequestInterface $request): ResponseInterface
            {
                return Response::text('ok');
            }
        };
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(2))->method('get')->willReturn($controller);
        $router = new Router($container, new ApiKeyAuthentication('test-key'));
        $router->add('POST', '/api/schedules', [$controller::class, 'index']);
        $router->add('POST', '/api/webhooks/twitch', [$controller::class, 'index']);

        $request = (new ServerRequest('POST', '/api/schedules'))->withParsedBody(['key' => 'test-key']);
        self::assertSame(200, $router->handle($request)->getStatusCode());
        self::assertSame(200, $router->handle(new ServerRequest('POST', '/api/webhooks/twitch'))->getStatusCode());
    }

    public function testRemovedTalentsEndpointReturnsNotFound(): void
    {
        $configuredRoutes = require __DIR__ . '/../../../config/routes/routes.php';
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $router = new Router($container);
        foreach ($configuredRoutes as $route) {
            $router->add($route['method'], $route['path'], $route['handler']);
        }

        foreach (['/api/talents', '/api/talents/talent-1'] as $path) {
            $request = new ServerRequest('GET', $path);
            $response = $router->handle($request);

            self::assertSame(404, $response->getStatusCode());
        }
    }

    public function testDispatchesRouteAndUrlDecodesPathParameter(): void
    {
        $controller = new class {
            public function show(
                ServerRequestInterface $request,
                string $id,
            ): ResponseInterface {
                return Response::text($id);
            }
        };
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with($controller::class)
            ->willReturn($controller);
        $router = new Router($container);
        $router->add('GET', '/talents/{id}', [$controller::class, 'show']);

        $response = $router->handle(new ServerRequest('get', '/talents/%E9%85%8D%E4%BF%A1%E8%80%85'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('配信者', (string) $response->getBody());
    }

    public function testReturnsMethodNotAllowedWithAllowHeader(): void
    {
        $router = new Router($this->createMock(ContainerInterface::class));
        $router->add('GET', '/talents', [self::class, 'unusedAction']);

        $response = $router->handle(new ServerRequest('POST', '/talents'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('{"error":"Method Not Allowed"}', (string) $response->getBody());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testReturnsNotFoundWhenNoRouteMatches(): void
    {
        $router = new Router($this->createMock(ContainerInterface::class));

        $response = $router->handle(new ServerRequest('GET', '/missing'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"error":"Not Found"}', (string) $response->getBody());
    }

    public function unusedAction(ServerRequestInterface $request): ResponseInterface
    {
        return Response::text('');
    }
}
