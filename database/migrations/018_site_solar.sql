-- SCRUM-124: rooftop solar per site. Adds sites.solar_kw and sites.battery_kwh (both optional),
-- the table site_solar_readings for an inverter's own watts, and solar_radiation_hours, the
-- radiation EcoSync saw for each simulated hour (used for the estimate in the reports).
-- Safe to run twice, keeps all data. A fresh schema.sql import already has all of it.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'solar_kw');
SET @sql := IF(@has = 0,
    'ALTER TABLE sites ADD COLUMN solar_kw DECIMAL(6,2) NULL DEFAULT NULL COMMENT ''SCRUM-124: rooftop solar size in kW (peak); NULL = none''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'battery_kwh');
SET @sql := IF(@has = 0,
    'ALTER TABLE sites ADD COLUMN battery_kwh DECIMAL(6,2) NULL DEFAULT NULL COMMENT ''SCRUM-124: battery size in kWh; NULL = none''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS site_solar_readings (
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

CREATE TABLE IF NOT EXISTS solar_radiation_hours (
    hour_start DATETIME NOT NULL COMMENT 'simulated time, on the hour',
    w_m2       DECIMAL(6,1) NOT NULL COMMENT 'solar radiation in W/m2 for that hour',
    minutes    TINYINT UNSIGNED NOT NULL COMMENT 'how many minutes of the hour the clock has passed (1 to 60)',
    source     ENUM('SCENARIO', 'API') NOT NULL,
    PRIMARY KEY (hour_start),
    CONSTRAINT chk_radiation_minutes CHECK (minutes BETWEEN 1 AND 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
