<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

final class Router implements RequestHandlerInterface
{
    /**
     * @var array<int, array{
     *     method: string,
     *     path: string,
     *     handler: array{0: class-string, 1: string},
     *     regex: string,
     *     parameterNames: string[]
     * }>
     */
    private array $routes = [];

    public function __construct(
        private ContainerInterface $container,
        private ApiKeyAuthentication $apiKeyAuthentication = new ApiKeyAuthentication(''),
    ) {
    }

    /**
     * @param array{0: class-string, 1: string} $handler
     */
    public function add(
        string $method,
        string $path,
        array $handler,
    ): void {
        [$regex, $parameterNames] = $this->compilePath(
            $path,
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => $handler,
            'regex' => $regex,
            'parameterNames' => $parameterNames,
        ];
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->apiKeyAuthentication->isAllowed($request)) {
            return Response::json(['error' => 'Not Found'], 404);
        }

        $method = strtoupper($request->getMethod());
        $path = $request->getUri()->getPath();

        if ($path === '') {
            $path = '/';
        }
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (
                preg_match(
                    $route['regex'],
                    $path,
                    $matches,
                ) !== 1
            ) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $parameters = [];

            foreach ($route['parameterNames'] as $parameterName) {
                $parameters[$parameterName] = rawurldecode(
                    (string)$matches[$parameterName],
                );
            }

            [$controllerClass, $action] = $route['handler'];

            $controller = $this->container->get(
                $controllerClass,
            );

            if (!is_callable([$controller, $action])) {
                throw new RuntimeException("Route handler is not callable: {$controllerClass}::{$action}");
            }

            $response = $controller->{$action}(
                $request,
                ...$parameters,
            );

            if (!$response instanceof ResponseInterface) {
                throw new RuntimeException('Route handler must return ResponseInterface');
            }

            return $response;
        }

        if ($allowedMethods !== []) {
            $allowedMethods = array_values(
                array_unique($allowedMethods),
            );

            return Response::json(
                [
                    'error' => 'Method Not Allowed',
                ],
                405,
                [
                    'Allow' => implode(', ', $allowedMethods),
                ],
            );
        }

        return Response::json(
            [
                'error' => 'Not Found',
            ],
            404,
        );
    }

    /**
     * @return array{0: string, 1: string[]}
     */
    private function compilePath(string $path): array
    {
        if ($path === '/') {
            return [
                '#^/?$#',
                [],
            ];
        }

        $segments = explode(
            '/',
            trim($path, '/'),
        );

        $regexSegments = [];
        $parameterNames = [];

        foreach ($segments as $segment) {
            if (
                preg_match(
                    '/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/',
                    $segment,
                    $matches,
                ) === 1
            ) {
                $parameterName = $matches[1];

                $parameterNames[] = $parameterName;

                $regexSegments[] = sprintf(
                    '(?P<%s>[^/]+)',
                    $parameterName,
                );

                continue;
            }

            $regexSegments[] = preg_quote(
                $segment,
                '#',
            );
        }

        $regex = '#^/'
            . implode('/', $regexSegments)
            . '/?$#';

        return [
            $regex,
            $parameterNames,
        ];
    }
}
