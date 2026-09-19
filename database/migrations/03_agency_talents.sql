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