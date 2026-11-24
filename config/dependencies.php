<?php

declare(strict_types=1);

use App\Http\ApiKeyAuthentication;
use App\Http\Router;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Http\CurlHttpClient;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Logging\LoggerFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
//==========================================
// DI用のAPIクライアントインポート

use App\Infrastructure\Platform\YouTube\YouTubeDataApiClient;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClient;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClient;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingAccessTokenProvider;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiRequestExecutor;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClient;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClient;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchAccessTokenProvider;
use App\Infrastructure\Platform\Twitch\TwitchApiRequestExecutor;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClient;
use App\Infrastructure\Platform\Twitch\TwitchWebhookConfig;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Application\PlatformVideo\EndMissedTwitchStreams;
//==========================================
// DI用のリポジトリインポート

use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Persistence\TalentRepository;
use App\Domain\Agency\AgencyRepositoryInterface;
use App\Infrastructure\Persistence\AgencyRepository;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Infrastructure\Persistence\PlatformUserRepository;
use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use App\Infrastructure\Persistence\YouTubeVideoRepository;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Infrastructure\Persistence\TwitCastingMovieRepository;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Persistence\TwitchStreamRepository;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Infrastructure\Persistence\TwitchVideoRepository;
use App\Domain\Twitch\ProcessedTwitchWebhookMessageRepositoryInterface;
use App\Infrastructure\Persistence\ProcessedTwitchWebhookMessageRepository;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Persistence\PlatformWebhookSubscriptionRepository;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Persistence\PlatformVideoUpdateTargetRepository;
use App\Application\Schedule\ScheduleQueryServiceInterface;
use App\Infrastructure\Persistence\ScheduleQueryService;

use function DI\autowire;
use function DI\factory;

$getRequiredEnv = static function (string $name): string {
    $value = getenv($name);

    if ($value === false || $value === '') {
        throw new \RuntimeException(
            "Environment variable is not set: {$name}",
        );
    }

    return $value;
};

$getOptionalEnv = static function (string $name): ?string {
    $value = getenv($name);

    if ($value === false || $value === '') {
        return null;
    }

    return $value;
};

return [

    //==========================================
    // DBへのコネクションを作成するためのファクトリー

    Connection::class => factory(
        static function () use ($getRequiredEnv): Connection {
            return new Connection(
                dsn: sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    $getRequiredEnv('DB_HOST'),
                    $getRequiredEnv('DB_PORT'),
                    $getRequiredEnv('DB_NAME'),
                ),
                username: $getRequiredEnv('DB_USER'),
                password: $getRequiredEnv('DB_PASSWORD'),
            );
        },
    ),

    //==========================================
    // Loggerを作成するためのファクトリー

    LoggerInterface::class => factory(
        static fn (): LoggerInterface
            => (new LoggerFactory())->create(),
    ),

    //==========================================
    // APIクライアントをDIするためのバインド処理

    HttpClientInterface::class => autowire(
        CurlHttpClient::class,
    ),

    JobLock::class => autowire(
        JobLock::class,
    ),

    /**
     * YouTube
     */
    YouTubeDataApiClientInterface::class => factory(
        static function (
            HttpClientInterface $httpClient,
            LoggerInterface $logger,
        ) use ($getRequiredEnv): YouTubeDataApiClient {
            return new YouTubeDataApiClient(
                apiKey: $getRequiredEnv('YOUTUBE_DATA_API_KEY'),
                httpClient: $httpClient,
                logger: $logger,
            );
        },
    ),

    YouTubeWebhookConfig::class => factory(
        static function () use ($getRequiredEnv, $getOptionalEnv): YouTubeWebhookConfig {
            return new YouTubeWebhookConfig(
                hubUrl: $getRequiredEnv('YOUTUBE_WEBSUB_HUB_URL'),
                callbackUrl: $getRequiredEnv('YOUTUBE_WEBHOOK_CALLBACK_URL'),
                leaseSeconds: (int)$getRequiredEnv('YOUTUBE_WEBHOOK_LEASE_SECONDS'),
                renewBeforeSeconds: (int)$getRequiredEnv('YOUTUBE_WEBHOOK_RENEW_BEFORE_SECONDS'),
                verifyToken: $getOptionalEnv('YOUTUBE_WEBHOOK_VERIFY_TOKEN'),
                secret: $getOptionalEnv('YOUTUBE_WEBHOOK_SECRET'),
            );
        },
    ),

    \App\Infrastructure\Platform\YouTube\YouTubeRssClientInterface::class => autowire(
        \App\Infrastructure\Platform\YouTube\YouTubeRssClient::class,
    ),

    YouTubeWebSubClientInterface::class => autowire(
        YouTubeWebSubClient::class,
    ),

    /**
     * TwitCasting
     */
    TwitCastingApiRequestExecutor::class => factory(
        static function (
            HttpClientInterface $httpClient,
            LoggerInterface $logger,
        ) use ($getRequiredEnv): TwitCastingApiRequestExecutor {
            return new TwitCastingApiRequestExecutor(
                accessTokenProvider: TwitCastingAccessTokenProvider::fromClientCredentials(
                    $getRequiredEnv('TWITCASTING_CLIENT_ID'),
                    $getRequiredEnv('TWITCASTING_CLIENT_SECRET'),
                ),
                httpClient: $httpClient,
                logger: $logger,
            );
        },
    ),

    TwitCastingApiClientInterface::class => factory(
        static function (
            TwitCastingApiRequestExecutor $requestExecutor,
        ): TwitCastingApiClient {
            return new TwitCastingApiClient(
                requestExecutor: $requestExecutor,
            );
        },
    ),

    TwitCastingWebhookConfig::class => factory(
        static function () use ($getOptionalEnv): TwitCastingWebhookConfig {
            return new TwitCastingWebhookConfig(
                apiBaseUrl: $getOptionalEnv('TWITCASTING_WEBHOOK_API_BASE_URL')
                    ?? 'https://apiv2.twitcasting.tv',
                signature: $getOptionalEnv('TWITCASTING_WEBHOOK_SIGNATURE'),
            );
        },
    ),

    TwitCastingWebhookClientInterface::class => autowire(
        TwitCastingWebhookClient::class,
    ),

    /**
     * Twitch
     */
    TwitchApiRequestExecutor::class => factory(
        static function (
            HttpClientInterface $httpClient,
            LoggerInterface $logger,
        ) use ($getRequiredEnv): TwitchApiRequestExecutor {
            return new TwitchApiRequestExecutor(
                accessTokenProvider: new TwitchAccessTokenProvider(
                    clientId: $getRequiredEnv('TWITCH_CLIENT_ID'),
                    clientSecret: $getRequiredEnv('TWITCH_CLIENT_SECRET'),
                    httpClient: $httpClient,
                    logger: $logger,
                ),
                httpClient: $httpClient,
                logger: $logger,
            );
        },
    ),

    TwitchHelixApiClientInterface::class => factory(
        static function (
            TwitchApiRequestExecutor $requestExecutor,
        ): TwitchHelixApiClient {
            return new TwitchHelixApiClient(
                requestExecutor: $requestExecutor,
            );
        },
    ),

    TwitchWebhookConfig::class => factory(
        static function () use ($getRequiredEnv): TwitchWebhookConfig {
            return new TwitchWebhookConfig(
                callbackUrl: $getRequiredEnv('TWITCH_EVENTSUB_CALLBACK_URL'),
                secret: $getRequiredEnv('TWITCH_EVENTSUB_SECRET'),
            );
        },
    ),

    TwitchWebhookClientInterface::class => autowire(
        TwitchWebhookClient::class,
    ),

    //==========================================
    // リポジトリをDIするためのバインド処理

    TalentRepositoryInterface::class => autowire(
        TalentRepository::class,
    ),

    AgencyRepositoryInterface::class => autowire(
        AgencyRepository::class,
    ),

    PlatformUserRepositoryInterface::class => autowire(
        PlatformUserRepository::class,
    ),

    YouTubeVideoRepositoryInterface::class => autowire(
        YouTubeVideoRepository::class,
    ),

    TwitCastingMovieRepositoryInterface::class => autowire(
        TwitCastingMovieRepository::class,
    ),

    TwitchStreamRepositoryInterface::class => autowire(
        TwitchStreamRepository::class,
    ),

    // Twitchの認証情報が無い環境でも期限切れ削除を動かせるよう、APIクライアントは必要になるまで生成しない
    EndMissedTwitchStreams::class => factory(
        static function (
            ContainerInterface $container,
            TwitchStreamRepositoryInterface $twitchStreamRepository,
            LoggerInterface $logger,
        ): EndMissedTwitchStreams {
            return new EndMissedTwitchStreams(
                twitchStreamRepository: $twitchStreamRepository,
                twitchHelixApiClientProvider: static fn (): TwitchHelixApiClientInterface
                    => $container->get(TwitchHelixApiClientInterface::class),
                logger: $logger,
            );
        },
    ),

    TwitchVideoRepositoryInterface::class => autowire(
        TwitchVideoRepository::class,
    ),

    ProcessedTwitchWebhookMessageRepositoryInterface::class => autowire(
        ProcessedTwitchWebhookMessageRepository::class,
    ),

    PlatformWebhookSubscriptionRepositoryInterface::class => autowire(
        PlatformWebhookSubscriptionRepository::class,
    ),

    PlatformVideoUpdateTargetRepositoryInterface::class => autowire(
        PlatformVideoUpdateTargetRepository::class,
    ),

    ScheduleQueryServiceInterface::class => autowire(
        ScheduleQueryService::class,
    ),

    //==========================================
    // Routerを作成するためのファクトリー

    ApiKeyAuthentication::class => factory(
        static function () use ($getOptionalEnv): ApiKeyAuthentication {
            return new ApiKeyAuthentication($getOptionalEnv('API_ACCESS_KEY') ?? '');
        },
    ),

    Router::class => factory(
        static function (ContainerInterface $container, ApiKeyAuthentication $apiKeyAuthentication): Router {
            $router = new Router(
                $container,
                $apiKeyAuthentication,
            );

            $routes = require __DIR__ . '/routes/routes.php';

            foreach ($routes as $route) {
                $router->add(
                    method: $route['method'],
                    path: $route['path'],
                    handler: $route['handler'],
                );
            }

            return $router;
        },
    ),
];
