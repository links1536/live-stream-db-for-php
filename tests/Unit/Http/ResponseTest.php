<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Response;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ResponseTest extends TestCase
{
    public function testJsonCreatesUtf8JsonResponse(): void
    {
        $response = Response::json(['name' => '配信者', 'url' => 'https://example.com/a/b'], 201, ['X-Request-Id' => 'request-id']);

        self::assertSame(201, $this->responseProperty($response, 'statusCode'));
        self::assertSame('{"name":"配信者","url":"https://example.com/a/b"}', $this->responseProperty($response, 'body'));
        self::assertSame([
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Request-Id' => 'request-id',
        ], $this->responseProperty($response, 'headers'));
    }

    public function testTextCreatesPlainTextResponse(): void
    {
        $response = Response::text('challenge', 202, ['X-Test' => 'true']);

        self::assertSame(202, $this->responseProperty($response, 'statusCode'));
        self::assertSame('challenge', $this->responseProperty($response, 'body'));
        self::assertSame([
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Test' => 'true',
        ], $this->responseProperty($response, 'headers'));
    }

    private function responseProperty(Response $response, string $property): mixed
    {
        $reflectionProperty = new ReflectionProperty($response, $property);

        return $reflectionProperty->getValue($response);
    }
}
