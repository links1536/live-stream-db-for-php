<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

final class PhpInputRequestBodyProvider implements RequestBodyProviderInterface
{
    public function getBody(): string|false
    {
        return file_get_contents('php://input');
    }
}
