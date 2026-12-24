-- The Super Admin can delete an account. The audit trail keeps the names of people whose account is gone.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

-- The last line is migration 030's, so that a second run of this file keeps it.
ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
    'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE',
    'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE') NOT NULL;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_events' AND COLUMN_NAME = 'target_name') = 1,
    'DO 0',
    'ALTER TABLE account_events
        ADD COLUMN target_name VARCHAR(100) NULL DEFAULT NULL COMMENT ''kept when that account is deleted'' AFTER target_user_id');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_events' AND COLUMN_NAME = 'actor_name') = 1,
    'DO 0',
    'ALTER TABLE account_events
        ADD COLUMN actor_name VARCHAR(100) NULL DEFAULT NULL COMMENT ''kept when the account of the actor is deleted'' AFTER target_name');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
