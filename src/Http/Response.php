<?php

declare(strict_types=1);

namespace App\Http;

use Nyholm\Psr7\Response as Psr7Response;
use Psr\Http\Message\ResponseInterface;

final class Response
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(
        mixed $data,
        int $statusCode = 200,
        array $headers = [],
    ): ResponseInterface {
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR,
        );

        return new Psr7Response(
            $statusCode,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                ...$headers,
            ],
            $body,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    public static function text(
        string $body,
        int $statusCode = 200,
        array $headers = [],
    ): ResponseInterface {
        return new Psr7Response(
            $statusCode,
            [
                'Content-Type' => 'text/plain; charset=utf-8',
                ...$headers,
            ],
            $body,
        );
    }
}
