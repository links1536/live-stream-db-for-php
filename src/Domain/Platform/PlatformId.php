<?php

declare(strict_types=1);

namespace App\Domain\Platform;

enum PlatformId: int
{
	case YouTube = 1;
	case TwitCasting = 2;
	case Twitch = 3;
}