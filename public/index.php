<?php

declare(strict_types=1);

use App\Http\Response;
use App\Http\Router;
use Psr\Container\ContainerInterface;

try {
	/** @var ContainerInterface $container */
	$container = require dirname(__DIR__)
		. '/bootstrap/app.php';

	$router = $container->get(
		Router::class,
	);

	$method = $_SERVER['REQUEST_METHOD']
		?? 'GET';

	$requestUri = $_SERVER['REQUEST_URI']
		?? '/';

	$path = parse_url(
		$requestUri,
		PHP_URL_PATH,
	);

	if (!is_string($path)) {
		$path = '/';
	}

	$response = $router->dispatch(
		$method,
		$path,
	);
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

$response->send();