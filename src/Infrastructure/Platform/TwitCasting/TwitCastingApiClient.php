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
        private TwitCastingApiRequestExecutor $requestExecutor,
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

    private function findUserById(string $id): ?TwitCastingUser
    {
        $response = $this->requestExecutor->get(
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
        $response = $this->requestExecutor->get(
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
        $response = $this->requestExecutor->get(
            '/users/' . rawurlencode($userId) . '/movies',
        );

        $movies = $response["movies"] ?? null;

        if (!is_array($movies)) {
            throw new RuntimeException(
                'TwitCasting動画一覧のレスポンス形式が不正です'
            );
        }

        return array_map(
            fn (array $movie): TwitCastingMovie => $this->mapToMovie($movie),
            $movies,
        );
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
