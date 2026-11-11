<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Platform\TwitCasting\TwitCastingUser;
use PHPUnit\Framework\TestCase;

final class TwitCastingUserTest extends TestCase
{
    public function testReturnsConfiguredValues(): void
    {
        $user = new TwitCastingUser(
            id: 'user-1',
            screenId: 'sample_user',
            name: '配信者名',
            iconUrl: 'https://example.com/icon.png',
            lastMovieId: 'movie-1',
            isLive: true,
        );

        self::assertSame('user-1', $user->getId());
        self::assertSame('sample_user', $user->getScreenId());
        self::assertSame('配信者名', $user->getName());
        self::assertSame('https://example.com/icon.png', $user->getIconUrl());
        self::assertSame('movie-1', $user->getLastMovieId());
        self::assertTrue($user->getIsLive());
    }

    public function testReturnsNullForOptionalLastMovieId(): void
    {
        $user = new TwitCastingUser(
            id: 'user-1',
            screenId: 'sample_user',
            name: '配信者名',
            iconUrl: 'https://example.com/icon.png',
            lastMovieId: null,
            isLive: false,
        );

        self::assertSame('https://example.com/icon.png', $user->getIconUrl());
        self::assertNull($user->getLastMovieId());
        self::assertFalse($user->getIsLive());
    }
}
