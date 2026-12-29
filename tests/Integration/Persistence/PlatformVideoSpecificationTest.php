<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Infrastructure\Database\Connection;
use App\Infrastructure\Persistence\ScheduleQueryService;
use App\Infrastructure\Persistence\TwitchStreamRepository;
use App\Infrastructure\Persistence\TwitchVideoRepository;
use App\Infrastructure\Persistence\TwitCastingMovieRepository;
use App\Infrastructure\Persistence\YouTubeVideoRepository;
use App\Infrastructure\Platform\Twitch\TwitchVideo;
use App\Infrastructure\Platform\Twitch\TwitchVideoType;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class PlatformVideoSpecificationTest extends TestCase
{
    private Connection $connection;
    private PDO $pdo;
    private string $prefix;

    protected function setUp(): void
    {
        $this->connection = TestDatabase::connection();
        $this->pdo = $this->connection->getConnection();
        $this->pdo->beginTransaction();
        $this->prefix = 'spec-' . bin2hex(random_bytes(6)) . '-';
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo) && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function scheduleScenarios(): iterable
    {
        foreach (['youtube', 'youtube-video', 'twitcasting', 'twitch-stream', 'twitch-video'] as $kind) {
            yield $kind . ':全体' => [$kind, false];
            yield $kind . ':事務所別' => [$kind, true];
        }
    }

    #[DataProvider('scheduleScenarios')]
    public function testSchedulesUseDisplayTimeAndKeepLiveStreamsOutsideTheRange(string $kind, bool $agency): void
    {
        $user = $this->insertUser($kind, 'main');
        $otherUser = $this->insertUser($kind, 'other');
        // 日本時間の1月2日午前0時～1月10日午前0時。
        $start = new DateTimeImmutable('2026-01-01T15:00:00Z');
        $end = new DateTimeImmutable('2026-01-09T15:00:00Z');
        $this->insertItem($kind, 'display-before', $user, $start->modify('-1 hour'), $start->modify('+1 hour'));
        $this->insertItem($kind, 'display-inside', $user, $start->modify('+1 hour'), $end->modify('+1 hour'));
        $this->insertItem($kind, 'within', $user, $start->modify('+2 hours'), $start->modify('+3 hours'));
        $this->insertItem($kind, 'display-after', $user, $end->modify('+1 hour'), $end->modify('+2 hours'));
        $this->insertItem($kind, 'other-agency', $otherUser, $start->modify('+4 hours'), $start->modify('+5 hours'));
        $expected = [$this->prefix . 'display-inside', $this->prefix . 'within'];
        if (in_array($kind, ['youtube', 'twitcasting', 'twitch-stream'], true)) {
            $this->insertItem($kind, 'live-outside', $user, $start->modify('-30 days'), null, true);
            $expected[] = $this->prefix . 'live-outside';
        }
        if (!$agency) {
            $expected[] = $this->prefix . 'other-agency';
        }
        $service = new ScheduleQueryService($this->connection);

        $rows = $agency
            ? $service->findAllByAgencyIdAndDisplayTimeBetween($this->prefix . 'main-agency', $start, $end)
            : $service->findAllByDisplayTimeBetween($start, $end);
        $ids = array_values(array_filter(
            array_column($rows, 'video_id'),
            fn (string $id): bool => str_starts_with($id, $this->prefix),
        ));

        self::assertEqualsCanonicalizing($expected, $ids);
    }

    public function testTwitchVideoWithoutStreamIdIsSavedAndDoesNotHideStreams(): void
    {
        $user = $this->insertUser('twitch-video', 'main');
        $start = new DateTimeImmutable('2026-01-01T15:00:00Z');
        $end = $start->modify('+1 day');
        $this->insertItem('twitch-stream', 'stream', $user, $start, $start->modify('+1 hour'));
        $video = fn (string $title): TwitchVideo => new TwitchVideo(
            $this->prefix . 'highlight',
            null,
            $user,
            $title,
            'https://example.com/thumbnail.jpg',
            TwitchVideoType::Highlight,
            60,
            $start,
            $start,
        );
        $repository = new TwitchVideoRepository($this->connection);

        $repository->saveAll([$video('初回')]);
        $repository->saveAll([$video('更新後')]);

        $statement = $this->pdo->prepare('SELECT stream_id, title FROM twitch_videos WHERE video_id = :id');
        $statement->execute(['id' => $this->prefix . 'highlight']);
        self::assertSame([['stream_id' => null, 'title' => '更新後']], $statement->fetchAll(PDO::FETCH_ASSOC));

        $rows = (new ScheduleQueryService($this->connection))
            ->findAllByAgencyIdAndDisplayTimeBetween($this->prefix . 'main-agency', $start, $end);
        self::assertEqualsCanonicalizing(
            [$this->prefix . 'stream', $this->prefix . 'highlight'],
            array_column($rows, 'video_id'),
        );
    }

    public function testTwitchUsesOnlyItsOwnUserWhenPlatformUserIdsCollide(): void
    {
        $user = $this->insertUser('twitch-stream', 'main');
        foreach ([1, 2] as $platformId) {
            $this->insert('platform_users', [
                'platform_id' => $platformId,
                'platform_user_id' => $user,
                'talent_id' => $this->prefix . 'main-talent',
                'display_id' => 'other-platform-' . $platformId,
                'name' => '別サービスの配信者',
                'icon_url' => null,
            ]);
        }
        $start = new DateTimeImmutable('2026-01-01T15:00:00Z');
        $end = $start->modify('+1 day');
        $this->insertItem('twitch-stream', 'shared-user', $user, $start, null, true);
        $service = new ScheduleQueryService($this->connection);
        foreach (
            [
            $service->findAllByDisplayTimeBetween($start, $end),
            $service->findAllByAgencyIdAndDisplayTimeBetween($this->prefix . 'main-agency', $start, $end),
            ] as $rows
        ) {
            $matches = array_values(array_filter(
                $rows,
                fn (array $row): bool => $row['video_id'] === $this->prefix . 'shared-user',
            ));
            self::assertCount(1, $matches);
            self::assertSame('https://www.twitch.tv/' . $user, $matches[0]['url']);
        }
    }

    public function testSchedulesReturnTheStreamerIconOfTheirOwnPlatform(): void
    {
        $user = $this->insertUser('youtube', 'main');
        foreach ([2, 3] as $platformId) {
            $this->insert('platform_users', [
                'platform_id' => $platformId,
                'platform_user_id' => $user,
                'talent_id' => $this->prefix . 'main-talent',
                'display_id' => $user,
                'name' => '配信者',
                'icon_url' => null,
            ]);
        }
        // TwitCastingだけアイコンが未取得
        $statement = $this->pdo->prepare(
            'UPDATE platform_users SET icon_url = :icon_url WHERE platform_id = :platform_id AND platform_user_id = :user',
        );
        foreach ([1 => 'https://example.com/youtube.jpg', 3 => 'https://example.com/twitch.png'] as $platformId => $iconUrl) {
            $statement->execute(['icon_url' => $iconUrl, 'platform_id' => $platformId, 'user' => $user]);
        }
        $start = new DateTimeImmutable('2026-01-01T15:00:00Z');
        $end = $start->modify('+1 day');
        foreach (['youtube', 'youtube-video', 'twitcasting', 'twitch-stream', 'twitch-video'] as $kind) {
            $this->insertItem($kind, $kind, $user, $start, $start->modify('+1 hour'));
        }
        $expected = [
            $this->prefix . 'twitcasting' => null,
            $this->prefix . 'twitch-stream' => 'https://example.com/twitch.png',
            $this->prefix . 'twitch-video' => 'https://example.com/twitch.png',
            $this->prefix . 'youtube' => 'https://example.com/youtube.jpg',
            $this->prefix . 'youtube-video' => 'https://example.com/youtube.jpg',
        ];
        $service = new ScheduleQueryService($this->connection);

        foreach (
            [
            $service->findAllByDisplayTimeBetween($start, $end),
            $service->findAllByAgencyIdAndDisplayTimeBetween($this->prefix . 'main-agency', $start, $end),
            ] as $rows
        ) {
            $icons = [];
            foreach ($rows as $row) {
                if (str_starts_with($row['video_id'], $this->prefix)) {
                    self::assertArrayHasKey('streamer_icon', $row);
                    $icons[$row['video_id']] = $row['streamer_icon'];
                }
            }
            ksort($icons);
            self::assertSame($expected, $icons);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function retentionResources(): iterable
    {
        foreach (['youtube', 'youtube-video', 'twitcasting', 'twitch-stream', 'twitch-video'] as $kind) {
            yield $kind => [$kind];
        }
    }

    #[DataProvider('retentionResources')]
    public function testExpirationKeepsTheBoundaryAndDeletesOnlyEarlierItems(string $kind): void
    {
        $boundary = new DateTimeImmutable('2026-01-02T15:00:00Z');
        foreach (['before' => -1, 'equal' => 0, 'after' => 1] as $suffix => $seconds) {
            $endedAt = $boundary->modify(sprintf('%+d seconds', $seconds));
            $displayAt = $kind === 'youtube-video' ? $endedAt : $endedAt->modify('-1 minute');
            $this->insertItem($kind, $suffix, 'user', $displayAt, $endedAt);
        }
        $expected = [$this->prefix . 'equal', $this->prefix . 'after'];
        if (in_array($kind, ['youtube', 'twitcasting', 'twitch-stream'], true)) {
            $this->insertItem($kind, 'unfinished', 'user', $boundary->modify('-30 days'), null, true);
            $expected[] = $this->prefix . 'unfinished';
        }
        $repository = match ($kind) {
            'youtube', 'youtube-video' => new YouTubeVideoRepository($this->connection),
            'twitcasting' => new TwitCastingMovieRepository($this->connection),
            'twitch-stream' => new TwitchStreamRepository($this->connection),
            'twitch-video' => new TwitchVideoRepository($this->connection),
        };

        $repository->deleteExpiredBefore($boundary);

        [$table, $idColumn] = match ($kind) {
            'youtube', 'youtube-video' => ['youtube_videos', 'video_id'],
            'twitcasting' => ['twitcasting_movies', 'movie_id'],
            'twitch-stream' => ['twitch_streams', 'stream_id'],
            'twitch-video' => ['twitch_videos', 'video_id'],
        };
        $statement = $this->pdo->prepare("SELECT {$idColumn} FROM {$table} WHERE {$idColumn} LIKE :prefix");
        $statement->execute(['prefix' => $this->prefix . '%']);
        self::assertEqualsCanonicalizing($expected, $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testTwitCastingDeletionRemovesOnlySpecifiedMovies(): void
    {
        $displayAt = new DateTimeImmutable('2026-01-02T15:00:00Z');
        foreach (['delete-1', 'delete-2', 'keep'] as $suffix) {
            $this->insertItem('twitcasting', $suffix, 'user', $displayAt, $displayAt->modify('+1 minute'));
        }
        $repository = new TwitCastingMovieRepository($this->connection);
        $findIds = fn (): array => array_values(array_filter(
            $repository->findIds(),
            fn (string $id): bool => str_starts_with($id, $this->prefix),
        ));

        $repository->deleteByMovieIds([]);
        self::assertCount(3, $findIds());

        $repository->deleteByMovieIds([
            $this->prefix . 'delete-1',
            $this->prefix . 'delete-2',
            $this->prefix . 'unknown',
        ]);
        self::assertSame([$this->prefix . 'keep'], $findIds());
    }

    public function testYouTubeExpirationKeepsUnstartedStreamsRegardlessOfPublicationDate(): void
    {
        $boundary = new DateTimeImmutable('2026-01-02T15:00:00Z');
        $id = $this->prefix . 'upcoming';
        $this->insert('youtube_videos', [
            'video_id' => $id,
            'channel_id' => 'user',
            'title' => '未開始の配信',
            'thumbnail_url' => 'https://example.com/thumbnail.jpg',
            'privacy_status' => 'public',
            'is_live_streaming' => 1,
            'published_at' => '2020-01-01 00:00:00',
            'scheduled_start_at' => '2020-01-02 00:00:00',
            'actual_start_at' => null,
            'actual_end_at' => null,
        ]);

        (new YouTubeVideoRepository($this->connection))->deleteExpiredBefore($boundary);

        $statement = $this->pdo->prepare('SELECT video_id FROM youtube_videos WHERE video_id = :id');
        $statement->execute(['id' => $id]);
        self::assertSame($id, $statement->fetchColumn());
    }

    private function insertUser(string $kind, string $suffix): string
    {
        $talentId = $this->prefix . $suffix . '-talent';
        $agencyId = $this->prefix . $suffix . '-agency';
        $userId = $this->prefix . $suffix . '-user';
        $this->insert('talents', ['id' => $talentId, 'name' => '配信者', 'color_code' => null]);
        $this->insert('agencies', ['id' => $agencyId, 'name' => '事務所', 'short_name' => '事務所']);
        $this->insert('agency_talents', ['agency_id' => $agencyId, 'talent_id' => $talentId]);
        $this->insert('platform_users', [
            'platform_id' => match ($kind) {
                'youtube', 'youtube-video' => 1,
                'twitcasting' => 2,
                default => 3,
            },
            'platform_user_id' => $userId,
            'talent_id' => $talentId,
            'display_id' => $userId,
            'name' => '配信者',
            'icon_url' => null,
        ]);
        return $userId;
    }

    private function insertItem(
        string $kind,
        string $suffix,
        string $userId,
        DateTimeImmutable $displayAt,
        ?DateTimeImmutable $endedAt,
        bool $live = false,
    ): void {
        $id = $this->prefix . $suffix;
        $display = $displayAt->format('Y-m-d H:i:s');
        $ended = $endedAt?->format('Y-m-d H:i:s');
        $duration = $endedAt === null ? 60 : $endedAt->getTimestamp() - $displayAt->getTimestamp();
        $common = ['title' => '検証用タイトル', 'thumbnail_url' => 'https://example.com/thumbnail.jpg'];
        if ($kind === 'youtube' || $kind === 'youtube-video') {
            $this->insert('youtube_videos', $common + [
                'video_id' => $id,
                'channel_id' => $userId,
                'privacy_status' => 'public',
                'is_live_streaming' => $kind === 'youtube' ? 1 : 0,
                'published_at' => $display,
                'scheduled_start_at' => null,
                'actual_start_at' => $kind === 'youtube' ? $display : null,
                'actual_end_at' => $kind === 'youtube' ? $ended : null,
            ]);
        } elseif ($kind === 'twitcasting') {
            $this->insert('twitcasting_movies', [
                'movie_id' => $id,
                'user_id' => $userId,
                'title' => '検証用タイトル',
                'subtitle' => null,
                'link' => 'https://example.com/movie',
                'is_live' => $live ? 1 : 0,
                'is_recorded' => 1,
                'large_thumbnail_url' => null,
                'small_thumbnail_url' => null,
                'country' => null,
                'duration' => $duration,
                'created_at' => $display,
                'is_collabo' => 0,
                'is_protected' => 0,
                'is_membership' => 0,
            ]);
        } elseif ($kind === 'twitch-stream') {
            $this->insert('twitch_streams', $common + [
                'stream_id' => $id,
                'user_id' => $userId,
                'started_at' => $display,
                'ended_at' => $ended,
            ]);
        } else {
            $this->insert('twitch_videos', $common + [
                'video_id' => $id,
                'stream_id' => $id . '-source',
                'user_id' => $userId,
                'type' => 'archive',
                'duration' => $duration,
                'created_at' => $display,
                'published_at' => $display,
            ]);
        }
    }

    /** @param array<string, int|string|null> $values */
    private function insert(string $table, array $values): void
    {
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_map(static fn (string $column): string => ':' . $column, array_keys($values)));
        $statement = $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})");
        $statement->execute($values);
    }
}
