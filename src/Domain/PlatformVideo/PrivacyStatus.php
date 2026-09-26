<?php

declare(strict_types=1);

namespace App\Domain\PlatformVideo;

enum PrivacyStatus: int
{
    case Unknown = 0;
    case Public = 1;
    case MembershipOnly = 2;
    case PassPhrase = 3;
    case Unlisted = 4;
    case Private = 5;
}
