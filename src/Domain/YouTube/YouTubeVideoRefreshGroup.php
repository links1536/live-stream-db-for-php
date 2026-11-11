<?php

declare(strict_types=1);

namespace App\Domain\YouTube;

enum YouTubeVideoRefreshGroup: string
{
    case Frequent = 'frequent';
    case Normal = 'normal';
    case Slow = 'slow';
}
