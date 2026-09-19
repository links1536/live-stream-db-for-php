
CREATE TABLE platform_users (
	platform_id INT UNSIGNED NOT NULL,
	platform_user_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	talent_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	display_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	name VARCHAR(255) NOT NULL,
	icon_url VARCHAR(2048) NOT NULL,

	PRIMARY KEY (platform_id, platform_user_id),
	INDEX idx_platform_users_talent_id (talent_id),

	CONSTRAINT fk_platform_users_talent
		FOREIGN KEY (talent_id)
		REFERENCES talents (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE platform_videos (
	platform_id INT UNSIGNED NOT NULL,
	video_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	platform_user_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	title VARCHAR(255) NOT NULL,
	thumbnail_url VARCHAR(2048) NOT NULL,
	privacy_status TINYINT UNSIGNED NOT NULL,

	published_at DATETIME NULL,
	scheduled_start_at DATETIME NULL,
	actual_start_at DATETIME NULL,
	actual_end_at DATETIME NULL,

	PRIMARY KEY (platform_id, video_id),
	INDEX idx_platform_videos_platform_user (
		platform_id,
		platform_user_id,
		published_at
	),

	CONSTRAINT fk_platform_videos_platform_user
		FOREIGN KEY (platform_id, platform_user_id)
		REFERENCES platform_users (platform_id, platform_user_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;