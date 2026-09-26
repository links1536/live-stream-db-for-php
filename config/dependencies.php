<?php

declare(strict_types=1);

use function DI\autowire;
use function DI\factory;

use App\Http\Router;
use Psr\Container\ContainerInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Http\CurlHttpClient;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Http\PhpInputRequestBodyProvider;
use App\Infrastructure\Http\RequestBodyProviderInterface;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Logging\LoggerFactory;
use Psr\Log\LoggerInterface;

//==========================================
// DI用のAPIクライアントインポート

use App\Infrastructure\Platform\YouTube\YouTubeDataApiClient;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClient;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClientInterface;

//==========================================
// DI用のリポジトリインポート

use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Persistence\TalentRepository;

use App\Domain\Agency\AgencyRepositoryInterface;
use App\Infrastructure\Persistence\AgencyRepository;

use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Infrastructure\Persistence\PlatformUserRepository;

use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Infrastructure\Persistence\PlatformVideoRepository;

use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Persistence\PlatformWebhookSubscriptionRepository;

use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Persistence\PlatformVideoUpdateTargetRepository;

return [

	//==========================================
	// DBへのコネクションを作成するためのファクトリー

	Connection::class => factory(
		static function (): Connection {
			$getEnv = static function (string $name): string {
				$value = getenv($name);

				if ($value === false || $value === '') {
					throw new \RuntimeException(
						"Environment variable is not set: {$name}",
					);
				}

				return $value;
			};

			return new Connection(
				dsn: sprintf(
					'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
					$getEnv('DB_HOST'),
					$getEnv('DB_PORT'),
					$getEnv('DB_NAME'),
				),
				username: $getEnv('DB_USER'),
				password: $getEnv('DB_PASSWORD'),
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

	YouTubeDataApiClientInterface::class => factory(
		static function (
			HttpClientInterface $httpClient,
			LoggerInterface $logger,
		): YouTubeDataApiClient {
			$apiKey = getenv('YOUTUBE_DATA_API_KEY');

			if ($apiKey === false || $apiKey === '') {
				throw new \RuntimeException('Environment variable is not set: YOUTUBE_DATA_API_KEY');
			}

			return new YouTubeDataApiClient(
				apiKey: $apiKey,
				httpClient: $httpClient,
				logger: $logger,
			);
		},
	),

	YouTubeWebhookConfig::class => factory(
		static function (): YouTubeWebhookConfig {

			// 必須環境変数
			$getRequiredEnv = static function (string $name): string {
				$value = getenv($name);

				if ($value === false || $value === '') {
					throw new \RuntimeException(
						"Environment variable is not set: {$name}",
					);
				}

				return $value;
			};

			// オプション環境変数
			$getOptionalEnv = static function (string $name): ?string {
				$value = getenv($name);

				if ($value === false || $value === '') {
					return null;
				}

				return $value;
			};

			return new YouTubeWebhookConfig(
				callbackUrl: $getRequiredEnv('YOUTUBE_WEBHOOK_CALLBACK_URL'),
				leaseSeconds: (int)$getRequiredEnv('YOUTUBE_WEBHOOK_LEASE_SECONDS'),
				renewBeforeSeconds: (int)$getRequiredEnv('YOUTUBE_WEBHOOK_RENEW_BEFORE_SECONDS'),
				verifyToken: $getOptionalEnv('YOUTUBE_WEBHOOK_VERIFY_TOKEN'),
				secret: $getOptionalEnv('YOUTUBE_WEBHOOK_SECRET'),
			);
		},
	),

	YouTubeWebSubClientInterface::class => autowire(
		YouTubeWebSubClient::class,
	),

	HttpClientInterface::class => autowire(
		CurlHttpClient::class,
	),

	RequestBodyProviderInterface::class => autowire(
		PhpInputRequestBodyProvider::class,
	),

	JobLock::class => autowire(
		JobLock::class,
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

	PlatformVideoRepositoryInterface::class => autowire(
		PlatformVideoRepository::class,
	),

	PlatformWebhookSubscriptionRepositoryInterface::class => autowire(
		PlatformWebhookSubscriptionRepository::class,
	),

	PlatformVideoUpdateTargetRepositoryInterface::class => autowire(
		PlatformVideoUpdateTargetRepository::class,
	),

	//==========================================
	// Routerを作成するためのファクトリー

	Router::class => factory(
		static function (ContainerInterface $container): Router {
			$router = new Router(
				$container,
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
