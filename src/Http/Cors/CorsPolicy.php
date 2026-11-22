<?php

declare(strict_types=1);

namespace App\Http\Cors;

use App\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CorsPolicy
{
    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(
        private array $allowedOrigins,
    ) {
    }

    public static function fromCommaSeparatedOrigins(string $origins): self
    {
        $allowedOrigins = array_values(
            array_filter(
                array_map(
                    'trim',
                    explode(',', $origins),
                ),
                static fn (string $origin): bool => $origin !== '',
            ),
        );

        return new self($allowedOrigins);
    }

    public function createPreflightResponse(
        ServerRequestInterface $request,
    ): ?ResponseInterface {
        if (
            !$this->isApiRequest($request)
            || strtoupper($request->getMethod()) !== 'OPTIONS'
            || !$this->isAllowedOrigin($request)
        ) {
            return null;
        }

        return Response::text(
            '',
            204,
            [
                'Access-Control-Allow-Methods' => 'POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
                'Access-Control-Max-Age' => '86400',
            ],
        );
    }

    public function apply(
        ServerRequestInterface $request,
        ResponseInterface $response,
    ): ResponseInterface {
        if (
            !$this->isApiRequest($request)
            || !$this->isAllowedOrigin($request)
        ) {
            return $response;
        }

        return $response
            ->withHeader(
                'Access-Control-Allow-Origin',
                $request->getHeaderLine('Origin'),
            )
            ->withAddedHeader('Vary', 'Origin');
    }

    private function isApiRequest(ServerRequestInterface $request): bool
    {
        $path = $request->getUri()->getPath();

        return $path === '/api'
            || str_starts_with($path, '/api/');
    }

    private function isAllowedOrigin(ServerRequestInterface $request): bool
    {
        $origin = $request->getHeaderLine('Origin');

        return $origin !== ''
            && in_array($origin, $this->allowedOrigins, true);
    }
}
