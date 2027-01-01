-- EcoSync schema: Sprint 2 tables (FR-01 to FR-09, NFR-01) and Sprint 3 tables (FR-10 to FR-16)
-- Target: MySQL 8.0.16+ or MariaDB 10.4+ (XAMPP). Run inside the `ecosync` database.
-- Re-running this file DROPS every table and all data. Run seed.sql afterwards.
--
-- An existing database keeps its data with the files in migrations/ instead:
-- 001 login_attempts, 002 external_cache.last_attempt_at, 003 Sprint 3 tables, 004 savings_runs.by_rule,
-- and so on, one file per change. This file already includes all of them.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS savings_certificates;
DROP TABLE IF EXISTS charge_jobs;
DROP TABLE IF EXISTS tariff_slabs;
DROP TABLE IF EXISTS announcements;
DROP TABLE IF EXISTS signup_echoes;
DROP TABLE IF EXISTS login_addresses;
DROP TABLE IF EXISTS recovery_codes;
DROP TABLE IF EXISTS account_tokens;
DROP TABLE IF EXISTS account_events;
DROP TABLE IF EXISTS problem_reports;
DROP TABLE IF EXISTS site_energy_minutes;
DROP TABLE IF EXISTS zone_comfort;
DROP TABLE IF EXISTS climate_readings;
DROP TABLE IF EXISTS site_hours;
DROP TABLE IF EXISTS device_schedules;
DROP TABLE IF EXISTS demo_snapshot;
DROP TABLE IF EXISTS sensor_keys;
DROP TABLE IF EXISTS savings_runs;
DROP TABLE IF EXISTS sim_state;
DROP TABLE IF EXISTS scenarios;
DROP TABLE IF EXISTS occupancy_log;
DROP TABLE IF EXISTS device_energy_hours;
DROP TABLE IF EXISTS energy_readings;
DROP TABLE IF EXISTS meter_readings;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS rules;
DROP TABLE IF EXISTS suggested_rules;
DROP TABLE IF EXISTS device_state_log;
DROP TABLE IF EXISTS devices;
DROP TABLE IF EXISTS zones;
DROP TABLE IF EXISTS units;
DROP TABLE IF EXISTS floors;
DROP TABLE IF EXISTS sites;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS external_cache;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS tariffs;
DROP TABLE IF EXISTS login_attempts;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- users (FR-01, FR-02, FR-03, CR-002)
-- Roles: SUPER_ADMIN and ADMIN manage accounts (never a Space's data); USER is an ordinary account
-- that owns its own Spaces (sites.created_by). Sign-up makes a USER.
-- Exactly one Super Admin: super_admin_flag is 1 for the Super Admin and NULL
-- for everyone else. A UNIQUE index allows many NULLs but only one 1, so a
-- second Super Admin insert fails even if the PHP check is skipped.
-- The CHECK needs IS NOT NULL: a CHECK that evaluates to NULL passes, so without
-- it a SUPER_ADMIN row with a NULL flag would get past the UNIQUE index.
-- ---------------------------------------------------------------------------
CREATE TABLE users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name        VARCHAR(100) NOT NULL,
    username         VARCHAR(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'CR-006: another way to sign in',
    email            VARCHAR(190) NOT NULL,
    email_verified_at DATETIME NULL DEFAULT NULL COMMENT 'CR-006: when the owner opened a link sent to this address',
    password_hash    VARCHAR(255) NOT NULL,
    role             ENUM('SUPER_ADMIN', 'ADMIN', 'USER') NOT NULL DEFAULT 'USER',
    super_admin_flag TINYINT UNSIGNED NULL DEFAULT NULL,
    status           ENUM('PENDING', 'ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'PENDING',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at    DATETIME NULL DEFAULT NULL COMMENT 'CR-002: the last successful sign-in, for the Users page',
    announcement_seen_id INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'the newest announcement this User has seen',
    monthly_budget_bdt INT UNSIGNED NULL DEFAULT NULL COMMENT 'the User set it for their own monthly report; managers never see it',
    notify_email TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'a manager gets an email about new sign-ups and reports',
    session_version INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'raised to end every open session of the account',
    totp_secret VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT 'a manager''s authenticator-app key, encrypted; NULL = off',
    totp_last_step INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'the time step of the last code used, so no code works twice',
    budget_alert_month CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT 'the month (YYYY-MM) of the last budget warning',
    budget_alert_level TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'the highest warning of that month: 0, 80 or 100 percent',
    budget_alert_seen TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'the warning the User has opened the bell for',
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_email (email),
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_super_admin (super_admin_flag),
    CONSTRAINT chk_users_super_admin_flag CHECK (
        (role = 'SUPER_ADMIN' AND super_admin_flag IS NOT NULL AND super_admin_flag = 1)
        OR (role IN ('ADMIN', 'USER') AND super_admin_flag IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- account_tokens (CR-006): one-time links to reset a password or confirm an email.
-- Only the SHA-256 of each link is stored.
-- ---------------------------------------------------------------------------
CREATE TABLE account_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    purpose    ENUM('RESET', 'VERIFY', 'NOTICE') NOT NULL COMMENT 'NOTICE: an email without a link, counted for the hourly limit',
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

CREATE TABLE recovery_codes (
    user_id   INT UNSIGNED NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of a random code; the row goes when it is used',
    PRIMARY KEY (user_id, code_hash),
    CONSTRAINT fk_recovery_codes_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_addresses (
    user_id INT UNSIGNED NOT NULL,
    ip      VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'the owner signed in from here, so an attack from elsewhere does not lock them out',
    seen_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, ip),
    CONSTRAINT fk_login_addresses_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- signup_echoes (SEC-11): a sign-up with a known address, so a sign-in right after answers as for a new account.
CREATE TABLE signup_echoes (
    digest     CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC-SHA-256 of the typed name and password with var/app.key',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'deleted after 7 days',
    PRIMARY KEY (digest),
    KEY idx_signup_echoes_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- sites, floors and units (SCRUM-110): the places above rooms. A site (a home, a flat,
-- an office building, a campus) has floors, a floor has units (an office, a flat, a shop),
-- and every zone belongs to one unit. created_by is the user who made the site; that user
-- and the Super Admin manage it. Deleting a parent that still has children is refused.
-- floors and units also store their site id, so the composite foreign keys below (and the
-- one on zones) tie every row to its parent's site: zones.site_id can never drift.
-- The first site (lowest id) is the default one: UIU campus, whose zones the scenarios name.
-- ---------------------------------------------------------------------------
CREATE TABLE sites (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    type       ENUM('HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'CAMPUS', 'OTHER') NOT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    type_label VARCHAR(50) NULL DEFAULT NULL COMMENT 'SCRUM-120: the user''s own type name when type is OTHER',
    solar_kw    DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'SCRUM-124: rooftop solar size in kW (peak); NULL = none',
    solar_since DATETIME NULL DEFAULT NULL COMMENT 'when the owner entered the solar size: the reports estimate from then on; NULL = always',
    battery_kwh DECIMAL(6,2) NULL DEFAULT NULL COMMENT 'SCRUM-124: battery size in kWh; NULL = none',
    exports_to_grid TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'CR-003: surplus solar is sold to the grid (net metering); 0 = curtailed',
    peak_grid_limit_kw DECIMAL(7,2) NULL DEFAULT NULL COMMENT 'CR-003: most kW to take from the grid in the peak hours; NULL = no limit',
    parked_for INT UNSIGNED NULL DEFAULT NULL COMMENT 'CR-005: rooms set aside from this site; NULL = a place in use',
    auto_rules TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the owner lets the energy rules run here; the UIU building always has them',
    caretaker_code VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT 'hash of the code of the caretakers, who alone update the rooms by QR code; NULL = everybody may',
    power_cut_since DATETIME NULL DEFAULT NULL COMMENT 'time of the place at which its grid went down; NULL = the grid is up',
    PRIMARY KEY (id),
    KEY idx_sites_created_by (created_by),
    UNIQUE KEY uk_sites_parked_for (parked_for),
    CONSTRAINT fk_sites_parked_for FOREIGN KEY (parked_for) REFERENCES sites (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_sites_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- place_members, place_invites (CR-002): who besides its owner may look at a place or also switch its devices, and the
-- open invitations. Migration 051 adds both.
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS place_invites;
DROP TABLE IF EXISTS place_members;
CREATE TABLE place_members (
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

CREATE TABLE place_invites (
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

-- ---------------------------------------------------------------------------
-- site_solar_readings (SCRUM-124): watts from a site's own solar inverter (POST api/solar-readings.php).
-- solar_radiation_hours (SCRUM-124): the solar radiation EcoSync saw for each simulated hour, so the
-- reports can estimate what a site's panels gave on past days. Migration 018 adds both.
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS site_solar_readings;
CREATE TABLE site_solar_readings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id     INT UNSIGNED NOT NULL,
    watts       DECIMAL(9,1) NOT NULL,
    recorded_at DATETIME NOT NULL COMMENT 'when the inverter measured it (its "at", or the time it arrived)',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_solar_readings_site_time (site_id, recorded_at),
    CONSTRAINT fk_solar_readings_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_solar_readings_watts CHECK (watts >= 0 AND watts <= 10000000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- site_energy_minutes (CR-003): where each place's power came from and went to in every simulated
-- minute: solar used, battery in and out, sold to and bought from the grid. Migration 019 adds it.
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS site_energy_minutes;
CREATE TABLE site_energy_minutes (
    site_id      INT UNSIGNED NOT NULL,
    minute_at    DATETIME NOT NULL COMMENT 'simulated minute',
    solar_w      DECIMAL(9,1) NOT NULL,
    load_w       DECIMAL(9,1) NOT NULL,
    solar_used_w DECIMAL(9,1) NOT NULL COMMENT 'solar used by the load directly',
    charge_w     DECIMAL(9,1) NOT NULL COMMENT 'solar into the battery',
    discharge_w  DECIMAL(9,1) NOT NULL COMMENT 'battery to the load',
    export_w     DECIMAL(9,1) NOT NULL COMMENT 'solar sold to the grid',
    curtailed_w  DECIMAL(9,1) NOT NULL COMMENT 'solar neither used, stored nor sold',
    import_w     DECIMAL(9,1) NOT NULL COMMENT 'bought from the grid',
    soc_wh       DECIMAL(10,1) NOT NULL COMMENT 'battery charge after the minute',
    peak         TINYINT(1) NOT NULL DEFAULT 0,
    grid_down TINYINT(1) NOT NULL DEFAULT 0,
    unserved_w DECIMAL(9,1) NOT NULL DEFAULT 0 COMMENT 'load that neither sun nor battery could supply while the grid was down',
    PRIMARY KEY (site_id, minute_at),
    KEY idx_energy_minutes_time (minute_at),
    CONSTRAINT fk_energy_minutes_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS solar_radiation_hours;
CREATE TABLE solar_radiation_hours (
    hour_start DATETIME NOT NULL COMMENT 'simulated time, on the hour',
    w_m2       DECIMAL(6,1) NOT NULL COMMENT 'solar radiation in W/m2 for that hour',
    minutes    TINYINT UNSIGNED NOT NULL COMMENT 'how many minutes of the hour the clock has passed (1 to 60)',
    source     ENUM('SCENARIO', 'API') NOT NULL,
    PRIMARY KEY (hour_start),
    CONSTRAINT chk_radiation_minutes CHECK (minutes BETWEEN 1 AND 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE floors (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id    INT UNSIGNED NOT NULL,
    label      VARCHAR(50) NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_floors_site_label (site_id, label),
    UNIQUE KEY uk_floors_id_site (id, site_id),
    CONSTRAINT fk_floors_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE units (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    floor_id INT UNSIGNED NOT NULL,
    site_id  INT UNSIGNED NOT NULL,
    name     VARCHAR(100) NOT NULL,
    type     ENUM('OFFICE', 'FLAT', 'SHOP', 'LAB', 'COMMON_AREA', 'OTHER') NOT NULL DEFAULT 'OTHER',
    PRIMARY KEY (id),
    UNIQUE KEY uk_units_floor_name (floor_id, name),
    UNIQUE KEY uk_units_id_site (id, site_id),
    KEY idx_units_floor_site (floor_id, site_id),
    CONSTRAINT fk_units_floor FOREIGN KEY (floor_id, site_id) REFERENCES floors (id, site_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- zones (FR-04, FR-13)
-- qr_token is a random 32-character secret printed in the room's QR code.
-- Names are unique per site (SCRUM-110), so two sites can each have a "Room 1".
-- ---------------------------------------------------------------------------
CREATE TABLE zones (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id          INT UNSIGNED NOT NULL COMMENT 'SCRUM-110: kept in step with unit_id by fk_zones_unit_site',
    unit_id          INT UNSIGNED NULL DEFAULT NULL,
    name             VARCHAR(100) NOT NULL,
    floor            VARCHAR(20)  NOT NULL,
    type             ENUM('CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY', 'COMMON') NOT NULL,
    description      TEXT NULL,
    occupied         TINYINT(1) NOT NULL DEFAULT 0,
    last_occupied_at DATETIME NULL DEFAULT NULL,
    qr_token         CHAR(32) NOT NULL,
    sensor_seen_at   DATETIME NULL DEFAULT NULL COMMENT 'CR-001: last occupancy reading from a real sensor',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_zones_site_name (site_id, name),
    UNIQUE KEY uk_zones_qr_token (qr_token),
    KEY idx_zones_unit_site (unit_id, site_id),
    CONSTRAINT fk_zones_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_zones_unit_site FOREIGN KEY (unit_id, site_id) REFERENCES units (id, site_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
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
    category        ENUM('HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD', 'FAN', 'REFRIGERATION',
                         'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER', 'HEATER') NOT NULL,
    rated_watt      INT UNSIGNED NOT NULL,
    watt_source     ENUM('LABEL', 'AMPS_ESTIMATE', 'TYPICAL') NOT NULL DEFAULT 'LABEL' COMMENT 'SCRUM-111: rated_watt from the label in W, estimated as 220 x A, or the catalogue typical value',
    setpoint_c DECIMAL(4,1) NULL DEFAULT NULL,
    priority        ENUM('HIGH', 'LOW') NOT NULL DEFAULT 'LOW',
    safety_critical TINYINT(1) NOT NULL DEFAULT 0,
    auto_off_after_hours TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'SCRUM-122: may be switched off after hours when nobody answers',
    state           ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL DEFAULT 'OFF',
    override_until  DATETIME NULL DEFAULT NULL,
    driver          ENUM('mqtt') NULL DEFAULT NULL COMMENT 'SCRUM-93: how a real device is switched; NULL = simulated',
    sensor_seen_at  DATETIME NULL DEFAULT NULL COMMENT 'CR-001: last watts reading from a real sensor',
    active_hours    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    energy_kwh      DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    in_power_cut ENUM('KEEP', 'SHED') NULL DEFAULT NULL COMMENT 'without grid: keep or shed it; NULL = the default of its category',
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
-- One row per accepted state change. rule_id gets its FK to rules at the end of this file.
-- Deleting a device (Super Admin only) removes its log rows too.
-- ---------------------------------------------------------------------------
CREATE TABLE device_state_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    from_state ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    to_state   ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    source     ENUM('MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE', 'AFTER_HOURS', 'COMFORT') NOT NULL,
    user_id    INT UNSIGNED NULL DEFAULT NULL,
    rule_id    INT UNSIGNED NULL DEFAULT NULL,
    sim_time   DATETIME NULL DEFAULT NULL,
    reason     VARCHAR(255) NULL DEFAULT NULL COMMENT 'SCRUM-123: why a comfort rule switched it',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_state_log_device_time (device_id, created_at),
    KEY idx_state_log_created (created_at),
    KEY idx_state_log_device_sim (device_id, sim_time),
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
-- on every dashboard poll. Older databases: run migrations/002_external_cache_attempts.sql,
-- and migrations/020_external_cache_air.sql for the outdoor air source AIR (Eco Board).
-- ---------------------------------------------------------------------------
CREATE TABLE external_cache (
    source          VARCHAR(20) NOT NULL,
    payload         JSON NOT NULL,
    fetched_at      DATETIME NOT NULL,
    ok              TINYINT(1) NOT NULL DEFAULT 1,
    last_attempt_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (source),
    CONSTRAINT chk_external_cache_source CHECK (source IN ('WEATHER', 'CARBON', 'AIR'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- tariffs: the electricity price of each place type's customer class, with its source (migration 038)
-- ---------------------------------------------------------------------------
CREATE TABLE tariffs (
    place_type     VARCHAR(20) NOT NULL COMMENT 'sites.type',
    class_code     VARCHAR(20) NOT NULL COMMENT 'customer class in the BERC order',
    class_name     VARCHAR(80) NOT NULL,
    flat_bdt       DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh when the hour is not known',
    off_peak_bdt   DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh outside the peak hours (settings peak_start, peak_end)',
    peak_bdt       DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh in the peak hours',
    effective_from DATE NOT NULL,
    source         VARCHAR(255) NOT NULL,
    note           VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (place_type),
    CONSTRAINT chk_tariffs_prices CHECK (flat_bdt >= 0 AND off_peak_bdt >= 0 AND peak_bdt >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- settings: key/value pairs (carbon factor, peak hours, working hours, override)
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

-- ---------------------------------------------------------------------------
-- rules (FR-10, FR-11)
-- condition_key and action_key name code in the RuleEngine, so they are fixed
-- strings, not free text. priority 1 is checked first. grace_minutes is how long
-- the condition must hold before the action runs (lights off after 30 minutes).
-- ---------------------------------------------------------------------------
CREATE TABLE rules (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    condition_key VARCHAR(40) NOT NULL,
    action_key    VARCHAR(40) NOT NULL,
    priority      SMALLINT UNSIGNED NOT NULL,
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    enabled       TINYINT(1) NOT NULL DEFAULT 1,
    created_by    INT UNSIGNED NULL DEFAULT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    site_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'the place whose rule it is; NULL = the UIU building',
    suggested_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'the suggestion it was added from',
    zone_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'only in this room; NULL = every room of the place',
    target_category VARCHAR(20) NULL DEFAULT NULL COMMENT 'TURN_OFF and TURN_ON: which kind of device',
    target_device_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'TURN_OFF and TURN_ON: only this device',
    from_time TIME NULL DEFAULT NULL COMMENT 'only from this time of day',
    to_time TIME NULL DEFAULT NULL COMMENT 'until this time; before from_time = the next morning',
    name_scope INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'site_id, or 0 for the UIU building: one name per place',
    PRIMARY KEY (id),
    UNIQUE KEY uq_rules_scope_name (name_scope, name),
    KEY idx_rules_site (site_id),
    KEY idx_rules_enabled_priority (enabled, priority),
    KEY idx_rules_zone (zone_id),
    KEY idx_rules_device (target_device_id),
    CONSTRAINT fk_rules_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_rules_device FOREIGN KEY (target_device_id) REFERENCES devices (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_rules_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_rules_priority CHECK (priority BETWEEN 1 AND 100),
    CONSTRAINT chk_rules_grace CHECK (grace_minutes <= 1440),
    CONSTRAINT chk_rules_enabled CHECK (enabled IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The rules the Admins offer to every user, who adds the ones they want (they become rows in `rules`).
CREATE TABLE suggested_rules (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    condition_key VARCHAR(40) NOT NULL,
    action_key    VARCHAR(40) NOT NULL,
    priority      SMALLINT UNSIGNED NOT NULL,
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    offered       TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: kept, but no longer shown to users',
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_suggested_rules_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- alerts (FR-14). device_id is NULL for alerts about an external API.
-- ---------------------------------------------------------------------------
CREATE TABLE alerts (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NULL DEFAULT NULL,
    type       ENUM('OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS',
                    'SAFETY_BLOCKED', 'API_DOWN', 'DEVICE_UNREACHABLE', 'SENSOR_SILENT', 'ANOMALY') NOT NULL,
    severity   ENUM('INFO', 'WARNING', 'CRITICAL') NOT NULL,
    message    VARCHAR(255) NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    -- SCRUM-122: the answer to an AFTER_HOURS alert. deadline and keep_until are simulated times.
    action_status ENUM('PENDING', 'KEPT_ON', 'TURNED_OFF', 'AUTO_OFF', 'RESOLVED') NULL DEFAULT NULL,
    deadline    DATETIME NULL DEFAULT NULL COMMENT 'simulated time it is switched off unless answered',
    keep_until  DATETIME NULL DEFAULT NULL,
    answered_by INT UNSIGNED NULL DEFAULT NULL,
    answered_at DATETIME NULL DEFAULT NULL,
    sim_time   DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_alerts_unread (is_read, created_at),
    KEY idx_alerts_device (device_id, type, created_at),
    KEY idx_alerts_action (type, action_status),
    CONSTRAINT fk_alerts_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_alerts_answered_by FOREIGN KEY (answered_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_alerts_read CHECK (is_read IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- energy_readings (FR-12, FR-17): watts a device drew at a simulated time.
-- ---------------------------------------------------------------------------
CREATE TABLE energy_readings (
    id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id INT UNSIGNED NOT NULL,
    watts     DECIMAL(8,2) NOT NULL,
    sim_time  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_readings_device_time (device_id, sim_time, watts),
    KEY idx_readings_time (sim_time, device_id, watts),
    CONSTRAINT fk_readings_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_readings_watts CHECK (watts >= 0 AND watts <= 30000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- meter_readings (J3-1): what real meters sent, on the real clock. energy_readings follows the app's clock, which may
-- be playing a simulated day, so the two are never added together. Migration 037 adds it.
-- ---------------------------------------------------------------------------
CREATE TABLE meter_readings (
    device_id INT UNSIGNED NOT NULL,
    minute_at DATETIME NOT NULL COMMENT 'real time, on the minute',
    watts     DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (device_id, minute_at),
    KEY idx_meter_readings_minute (minute_at),
    CONSTRAINT fk_meter_readings_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_meter_readings_watts CHECK (watts >= 0 AND watts <= 30000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- device_energy_hours: energy_readings added up per device and hour, for the reports. Written with the
-- readings (EnergyHoursRepository); kWh = watt_minutes / 60000. Migration 032 adds and fills it.
-- ---------------------------------------------------------------------------
CREATE TABLE device_energy_hours (
    hour_start   DATETIME NOT NULL COMMENT 'simulated time, on the hour',
    device_id    INT UNSIGNED NOT NULL,
    watt_minutes DECIMAL(12,2) NOT NULL COMMENT 'sum of the watts of the minute readings in the hour',
    PRIMARY KEY (hour_start, device_id),
    KEY idx_energy_hours_device (device_id),
    CONSTRAINT fk_energy_hours_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- occupancy_log (FR-13): from the scenario CSV or a QR check-in on a phone.
-- ---------------------------------------------------------------------------
CREATE TABLE occupancy_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    zone_id    INT UNSIGNED NOT NULL,
    occupied   TINYINT(1) NOT NULL,
    source     ENUM('SCENARIO', 'QR', 'SENSOR') NOT NULL,
    sim_time   DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    visitor    CHAR(64) NULL DEFAULT NULL COMMENT 'QR check-in: digest of the browser session, so only it can end the check-in',
    left_at    DATETIME NULL DEFAULT NULL COMMENT 'QR check-in: when that browser ended it (real time)',
    PRIMARY KEY (id),
    KEY idx_occupancy_zone_time (zone_id, sim_time),
    CONSTRAINT fk_occupancy_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_occupancy_flag CHECK (occupied IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- scenarios (FR-12): csv_path is a file name inside scenarios/, never a full path.
-- ---------------------------------------------------------------------------
CREATE TABLE scenarios (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name     VARCHAR(100) NOT NULL,
    csv_path VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scenarios_name (name),
    UNIQUE KEY uq_scenarios_csv (csv_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- sim_state (FR-12, CR-007): two clocks. Row 1 is UIU's simulated day, row 2 the real time of every other place.
-- ---------------------------------------------------------------------------
CREATE TABLE sim_state (
    id             TINYINT UNSIGNED NOT NULL,
    scenario_id    INT UNSIGNED NULL DEFAULT NULL,
    sim_time       DATETIME NOT NULL,
    speed          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    running        TINYINT(1) NOT NULL DEFAULT 0,
    last_tick_real DATETIME(3) NULL DEFAULT NULL,
    started_at     DATETIME NULL DEFAULT NULL COMMENT 'clock 2: when the other places began to follow the real time',
    PRIMARY KEY (id),
    CONSTRAINT fk_sim_state_scenario FOREIGN KEY (scenario_id) REFERENCES scenarios (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_sim_state_clock CHECK (id IN (1, 2)),
    CONSTRAINT chk_sim_state_speed CHECK (speed IN (1, 10, 60)),
    CONSTRAINT chk_sim_state_running CHECK (running IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- savings_runs (FR-16): one baseline-vs-automated replay of a scenario.
-- ---------------------------------------------------------------------------
CREATE TABLE savings_runs (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    scenario_id   INT UNSIGNED NOT NULL,
    baseline_kwh  DECIMAL(10,3) NOT NULL,
    automated_kwh DECIMAL(10,3) NOT NULL,
    co2_saved_kg  DECIMAL(10,3) NOT NULL,
    bdt_saved     DECIMAL(10,2) NOT NULL,
    by_rule       TEXT NULL DEFAULT NULL COMMENT 'JSON: saving per rule (SCRUM-78); NULL for older runs',
    price_note    VARCHAR(255) NULL DEFAULT NULL COMMENT 'the price the saving was counted at; NULL = an older run, BDT 8 all day',
    careful       TEXT NULL DEFAULT NULL COMMENT 'JSON: the same day with people who switch off themselves (CarefulPeople); NULL for older runs',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_savings_scenario (scenario_id, created_at),
    CONSTRAINT fk_savings_scenario FOREIGN KEY (scenario_id) REFERENCES scenarios (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_savings_kwh CHECK (baseline_kwh >= 0 AND automated_kwh >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- device_state_log.rule_id now points at rules (FR-15). Deleting a rule keeps the
-- log rows and sets rule_id to NULL.
ALTER TABLE device_state_log
    ADD CONSTRAINT fk_state_log_rule FOREIGN KEY (rule_id) REFERENCES rules (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

-- ---------------------------------------------------------------------------
-- sensor_keys (CR-001, SCRUM-99): one key per real sensor, for POST api/readings.php.
-- A key belongs to a device (watts) or a zone (occupancy). Only its SHA-256 is stored:
-- keys are 32 random bytes, so a fast hash is enough and lookup stays one index read.
-- window_start / window_count: requests in the current minute (60 per minute).
-- ---------------------------------------------------------------------------
CREATE TABLE sensor_keys (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id    INT UNSIGNED NULL DEFAULT NULL,
    zone_id      INT UNSIGNED NULL DEFAULT NULL,
    key_hash     CHAR(64) NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL DEFAULT NULL,
    revoked_at   DATETIME NULL DEFAULT NULL,
    window_start DATETIME NULL DEFAULT NULL,
    window_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_sensor_keys_hash (key_hash),
    CONSTRAINT fk_sensor_keys_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_sensor_keys_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE
    -- exactly one of device_id and zone_id: checked in SensorKeyService (MariaDB refuses a CHECK on cascading FK columns)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- demo_snapshot (CR-001, SCRUM-102): the devices as they were when the demo account
-- was set up; bin/demo-reset.php puts them back every night.
-- ---------------------------------------------------------------------------
CREATE TABLE demo_snapshot (
    device_id      INT UNSIGNED NOT NULL,
    state          ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    override_until DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (device_id),
    CONSTRAINT fk_demo_snapshot_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- device_schedules (SCRUM-121): at most one schedule per device. on_at and off_at are HH:MM or
-- DUSK / DAWN (sunset and sunrise at the site, worked out from LAT and LON). An off_at at or
-- before on_at ends the next morning. The schedule switches through the state machine as
-- source SCHEDULE; a manual change still wins until override_until.
-- ---------------------------------------------------------------------------
CREATE TABLE device_schedules (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    days       SET('MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN') NOT NULL COMMENT 'days the schedule starts on',
    on_at      VARCHAR(5) NOT NULL COMMENT 'HH:MM, DUSK or DAWN',
    off_at     VARCHAR(5) NOT NULL COMMENT 'HH:MM, DUSK or DAWN; at or before on_at means the next day',
    more_times VARCHAR(220) NOT NULL DEFAULT '' COMMENT 'further times, each with its days, such as 18:00-21:00 MON+TUE,DUSK-DAWN FRI',
    enabled    TINYINT(1) NOT NULL DEFAULT 1,
    handled_until DATETIME NULL DEFAULT NULL COMMENT 'simulated time up to which ended windows were switched off',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_device_schedules_device (device_id),
    CONSTRAINT fk_device_schedules_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_device_schedules_user FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- site_hours (SCRUM-122): a site's own working hours and days, and how long an after-hours alert
-- waits for an answer before a device marked auto_off_after_hours is switched off. A site without a
-- row uses the settings working_hours_start, working_hours_end, working_days, after_hours_grace_minutes.
-- ---------------------------------------------------------------------------
CREATE TABLE site_hours (
    site_id       INT UNSIGNED NOT NULL,
    work_start    CHAR(5) NOT NULL COMMENT 'HH:MM',
    work_end      CHAR(5) NOT NULL COMMENT 'HH:MM; before work_start means the next day',
    more_times    VARCHAR(220) NOT NULL DEFAULT '' COMMENT 'further working hours, each with its days, such as 10:00-12:00 FRI',
    work_days     SET('MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN') NOT NULL,
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'minutes to wait for an answer; 0 = never switch off',
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (site_id),
    CONSTRAINT fk_site_hours_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- climate_readings (SCRUM-123): room temperature, CO2 and PM2.5, one row per reading at its simulated
-- time, from the scenario or a sensor. The latest at or before the clock counts, if it is at most an
-- hour old. The scenario's rows are cleared on Reset, like its occupancy.
-- ---------------------------------------------------------------------------
CREATE TABLE climate_readings (
    id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    zone_id  INT UNSIGNED NOT NULL,
    metric   ENUM('TEMPERATURE', 'CO2', 'PM25') NOT NULL COMMENT 'degrees C, ppm, micrograms per m3',
    value    DECIMAL(7, 1) NOT NULL,
    source   ENUM('SCENARIO', 'SENSOR') NOT NULL,
    sim_time DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_climate_zone_metric_time (zone_id, metric, sim_time),
    CONSTRAINT fk_climate_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- zone_comfort (SCRUM-123): a zone's own comfort thresholds. A zone without a row uses the settings
-- comfort_hot_c and comfort_cold_c.
-- ---------------------------------------------------------------------------
CREATE TABLE zone_comfort (
    zone_id INT UNSIGNED NOT NULL,
    hot_c   DECIMAL(4, 1) NOT NULL COMMENT 'cool an occupied room above this',
    cold_c  DECIMAL(4, 1) NOT NULL COMMENT 'heat an occupied room below this',
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (zone_id),
    CONSTRAINT fk_zone_comfort_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- problem_reports (CR-002): "Report a problem". A User's short report, read on the Users page by the Super Admin
-- (all) and Admins (from Users), with a status and an optional reply. Migration 022 adds it.
-- account_events (CR-002): the audit trail of account managers' actions. Migration 023 adds it.
-- ---------------------------------------------------------------------------
CREATE TABLE problem_reports (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL COMMENT 'the User who reported it',
    subject    VARCHAR(120) NOT NULL,
    message    VARCHAR(2000) NOT NULL,
    status     ENUM('OPEN', 'RESOLVED') NOT NULL DEFAULT 'OPEN',
    reply      VARCHAR(2000) NULL DEFAULT NULL COMMENT 'a note from the Super Admin or an Admin, shown to the User',
    replied_by INT UNSIGNED NULL DEFAULT NULL,
    owner_unread TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = answered since the User last looked',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_problem_reports_user (user_id, created_at),
    KEY idx_problem_reports_status (status, created_at),
    CONSTRAINT fk_problem_reports_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_problem_reports_replied_by FOREIGN KEY (replied_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE account_events (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id  INT UNSIGNED NULL DEFAULT NULL COMMENT 'the Super Admin or Admin who acted',
    target_user_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'the account acted on (for a report: its author)',
    target_name    VARCHAR(100) NULL DEFAULT NULL COMMENT 'kept when that account is deleted',
    actor_name     VARCHAR(100) NULL DEFAULT NULL COMMENT 'kept when the account of the actor is deleted',
    action         ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
                        'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE',
                        'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE',
                        'RENAME', 'CODE_ON', 'CODE_OFF', 'CODE_RESET') NOT NULL,
    detail         VARCHAR(500) NULL DEFAULT NULL COMMENT 'the old and new name, a removed message, or the masked email of a deleted account',
    report_id      INT UNSIGNED NULL DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_account_events_time (created_at),
    KEY idx_account_events_actor (actor_user_id, created_at),
    CONSTRAINT fk_account_events_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_account_events_target FOREIGN KEY (target_user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_account_events_report FOREIGN KEY (report_id) REFERENCES problem_reports (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the Super Admin and Admins tell every User (migration 028); the bell shows it until ends_at.
CREATE TABLE announcements (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    message    VARCHAR(300) NOT NULL,
    audience   ENUM('EVERYONE', 'USERS', 'ADMINS') NOT NULL DEFAULT 'USERS' COMMENT 'whose bell shows it',
    created_by INT UNSIGNED NULL DEFAULT NULL COMMENT 'the Super Admin or Admin who wrote it',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at    DATETIME NOT NULL COMMENT 'not shown after this',
    PRIMARY KEY (id),
    KEY idx_announcements_ends (ends_at),
    CONSTRAINT fk_announcements_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Ready by" requests for EV chargers (migration 045).
CREATE TABLE charge_jobs (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    target_kwh DECIMAL(6,2) NOT NULL,
    started_at DATETIME NOT NULL COMMENT 'time of the place; energy from here on counts',
    ready_at   DATETIME NOT NULL COMMENT 'time of the place by which the target must be in the car',
    was_on     TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the charger was not OFF before the request: it is given back like that',
    status     ENUM('ACTIVE', 'DONE', 'ENDED', 'MISSED', 'CANCELLED') NOT NULL DEFAULT 'ACTIVE' COMMENT 'DONE: full, the car is still there; ENDED: its time has come',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_charge_jobs_device (device_id, status),
    CONSTRAINT fk_charge_jobs_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_charge_jobs_user FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_charge_jobs CHECK (target_kwh > 0 AND ready_at > started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The monthly price steps of homes (migration 046).
CREATE TABLE tariff_slabs (
    class_code  VARCHAR(20) NOT NULL COMMENT 'customer class in the BERC order, as tariffs.class_code',
    lifeline    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = the price of every kWh of a month that stays within upto_kwh',
    upto_kwh    DECIMAL(9,2) NOT NULL COMMENT 'the slab ends here; 9999999 = no end',
    bdt_per_kwh DECIMAL(8,4) NOT NULL,
    source      VARCHAR(255) NOT NULL,
    PRIMARY KEY (class_code, lifeline, upto_kwh)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Signed certificates of savings runs (migration 048).
CREATE TABLE savings_certificates (
    code           CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'in the QR code and the link',
    savings_run_id INT UNSIGNED NOT NULL,
    payload        TEXT NOT NULL COMMENT 'the signed text, byte for byte: never JSON type, which may reorder it',
    signature      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC-SHA256 with var/app.key',
    issued_by      INT UNSIGNED NULL DEFAULT NULL,
    issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (code),
    UNIQUE KEY uk_certificates_run (savings_run_id),
    CONSTRAINT fk_certificates_run FOREIGN KEY (savings_run_id) REFERENCES savings_runs (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_certificates_user FOREIGN KEY (issued_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
