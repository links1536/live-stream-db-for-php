<?php

declare(strict_types=1);

namespace App\Infrastructure\Lock;

enum JobLockName: string
{
    case UpdateYouTubeUsers = 'update_youtube_users';
    case UpdateTwitCastingUsers = 'update_twitcasting_users';
    case UpdateTwitchUsers = 'update_twitch_users';

    case UpdateYouTubeVideos = 'update_youtube_videos';
    case UpdateTwitCastingVideos = 'update_twitcasting_videos';
    case UpdateTwitchStreams = 'update_twitch_streams';
    case UpdateTwitchVideos = 'update_twitch_videos';

    case UpdateYouTubeWebhooks = 'update_youtube_webhooks';
    case UpdateTwitCastingWebhooks = 'update_twitcasting_webhooks';
    case UpdateTwitchWebhooks = 'update_twitch_webhooks';

    case DeleteTwitchWebhookMessages = 'delete_twitch_webhook_messages';
}
