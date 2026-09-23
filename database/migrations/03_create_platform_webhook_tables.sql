
CREATE TABLE platform_webhook_subscriptions (
	platform_id INT UNSIGNED NOT NULL,
	platform_user_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	lease_expires_at DATETIME NULL,
	
	PRIMARY KEY (platform_id, platform_user_id),
	INDEX idx_platform_webhook_subscriptions_lease_expires_at (
		platform_id,
		lease_expires_at
	),

	CONSTRAINT fk_platform_webhook_subscriptions_platform_user
		FOREIGN KEY (platform_id, platform_user_id)
		REFERENCES platform_users (platform_id, platform_user_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE platform_video_update_targets (
	platform_id INT UNSIGNED NOT NULL,
	video_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	detected_at DATETIME NULL,

	PRIMARY KEY (platform_id, video_id),
	INDEX idx_platform_videos_detected_at (
		platform_id,
		detected_at
	)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
