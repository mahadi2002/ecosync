-- SCRUM-93: devices.driver (how a real device is switched; NULL = simulated, the default)
-- and the alert type DEVICE_UNREACHABLE (a real device did not answer).
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has both. Run after 004.

SET NAMES utf8mb4;

SET @has_column := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'driver'
);
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has_column = 0,
    'ALTER TABLE devices ADD COLUMN driver ENUM(''mqtt'') NULL DEFAULT NULL COMMENT ''SCRUM-93: how a real device is switched; NULL = simulated'' AFTER override_until',
    'DO 0');
PREPARE add_column FROM @sql;
EXECUTE add_column;
DEALLOCATE PREPARE add_column;

SET @has_type := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'type'
      AND COLUMN_TYPE LIKE '%DEVICE_UNREACHABLE%'
);
SET @sql := IF(@has_type = 0,
    'ALTER TABLE alerts MODIFY COLUMN type ENUM(''OVER_RATED'', ''LONG_RUNTIME'', ''EMPTY_ZONE'', ''AFTER_HOURS'', ''SAFETY_BLOCKED'', ''API_DOWN'', ''DEVICE_UNREACHABLE'') NOT NULL',
    'DO 0');
PREPARE add_type FROM @sql;
EXECUTE add_type;
DEALLOCATE PREPARE add_type;
