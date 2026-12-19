-- SCRUM-76: Add AC setpoint_c column, seed Parking EV Bay and EV-Charger-1.
-- Safe to run twice on an existing DB; fresh schema.sql + seed.sql mirrors this.

SET NAMES utf8mb4;

-- 1. Add setpoint_c column to devices if missing
SET @has_setpoint := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'setpoint_c'
);
SET @sql := IF(@has_setpoint = 0,
    'ALTER TABLE devices ADD COLUMN setpoint_c DECIMAL(4,1) NULL DEFAULT NULL COMMENT ''HVAC target setpoint in Celsius'' AFTER rated_watt',
    'DO 0'
);
PREPARE stmt_setpoint FROM @sql;
EXECUTE stmt_setpoint;
DEALLOCATE PREPARE stmt_setpoint;

-- 2. Default existing HVAC devices to 24.0 C if NULL
UPDATE devices
SET setpoint_c = 24.0
WHERE category = 'HVAC' AND setpoint_c IS NULL;

-- 3. Insert Parking EV Bay zone if missing. Run only when it is missing: on a database that
-- already has zones.site_id (SCRUM-110, migration 012) this INSERT, which names no site, would
-- be refused even when it matches no row.
SET @has_ev_bay := (SELECT COUNT(*) FROM zones WHERE name = 'Parking EV Bay');
SET @sql := IF(@has_ev_bay = 0,
    'INSERT INTO zones (name, floor, type, description, occupied, qr_token) VALUES (''Parking EV Bay'', ''0'', ''EV_BAY'', ''EV charging bay (SCRUM-76)'', 0, MD5(CONCAT(UUID(), RAND(), NOW(6))))',
    'DO 0');
PREPARE stmt_ev_bay FROM @sql;
EXECUTE stmt_ev_bay;
DEALLOCATE PREPARE stmt_ev_bay;

-- 4. Insert EV-Charger-1 if missing
SET @ev_zone_id := (SELECT id FROM zones WHERE name = 'Parking EV Bay' LIMIT 1);

INSERT INTO devices (zone_id, name, category, rated_watt, setpoint_c, priority, safety_critical, state)
SELECT @ev_zone_id, 'EV-Charger-1', 'EV_CHARGER', 7000, NULL, 'LOW', 0, 'ON'
WHERE @ev_zone_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM devices WHERE name = 'EV-Charger-1'
  );
