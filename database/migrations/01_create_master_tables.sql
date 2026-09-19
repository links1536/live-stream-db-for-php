CREATE TABLE talents (
	id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	name VARCHAR(255) NOT NULL,
	color_code CHAR(7) NULL,

	PRIMARY KEY (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agencies (
	id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	name VARCHAR(255) NOT NULL,
	short_name VARCHAR(255) NOT NULL,

	PRIMARY KEY (id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agency_talents (
	agency_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,
	talent_id VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL,

	PRIMARY KEY (agency_id, talent_id),
	INDEX idx_agency_talents_talent_id (talent_id),

	CONSTRAINT fk_agency_talents_agency
		FOREIGN KEY (agency_id)
		REFERENCES agencies (id),

	CONSTRAINT fk_agency_talents_talent
		FOREIGN KEY (talent_id)
		REFERENCES talents (id)
) ENGINE=InnoDB;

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
