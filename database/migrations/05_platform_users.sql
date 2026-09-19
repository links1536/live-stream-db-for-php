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