-- Announcements choose who they are for, and account managers may switch off the emails about new sign-ups and reports.
-- Safe to run twice, keeps all data: earlier announcements stay for Users. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'announcements' AND COLUMN_NAME = 'audience') = 1,
    'DO 0',
    'ALTER TABLE announcements
        ADD COLUMN audience ENUM(''EVERYONE'', ''USERS'', ''ADMINS'') NOT NULL DEFAULT ''USERS'' COMMENT ''whose bell shows it'' AFTER message');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'notify_email') = 1,
    'DO 0',
    'ALTER TABLE users
        ADD COLUMN notify_email TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''a manager gets an email about new sign-ups and reports'' AFTER monthly_budget_bdt');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
