-- When a place's solar size was entered. The reports estimate its solar from that moment on, not for the hours and days before.
-- Places that have solar already keep NULL: their reports stay as they are. Import it BEFORE the new code: the new code reads the
-- column, and the old code works with it. Safe to run twice, keeps all data. A fresh schema.sql has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'solar_since') = 1,
    'DO 0',
    'ALTER TABLE sites
        ADD COLUMN solar_since DATETIME NULL DEFAULT NULL COMMENT ''when the owner entered the solar size: the reports estimate from then on; NULL = always'' AFTER solar_kw');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
