<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

final class RouterTest extends TestCase
{
    public function testDispatchesRouteAndUrlDecodesPathParameter(): void
    {
        $controller = new class {
            public function show(string $id): Response
            {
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

        $response = $router->dispatch('get', '/talents/%E9%85%8D%E4%BF%A1%E8%80%85');

        self::assertSame(200, $this->responseProperty($response, 'statusCode'));
        self::assertSame('配信者', $this->responseProperty($response, 'body'));
    }

    public function testReturnsMethodNotAllowedWithAllowHeader(): void
    {
        $router = new Router($this->createMock(ContainerInterface::class));
        $router->add('GET', '/talents', [self::class, 'unusedAction']);

        $response = $router->dispatch('POST', '/talents');

        self::assertSame(405, $this->responseProperty($response, 'statusCode'));
        self::assertSame('{"error":"Method Not Allowed"}', $this->responseProperty($response, 'body'));
        self::assertSame(['Content-Type' => 'application/json; charset=utf-8', 'Allow' => 'GET'], $this->responseProperty($response, 'headers'));
    }

    public function testReturnsNotFoundWhenNoRouteMatches(): void
    {
        $router = new Router($this->createMock(ContainerInterface::class));

        $response = $router->dispatch('GET', '/missing');

        self::assertSame(404, $this->responseProperty($response, 'statusCode'));
        self::assertSame('{"error":"Not Found"}', $this->responseProperty($response, 'body'));
    }

    public function unusedAction(): Response
    {
        return Response::text('');
    }

    private function responseProperty(Response $response, string $property): mixed
    {
        $reflectionProperty = new ReflectionProperty($response, $property);

        return $reflectionProperty->getValue($response);
    }
}
