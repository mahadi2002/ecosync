-- More than one time in a device's schedule (15:00 to 17:00 and 18:00 to 21:00, and other hours on Friday) and in a place's
-- working hours. The first time stays in its own columns; the others are in more_times. Import it BEFORE the new code: the new code
-- reads the columns, and the old code works with them. Safe to run twice, keeps all data. A fresh schema.sql has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_schedules' AND COLUMN_NAME = 'more_times') = 1,
    'DO 0',
    'ALTER TABLE device_schedules
        ADD COLUMN more_times VARCHAR(220) NOT NULL DEFAULT '''' COMMENT ''further times, each with its days, such as 18:00-21:00 MON+TUE,DUSK-DAWN FRI'' AFTER off_at');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'site_hours' AND COLUMN_NAME = 'more_times') = 1,
    'DO 0',
    'ALTER TABLE site_hours
        ADD COLUMN more_times VARCHAR(220) NOT NULL DEFAULT '''' COMMENT ''further working hours, each with its days, such as 10:00-12:00 FRI'' AFTER work_end');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
