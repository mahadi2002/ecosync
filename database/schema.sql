-- EcoSync schema, Sprint 2 tables (FR-01 to FR-09, NFR-01)
-- Target: MySQL 8.0.16+ or MariaDB 10.4+ (XAMPP). Run inside the `ecosync` database.
-- Re-running this file DROPS every table and all data. Run seed.sql afterwards.
--
-- Sprint 3/4 tables (rules, alerts, energy_readings, occupancy_log, scenarios,
-- savings_runs, sim_state) are added later in their own migration.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS device_state_log;
DROP TABLE IF EXISTS devices;
DROP TABLE IF EXISTS zones;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS external_cache;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS login_attempts;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- users (FR-01, FR-02, FR-03)
-- Exactly one Super Admin: super_admin_flag is 1 for the Super Admin and NULL
-- for everyone else. A UNIQUE index allows many NULLs but only one 1, so a
-- second Super Admin insert fails even if the PHP check is skipped.
-- The CHECK needs IS NOT NULL: a CHECK that evaluates to NULL passes, so without
-- it a SUPER_ADMIN row with a NULL flag would get past the UNIQUE index.
-- ---------------------------------------------------------------------------
CREATE TABLE users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name        VARCHAR(100) NOT NULL,
    email            VARCHAR(190) NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    role             ENUM('SUPER_ADMIN', 'ADMIN') NOT NULL DEFAULT 'ADMIN',
    super_admin_flag TINYINT UNSIGNED NULL DEFAULT NULL,
    status           ENUM('PENDING', 'ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'PENDING',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_email (email),
    UNIQUE KEY uk_users_super_admin (super_admin_flag),
    CONSTRAINT chk_users_super_admin_flag CHECK (
        (role = 'SUPER_ADMIN' AND super_admin_flag IS NOT NULL AND super_admin_flag = 1)
        OR (role = 'ADMIN' AND super_admin_flag IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- zones (FR-04, FR-13)
-- qr_token is a random 32-character secret printed in the room's QR code.
-- ---------------------------------------------------------------------------
CREATE TABLE zones (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(100) NOT NULL,
    floor            VARCHAR(20)  NOT NULL,
    type             ENUM('CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY') NOT NULL,
    description      TEXT NULL,
    occupied         TINYINT(1) NOT NULL DEFAULT 0,
    last_occupied_at DATETIME NULL DEFAULT NULL,
    qr_token         CHAR(32) NOT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_zones_name (name),
    UNIQUE KEY uk_zones_qr_token (qr_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- devices (FR-05, FR-06, NFR-04)
-- ON DELETE RESTRICT on zone_id: a zone with devices cannot be deleted (FR-04).
-- THROTTLED and PAUSED are valid only for EV_CHARGER; DeviceStateMachine
-- enforces that in PHP, the CHECK below is the database backstop.
-- ---------------------------------------------------------------------------
CREATE TABLE devices (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    zone_id         INT UNSIGNED NOT NULL,
    name            VARCHAR(100) NOT NULL,
    category        ENUM('HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD') NOT NULL,
    rated_watt      INT UNSIGNED NOT NULL,
    priority        ENUM('HIGH', 'LOW') NOT NULL DEFAULT 'LOW',
    safety_critical TINYINT(1) NOT NULL DEFAULT 0,
    state           ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL DEFAULT 'OFF',
    override_until  DATETIME NULL DEFAULT NULL,
    active_hours    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    energy_kwh      DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_devices_zone (zone_id),
    CONSTRAINT fk_devices_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_devices_rated_watt CHECK (rated_watt BETWEEN 1 AND 20000),
    CONSTRAINT chk_devices_ev_states CHECK (
        state IN ('ON', 'OFF') OR category = 'EV_CHARGER'
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- device_state_log (FR-06, FR-15)
-- One row per accepted state change. rule_id gets its FK to rules in Sprint 3.
-- Deleting a device (Super Admin only) removes its log rows too.
-- ---------------------------------------------------------------------------
CREATE TABLE device_state_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    from_state ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    to_state   ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    source     ENUM('MANUAL', 'RULE', 'SCENARIO') NOT NULL,
    user_id    INT UNSIGNED NULL DEFAULT NULL,
    rule_id    INT UNSIGNED NULL DEFAULT NULL,
    sim_time   DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_state_log_device_time (device_id, created_at),
    KEY idx_state_log_created (created_at),
    CONSTRAINT fk_state_log_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_state_log_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- external_cache (FR-09, NFR-05)
-- One row per source. ok = 0 means the last fetch failed and payload still
-- holds the last good value. fetched_at is the time of that good value;
-- last_attempt_at is the last try, so a dead API is retried once a minute, not
-- on every dashboard poll. Older databases: run migrations/002_external_cache_attempts.sql.
-- ---------------------------------------------------------------------------
CREATE TABLE external_cache (
    source          VARCHAR(20) NOT NULL,
    payload         JSON NOT NULL,
    fetched_at      DATETIME NOT NULL,
    ok              TINYINT(1) NOT NULL DEFAULT 1,
    last_attempt_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (source),
    CONSTRAINT chk_external_cache_source CHECK (source IN ('WEATHER', 'CARBON'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- settings: key/value pairs (carbon factor, tariff, working hours, override)
-- Columns are setting_key / setting_value because KEY is a reserved word.
-- ---------------------------------------------------------------------------
CREATE TABLE settings (
    setting_key   VARCHAR(50)  NOT NULL,
    setting_value VARCHAR(255) NOT NULL,
    description   VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- login_attempts (NFR-01): failed logins of the last minutes, for the rate limit
-- email_hash is SHA-256 of the typed email, so no address is stored here.
-- Databases made before this table: run migrations/001_login_attempts.sql.
-- ---------------------------------------------------------------------------
CREATE TABLE login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_hash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ip           VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_account (email_hash, ip, attempted_at),
    KEY idx_login_attempts_ip (ip, attempted_at),
    KEY idx_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
