-- CR-006: sign in with a user name, confirm the email address, and reset a forgotten password by email.
-- account_tokens holds only the SHA-256 of each one-time link, never the link itself.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has all of it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'username') = 1,
    'DO 0',
    'ALTER TABLE users
        ADD COLUMN username VARCHAR(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT ''CR-006: another way to sign in'' AFTER full_name,
        ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL COMMENT ''CR-006: when the owner opened a link sent to this address'' AFTER email,
        ADD UNIQUE KEY uk_users_username (username)');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Existing accounts get the part before the @, where it is a valid user name and nobody else's.
UPDATE users u JOIN (
    SELECT MIN(id) AS id, LOWER(SUBSTRING_INDEX(email, '@', 1)) AS name FROM users
    GROUP BY LOWER(SUBSTRING_INDEX(email, '@', 1))
) n ON n.id = u.id
LEFT JOIN users taken ON taken.username = CONVERT(n.name USING ascii)
SET u.username = n.name
WHERE u.username IS NULL AND taken.id IS NULL AND n.name REGEXP '^[a-z][a-z0-9._-]{2,29}$';

CREATE TABLE IF NOT EXISTS account_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    purpose    ENUM('RESET', 'VERIFY') NOT NULL,
    email      VARCHAR(190) NOT NULL COMMENT 'the address the link was sent to',
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_account_tokens_hash (token_hash),
    KEY idx_account_tokens_user (user_id, purpose, created_at),
    CONSTRAINT fk_account_tokens_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
