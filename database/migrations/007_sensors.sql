-- CR-001 (SCRUM-98, 99, 102): real sensors, live mode and the demo account.
-- Adds devices.sensor_seen_at, zones.sensor_seen_at, the occupancy source SENSOR, the alert
-- type SENSOR_SILENT, and the tables sensor_keys and demo_snapshot.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has all of it.
-- Run after 005 (006 is reserved for SCRUM-76).

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'sensor_seen_at');
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has = 0,
    'ALTER TABLE devices ADD COLUMN sensor_seen_at DATETIME NULL DEFAULT NULL COMMENT ''CR-001: last watts reading from a real sensor'' AFTER driver',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'sensor_seen_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE zones ADD COLUMN sensor_seen_at DATETIME NULL DEFAULT NULL COMMENT ''CR-001: last occupancy reading from a real sensor'' AFTER qr_token',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'occupancy_log' AND COLUMN_NAME = 'source'
      AND COLUMN_TYPE LIKE '%SENSOR%');
SET @sql := IF(@has = 0,
    'ALTER TABLE occupancy_log MODIFY COLUMN source ENUM(''SCENARIO'', ''QR'', ''SENSOR'') NOT NULL',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'type'
      AND COLUMN_TYPE LIKE '%SENSOR_SILENT%');
SET @sql := IF(@has = 0,
    'ALTER TABLE alerts MODIFY COLUMN type ENUM(''OVER_RATED'', ''LONG_RUNTIME'', ''EMPTY_ZONE'', ''AFTER_HOURS'', ''SAFETY_BLOCKED'', ''API_DOWN'', ''DEVICE_UNREACHABLE'', ''SENSOR_SILENT'') NOT NULL',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS sensor_keys (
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

CREATE TABLE IF NOT EXISTS demo_snapshot (
    device_id      INT UNSIGNED NOT NULL,
    state          ENUM('ON', 'OFF', 'THROTTLED', 'PAUSED') NOT NULL,
    override_until DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (device_id),
    CONSTRAINT fk_demo_snapshot_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
