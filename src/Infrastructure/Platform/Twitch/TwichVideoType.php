<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

enum TwitchVideoType: string
{
    case All = 'all';
    case Archive = 'archive';
    case Highlight = 'highlight';
    case Upload = 'upload';
}
