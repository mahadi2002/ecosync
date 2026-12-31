-- The stricter comparison of a savings run: the same day with people who switch things off themselves (App\Simulation\CarefulPeople).
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_runs' AND COLUMN_NAME = 'careful') = 1,
    'DO 0',
    'ALTER TABLE savings_runs
        ADD COLUMN careful TEXT NULL DEFAULT NULL COMMENT ''JSON: the same day with people who switch off themselves (CarefulPeople); NULL for older runs'' AFTER price_note');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
