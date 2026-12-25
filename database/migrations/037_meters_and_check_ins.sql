-- 037: readings of real meters on the real clock (meter_readings), apart from the simulated day in energy_readings;
-- and which browser made a QR check-in (occupancy_log), so that a guest can end only their own (SEC-02).
-- Import it before the new code: the code writes both. The old code does not use them and keeps working.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS meter_readings (
    device_id INT UNSIGNED NOT NULL,
    minute_at DATETIME NOT NULL COMMENT 'real time, on the minute',
    watts     DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (device_id, minute_at),
    KEY idx_meter_readings_minute (minute_at),
    CONSTRAINT fk_meter_readings_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_meter_readings_watts CHECK (watts >= 0 AND watts <= 30000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'occupancy_log' AND COLUMN_NAME = 'visitor') = 1,
    'DO 0',
    'ALTER TABLE occupancy_log
        ADD COLUMN visitor CHAR(64) NULL DEFAULT NULL COMMENT ''QR check-in: digest of the browser session, so only it can end the check-in'' AFTER created_at,
        ADD COLUMN left_at DATETIME NULL DEFAULT NULL COMMENT ''QR check-in: when that browser ended it (real time)'' AFTER visitor');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
