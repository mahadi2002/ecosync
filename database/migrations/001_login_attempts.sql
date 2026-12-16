-- Adds login_attempts (login rate limit, NFR-01) to an existing database.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_hash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ip           VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_account (email_hash, ip, attempted_at),
    KEY idx_login_attempts_ip (ip, attempted_at),
    KEY idx_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
