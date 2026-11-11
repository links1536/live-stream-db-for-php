<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

enum TwitCastingWebhookType: string
{
    case LiveStart = 'livestart';
    case LiveEnd = 'liveend';
    case LiveScheduleCreate = 'liveschedulecreate';
    case LiveScheduleUpdate = 'livescheduleupdate';
    case LiveScheduleDelete = 'livescheduledelete';
}
