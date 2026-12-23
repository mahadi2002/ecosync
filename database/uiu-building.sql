-- The UIU building in the UIU Space (site 1), for demonstration with the scenario 'UIU building': the rooms UIU
-- publishes, floor by floor, with each room's equipment and hours, next to the pilot floor's rooms.
-- Sources and what is assumed: docs/uiu-building.md. Wattages are typical values, not nameplates.
-- Safe to run twice: a floor, room, device or schedule that exists is left as it is and nothing is deleted.
-- Not part of seed.sql: the tests and the published savings use the pilot floor alone.

SET NAMES utf8mb4;
START TRANSACTION;
SET @site := (SELECT MIN(id) FROM sites);
-- The pilot floor's solar, battery and peak limit, scaled to the building (modelled); your own values are kept.
INSERT INTO scenarios (name, csv_path) SELECT 'UIU building', 'uiu-building.csv' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scenarios WHERE csv_path = 'uiu-building.csv');
UPDATE floors SET label = 'Ground floor' WHERE site_id = @site AND sort_order = 0 AND label = 'Floor 0';
UPDATE sites SET solar_kw = 200, battery_kwh = 200, peak_grid_limit_kw = 60 WHERE id = @site AND solar_kw = 30 AND battery_kwh = 15 AND peak_grid_limit_kw = 6;

-- Basement: 1 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Basement', -1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = -1);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = -1);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Basement', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Underground Parking', 'Basement', 'COMMON', 'Car parking in the basement', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Underground Parking');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Underground Parking');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Parking (60)' AS name, 'LIGHTING' AS category, 1200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Exhaust fans-Parking (8)' AS name, 'FAN' AS category, 3000 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Parking (12)' AS name, 'IT_LOAD' AS category, 60 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:00', '21:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-Parking (60)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '19:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Exhaust fans-Parking (8)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Ground floor: 10 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Ground floor', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 0);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 0);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Ground floor', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Canteen', '0', 'COMMON', 'Main canteen with three vendors, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Canteen');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Canteen');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Canteen (40)' AS name, 'LIGHTING' AS category, 800 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Canteen (24)' AS name, 'FAN' AS category, 1800 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-1' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-2' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-3' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-4' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-5' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Canteen-6' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Canteen (6)' AS name, 'IT_LOAD' AS category, 30 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fridges-Canteen (6)' AS name, 'REFRIGERATION' AS category, 1200 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Kitchen-Canteen' AS name, 'KITCHEN' AS category, 6000 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:00', '15:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Kitchen-Canteen') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Shaheed Irfan Library', '0', 'COMMON', 'Central library, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Shaheed Irfan Library');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Shaheed Irfan Library');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Library (60)' AS name, 'LIGHTING' AS category, 1200 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Library (24)' AS name, 'FAN' AS category, 1800 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-1' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-2' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-3' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-4' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-5' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-6' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-7' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Library-8' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Library (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Computers-Library (12)' AS name, 'IT_LOAD' AS category, 2400 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computers-Library (12)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Study Room G001', '0', 'OFFICE', 'Study room, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Study Room G001');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Study Room G001');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-G001 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-G001 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-G001-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-G001-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-G001' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-G001' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-G001' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-G001' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-G001', 'Projector-G001', 'Smart board-G001') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Bookshop', '0', 'COMMON', 'Bookshop, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Bookshop');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Bookshop');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Bookshop (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Bookshop (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Bookshop-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Bookshop-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-Bookshop' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Bookshop' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-Bookshop') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Accounts Department', '0', 'OFFICE', 'Finance and accounts, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Accounts Department');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Accounts Department');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Accounts (12)' AS name, 'LIGHTING' AS category, 240 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Accounts (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Accounts-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Accounts-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computers-Accounts (8)' AS name, 'IT_LOAD' AS category, 1600 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Accounts (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computers-Accounts (8)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Unimart', '0', 'COMMON', 'Shop, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Unimart');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Unimart');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Unimart (20)' AS name, 'LIGHTING' AS category, 400 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'AC-Unimart-1' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Unimart-2' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Unimart (4)' AS name, 'IT_LOAD' AS category, 20 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fridges-Unimart (4)' AS name, 'REFRIGERATION' AS category, 800 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Bike Parking', '0', 'COMMON', 'Bicycle and motorbike parking, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Bike Parking');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Bike Parking');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Bike parking (12)' AS name, 'LIGHTING' AS category, 240 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Bike parking (4)' AS name, 'IT_LOAD' AS category, 20 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:00', '21:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-Bike parking (12)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Gymnasium', '0', 'COMMON', 'Gym for students, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Gymnasium');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Gymnasium');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Gym (16)' AS name, 'LIGHTING' AS category, 320 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Gym (8)' AS name, 'FAN' AS category, 600 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Gym-1' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Gym-2' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Gym-3' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Gym-4' AS name, 'HVAC' AS category, 2400 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Treadmills-Gym (6)' AS name, 'OTHER' AS category, 4500 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV-Gym' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Gym (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '15:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Treadmills-Gym (6)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV-Gym') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Indoor Games Room', '0', 'COMMON', 'Indoor games room, Ground floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Indoor Games Room');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Indoor Games Room');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Games (12)' AS name, 'LIGHTING' AS category, 240 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Games (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Games-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Games-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV-Games' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Games (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '10:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV-Games') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Ground floor corridor', '0', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Ground floor corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Ground floor corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F0 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F0 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F0-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F0-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F0 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F0-1', 'TV 44-inch-F0-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 1: 20 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 1', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 1);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 1);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 1', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 103', '1', 'OFFICE', 'Controller of Examinations', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 103');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 103');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-103 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-103 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-103-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-103-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-103' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-103' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-103' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-103' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-103', 'Projector-103', 'Smart board-103') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 104', '1', 'OFFICE', 'Controller of Examinations', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 104');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 104');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-104 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-104 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-104-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-104-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-104' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-104' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-104' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-104' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-104', 'Projector-104', 'Smart board-104') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 105', '1', 'OFFICE', 'Controller of Examinations', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 105');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 105');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-105 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-105 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-105-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-105-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-105' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-105' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-105' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-105' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-105', 'Projector-105', 'Smart board-105') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 106', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 106');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 106');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-106 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-106 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-106-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-106-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-106' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-106' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-106' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-106' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-106', 'Projector-106', 'Smart board-106') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 107', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 107');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 107');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-107 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-107 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-107-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-107-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-107' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-107' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-107' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-107' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-107', 'Projector-107', 'Smart board-107') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 108', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 108');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 108');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-108 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-108 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-108-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-108-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-108' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-108' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-108' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-108' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-108', 'Projector-108', 'Smart board-108') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 109', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 109');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 109');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-109 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-109 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-109-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-109-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-109' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-109' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-109' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-109' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-109', 'Projector-109', 'Smart board-109') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 110', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 110');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 110');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-110 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-110 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-110-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-110-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-110' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-110' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-110' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-110' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-110', 'Projector-110', 'Smart board-110') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 112', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 112');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 112');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-112 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-112 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-112-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-112-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-112' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-112' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-112' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-112' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-112', 'Projector-112', 'Smart board-112') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 113', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 113');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 113');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-113 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-113 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-113-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-113-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-113' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-113' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-113' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-113' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-113', 'Projector-113', 'Smart board-113') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 114', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 114');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 114');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-114 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-114 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-114-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-114-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-114' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-114' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-114' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-114' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-114', 'Projector-114', 'Smart board-114') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 115', '1', 'OFFICE', 'Office of the Registrar', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 115');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 115');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-115 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-115 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-115-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-115-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-115' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-115' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-115' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-115' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-115', 'Projector-115', 'Smart board-115') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 116', '1', 'OFFICE', 'Office of Strategic Communication', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 116');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 116');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-116 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-116 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-116-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-116-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-116' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-116' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-116' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-116' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-116', 'Projector-116', 'Smart board-116') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 117', '1', 'OFFICE', 'Office of Strategic Communication', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 117');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 117');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-117 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-117 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-117-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-117-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-117' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-117' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-117' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-117' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-117', 'Projector-117', 'Smart board-117') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 121', '1', 'OFFICE', 'Career Counselling and Student Affairs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 121');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 121');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-121 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-121 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-121-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-121-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-121' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-121' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-121' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-121' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-121', 'Projector-121', 'Smart board-121') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 122', '1', 'OFFICE', 'Counselling Centre', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 122');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 122');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-122 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-122 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-122-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-122-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-122' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-122' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-122' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-122' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-122', 'Projector-122', 'Smart board-122') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 123', '1', 'OFFICE', 'Office of Strategic Communication', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 123');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 123');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-123 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-123 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-123-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-123-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-123' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-123' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-123' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-123' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-123', 'Projector-123', 'Smart board-123') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Admission Office', '1', 'OFFICE', 'Admission office, 1st floor (assumed)', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Admission Office');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Admission Office');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Admission (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Admission (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Admission-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Admission-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-Admission' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Admission' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-Admission' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-Admission' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-Admission', 'Projector-Admission', 'Smart board-Admission') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Coffee Shop', '1', 'COMMON', 'Coffee shop, 1st floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Coffee Shop');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Coffee Shop');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Coffee (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-Coffee (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Coffee-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Coffee-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Coffee' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Coffee machine' AS name, 'KITCHEN' AS category, 800 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Coffee machine') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 1 corridor', '1', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 1 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 1 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F1 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F1 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F1-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F1-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F1 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F1-1', 'TV 44-inch-F1-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 2: 21 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 2', 2 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 2);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 2);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 2', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 201', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 201');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 201');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-201 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-201 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-201-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-201-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-201' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-201' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-201' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-201' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-201', 'Projector-201', 'Smart board-201') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 202', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 202');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 202');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-202 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-202 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-202-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-202-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-202' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-202' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-202' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-202' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-202', 'Projector-202', 'Smart board-202') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 203', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 203');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 203');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-203 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-203 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-203-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-203-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-203' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-203' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-203' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-203' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-203', 'Projector-203', 'Smart board-203') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 204', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 204');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 204');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-204 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-204 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-204-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-204-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-204' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-204' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-204' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-204' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-204', 'Projector-204', 'Smart board-204') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 205', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 205');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 205');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-205 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-205 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-205-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-205-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-205' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-205' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-205' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-205' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-205', 'Projector-205', 'Smart board-205') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 206', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 206');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 206');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-206 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-206 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-206-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-206-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-206' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-206' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-206' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-206' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-206', 'Projector-206', 'Smart board-206') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 207', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 207');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 207');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-207 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-207 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-207-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-207-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-207' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-207' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-207' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-207' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '12:31', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-207', 'Projector-207', 'Smart board-207') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 208', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 208');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 208');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-208 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-208 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-208-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-208-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-208' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-208' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-208' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-208' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-208', 'Projector-208', 'Smart board-208') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 209', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 209');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 209');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-209 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-209 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-209-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-209-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-209' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-209' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-209' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-209' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-209', 'Projector-209', 'Smart board-209') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 210', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 210');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 210');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-210 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-210 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-210-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-210-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-210' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-210' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-210' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-210' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-210', 'Projector-210', 'Smart board-210') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 211', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 211');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 211');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-211 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-211 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-211-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-211-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-211' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-211' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-211' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-211' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-211', 'Projector-211', 'Smart board-211') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 222', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 222');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 222');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-222 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-222 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-222-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-222-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-222' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-222' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-222' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-222' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '12:31', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-222', 'Projector-222', 'Smart board-222') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 223', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 223');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 223');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-223 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-223 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-223-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-223-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-223' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-223' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-223' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-223' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '09:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-223', 'Projector-223', 'Smart board-223') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 224', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 224');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 224');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-224 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-224 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-224-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-224-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-224' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-224' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-224' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-224' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-224', 'Projector-224', 'Smart board-224') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 225', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 225');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 225');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-225 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-225 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-225-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-225-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-225' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-225' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-225' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-225' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-225', 'Projector-225', 'Smart board-225') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 226', '2', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 226');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 226');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-226 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-226 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-226-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-226-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-226' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-226' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-226' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-226' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-226 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '12:31', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-226', 'Projector-226', 'Smart board-226', 'PCs-226 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 227', '2', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 227');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 227');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-227 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-227 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-227-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-227-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-227' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-227' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-227' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-227' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-227 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 228', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 228');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 228');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-228 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-228 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-228-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-228-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-228' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-228' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-228' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-228' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '13:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-228', 'Projector-228', 'Smart board-228') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 229', '2', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 229');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 229');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-229 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-229 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-229-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-229-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-229' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-229' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-229' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-229' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-229', 'Projector-229', 'Smart board-229') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Study Room 232', '2', 'OFFICE', 'Study room, 2nd floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Study Room 232');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Study Room 232');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-232 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-232 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-232-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-232-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-232' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-232' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-232' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-232' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '17:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-232', 'Projector-232', 'Smart board-232') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 2 corridor', '2', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 2 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 2 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F2 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F2 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F2-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F2-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F2 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F2-1', 'TV 44-inch-F2-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 3: 23 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 3', 3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 3);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 3);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 3', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Lab 4', '3', 'LAB', 'Computer lab', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Lab 4');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Lab 4');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Fans-Lab4 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Lab4-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-Lab4' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Lab4' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-Lab4' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-Lab4' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-Lab4', 'Projector-Lab4', 'Smart board-Lab4') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Faculty Office', '3', 'OFFICE', 'Faculty office', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Faculty Office');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Faculty Office');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Fans-Faculty (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-Faculty-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-Faculty' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Faculty' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-Faculty' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-Faculty' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-Faculty', 'Projector-Faculty', 'Smart board-Faculty') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 301', '3', 'CLASSROOM', 'Classroom', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 301');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 301');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Fans-301 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-301-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-301' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-301' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-301' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-301' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-301', 'Projector-301', 'Smart board-301') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 302', '3', 'CLASSROOM', 'Classroom', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 302');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 302');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Fans-302 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-302-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-302' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-302' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-302' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-302' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-302', 'Projector-302', 'Smart board-302') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 303', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 303');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 303');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-303 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-303 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-303-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-303-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-303' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-303' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-303' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-303' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-303', 'Projector-303', 'Smart board-303') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 304', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 304');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 304');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-304 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-304 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-304-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-304-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-304' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-304' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-304' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-304' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-304', 'Projector-304', 'Smart board-304') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 305', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 305');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 305');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-305 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-305 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-305-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-305-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-305' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-305' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-305' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-305' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-305', 'Projector-305', 'Smart board-305') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 306', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 306');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 306');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-306 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-306 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-306-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-306-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-306' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-306' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-306' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-306' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-306', 'Projector-306', 'Smart board-306') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 307', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 307');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 307');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-307 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-307 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-307-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-307-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-307' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-307' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-307' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-307' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-307', 'Projector-307', 'Smart board-307') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 308', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 308');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 308');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-308 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-308 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-308-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-308-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-308' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-308' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-308' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-308' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-308', 'Projector-308', 'Smart board-308') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 309', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 309');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 309');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-309 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-309 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-309-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-309-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-309' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-309' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-309' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-309' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-309', 'Projector-309', 'Smart board-309') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 322', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 322');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 322');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-322 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-322 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-322-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-322-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-322' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-322' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-322' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-322' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-322', 'Projector-322', 'Smart board-322') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 323', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 323');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 323');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-323 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-323 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-323-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-323-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-323' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-323' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-323' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-323' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-323', 'Projector-323', 'Smart board-323') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 324', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 324');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 324');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-324 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-324 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-324-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-324-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-324' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-324' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-324' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-324' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-324', 'Projector-324', 'Smart board-324') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 325', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 325');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 325');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-325 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-325 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-325-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-325-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-325' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-325' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-325' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-325' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-325', 'Projector-325', 'Smart board-325') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 326', '3', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 326');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 326');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-326 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-326 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-326-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-326-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-326' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-326' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-326' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-326' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-326 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-326', 'Projector-326', 'Smart board-326', 'PCs-326 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 327', '3', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 327');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 327');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-327 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-327 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-327-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-327-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-327' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-327' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-327' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-327' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-327 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-327', 'Projector-327', 'Smart board-327', 'PCs-327 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 328', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 328');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 328');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-328 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-328 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-328-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-328-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-328' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-328' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-328' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-328' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-328', 'Projector-328', 'Smart board-328') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 329', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 329');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 329');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-329 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-329 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-329-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-329-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-329' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-329' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-329' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-329' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-329', 'Projector-329', 'Smart board-329') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 330', '3', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 330');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 330');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-330 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-330 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-330-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-330-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-330' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-330' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-330' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-330' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-330', 'Projector-330', 'Smart board-330') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Study Room 332', '3', 'OFFICE', 'Study room, 3rd floor', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Study Room 332');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Study Room 332');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-332 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-332 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-332-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-332-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-332' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-332' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-332' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-332' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-332', 'Projector-332', 'Smart board-332') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 337', '3', 'OFFICE', 'Quality assurance cell (IQAC)', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 337');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 337');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-337 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-337 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-337-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-337-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-337' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-337' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-337' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-337' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-337', 'Projector-337', 'Smart board-337') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 3 corridor', '3', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 3 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 3 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F3 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F3 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F3-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F3-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F3 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F3-1', 'TV 44-inch-F3-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 4: 23 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 4', 4 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 4);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 4);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 4', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 401', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 401');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 401');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-401 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-401 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-401-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-401-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-401' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-401' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-401' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-401' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-401', 'Projector-401', 'Smart board-401') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 402', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 402');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 402');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-402 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-402 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-402-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-402-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-402' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-402' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-402' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-402' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-402', 'Projector-402', 'Smart board-402') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 403', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 403');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 403');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-403 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-403 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-403-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-403-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-403' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-403' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-403' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-403' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-403', 'Projector-403', 'Smart board-403') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 404', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 404');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 404');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-404 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-404 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-404-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-404-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-404' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-404' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-404' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-404' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-404', 'Projector-404', 'Smart board-404') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 405', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 405');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 405');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-405 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-405 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-405-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-405-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-405' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-405' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-405' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-405' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-405', 'Projector-405', 'Smart board-405') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 406', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 406');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 406');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-406 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-406 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-406-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-406-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-406' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-406' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-406' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-406' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-406', 'Projector-406', 'Smart board-406') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 407', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 407');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 407');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-407 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-407 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-407-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-407-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-407' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-407' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-407' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-407' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-407', 'Projector-407', 'Smart board-407') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 408', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 408');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 408');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-408 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-408 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-408-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-408-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-408' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-408' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-408' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-408' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-408', 'Projector-408', 'Smart board-408') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 409', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 409');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 409');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-409 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-409 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-409-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-409-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-409' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-409' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-409' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-409' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-409', 'Projector-409', 'Smart board-409') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 410', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 410');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 410');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-410 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-410 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-410-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-410-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-410' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-410' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-410' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-410' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-410', 'Projector-410', 'Smart board-410') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 411', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 411');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 411');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-411 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-411 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-411-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-411-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-411' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-411' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-411' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-411' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-411', 'Projector-411', 'Smart board-411') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 422', '4', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 422');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 422');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-422 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-422 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-422-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-422-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-422' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-422' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-422' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-422' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-422 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-422', 'Projector-422', 'Smart board-422', 'PCs-422 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 423', '4', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 423');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 423');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-423 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-423 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-423-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-423-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-423' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-423' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-423' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-423' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-423 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-423', 'Projector-423', 'Smart board-423', 'PCs-423 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 424', '4', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 424');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 424');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-424 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-424 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-424-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-424-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-424' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-424' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-424' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-424' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-424 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-424', 'Projector-424', 'Smart board-424', 'PCs-424 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 425', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 425');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 425');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-425 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-425 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-425-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-425-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-425' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-425' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-425' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-425' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '15:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-425', 'Projector-425', 'Smart board-425') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 426', '4', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 426');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 426');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-426 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-426 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-426-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-426-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-426' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-426' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-426' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-426' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-426 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-426', 'Projector-426', 'Smart board-426', 'PCs-426 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 427', '4', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 427');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 427');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-427 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-427 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-427-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-427-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-427' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-427' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-427' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-427' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-427 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-427', 'Projector-427', 'Smart board-427', 'PCs-427 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 428', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 428');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 428');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-428 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-428 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-428-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-428-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-428' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-428' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-428' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-428' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-428', 'Projector-428', 'Smart board-428') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 429', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 429');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 429');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-429 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-429 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-429-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-429-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-429' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-429' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-429' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-429' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 431', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 431');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 431');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-431 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-431 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-431-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-431-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-431' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-431' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-431' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-431' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '09:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-431', 'Projector-431', 'Smart board-431') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 432', '4', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 432');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 432');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-432 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-432 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-432-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-432-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-432' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-432' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-432' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-432' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-432', 'Projector-432', 'Smart board-432') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 430', '4', 'OFFICE', 'Quality assurance cell (IQAC)', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 430');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 430');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-430 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-430 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-430-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-430-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-430' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-430' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-430' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-430' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-430', 'Projector-430', 'Smart board-430') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 4 corridor', '4', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 4 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 4 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F4 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F4 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F4-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F4-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F4 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F4-1', 'TV 44-inch-F4-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 5: 22 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 5', 5 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 5);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 5);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 5', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 501', '5', 'LAB', 'Electrical circuit lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 501');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 501');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-501 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-501 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-501-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-501-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-501' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-501' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-501' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-501' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-501 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-501', 'Projector-501', 'Smart board-501', 'PCs-501 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 502', '5', 'LAB', 'Electrical machines lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 502');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 502');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-502 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-502 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-502-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-502-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-502' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-502' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-502' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-502' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-502 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 503', '5', 'LAB', 'Communication lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 503');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 503');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-503 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-503 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-503-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-503-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-503' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-503' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-503' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-503' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-503 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-503', 'Projector-503', 'Smart board-503', 'PCs-503 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 504', '5', 'LAB', 'Electrical circuit lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 504');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 504');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-504 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-504 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-504-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-504-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-504' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-504' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-504' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-504' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-504 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-504', 'Projector-504', 'Smart board-504', 'PCs-504 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 505', '5', 'LAB', 'Electrical circuit lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 505');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 505');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-505 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-505 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-505-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-505-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-505' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-505' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-505' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-505' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-505 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-505', 'Projector-505', 'Smart board-505', 'PCs-505 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 508', '5', 'LAB', 'Digital electronics lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 508');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 508');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-508 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-508 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-508-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-508-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-508' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-508' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-508' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-508' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-508 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-508', 'Projector-508', 'Smart board-508', 'PCs-508 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 509', '5', 'LAB', 'Physics and chemistry lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 509');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 509');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-509 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-509 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-509-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-509-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-509' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-509' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-509' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-509' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-509 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-509', 'Projector-509', 'Smart board-509', 'PCs-509 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 510', '5', 'LAB', 'Physics lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 510');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 510');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-510 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-510 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-510-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-510-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-510' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-510' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-510' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-510' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-510 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-510', 'Projector-510', 'Smart board-510', 'PCs-510 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 511', '5', 'LAB', 'Digital electronics lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 511');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 511');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-511 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-511 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-511-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-511-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-511' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-511' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-511' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-511' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-511 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-511', 'Projector-511', 'Smart board-511', 'PCs-511 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 522', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 522');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 522');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-522 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-522 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-522-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-522-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-522' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-522' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-522' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-522' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-522 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-522', 'Projector-522', 'Smart board-522', 'PCs-522 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 523', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 523');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 523');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-523 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-523 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-523-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-523-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-523' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-523' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-523' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-523' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-523 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-523', 'Projector-523', 'Smart board-523', 'PCs-523 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 524', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 524');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 524');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-524 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-524 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-524-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-524-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-524' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-524' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-524' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-524' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-524 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-524', 'Projector-524', 'Smart board-524', 'PCs-524 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 528', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 528');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 528');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-528 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-528 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-528-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-528-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-528' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-528' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-528' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-528' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-528 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-528', 'Projector-528', 'Smart board-528', 'PCs-528 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 529', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 529');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 529');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-529 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-529 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-529-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-529-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-529' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-529' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-529' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-529' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-529 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-529', 'Projector-529', 'Smart board-529', 'PCs-529 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 530', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 530');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 530');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-530 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-530 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-530-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-530-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-530' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-530' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-530' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-530' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-530 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-530', 'Projector-530', 'Smart board-530', 'PCs-530 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 531', '5', 'LAB', 'Embedded systems lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 531');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 531');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-531 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-531 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-531-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-531-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-531' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-531' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-531' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-531' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-531 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '11:11', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-531', 'Projector-531', 'Smart board-531', 'PCs-531 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 532', '5', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 532');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 532');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-532 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-532 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-532-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-532-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-532' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-532' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-532' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-532' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-532 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:40' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-532', 'Projector-532', 'Smart board-532', 'PCs-532 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 518', '5', 'OFFICE', 'Center for IT Services', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 518');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 518');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-518 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-518 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-518-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-518-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-518' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-518' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-518' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-518' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-518', 'Projector-518', 'Smart board-518') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 525', '5', 'OFFICE', 'Center for IT Services', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 525');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 525');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-525 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-525 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-525-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-525-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-525' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-525' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-525' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-525' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-525', 'Projector-525', 'Smart board-525') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 527', '5', 'OFFICE', 'Center for IT Services', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 527');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 527');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-527 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-527 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-527-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-527-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-527' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-527' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-527' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-527' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-527', 'Projector-527', 'Smart board-527') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 537', '5', 'OFFICE', 'Center for IT Services', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 537');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 537');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-537 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-537 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-537-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-537-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-537' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-537' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-537' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-537' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-537', 'Projector-537', 'Smart board-537') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 5 corridor', '5', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 5 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 5 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F5 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F5 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F5-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F5-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F5 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F5-1', 'TV 44-inch-F5-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 6: 11 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 6', 6 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 6);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 6);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 6', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 601', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 601');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 601');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-601 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-601 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-601-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-601-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-601' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-601' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-601' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-601' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-601', 'Projector-601', 'Smart board-601') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 602', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 602');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 602');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-602 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-602 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-602-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-602-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-602' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-602' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-602' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-602' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-602', 'Projector-602', 'Smart board-602') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 603', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 603');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 603');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-603 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-603 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-603-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-603-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-603' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-603' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-603' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-603' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-603', 'Projector-603', 'Smart board-603') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 604', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 604');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 604');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-604 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-604 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-604-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-604-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-604' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-604' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-604' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-604' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-604', 'Projector-604', 'Smart board-604') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 605', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 605');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 605');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-605 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-605 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-605-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-605-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-605' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-605' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-605' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-605' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-605', 'Projector-605', 'Smart board-605') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 626', '6', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 626');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 626');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-626 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-626 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-626-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-626-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-626' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-626' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-626' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-626' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-626 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-626', 'Projector-626', 'Smart board-626', 'PCs-626 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 630', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 630');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 630');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-630 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-630 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-630-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-630-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-630' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-630' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-630' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-630' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '11:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-630', 'Projector-630', 'Smart board-630') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 631', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 631');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 631');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-631 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-631 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-631-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-631-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-631' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-631' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-631' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-631' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '11:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-631', 'Projector-631', 'Smart board-631') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 632', '6', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 632');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 632');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-632 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-632 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-632-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-632-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-632' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-632' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-632' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-632' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '12:31', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-632', 'Projector-632', 'Smart board-632') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 612', '6', 'OFFICE', 'International office (CIAC)', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 612');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 612');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-612 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-612 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-612-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-612-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-612' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-612' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-612' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-612' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-612', 'Projector-612', 'Smart board-612') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 6 corridor', '6', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 6 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 6 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F6 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F6 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F6-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F6-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F6 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F6-1', 'TV 44-inch-F6-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 7: 17 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 7', 7 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 7);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 7);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 7', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 704', '7', 'LAB', 'Physics lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 704');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 704');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-704 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-704 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-704-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-704-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-704' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-704' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-704' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-704' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-704 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '11:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-704', 'Projector-704', 'Smart board-704', 'PCs-704 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 706', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 706');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 706');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-706 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-706 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-706-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-706-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-706' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-706' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-706' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-706' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 707', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 707');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 707');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-707 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-707 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-707-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-707-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-707' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-707' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-707' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-707' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 708', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 708');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 708');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-708 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-708 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-708-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-708-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-708' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-708' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-708' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-708' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-708', 'Projector-708', 'Smart board-708') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 711', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 711');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 711');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-711 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-711 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-711-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-711-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-711' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-711' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-711' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-711' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:51', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-711', 'Projector-711', 'Smart board-711') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 722', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 722');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 722');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-722 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-722 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-722-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-722-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-722' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-722' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-722' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-722' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-722', 'Projector-722', 'Smart board-722') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 723', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 723');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 723');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-723 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-723 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-723-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-723-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-723' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-723' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-723' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-723' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-723', 'Projector-723', 'Smart board-723') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 724', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 724');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 724');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-724 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-724 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-724-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-724-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-724' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-724' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-724' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-724' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-724', 'Projector-724', 'Smart board-724') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 725', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 725');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 725');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-725 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-725 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-725-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-725-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-725' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-725' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-725' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-725' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '15:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-725', 'Projector-725', 'Smart board-725') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 726', '7', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 726');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 726');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-726 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-726 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-726-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-726-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-726' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-726' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-726' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-726' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-726 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-726', 'Projector-726', 'Smart board-726', 'PCs-726 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 727', '7', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 727');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 727');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-727 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-727 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-727-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-727-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-727' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-727' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-727' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-727' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-727 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-727', 'Projector-727', 'Smart board-727', 'PCs-727 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 728', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 728');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 728');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-728 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-728 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-728-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-728-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-728' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-728' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-728' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-728' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-728', 'Projector-728', 'Smart board-728') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 729', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 729');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 729');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-729 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-729 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-729-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-729-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-729' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-729' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-729' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-729' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 730', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 730');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 730');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-730 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-730 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-730-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-730-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-730' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-730' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-730' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-730' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '12:31', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-730', 'Projector-730', 'Smart board-730') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 731', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 731');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 731');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-731 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-731 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-731-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-731-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-731' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-731' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-731' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-731' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 732', '7', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 732');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 732');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-732 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-732 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-732-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-732-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-732' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-732' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-732' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-732' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 7 corridor', '7', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 7 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 7 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F7 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F7 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F7-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F7-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F7 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F7-1', 'TV 44-inch-F7-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 8: 9 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 8', 8 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 8);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 8);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 8', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 801', '8', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 801');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 801');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-801 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-801 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-801-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-801-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-801' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-801' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-801' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-801' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-801', 'Projector-801', 'Smart board-801') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 802', '8', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 802');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 802');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-802 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-802 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-802-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-802-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-802' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-802' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-802' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-802' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '11:10' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-802', 'Projector-802', 'Smart board-802') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 803', '8', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 803');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 803');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-803 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-803 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-803-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-803-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-803' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-803' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-803' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-803' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '13:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-803', 'Projector-803', 'Smart board-803') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 804', '8', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 804');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 804');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-804 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-804 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-804-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-804-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-804' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-804' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-804' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-804' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '09:50' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-804', 'Projector-804', 'Smart board-804') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 806', '8', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 806');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 806');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-806 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-806 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-806-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-806-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-806' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-806' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-806' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-806' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '12:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-806', 'Projector-806', 'Smart board-806') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 825', '8', 'LAB', 'Digital electronics lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 825');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 825');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-825 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-825 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-825-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-825-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-825' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-825' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-825' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-825' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-825 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 826', '8', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 826');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 826');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-826 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-826 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-826-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-826-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-826' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-826' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-826' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-826' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-826 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-826', 'Projector-826', 'Smart board-826', 'PCs-826 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 827', '8', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 827');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 827');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-827 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-827 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-827-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-827-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-827' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-827' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-827' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-827' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-827 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '14:00', '16:30' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-827', 'Projector-827', 'Smart board-827', 'PCs-827 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 8 corridor', '8', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 8 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 8 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F8 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F8 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F8-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F8-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F8 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F8-1', 'TV 44-inch-F8-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 9: 4 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 9', 9 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 9);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 9);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 9', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 901', '9', 'CLASSROOM', 'Classroom, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 901');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 901');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-901 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-901 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-901-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-901-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-901' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-901' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-901' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-901' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 926', '9', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 926');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 926');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-926 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-926 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-926-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-926-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-926' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-926' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-926' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-926' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-926 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:30', '11:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-926', 'Projector-926', 'Smart board-926', 'PCs-926 (36)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 927', '9', 'LAB', 'Computer lab, from the published class routine', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 927');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 927');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-927 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-927 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-927-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-927-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-927' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-927' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-927' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-927' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'PCs-927 (36)' AS name, 'IT_LOAD' AS category, 7200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 9 corridor', '9', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 9 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 9 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F9 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F9 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F9-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F9-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F9 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F9-1', 'TV 44-inch-F9-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 10: 2 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 10', 10 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 10);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 10);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 10', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Room 1001', '10', 'OFFICE', 'Institute of Islamic Banking, Finance and Economics', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Room 1001');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Room 1001');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-1001 (6)' AS name, 'LIGHTING' AS category, 120 AS watt, NULL AS setpoint, 0 AS critical, 'ON' AS state
  UNION ALL SELECT 'Fans-1001 (6)' AS name, 'FAN' AS category, 450 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-1001-1' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'AC-1001-2' AS name, 'HVAC' AS category, 1800 AS watt, 24.0 AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Computer-1001' AS name, 'IT_LOAD' AS category, 200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-1001' AS name, 'IT_LOAD' AS category, 5 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'Projector-1001' AS name, 'IT_LOAD' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Smart board-1001' AS name, 'IT_LOAD' AS category, 150 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '09:00', '17:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Computer-1001', 'Projector-1001', 'Smart board-1001') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 10 corridor', '10', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 10 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 10 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F10 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F10 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F10-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F10-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F10 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F10-1', 'TV 44-inch-F10-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Floor 11: 1 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Floor 11', 11 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 11);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 11);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Floor 11', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Floor 11 corridor', '11', 'COMMON', 'Corridor and lobby: shared lights, CC cameras and two 44-inch TVs', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Floor 11 corridor');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Floor 11 corridor');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Corridor lights-F11 (24)' AS name, 'LIGHTING' AS category, 480 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-F11 (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
  UNION ALL SELECT 'TV 44-inch-F11-1' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-F11-2' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:30', '20:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Corridor lights-F11 (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '08:00', '18:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-F11-1', 'TV 44-inch-F11-2') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

-- Campus grounds: 8 rooms and areas
INSERT INTO floors (site_id, label, sort_order) SELECT @site, 'Campus grounds', 20 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM floors WHERE site_id = @site AND sort_order = 20);
SET @floor := (SELECT MIN(id) FROM floors WHERE site_id = @site AND sort_order = 20);
INSERT INTO units (floor_id, site_id, name, type) SELECT @floor, @site, 'Campus grounds', 'OTHER' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM units WHERE floor_id = @floor);
SET @unit := (SELECT MIN(id) FROM units WHERE floor_id = @floor);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Playground', 'Campus grounds', 'COMMON', 'The field in front of the building, 700 x 300 ft, with lampposts around it', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Playground');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Playground');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Field lampposts (24)' AS name, 'LIGHTING' AS category, 2400 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Playground (6)' AS name, 'IT_LOAD' AS category, 30 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', '23:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Field lampposts (24)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Campus Road', 'Campus grounds', 'COMMON', 'Campus road and walkways', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Campus Road');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Campus Road');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Road lampposts (20)' AS name, 'LIGHTING' AS category, 1200 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Road (8)' AS name, 'IT_LOAD' AS category, 40 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Road lampposts (20)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Main Gate Guard Post', 'Campus grounds', 'COMMON', 'Guard post', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Main Gate Guard Post');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Main Gate Guard Post');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Main Gate guard post' AS name, 'LIGHTING' AS category, 40 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Fan-Main Gate guard post' AS name, 'FAN' AS category, 75 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Main Gate guard post (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-Main Gate guard post') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'East Guard Post', 'Campus grounds', 'COMMON', 'Guard post', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'East Guard Post');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'East Guard Post');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-East guard post' AS name, 'LIGHTING' AS category, 40 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Fan-East guard post' AS name, 'FAN' AS category, 75 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-East guard post (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-East guard post') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'West Guard Post', 'Campus grounds', 'COMMON', 'Guard post', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'West Guard Post');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'West Guard Post');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-West guard post' AS name, 'LIGHTING' AS category, 40 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Fan-West guard post' AS name, 'FAN' AS category, 75 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-West guard post (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-West guard post') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Rear Guard Post', 'Campus grounds', 'COMMON', 'Guard post', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Rear Guard Post');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Rear Guard Post');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Rear guard post' AS name, 'LIGHTING' AS category, 40 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Fan-Rear guard post' AS name, 'FAN' AS category, 75 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Rear guard post (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-Rear guard post') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Shuttle and Bus Parking', 'Campus grounds', 'COMMON', 'Parking for the university shuttle and route buses', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Shuttle and Bus Parking');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Shuttle and Bus Parking');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lampposts-Bus parking (8)' AS name, 'LIGHTING' AS category, 800 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Bus parking (4)' AS name, 'IT_LOAD' AS category, 20 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', 'DAWN' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lampposts-Bus parking (8)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) SELECT @site, @unit, 'Shuttle Waiting Area', 'Campus grounds', 'COMMON', 'Waiting area for the university shuttle', MD5(CONCAT(UUID(), RAND(), NOW(6))) FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM zones WHERE site_id = @site AND name = 'Shuttle Waiting Area');
SET @zone := (SELECT id FROM zones WHERE site_id = @site AND name = 'Shuttle Waiting Area');
INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, priority, safety_critical, state)
SELECT @zone, n.name, n.category, n.watt, 'TYPICAL', n.setpoint, IF(n.critical, 'HIGH', 'LOW'), n.critical, n.state FROM (
  SELECT 'Lights-Shuttle (8)' AS name, 'LIGHTING' AS category, 160 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'Fans-Shuttle (4)' AS name, 'FAN' AS category, 300 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'TV 44-inch-Shuttle' AS name, 'ENTERTAINMENT' AS category, 80 AS watt, NULL AS setpoint, 0 AS critical, 'OFF' AS state
  UNION ALL SELECT 'CC camera-Shuttle (2)' AS name, 'IT_LOAD' AS category, 10 AS watt, NULL AS setpoint, 1 AS critical, 'ON' AS state
) n WHERE NOT EXISTS (SELECT 1 FROM devices d WHERE d.zone_id = @zone AND d.name = n.name);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', 'DUSK', '21:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('Lights-Shuttle (8)') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);
INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT d.id, 'SAT,SUN,MON,TUE,WED', '07:00', '19:00' FROM devices d WHERE d.zone_id = @zone AND d.name IN ('TV 44-inch-Shuttle') AND NOT EXISTS (SELECT 1 FROM device_schedules s WHERE s.device_id = d.id);

COMMIT;
