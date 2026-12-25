-- Sign-up and sign-in no longer tell who already has an account (audit SEC-11): a sign-up with a known address is remembered
-- for a week as a keyed digest, so signing in afterwards gives the same "waiting for approval" as for a new account.
-- Import it BEFORE the new code. The old code does not use the table.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS signup_echoes (
    digest     CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC-SHA-256 of the typed name and password with var/app.key',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'deleted after 7 days',
    PRIMARY KEY (digest),
    KEY idx_signup_echoes_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
