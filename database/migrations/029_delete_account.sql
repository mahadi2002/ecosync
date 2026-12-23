-- The Super Admin can delete an account. The audit trail keeps the name of the person whose account is gone.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
    'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE') NOT NULL;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_events' AND COLUMN_NAME = 'target_name') = 1,
    'DO 0',
    'ALTER TABLE account_events
        ADD COLUMN target_name VARCHAR(100) NULL DEFAULT NULL COMMENT ''for DELETE: whose account it was'' AFTER target_user_id');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
