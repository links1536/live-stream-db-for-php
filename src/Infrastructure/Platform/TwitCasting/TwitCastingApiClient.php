<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Http\HttpClientInterface;
use App\Infrastructure\Logging\ContextLogger;
use DateTimeImmutable;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class TwitCastingApiClient implements TwitCastingApiClientInterface
{
    private const string BASE_URL = 'https://apiv2.twitcasting.tv';

    public function __construct(
        private TwitCastingAccessTokenProvider $accessTokenProvider,
        private HttpClientInterface $httpClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger(
            $logger,
            [
                'platform' => 'twitcasting',
                'operation' => 'twitcasting-api',
            ],
        );
    }

    private LoggerInterface $logger;
    
    public function findUserByUserId(string $userId): ?TwitCastingUser
    {
        return $this->findUserById($userId);
    }

    public function findUserByScreenId(string $screenId): ?TwitCastingUser
    {
        return $this->findUserById($screenId);
    }

    private function findUserById(string $id) : ?TwitCastingUser
    {
        $response = $this->get(
            '/users/' . rawurlencode($id),
        );

        $user = $response["user"] ?? null;

        if ($user === null) {
            return null;
        }

        return $this->mapToUser($user);
    }

    public function findVideoById(string $videoId): ?TwitCastingMovie
    {
        $response = $this->get(
            '/movies/' . $videoId,
        );

        $movie = $response["movie"] ?? null;

        if ($movie === null) {
            return null;
        }

        return $this->mapToMovie($movie);
    }

    /**
     * @return TwitCastingMovie[]
     */
    public function findVideosByUserId(string $userId): array
    {
        $response = $this->get(
            '/users/' . rawurlencode($userId) . '/movies',
        );

        $movies = $response["movies"] ?? null;

        if (!is_array($movies)) {
            throw new RuntimeException(
                'TwitCasting動画一覧のレスポンス形式が不正です',
            );
        }

        if ($movies === null) {
            return [];
        }

        return array_map(
            fn (array $movie): TwitCastingMovie => $this->mapToMovie($movie),
            $movies,
        );
    }

    /**
     * @param array<string, string | int> $parameters
     * @return array<string, mixed>
     */
    private function get(
        string $path,
        array $parameters = [],
    ): array {
        $startedAt = hrtime(true);

        $this->logger->debug(
            '[TwitCasting API] リクエスト開始',
            [
              'path' => $path,
            ],
        );

        $url = self::BASE_URL . $path;

        // リクエストによってクエリを使うかどうかが変わる
        if ($parameters !== []) {
            $url = $url . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        }

        try {
            $httpResponse = $this->httpClient->get(
                $url,
                [
                    'Accept: application/json',
                    'X-Api-Version: 2.0',
                    'Authorization: ' . $this->accessTokenProvider->getAuthorization(),
                ],
            );
        } catch (\Throwable $e) {
                  $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

            $this->logger->warning(
                '[TwitCasting API] リクエスト失敗',
                [
                  'path' => $path,
                   'durationMs' => $durationMs,
                   'errorMessage' => $e->getMessage(),
                ],
            );

            throw new RuntimeException(
                sprintf(
                    'TwitCasting APIへのリクエストに失敗しました: %s',
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

        $this->logger->debug(
            '[TwitCasting API] レスポンス受信',
            [
              'path' => $path,
               'statusCode' => $statusCode,
               'durationMs' => $durationMs,
               'responseLength' => strlen($responseBody),
            ],
        );

        try {
            $response = json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
                   $this->logger->warning(
                       '[TwitCasting API] JSON以外のレスポンスを受信',
                       [
                       'path' => $path,
                       'statusCode' => $statusCode,
                       ],
                   );

            throw new RuntimeException('TwitCasting APIのレスポンスをJSONとして解析できませんでした', previous: $e);
        }

        if (!is_array($response)) {
            $this->logger->warning(
                '[TwitCasting API] レスポンス形式が不正',
                [
                  'path' => $path,
                   'statusCode' => $statusCode,
                  ],
            );

            throw new RuntimeException('TwitCasting APIから不正なレスポンスが返されました');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $errorCode = $response['error']['code'] ?? null;
            $errorMessage = $response['error']['message'] ?? null;

            if (!is_string($errorCode) && !is_string($errorMessage)) {
                $errorCode = 'Unkown Code';
                $errorMessage = 'Unknown error';
            }

            $this->logger->warning(
                '[TwitCasting API] エラーレスポンスを受信',
                [
                  'path' => $path,
                   'statusCode' => $statusCode,
                   'errorCode' => $errorCode,
                   'errorMessage' => $errorMessage,
                ],
            );

            throw new RuntimeException(
                sprintf(
                    'TwitCasting APIからエラーが返されました HTTP %d: (%s) %s',
                    $statusCode,
                    $errorCode,
                    $errorMessage,
                ),
            );
        }

        $this->logger->debug(
            '[TwitCasting API] リクエスト成功',
            [
              'path' => $path,
               'statusCode' => $statusCode,
               'durationMs' => $durationMs,
            ],
        );

        return $response;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function mapToUser(array $item): TwitCastingUser
    {
        $id = $item['id'] ?? null;
        $screenId = $item['screen_id'] ?? null;
        $name = $item['name'] ?? null;
        $iconUrl = $item['image'] ?? null;

        if (
            !is_string($id)
            || !is_string($screenId)
            || !is_string($name)
            || !is_string($iconUrl)
        ) {
            throw new RuntimeException(
                'TwitCastingユーザー情報が不正です',
            );
        }

        $lastMovieId = $item['last_movie_id'] ?? null;
        $isLive = $item['is_live'] ?? false;

        return new TwitCastingUser(
            id: $id,
            screenId: $screenId,
            name: $name,
            iconUrl: $iconUrl,
            lastMovieId: $lastMovieId,
            isLive: $isLive,
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    private function mapToMovie(array $item): TwitCastingMovie
    {
        $id = $item['id'] ?? null;
        $userId = $item['user_id'] ?? null;
        $title = $item['title'] ?? null;
        $link = $item['link'] ?? null;
        $isLive = $item['is_live'] ?? null;
        $isRecorded = $item['is_recorded'] ?? null;
        $duration = $item['duration'] ?? null;
        $created = $item['created'] ?? null;
        $largeThumbnail = $item['large_thumbnail'] ?? null;
        $smallThumbnail = $item['small_thumbnail'] ?? null;
        $country = $item['country'] ?? null;
        $isCollabo = $item['is_collabo'] ?? null;
        $isProtected = $item['is_protected'] ?? null;
        $isMembership = $item['is_membership'] ?? null;

        if (
            !is_string($id)
            || !is_string($userId)
            || !is_string($title)
            || !is_string($link)
            || !is_bool($isLive)
            || !is_bool($isRecorded)
            || ($largeThumbnail !== null && !is_string($largeThumbnail))
            || ($smallThumbnail !== null && !is_string($smallThumbnail))
            || ($country !== null && !is_string($country))
            || !is_int($duration)
            || !is_int($created)
            || !is_bool($isCollabo)
            || !is_bool($isProtected)
            || !is_bool($isMembership)
        ) {
            throw new RuntimeException(
                'TwitCasting動画情報が不正です',
            );
        }

        $subTitle = $item['subtitle'] ?? null;

        return new TwitCastingMovie(
            id: $id,
            userId: $userId,
            title: $title,
            subTitle: $subTitle,
            link: $link,
            isLive: $isLive,
            isRecorded: $isRecorded,
            largeThumbnail: $largeThumbnail,
            smallThumbnail: $smallThumbnail,
            country: $country,
            duration: $duration,
            created: new DateTimeImmutable('@' . $created),
            isCollabo: $isCollabo,
            isProtected: $isProtected,
            isMembership: $isMembership,
        );
    }

}
