-- 033: an index on device_state_log for the newest switch of a device in simulated time. The alert check reads it for
-- every device that is ON, on every tick, and without it the tick slows down as the log grows.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log' AND INDEX_NAME = 'idx_state_log_device_sim');
SET @sql := IF(@has = 0, 'ALTER TABLE device_state_log ADD KEY idx_state_log_device_sim (device_id, sim_time)', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
