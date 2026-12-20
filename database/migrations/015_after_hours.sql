-- SCRUM-122: after-hours alerts that can be answered. Adds
--  * site_hours: a site's own working hours, days and how long to wait for an answer (a site without
--    a row uses the settings working_hours_start, working_hours_end, working_days, after_hours_grace_minutes);
--  * devices.auto_off_after_hours: the device may be switched off when nobody answers (off by default);
--  * alerts.action_status, deadline, keep_until, answered_by, answered_at: the answer to an AFTER_HOURS alert;
--  * the change source AFTER_HOURS in device_state_log, for a device switched off because nobody answered;
--  * the two new settings.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has all of it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS site_hours (
    site_id       INT UNSIGNED NOT NULL,
    work_start    CHAR(5) NOT NULL COMMENT 'HH:MM',
    work_end      CHAR(5) NOT NULL COMMENT 'HH:MM; before work_start means the next day',
    work_days     SET('MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN') NOT NULL,
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'minutes to wait for an answer; 0 = never switch off',
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (site_id),
    CONSTRAINT fk_site_hours_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'auto_off_after_hours');
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has = 0,
    'ALTER TABLE devices ADD COLUMN auto_off_after_hours TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''SCRUM-122: may be switched off after hours when nobody answers'' AFTER safety_critical',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'action_status');
SET @sql := IF(@has = 0,
    'ALTER TABLE alerts
        ADD COLUMN action_status ENUM(''PENDING'', ''KEPT_ON'', ''TURNED_OFF'', ''AUTO_OFF'', ''RESOLVED'') NULL DEFAULT NULL AFTER is_read,
        ADD COLUMN deadline DATETIME NULL DEFAULT NULL COMMENT ''simulated time it is switched off unless answered'' AFTER action_status,
        ADD COLUMN keep_until DATETIME NULL DEFAULT NULL AFTER deadline,
        ADD COLUMN answered_by INT UNSIGNED NULL DEFAULT NULL AFTER keep_until,
        ADD COLUMN answered_at DATETIME NULL DEFAULT NULL AFTER answered_by,
        ADD KEY idx_alerts_action (type, action_status),
        ADD CONSTRAINT fk_alerts_answered_by FOREIGN KEY (answered_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Adds AFTER_HOURS to the change sources the database already has (whatever other migrations added),
-- so the order this and other migrations run in does not matter.
SET @type := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log' AND COLUMN_NAME = 'source');
SET @sql := IF(@type LIKE '%AFTER_HOURS%',
    'DO 0',
    CONCAT('ALTER TABLE device_state_log MODIFY COLUMN source ', LEFT(@type, CHAR_LENGTH(@type) - 1), ',''AFTER_HOURS'') NOT NULL'));
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('working_days',              'MON,TUE,WED,THU,FRI,SAT,SUN', 'Days with working hours; on other days it is after hours all day'),
('after_hours_grace_minutes', '30',    'Minutes an after-hours alert waits for an answer before a marked device is switched off');
