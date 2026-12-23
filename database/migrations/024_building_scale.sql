-- 1. Rooms may be a common area (canteen, corridor, playground): zones.type gets COMMON.
-- 2. A building with a thousand devices writes about half a million readings a day. The two reading indexes now
-- also hold watts, so the day's totals are summed from the index alone. Safe to run twice, keeps all data.
-- A fresh schema.sql import already has them.

SET NAMES utf8mb4;

SET @sql := IF((SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'energy_readings' AND INDEX_NAME = 'idx_readings_device_time') = 'device_id,sim_time,watts',
    'DO 0',
    'ALTER TABLE energy_readings DROP KEY idx_readings_device_time, DROP KEY idx_readings_time,
        ADD KEY idx_readings_device_time (device_id, sim_time, watts), ADD KEY idx_readings_time (sim_time, device_id, watts)');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

ALTER TABLE zones MODIFY COLUMN type ENUM('CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY', 'COMMON') NOT NULL;
