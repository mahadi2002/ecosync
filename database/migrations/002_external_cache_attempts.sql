-- Adds external_cache.last_attempt_at (SCRUM-19, FR-09, NFR-05) to an existing database.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @has_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'external_cache' AND COLUMN_NAME = 'last_attempt_at'
);
SET @sql := IF(@has_column = 0,
    'ALTER TABLE external_cache ADD COLUMN last_attempt_at DATETIME NULL DEFAULT NULL AFTER ok',
    'SELECT 1');
PREPARE add_column FROM @sql;
EXECUTE add_column;
DEALLOCATE PREPARE add_column;
