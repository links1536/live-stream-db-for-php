<?php

declare(strict_types=1);

use App\Http\ApiKeyAuthentication;
use App\Http\Cors\CorsPolicy;
use App\Http\Response;
use App\Http\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Container\ContainerInterface;

try {
    /** @var ContainerInterface $container */
    $container = require dirname(__DIR__)
        . '/bootstrap/app.php';

    $router = $container->get(
        Router::class,
    );

    $psr17Factory = new Psr17Factory();
    $requestCreator = new ServerRequestCreator(
        $psr17Factory,
        $psr17Factory,
        $psr17Factory,
        $psr17Factory,
    );
    $request = $requestCreator->fromGlobals();

    $corsAllowedOrigins = getenv('CORS_ALLOWED_ORIGINS');
    $corsPolicy = CorsPolicy::fromCommaSeparatedOrigins(
        $corsAllowedOrigins === false ? '' : $corsAllowedOrigins,
    );
    $apiKeyAuthentication = $container->get(ApiKeyAuthentication::class);
    $preflightResponse = $apiKeyAuthentication->isAllowed($request)
        ? $corsPolicy->createPreflightResponse($request)
        : null;

    $response = $preflightResponse
        ?? $router->handle($request);
} catch (Throwable $e) {
    error_log(
        (string)$e,
    );

    $response = Response::json(
        [
            'error' => 'Internal Server Error',
        ],
        500,
    );
}

if (isset($corsPolicy, $request)) {
    $response = $corsPolicy->apply($request, $response);
}

http_response_code($response->getStatusCode());

foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name . ': ' . $value, false);
    }
}

echo $response->getBody();
