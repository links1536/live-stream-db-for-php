<?php

declare(strict_types=1);

$environmentFile = dirname(__DIR__) . '/.env';

if (!is_file($environmentFile)) {
    return;
}

$lines = file(
    $environmentFile,
    FILE_IGNORE_NEW_LINES,
);

if ($lines === false) {
    throw new RuntimeException(
        "Unable to read environment file: {$environmentFile}",
    );
}

foreach ($lines as $lineNumber => $line) {
    $line = trim($line);

    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }

    if (str_starts_with($line, 'export ')) {
        $line = substr($line, strlen('export '));
    }

    $separatorPosition = strpos($line, '=');

    if ($separatorPosition === false) {
        throw new RuntimeException(
            'Invalid environment variable definition at line '
            . ($lineNumber + 1)
            . ": {$environmentFile}",
        );
    }

    $name = trim(substr($line, 0, $separatorPosition));
    $value = trim(substr($line, $separatorPosition + 1));

    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
        throw new RuntimeException(
            'Invalid environment variable name at line '
            . ($lineNumber + 1)
            . ": {$environmentFile}",
        );
    }

    if (
        strlen($value) >= 2
        && (
            ($value[0] === '"' && $value[strlen($value) - 1] === '"')
            || ($value[0] === "'" && $value[strlen($value) - 1] === "'")
        )
    ) {
        $value = substr($value, 1, -1);
    }

    if (getenv($name) === false) {
        putenv("{$name}={$value}");
    }
}

$databaseEnvironmentAliases = [
    'DB_NAME' => 'MYSQL_DATABASE',
    'DB_USER' => 'MYSQL_USER',
    'DB_PASSWORD' => 'MYSQL_PASSWORD',
    'DB_PORT' => 'MYSQL_PORT',
];

foreach ($databaseEnvironmentAliases as $databaseName => $dockerName) {
    if (getenv($databaseName) !== false) {
        continue;
    }

    $value = getenv($dockerName);

    if ($value !== false) {
        putenv("{$databaseName}={$value}");
    }
}
