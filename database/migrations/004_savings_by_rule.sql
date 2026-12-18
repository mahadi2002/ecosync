-- Adds savings_runs.by_rule (SCRUM-78): the saving per rule of each run, as JSON.
-- Older runs keep NULL, and the Reports page says their split is not available.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has it. Run after 003.

SET NAMES utf8mb4;

SET @has_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_runs' AND COLUMN_NAME = 'by_rule'
);
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has_column = 0,
    'ALTER TABLE savings_runs ADD COLUMN by_rule TEXT NULL DEFAULT NULL COMMENT ''JSON: saving per rule (SCRUM-78); NULL for older runs'' AFTER bdt_saved',
    'DO 0');
PREPARE add_column FROM @sql;
EXECUTE add_column;
DEALLOCATE PREPARE add_column;
