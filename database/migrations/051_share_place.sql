-- Sharing a place (CR-002): who besides its owner may look at it or also switch its devices, and the open invitations.
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS place_members (
    site_id    INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    can_switch TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = may look, 1 = may also switch devices; the owner is not a row here',
    joined_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (site_id, user_id),
    KEY idx_place_members_user (user_id),
    CONSTRAINT fk_place_members_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_place_members_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS place_invites (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id    INT UNSIGNED NOT NULL,
    code_hash  CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of the code; the code itself is shown once',
    can_switch TINYINT(1) NOT NULL DEFAULT 0,
    uses_left  TINYINT UNSIGNED NOT NULL DEFAULT 1,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_place_invites_code (code_hash),
    KEY idx_place_invites_site (site_id),
    CONSTRAINT fk_place_invites_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
