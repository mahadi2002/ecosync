-- Tells a User that their problem report was answered: 1 from a reply or a status change until the User opens
-- "Report a problem". Reports answered before this migration stay 0.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has the column.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'problem_reports' AND COLUMN_NAME = 'owner_unread') = 1,
    'DO 0',
    'ALTER TABLE problem_reports ADD COLUMN owner_unread TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = answered since the User last looked'' AFTER replied_by');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
