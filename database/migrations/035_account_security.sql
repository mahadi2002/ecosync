-- Accounts and security. The audit trail keeps a detail (a name before and after, the text of a removed message, the masked
-- email of a deleted account) and records name changes and the sign-in code. Users get a session counter, an optional
-- authenticator-app code with recovery codes, and the addresses they signed in from.
-- Import it BEFORE the new code: the new code reads these columns, and the old code works with them.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'session_version') = 1,
    'DO 0',
    'ALTER TABLE users
        ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''raised to end every open session of the account'' AFTER notify_email,
        ADD COLUMN totp_secret VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT ''a manager''''s authenticator-app key, encrypted; NULL = off'' AFTER session_version,
        ADD COLUMN totp_last_step INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''the time step of the last code used, so no code works twice'' AFTER totp_secret');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_events' AND COLUMN_NAME = 'detail') = 1,
    'DO 0',
    'ALTER TABLE account_events
        ADD COLUMN detail VARCHAR(500) NULL DEFAULT NULL COMMENT ''the old and new name, a removed message, or the masked email of a deleted account'' AFTER action');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
    'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE',
    'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE',
    'RENAME', 'CODE_ON', 'CODE_OFF', 'CODE_RESET') NOT NULL;

ALTER TABLE account_tokens MODIFY purpose ENUM('RESET', 'VERIFY', 'NOTICE') NOT NULL COMMENT 'NOTICE: an email without a link, counted for the hourly limit';

CREATE TABLE IF NOT EXISTS recovery_codes (
    user_id   INT UNSIGNED NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of a random code; the row goes when it is used',
    PRIMARY KEY (user_id, code_hash),
    CONSTRAINT fk_recovery_codes_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_addresses (
    user_id INT UNSIGNED NOT NULL,
    ip      VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'the owner signed in from here, so an attack from elsewhere does not lock them out',
    seen_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, ip),
    CONSTRAINT fk_login_addresses_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
