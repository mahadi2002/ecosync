-- SCRUM-123: room temperature, CO2 and PM2.5, and comfort rules that act on them. Adds
--  * climate_readings: one row per reading of a zone, at its simulated time, from the scenario or a sensor;
--  * zone_comfort: a zone's own hot and cold thresholds (a zone without a row uses the settings);
--  * the device category HEATER, and the change source COMFORT with device_state_log.reason (why it changed);
--  * the settings comfort_hot_c, comfort_cold_c, co2_high_ppm and pm25_high.
-- Category and source are appended to what the database already has, so the order this and other
-- migrations run in does not matter. Safe to run twice, keeps all data; a fresh schema.sql import has all of it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS climate_readings (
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

CREATE TABLE IF NOT EXISTS zone_comfort (
    zone_id INT UNSIGNED NOT NULL,
    hot_c   DECIMAL(4, 1) NOT NULL COMMENT 'cool an occupied room above this',
    cold_c  DECIMAL(4, 1) NOT NULL COMMENT 'heat an occupied room below this',
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (zone_id),
    CONSTRAINT fk_zone_comfort_zone FOREIGN KEY (zone_id) REFERENCES zones (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'category');
SET @sql := IF(@type LIKE '%HEATER%',
    'DO 0',
    CONCAT('ALTER TABLE devices MODIFY COLUMN category ', LEFT(@type, CHAR_LENGTH(@type) - 1), ',''HEATER'') NOT NULL'));
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log' AND COLUMN_NAME = 'source');
SET @sql := IF(@type LIKE '%COMFORT%',
    'DO 0',
    CONCAT('ALTER TABLE device_state_log MODIFY COLUMN source ', LEFT(@type, CHAR_LENGTH(@type) - 1), ',''COMFORT'') NOT NULL'));
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log' AND COLUMN_NAME = 'reason');
SET @sql := IF(@has = 0,
    'ALTER TABLE device_state_log ADD COLUMN reason VARCHAR(255) NULL DEFAULT NULL COMMENT ''SCRUM-123: why a comfort rule switched it'' AFTER sim_time',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('comfort_hot_c',  '29',   'Comfort: cool an occupied room above this many degrees C (fans, then the AC 2 degrees higher)'),
('comfort_cold_c', '18',   'Comfort: heat an occupied room below this many degrees C'),
('co2_high_ppm',   '1000', 'CO2 above this many ppm shows a warning: open a window'),
('pm25_high',      '35',   'PM2.5 above this many micrograms per m3 shows a warning');
