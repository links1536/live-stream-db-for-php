CREATE TABLE talent_platform_display_ids (
	talent_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	serial INT UNSIGNED NOT NULL,
	platform_id INT UNSIGNED NOT NULL,
	display_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,

	PRIMARY KEY (talent_id, serial),
	UNIQUE (platform_id, display_id),

	CONSTRAINT fk_talent_platform_display_ids_talent
		FOREIGN KEY (talent_id)
		REFERENCES talents (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;