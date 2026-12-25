-- Who may update a place's rooms by QR code: everybody with the code (NULL, as before) or only its caretakers, with a code.
-- Import it BEFORE the new code: the new code reads the column, and the old code works with it.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'caretaker_code') = 1,
    'DO 0',
    'ALTER TABLE sites
        ADD COLUMN caretaker_code VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT ''hash of the code of the caretakers, who alone update the rooms by QR code; NULL = everybody may'' AFTER auto_rules');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
