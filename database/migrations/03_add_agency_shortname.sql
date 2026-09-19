
-- name の次に nullableで short_name カラムを追加する
ALTER TABLE agencies
	ADD COLUMN short_name VARCHAR(255) NULL AFTER name;

-- name をコピーする
UPDATE agencies
SET short_name = name
WHERE short_name IS NULL;

-- 現在値でnullをなくしたので、nullを拒否するように変更
ALTER TABLE agencies
	MODIFY COLUMN short_name VARCHAR(255) NOT NULL;