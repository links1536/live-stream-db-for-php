CREATE TABLE youtube_videos (
    video_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    channel_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    title VARCHAR(255) NOT NULL,
    thumbnail_url VARCHAR(2048) NOT NULL,
    privacy_status VARCHAR(32) NOT NULL,
    is_live_streaming TINYINT(1) NOT NULL,
    published_at DATETIME NULL,
    scheduled_start_at DATETIME NULL,
    actual_start_at DATETIME NULL,
    actual_end_at DATETIME NULL,
    PRIMARY KEY (video_id),
    INDEX idx_youtube_videos_channel (channel_id, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE twitcasting_movies (
    movie_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    user_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    title VARCHAR(255) NOT NULL,
    subtitle VARCHAR(255) NULL,
    link VARCHAR(2048) NOT NULL,
    is_live TINYINT(1) NOT NULL,
    is_recorded TINYINT(1) NOT NULL,
    large_thumbnail_url VARCHAR(2048) NULL,
    small_thumbnail_url VARCHAR(2048) NULL,
    country VARCHAR(32) NULL,
    duration INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    is_collabo TINYINT(1) NOT NULL,
    is_protected TINYINT(1) NOT NULL,
    is_membership TINYINT(1) NOT NULL,
    PRIMARY KEY (movie_id),
    INDEX idx_twitcasting_movies_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE twitch_streams (
    stream_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    user_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    title VARCHAR(255) NOT NULL,
    thumbnail_url VARCHAR(2048) NOT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    PRIMARY KEY (stream_id),
    INDEX idx_twitch_streams_user (user_id, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE twitch_videos (
    video_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    stream_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    user_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    title VARCHAR(255) NOT NULL,
    thumbnail_url VARCHAR(2048) NOT NULL,
    type VARCHAR(32) NOT NULL,
    duration INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (video_id),
    INDEX idx_twitch_videos_user (user_id, created_at),
    INDEX idx_twitch_videos_stream (stream_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO youtube_videos (video_id, channel_id, title, thumbnail_url, privacy_status, is_live_streaming, published_at, scheduled_start_at, actual_start_at, actual_end_at)
SELECT video_id, platform_user_id, title, thumbnail_url,
    CASE privacy_status WHEN 1 THEN 'public' WHEN 2 THEN 'private' WHEN 3 THEN 'unlisted' ELSE 'unknown' END,
    status IN (2, 3, 4), published_at, scheduled_start_at, actual_start_at, actual_end_at
FROM platform_videos WHERE platform_id = 1;

INSERT INTO twitcasting_movies (movie_id, user_id, title, subtitle, link, is_live, is_recorded, large_thumbnail_url, small_thumbnail_url, country, duration, created_at, is_collabo, is_protected, is_membership)
SELECT video_id, platform_user_id, title, NULL, '', status = 3, status = 4, thumbnail_url, NULL, NULL, COALESCE(TIMESTAMPDIFF(SECOND, actual_start_at, actual_end_at), 0), COALESCE(actual_start_at, published_at), 0, is_require_passphrase, privacy_status = 4
FROM platform_videos WHERE platform_id = 2;

-- 旧テーブルでは Twitch の stream_id と video_id を区別していなかったため、
-- 既存データは失わず配信履歴として移行する。以後のアーカイブは twitch_videos に保存される。
INSERT INTO twitch_streams (stream_id, user_id, title, thumbnail_url, started_at, ended_at)
SELECT video_id, platform_user_id, title, thumbnail_url,
    COALESCE(actual_start_at, published_at),
    CASE WHEN status = 3 THEN NULL ELSE COALESCE(actual_end_at, actual_start_at, published_at) END
FROM platform_videos WHERE platform_id = 3;

DROP TABLE platform_videos;
