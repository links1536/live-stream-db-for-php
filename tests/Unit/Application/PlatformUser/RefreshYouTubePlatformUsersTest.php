<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformUser;

use App\Application\PlatformUser\RefreshYouTubePlatformUsers;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Platform\PlatformId;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeChannel;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class RefreshYouTubePlatformUsersTest extends TestCase
{
    public function testLogsNoTargets(): void
    {
        $talentRepository = $this->createMock(TalentRepositoryInterface::class);
        $talentRepository->expects(self::once())
            ->method('findAllPlatformDisplayIdsByPlatformId')
            ->willReturn([]);

        $platformUserRepository = $this->createMock(PlatformUserRepositoryInterface::class);
        $platformUserRepository->expects(self::once())
            ->method('findAllByPlatformId')
            ->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('debug')
            ->with('[YouTube ユーザー更新] 対象なし', [
                'platform' => 'youtube',
                'operation' => 'platform-user-refresh',
                'displayIdCount' => 0,
                'registeredUserCount' => 0,
                'requestCount' => 0,
            ]);

        (new RefreshYouTubePlatformUsers(
            $talentRepository,
            $platformUserRepository,
            $this->createMock(YouTubeDataApiClientInterface::class),
            $logger,
        ))->execute();
    }

    public function testCreatesAndUpdatesPlatformUsers(): void
    {
        $talentRepository = $this->createMock(TalentRepositoryInterface::class);
        $talentRepository->method('findAllPlatformDisplayIdsByPlatformId')
            ->with(PlatformId::YouTube)
            ->willReturn([
                new TalentPlatformDisplayId('talent-new', 1, PlatformId::YouTube, '@new'),
                new TalentPlatformDisplayId('talent-existing', 2, PlatformId::YouTube, '@existing'),
            ]);

        $existingUser = new \App\Domain\PlatformUser\PlatformUser(
            PlatformId::YouTube,
            'channel-existing',
            'talent-existing',
            '@existing',
            '旧名称',
            'https://example.com/old.png',
        );
        $platformUserRepository = $this->createMock(PlatformUserRepositoryInterface::class);
        $platformUserRepository->method('findAllByPlatformId')->willReturn([$existingUser]);
        $savedUsers = [];
        $platformUserRepository->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(static function (\App\Domain\PlatformUser\PlatformUser $user) use (&$savedUsers): void {
                $savedUsers[] = $user;
            });

        $apiClient = $this->createMock(YouTubeDataApiClientInterface::class);
        $apiClient->expects(self::once())
            ->method('findChannelByHandle')
            ->with('@new')
            ->willReturn(new YouTubeChannel('channel-new', '@new', '新規名称', 'https://example.com/new.png'));
        $apiClient->expects(self::once())
            ->method('findChannelsByIds')
            ->with(['channel-existing'])
            ->willReturn([
                'channel-existing' => new YouTubeChannel('channel-existing', '@existing', '更新後名称', 'https://example.com/current.png'),
            ]);

        (new RefreshYouTubePlatformUsers(
            $talentRepository,
            $platformUserRepository,
            $apiClient,
            new NullLogger(),
        ))->execute();

        self::assertSame(['channel-new', 'channel-existing'], array_map(
            static fn (\App\Domain\PlatformUser\PlatformUser $user): string => $user->getPlatformUserId(),
            $savedUsers,
        ));
        self::assertSame(['新規名称', '更新後名称'], array_map(
            static fn (\App\Domain\PlatformUser\PlatformUser $user): string => $user->getName(),
            $savedUsers,
        ));
    }

    public function testSkipsUnknownChannels(): void
    {
        $talentRepository = $this->createMock(TalentRepositoryInterface::class);
        $talentRepository->method('findAllPlatformDisplayIdsByPlatformId')
            ->willReturn([new TalentPlatformDisplayId('talent-id', 1, PlatformId::YouTube, '@missing')]);
        $platformUserRepository = $this->createMock(PlatformUserRepositoryInterface::class);
        $platformUserRepository->method('findAllByPlatformId')->willReturn([]);
        $platformUserRepository->expects(self::never())->method('save');
        $apiClient = $this->createMock(YouTubeDataApiClientInterface::class);
        $apiClient->expects(self::once())->method('findChannelByHandle')->willReturn(null);

        (new RefreshYouTubePlatformUsers(
            $talentRepository,
            $platformUserRepository,
            $apiClient,
            new NullLogger(),
        ))->execute();
    }
}
