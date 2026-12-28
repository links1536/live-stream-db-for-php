-- ハイライトとアップロード動画には元配信のIDがないため、NULLを許可する
ALTER TABLE twitch_videos
	MODIFY COLUMN stream_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL;
