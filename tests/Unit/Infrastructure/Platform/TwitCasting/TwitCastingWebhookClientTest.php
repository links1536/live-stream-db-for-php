<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\HttpResponse;
use App\Infrastructure\Platform\TwitCasting\TwitCastingAccessTokenProvider;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiRequestExecutor;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClient;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookType;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class TwitCastingWebhookClientTest extends TestCase
{
    public function testRegisterWebhookLogsAddedEvents(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('post')
            ->with(
                'http://dummy-webhook.example.test/webhooks',
                self::anything(),
                self::anything(),
            )
            ->willReturn(new HttpResponse(
                200,
                '{"user_id":"user-1","added_events":["livestart"]}',
            ));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with(
                '[TwitCasting Webhook] 登録完了',
                [
                    'platform' => 'twitcasting',
                    'operation' => 'twitcasting-webhook',
                    'userId' => 'user-1',
                    'requestedEvents' => ['livestart'],
                    'addedEvents' => ['livestart'],
                ],
            );

        $requestExecutor = new TwitCastingApiRequestExecutor(
            TwitCastingAccessTokenProvider::fromAccessToken('token'),
            $httpClient,
            $logger,
        );
        $client = new TwitCastingWebhookClient(
            new TwitCastingWebhookConfig(
                'http://dummy-webhook.example.test',
                null,
            ),
            $requestExecutor,
            $logger,
        );

        $client->registerWebhook(
            'user-1',
            [TwitCastingWebhookType::LiveStart],
        );
    }

    public function testUnregisterWebhookLogsDeletedEvents(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('delete')
            ->with(
                'http://dummy-webhook.example.test/webhooks?user_id=user-1&events%5B%5D=liveend',
                self::anything(),
            )
            ->willReturn(new HttpResponse(
                200,
                '{"user_id":"user-1","deleted_events":["liveend"]}',
            ));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with(
                '[TwitCasting Webhook] 解除完了',
                [
                    'platform' => 'twitcasting',
                    'operation' => 'twitcasting-webhook',
                    'userId' => 'user-1',
                    'requestedEvents' => ['liveend'],
                    'deletedEvents' => ['liveend'],
                ],
            );

        $requestExecutor = new TwitCastingApiRequestExecutor(
            TwitCastingAccessTokenProvider::fromAccessToken('token'),
            $httpClient,
            $logger,
        );
        $client = new TwitCastingWebhookClient(
            new TwitCastingWebhookConfig(
                'http://dummy-webhook.example.test/',
                null,
            ),
            $requestExecutor,
            $logger,
        );

        $client->unregisterWebhook(
            'user-1',
            [TwitCastingWebhookType::LiveEnd],
        );
    }
}
