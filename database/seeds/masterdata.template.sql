SET NAMES utf8mb4;

START TRANSACTION;

INSERT INTO `agencies` (
	`id`,
	`name`,
	`short_name`
) VALUES
	('sample', 'サンプル事務所', 'サンプル事務所');

INSERT INTO `talents` (
	`id`,
	`name`,
	`color_code`
) VALUES
	('sample', 'サンプル', '#FFFFFF');

INSERT INTO `agency_talents` (
	`agency_id`,
	`talent_id`
) VALUES
	('sample', 'sample');

INSERT INTO `talent_platform_display_ids` (
	`talent_id`,
	`serial`,
	`platform_id`,
	`display_id`
) VALUES
	('sample', 1, 1, 'サンプルID'),
	('sample', 2, 2, 'サンプルID'),
	('sample', 3, 3, 'サンプルID');

COMMIT;
