-- SCRUM-120: a place that is neither a home nor an office. Adds the site type OTHER and the column
-- sites.type_label for the user's own word for it ("Mosque", "Market"). Safe to run twice, keeps
-- all data. A fresh schema.sql import already has both.

SET NAMES utf8mb4;

SET @type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'type');
-- Appends OTHER to whatever site types the database already has, so the order of migrations does not matter.
SET @sql := IF(@type LIKE '%''OTHER''%',
    'DO 0',
    CONCAT('ALTER TABLE sites MODIFY COLUMN type ', LEFT(@type, CHAR_LENGTH(@type) - 1), ',''OTHER'') NOT NULL'));
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'type_label');
SET @sql := IF(@has = 0,
    'ALTER TABLE sites ADD COLUMN type_label VARCHAR(50) NULL DEFAULT NULL COMMENT ''SCRUM-120: the user''''s own type name when type is OTHER''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
