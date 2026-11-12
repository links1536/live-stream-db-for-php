<?php

declare(strict_types=1);

namespace App\Infrastructure\Lock;

enum JobLockName: string
{
    case UpdateUsers = 'update_users';
    case UpdateVideos = 'update_videos';
    case UpdateWebhooks = 'update_webhooks';
    case DeleteTwitchWebhookMessages = 'delete_twitch_webhook_messages';
}
