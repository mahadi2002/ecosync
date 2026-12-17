-- Adds the Sprint 3 tables (rules, alerts, energy_readings, occupancy_log, scenarios,
-- sim_state, savings_runs), links device_state_log.rule_id to rules, and seeds the
-- 4 FR-10 rules, the UIU weekday scenario and the simulation clock (SCRUM-25).
-- Safe to run twice, and it keeps all data. A fresh schema.sql + seed.sql import
-- already has all of this. Run after 001 and 002.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- rules (FR-10, FR-11)
-- condition_key and action_key name code in the RuleEngine, so they are fixed
-- strings, not free text. priority 1 is checked first. grace_minutes is how long
-- the condition must hold before the action runs (lights off after 30 minutes).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rules (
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
    PRIMARY KEY (id),
    UNIQUE KEY uq_rules_name (name),
    KEY idx_rules_enabled_priority (enabled, priority),
    CONSTRAINT fk_rules_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_rules_priority CHECK (priority BETWEEN 1 AND 100),
    CONSTRAINT chk_rules_grace CHECK (grace_minutes <= 1440),
    CONSTRAINT chk_rules_enabled CHECK (enabled IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- alerts (FR-14). device_id is NULL for alerts about an external API.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alerts (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NULL DEFAULT NULL,
    type       ENUM('OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS',
                    'SAFETY_BLOCKED', 'API_DOWN') NOT NULL,
    severity   ENUM('INFO', 'WARNING', 'CRITICAL') NOT NULL,
    message    VARCHAR(255) NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    sim_time   DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_alerts_unread (is_read, created_at),
    KEY idx_alerts_device (device_id, type, created_at),
    CONSTRAINT fk_alerts_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_alerts_read CHECK (is_read IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- energy_readings (FR-12, FR-17): watts a device drew at a simulated time.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS energy_readings (
    id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id INT UNSIGNED NOT NULL,
    watts     DECIMAL(8,2) NOT NULL,
    sim_time  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_readings_device_time (device_id, sim_time),
    KEY idx_readings_time (sim_time),
    CONSTRAINT fk_readings_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_readings_watts CHECK (watts >= 0 AND watts <= 30000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- occupancy_log (FR-13): from the scenario CSV or a QR check-in on a phone.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS occupancy_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    zone_id    INT UNSIGNED NOT NULL,
    occupied   TINYINT(1) NOT NULL,
    source     ENUM('SCENARIO', 'QR') NOT NULL,
    sim_time   DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_occupancy_zone_time (zone_id, sim_time),
    CONSTRAINT fk_occupancy_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_occupancy_flag CHECK (occupied IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- scenarios (FR-12): csv_path is a file name inside scenarios/, never a full path.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS scenarios (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name     VARCHAR(100) NOT NULL,
    csv_path VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scenarios_name (name),
    UNIQUE KEY uq_scenarios_csv (csv_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- sim_state (FR-12): exactly one row (id = 1) holding the simulated clock.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sim_state (
    id             TINYINT UNSIGNED NOT NULL,
    scenario_id    INT UNSIGNED NULL DEFAULT NULL,
    sim_time       DATETIME NOT NULL,
    speed          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    running        TINYINT(1) NOT NULL DEFAULT 0,
    last_tick_real DATETIME(3) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_sim_state_scenario FOREIGN KEY (scenario_id) REFERENCES scenarios (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_sim_state_single CHECK (id = 1),
    CONSTRAINT chk_sim_state_speed CHECK (speed IN (1, 10, 60)),
    CONSTRAINT chk_sim_state_running CHECK (running IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- savings_runs (FR-16): one baseline-vs-automated replay of a scenario.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS savings_runs (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    scenario_id   INT UNSIGNED NOT NULL,
    baseline_kwh  DECIMAL(10,3) NOT NULL,
    automated_kwh DECIMAL(10,3) NOT NULL,
    co2_saved_kg  DECIMAL(10,3) NOT NULL,
    bdt_saved     DECIMAL(10,2) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_savings_scenario (scenario_id, created_at),
    CONSTRAINT fk_savings_scenario FOREIGN KEY (scenario_id) REFERENCES scenarios (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_savings_kwh CHECK (baseline_kwh >= 0 AND automated_kwh >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- device_state_log.rule_id: clear ids that point at no rule, then add the foreign
-- key once. Deleting a rule keeps the log rows and sets rule_id to NULL.
UPDATE device_state_log l
LEFT JOIN rules r ON r.id = l.rule_id
SET l.rule_id = NULL
WHERE l.rule_id IS NOT NULL AND r.id IS NULL;

SET @fk_exists := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'device_state_log'
      AND CONSTRAINT_NAME = 'fk_state_log_rule'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @fk_sql := IF(@fk_exists = 0,
    'ALTER TABLE device_state_log ADD CONSTRAINT fk_state_log_rule FOREIGN KEY (rule_id) REFERENCES rules (id) ON DELETE SET NULL ON UPDATE CASCADE',
    'DO 0');
PREPARE fk_stmt FROM @fk_sql;
EXECUTE fk_stmt;
DEALLOCATE PREPARE fk_stmt;

-- Seed data. INSERT IGNORE skips rows that are already there (unique name or id).
-- The 4 rules of FR-10. created_by is the Super Admin from this seed.
INSERT IGNORE INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT r.name, r.condition_key, r.action_key, r.priority, r.grace_minutes, 1,
       (SELECT id FROM users WHERE super_admin_flag = 1)
FROM (
    SELECT 'Pause EV chargers at high carbon' AS name, 'CARBON_HIGH' AS condition_key,
           'PAUSE_EV_CHARGERS' AS action_key, 1 AS priority, 0 AS grace_minutes
    UNION ALL SELECT 'Raise AC setpoint at high carbon', 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2, 0
    UNION ALL SELECT 'Lights off in empty zones', 'ZONE_EMPTY', 'LIGHTS_OFF', 3, 30
    UNION ALL SELECT 'Start delayed heavy loads at high solar', 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4, 0
) AS r;

INSERT IGNORE INTO scenarios (name, csv_path) VALUES ('UIU weekday', 'uiu-weekday.csv');

-- The simulated clock starts paused at midnight of a fixed demo day, at 1x.
INSERT IGNORE INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
SELECT 1, id, '2026-12-21 00:00:00', 1, 0, NULL FROM scenarios WHERE csv_path = 'uiu-weekday.csv';
