<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

enum PlatformVideoStatus: int
{
    case Unknown = 0;
    case Video = 1;
    case Upcoming = 2;
    case Live = 3;
    case LiveEnded = 4;
}
