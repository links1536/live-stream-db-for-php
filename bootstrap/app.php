<?php

declare(strict_types=1);

use DI\ContainerBuilder;

require __DIR__ . '/environment.php';

require dirname(__DIR__) . '/vendor/autoload.php';

$builder = new ContainerBuilder();

$builder->addDefinitions(
	require dirname(__DIR__) . '/config/dependencies.php',
);

return $builder->build();
