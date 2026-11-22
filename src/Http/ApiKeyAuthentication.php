<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ServerRequestInterface;

final class ApiKeyAuthentication
{
    public function __construct(private string $key)
    {
    }

    public function isAllowed(ServerRequestInterface $request): bool
    {
        $path = $request->getUri()->getPath();

        if (
            ($path !== '/api' && !str_starts_with($path, '/api/'))
            || str_starts_with($path, '/api/webhooks/')
        ) {
            return true;
        }

        $body = $request->getParsedBody();
        $key = is_array($body) ? ($body['key'] ?? null) : null;

        return $this->key !== ''
            && is_string($key)
            && $key !== ''
            && hash_equals($this->key, $key);
    }
}
