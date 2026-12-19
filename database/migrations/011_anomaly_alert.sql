-- SCRUM-91: alert type ANOMALY, for a device that behaves unlike its own normal use
-- (left on overnight in an empty room, or drawing far more than usual). Safe to run twice.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'type'
      AND COLUMN_TYPE LIKE '%ANOMALY%');
SET @sql := IF(@has = 0,
    'ALTER TABLE alerts MODIFY COLUMN type ENUM(''OVER_RATED'', ''LONG_RUNTIME'', ''EMPTY_ZONE'', ''AFTER_HOURS'', ''SAFETY_BLOCKED'', ''API_DOWN'', ''DEVICE_UNREACHABLE'', ''SENSOR_SILENT'', ''ANOMALY'') NOT NULL',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
