-- Changing a place's plan (CR-005). Going down, from a building to one room for example, sets rooms aside
-- instead of deleting them: they move to a second site whose parked_for names the place they belong to.
-- Nothing counts, schedules or lists a parked site; going up again moves the rooms back.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has the column.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'parked_for') = 1,
    'DO 0',
    'ALTER TABLE sites ADD COLUMN parked_for INT UNSIGNED NULL DEFAULT NULL COMMENT ''CR-005: rooms set aside from this site; NULL = a place in use'',
        ADD UNIQUE KEY uk_sites_parked_for (parked_for),
        ADD CONSTRAINT fk_sites_parked_for FOREIGN KEY (parked_for) REFERENCES sites (id) ON DELETE RESTRICT ON UPDATE CASCADE');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
