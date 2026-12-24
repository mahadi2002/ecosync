-- 032: energy_readings added up per device and hour, for the weekly, monthly and yearly reports, which
-- read half a million minute rows for one day of a building before. kWh = watt_minutes / 60000.
-- Import it before the new code: the code writes both tables.
-- Safe to run twice, keeps all data: each hour is set from its readings, never added to, and hours whose
-- minute readings were removed (bin/prune-readings.php) are left alone. If an import stops half-way,
-- run it again. A fresh schema.sql import already has the table.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS device_energy_hours (
    hour_start   DATETIME NOT NULL COMMENT 'simulated time, on the hour',
    device_id    INT UNSIGNED NOT NULL,
    watt_minutes DECIMAL(12,2) NOT NULL COMMENT 'sum of the watts of the minute readings in the hour',
    PRIMARY KEY (hour_start, device_id),
    KEY idx_energy_hours_device (device_id),
    CONSTRAINT fk_energy_hours_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Back-fill in 16 short statements, each for one part of the devices, so a shared host never runs a long one.
-- The part is worked out again before each: phpMyAdmin may go on with a stopped import in a new session.
SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 0 * @part AND r.device_id < @first + 1 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 1 * @part AND r.device_id < @first + 2 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 2 * @part AND r.device_id < @first + 3 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 3 * @part AND r.device_id < @first + 4 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 4 * @part AND r.device_id < @first + 5 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 5 * @part AND r.device_id < @first + 6 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 6 * @part AND r.device_id < @first + 7 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 7 * @part AND r.device_id < @first + 8 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 8 * @part AND r.device_id < @first + 9 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 9 * @part AND r.device_id < @first + 10 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 10 * @part AND r.device_id < @first + 11 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 11 * @part AND r.device_id < @first + 12 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 12 * @part AND r.device_id < @first + 13 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 13 * @part AND r.device_id < @first + 14 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 14 * @part AND r.device_id < @first + 15 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);

SET @first := (SELECT COALESCE(MIN(id), 1) FROM devices);
SET @part := (SELECT CEIL((COALESCE(MAX(id), 1) - @first + 1) / 16) FROM devices);
INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
SELECT DATE_FORMAT(r.sim_time, '%Y-%m-%d %H:00:00') AS h, r.device_id, SUM(r.watts) FROM energy_readings r
WHERE r.device_id >= @first + 15 * @part AND r.device_id < @first + 16 * @part GROUP BY h, r.device_id
ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes);
