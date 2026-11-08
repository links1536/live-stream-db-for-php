<?php

declare(strict_types=1);

namespace Benchmark;

use InvalidArgumentException;

final class Configuration
{
    public static function integer(string $name, string|false $value, int $default, int $min, int $max): int
    {
        if ($value === false) {
            return $default;
        }
        if (preg_match('/^(0|[1-9][0-9]*)$/D', $value) !== 1 || strlen($value) > 6) {
            throw new InvalidArgumentException($name . ' must be an integer.');
        }
        $number = (int) $value;
        if ($number < $min || $number > $max) {
            throw new InvalidArgumentException($name . ' is out of range.');
        }
        return $number;
    }
}
