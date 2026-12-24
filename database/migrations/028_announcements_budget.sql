-- Announcements from the Super Admin and Admins to every User, a User's own monthly budget, and the audit trail's
-- "sent a reset link". Safe to run twice, keeps all data. A fresh schema.sql import already has them.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    message    VARCHAR(300) NOT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL COMMENT 'the Super Admin or Admin who wrote it',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at    DATETIME NOT NULL COMMENT 'not shown after this',
    PRIMARY KEY (id),
    KEY idx_announcements_ends (ends_at),
    CONSTRAINT fk_announcements_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'monthly_budget_bdt') = 1,
    'DO 0',
    'ALTER TABLE users
        ADD COLUMN announcement_seen_id INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''the newest announcement this User has seen'' AFTER last_login_at,
        ADD COLUMN monthly_budget_bdt INT UNSIGNED NULL DEFAULT NULL COMMENT ''the User set it for their own monthly report; managers never see it'' AFTER announcement_seen_id');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- 'DELETE' comes with 029; listed here so that running this file again after 029 keeps it.
ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
    'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE') NOT NULL;
