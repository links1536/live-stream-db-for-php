<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http;

use App\Infrastructure\Http\HttpResponse;
use PHPUnit\Framework\TestCase;

final class HttpResponseTest extends TestCase
{
    public function testHeaderNameIsCaseInsensitive(): void
    {
        $response = new HttpResponse(200, '', ['X-RateLimit-Remaining' => '12']);

        self::assertSame('12', $response->getHeader('x-ratelimit-remaining'));
        self::assertSame('12', $response->getHeader('X-RATELIMIT-REMAINING'));
        self::assertNull($response->getHeader('X-RateLimit-Reset'));
    }

    public function testHeadersAreOptional(): void
    {
        self::assertNull((new HttpResponse(200, ''))->getHeader('X-RateLimit-Remaining'));
    }
}
