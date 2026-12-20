-- SCRUM-121: device schedules. A device can switch on and off at set times on chosen days, or
-- from dusk to dawn. Adds the table device_schedules (one schedule per device) and the change
-- source SCHEDULE in device_state_log, so the activity feed shows who switched the device.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has all of it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS device_schedules (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    days       SET('MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN') NOT NULL COMMENT 'days the schedule starts on',
    on_at      VARCHAR(5) NOT NULL COMMENT 'HH:MM, DUSK or DAWN',
    off_at     VARCHAR(5) NOT NULL COMMENT 'HH:MM, DUSK or DAWN; at or before on_at means the next day',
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

-- handled_until came after the first version of this migration: add it where the table exists without it.
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'device_schedules' AND COLUMN_NAME = 'handled_until') > 0,
    'DO 0',
    'ALTER TABLE device_schedules ADD COLUMN handled_until DATETIME NULL DEFAULT NULL COMMENT ''simulated time up to which ended windows were switched off'' AFTER enabled');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Adds SCHEDULE to the change sources the database already has (whatever other migrations added),
-- so the order this and other migrations run in does not matter.
SET @type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log' AND COLUMN_NAME = 'source');
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@type LIKE '%SCHEDULE%',
    'DO 0',
    CONCAT('ALTER TABLE device_state_log MODIFY COLUMN source ', LEFT(@type, CHAR_LENGTH(@type) - 1), ',''SCHEDULE'') NOT NULL'));
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
