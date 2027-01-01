-- Warnings when a User's month reaches 80% and 100% of their own budget: which one was given last, and whether they saw it.
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'budget_alert_month') = 1,
    'DO 0',
    'ALTER TABLE users
        ADD COLUMN budget_alert_month CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT ''the month (YYYY-MM) of the last budget warning'' AFTER totp_last_step,
        ADD COLUMN budget_alert_level TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''the highest warning of that month: 0, 80 or 100 percent'' AFTER budget_alert_month,
        ADD COLUMN budget_alert_seen TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''the warning the User has opened the bell for'' AFTER budget_alert_level');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
