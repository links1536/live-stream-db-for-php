<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

enum PrivacyStatus: int
{
    case Unknown = 0;
    case Public = 1;
    case Private = 2;
    case Unlisted = 3;
    case MembershipOnly = 4;
}
