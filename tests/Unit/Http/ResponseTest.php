<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testJsonCreatesUtf8JsonResponse(): void
    {
        $response = Response::json(['name' => '配信者', 'url' => 'https://example.com/a/b'], 201, ['X-Request-Id' => 'request-id']);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"name":"配信者","url":"https://example.com/a/b"}', (string) $response->getBody());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('request-id', $response->getHeaderLine('X-Request-Id'));
    }

    public function testTextCreatesPlainTextResponse(): void
    {
        $response = Response::text('challenge', 202, ['X-Test' => 'true']);

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('challenge', (string) $response->getBody());
        self::assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('true', $response->getHeaderLine('X-Test'));
    }
}
