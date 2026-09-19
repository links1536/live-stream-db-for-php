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