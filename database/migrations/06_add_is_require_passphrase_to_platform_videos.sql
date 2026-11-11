ALTER TABLE platform_videos
	ADD COLUMN is_require_passphrase TINYINT(1) NOT NULL DEFAULT 0
	AFTER privacy_status;
