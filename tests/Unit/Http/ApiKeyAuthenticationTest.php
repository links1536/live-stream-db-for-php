<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\ApiKeyAuthentication;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class ApiKeyAuthenticationTest extends TestCase
{
    public function testRejectsMissingInvalidAndNonStringKeysForEveryMethod(): void
    {
        $authentication = new ApiKeyAuthentication('test-key');

        foreach (['GET', 'POST', 'HEAD', 'OPTIONS'] as $method) {
            foreach ([null, [], ['key' => ''], ['key' => 'wrong'], ['key' => ['test-key']], ['key' => 123]] as $body) {
                $request = (new ServerRequest($method, '/api/schedules'))->withParsedBody($body);
                self::assertFalse($authentication->isAllowed($request));
            }
        }
    }

    public function testAcceptsOnlyTheMatchingBodyKey(): void
    {
        $authentication = new ApiKeyAuthentication('test-key');
        $request = (new ServerRequest('POST', '/api/schedules'))
            ->withParsedBody(['key' => 'test-key', 'other' => 'value']);

        self::assertTrue($authentication->isAllowed($request));
        self::assertFalse($authentication->isAllowed(
            (new ServerRequest('POST', '/api/schedules'))->withHeader('Authorization', 'test-key'),
        ));
        self::assertFalse($authentication->isAllowed(
            (new ServerRequest('POST', '/api/schedules'))->withQueryParams(['key' => 'test-key']),
        ));
        self::assertFalse($authentication->isAllowed(
            (new ServerRequest('GET', '/api/schedules'))->withQueryParams(['key' => 'test-key']),
        ));
    }

    public function testEmptyConfiguredKeyNeverAllowsProtectedRequests(): void
    {
        $authentication = new ApiKeyAuthentication('');
        $request = (new ServerRequest('POST', '/api/schedules'))->withParsedBody(['key' => '']);

        self::assertFalse($authentication->isAllowed($request));
    }

    public function testOnlyTheWebhookSubtreeAndNonApiPathsAreExempt(): void
    {
        $authentication = new ApiKeyAuthentication('');

        foreach (['/api/webhooks/youtube', '/api/webhooks/twitch', '/api/webhooks/twitcasting', '/health', '/apix'] as $path) {
            self::assertTrue($authentication->isAllowed(new ServerRequest('GET', $path)), $path);
        }

        foreach (['/api', '/api/', '/api/webhooks', '/api/webhooks-other/test', '/api/schedules/'] as $path) {
            self::assertFalse($authentication->isAllowed(new ServerRequest('GET', $path)), $path);
        }
    }
}
