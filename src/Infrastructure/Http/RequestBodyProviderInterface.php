<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

interface RequestBodyProviderInterface
{
    public function getBody(): string|false;
}
