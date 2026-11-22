<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Cors;

use App\Http\Cors\CorsPolicy;
use App\Http\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class CorsPolicyTest extends TestCase
{
    public function testAddsCorsHeadersToAllowedApiOrigin(): void
    {
        $policy = CorsPolicy::fromCommaSeparatedOrigins(
            'http://127.0.0.1:3000',
        );
        $request = new ServerRequest(
            'GET',
            '/api/schedules',
            ['Origin' => 'http://127.0.0.1:3000'],
        );

        $response = $policy->apply(
            $request,
            Response::json([]),
        );

        self::assertSame(
            'http://127.0.0.1:3000',
            $response->getHeaderLine('Access-Control-Allow-Origin'),
        );
        self::assertSame('Origin', $response->getHeaderLine('Vary'));
    }

    public function testDoesNotAddCorsHeadersToNonApiRequest(): void
    {
        $policy = CorsPolicy::fromCommaSeparatedOrigins(
            'http://127.0.0.1:3000',
        );
        $request = new ServerRequest(
            'GET',
            '/',
            ['Origin' => 'http://127.0.0.1:3000'],
        );

        $response = $policy->apply(
            $request,
            Response::json([]),
        );

        self::assertSame(
            '',
            $response->getHeaderLine('Access-Control-Allow-Origin'),
        );
    }

    public function testDoesNotAddCorsHeadersToUnallowedOrigin(): void
    {
        $policy = CorsPolicy::fromCommaSeparatedOrigins(
            'http://127.0.0.1:3000',
        );
        $request = new ServerRequest(
            'GET',
            '/api/schedules',
            ['Origin' => 'https://example.com'],
        );

        $response = $policy->apply(
            $request,
            Response::json([]),
        );

        self::assertSame(
            '',
            $response->getHeaderLine('Access-Control-Allow-Origin'),
        );
    }

    public function testCreatesPreflightResponseForAllowedApiOrigin(): void
    {
        $policy = CorsPolicy::fromCommaSeparatedOrigins(
            'http://127.0.0.1:3000',
        );
        $request = new ServerRequest(
            'OPTIONS',
            '/api/schedules',
            ['Origin' => 'http://127.0.0.1:3000'],
        );

        $response = $policy->createPreflightResponse($request);

        self::assertNotNull($response);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame(
            'POST, OPTIONS',
            $response->getHeaderLine('Access-Control-Allow-Methods'),
        );
        self::assertSame(
            'Content-Type, Authorization',
            $response->getHeaderLine('Access-Control-Allow-Headers'),
        );
    }
}
