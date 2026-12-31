-- EcoSync demo data (SCRUM-7). Run after schema.sql, on an empty database.
-- Contents: 1 Super Admin, the local UIU account (owner of the UIU campus Space), the UIU campus site with 3 floors and their units, 4 UIU zones and
-- an EV bay, 13 devices, 15 settings, 12 rules, 3 scenarios and the simulation clock.

SET NAMES utf8mb4;
START TRANSACTION;

-- The first Super Admin comes from this file (FR-01). The hash is the output of
-- PHP password_hash() for the demo password in README.md. Local demo only:
-- change it with  php database/set_password.php superadmin@ecosync.local
INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES
('EcoSync Super Admin', 'superadmin@ecosync.local', '$2y$10$hdolH.1LE982S2f7FluWQeSvWsEsbndzEMMN1z1C0fYwr25SxCyvC', 'SUPER_ADMIN', 1, 'ACTIVE');

-- CR-002: the UIU account, an ordinary User that owns the UIU campus Space (site 1) and so runs the building:
-- the simulation clock, rules, sensor keys and the savings run. LOCAL DEMO ONLY, with the same documented demo
-- password as above (README.md). On the live server the UIU account signs up like anyone else and
-- bin/assign-space-owner.php makes it the owner; this row is never uploaded there.
INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES
('UIU Building', 'uiu@ecosync.local', '$2y$10$hdolH.1LE982S2f7FluWQeSvWsEsbndzEMMN1z1C0fYwr25SxCyvC', 'USER', NULL, 'ACTIVE');

-- SCRUM-110: the UIU floor is the first site, so it is the default one. CR-002: it belongs to the UIU account. One unit per floor,
-- named like the floor, the same as migration 012 makes on an existing database.
-- CR-003: the pilot floor has 30 kW of panels, a 15 kWh battery and at most 6 kW from the grid in the peak hours.
INSERT INTO sites (id, name, type, created_by, solar_kw, battery_kwh, peak_grid_limit_kw) VALUES
(1, 'UIU campus', 'CAMPUS', (SELECT id FROM users WHERE email = 'uiu@ecosync.local'), 30.00, 15.00, 6.00);

INSERT INTO floors (id, site_id, label, sort_order) VALUES
(1, 1, 'Floor 0', 0),
(2, 1, 'Floor 3', 3),
(3, 1, 'Floor 4', 4);

INSERT INTO units (id, floor_id, site_id, name, type) VALUES
(1, 1, 1, 'Floor 0', 'OTHER'),
(2, 2, 1, 'Floor 3', 'OTHER'),
(3, 3, 1, 'Floor 4', 'OTHER');

-- qr_token is generated on import, so no working QR secret is stored in Git.
INSERT INTO zones (id, site_id, unit_id, name, floor, type, description, qr_token) VALUES
(1, 1, 2, 'Room 301',       '3', 'CLASSROOM', 'Classroom, follows the class routine', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(2, 1, 2, 'Room 302',       '3', 'CLASSROOM', 'Classroom, follows the class routine', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(3, 1, 3, 'Lab 4',          '4', 'LAB',       'Computer lab with 30 PCs and the floor server rack', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(4, 1, 3, 'Faculty Office', '4', 'OFFICE',    'Shared faculty office', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(5, 1, 1, 'Parking EV Bay', '0', 'EV_BAY', 'EV charging bay',  MD5(CONCAT(UUID(), RAND(), NOW(6))));

-- rated_watt is the total for the group (Lights-301 = 12 tubes x 20 W).
-- energy_kwh = rated_watt x active_hours / 1000.
INSERT INTO devices (zone_id, name, category, rated_watt, setpoint_c, priority, safety_critical, state, active_hours, energy_kwh) VALUES
(1, 'AC-301',             'HVAC',     1500, 24.0, 'LOW',  0, 'ON',  4.00,  6.000),
(1, 'Lights-301',         'LIGHTING',  240, NULL, 'LOW',  0, 'ON',  5.00,  1.200),
(1, 'Projector-301',      'IT_LOAD',   300, NULL, 'LOW',  0, 'OFF', 2.00,  0.600),
(2, 'AC-302',             'HVAC',     1500, 24.0, 'LOW',  0, 'OFF', 3.00,  4.500),
(2, 'Lights-302',         'LIGHTING',  240, NULL, 'LOW',  0, 'OFF', 3.00,  0.720),
(3, 'AC-Lab4',            'HVAC',     2000, 24.0, 'HIGH', 0, 'ON',  6.00, 12.000),
(3, 'Lights-Lab4',        'LIGHTING',  360, NULL, 'LOW',  0, 'ON',  6.00,  2.160),
(3, 'PCs-Lab4',           'IT_LOAD',  4500, NULL, 'LOW',  0, 'OFF', 2.00,  9.000),
(3, 'Server Rack',        'IT_LOAD',  1200, NULL, 'HIGH', 1, 'ON', 24.00, 28.800),
(4, 'AC-Faculty',         'HVAC',     1200, 24.0, 'LOW',  0, 'OFF', 2.00,  2.400),
(4, 'Lights-Faculty',     'LIGHTING',  160, NULL, 'LOW',  0, 'ON',  5.00,  0.800),
(4, 'Network Switch',     'IT_LOAD',   150, NULL, 'HIGH', 1, 'ON', 24.00,  3.600),
(5, 'EV-Charger-1',       'EV_CHARGER', 7000, NULL, 'LOW',  0, 'ON',  0.00,  0.000);

INSERT INTO settings (setting_key, setting_value, description) VALUES
('carbon_factor_kg_per_kwh', '0.55',  'kg CO2 per kWh, used for savings'),
('working_hours_start',      '09:00', 'Start of working hours'),
('working_hours_end',        '18:00', 'End of working hours'),
('override_minutes',         '60',    'How long a manual switch beats the rules'),
('working_days',              'MON,TUE,WED,THU,FRI,SAT,SUN', 'Days with working hours; on other days it is after hours all day'),
('after_hours_grace_minutes', '30',    'Minutes an after-hours alert waits for an answer before a marked device is switched off'),
('comfort_hot_c',            '29',    'Comfort: cool an occupied room above this many degrees C (fans, then the AC 2 degrees higher)'),
('comfort_cold_c',           '18',    'Comfort: heat an occupied room below this many degrees C'),
('co2_high_ppm',             '1000',  'CO2 above this many ppm shows a warning: open a window'),
('pm25_high',                '35',    'PM2.5 above this many micrograms per m3 shows a warning'),
('peak_start',               '17:00', 'Start of the grid peak hours (the battery is saved for them)'),
('peak_end',                 '23:00', 'End of the grid peak hours'),
('export_rate_bdt_per_kwh',  '6',     'What the distributor pays or credits per kWh of solar sent to the grid (set it from your agreement)');

-- Prices per place type, from the BERC order (migration 038). Change a price here or in the tariffs table, nowhere else.
INSERT INTO tariffs (place_type, class_code, class_name, flat_bdt, off_peak_bdt, peak_bdt, effective_from, source, note) VALUES
('HOME',            'LT-A', 'Residential',                    8.00,  8.00,  8.00,  '2026-06-01', 'BERC order 2026/22, changed 4 June 2026', 'An average: the slabs run from 5.26 to 17.35, and a home using about 320 kWh a month pays 8.00 per kWh'),
('FLAT',            'LT-A', 'Residential',                    8.00,  8.00,  8.00,  '2026-06-01', 'BERC order 2026/22, changed 4 June 2026', 'An average: the slabs run from 5.26 to 17.35, and a home using about 320 kWh a month pays 8.00 per kWh'),
('SOCIETY',         'MT-1', 'Residential, 11 kV',             12.50, 11.25, 15.62, '2026-06-01', 'BERC order 2026/22', 'A residential building above 80 kW, for what is not on the flats'' own meters'),
('CAMPUS',          'MT-5', 'General (education), 11 kV',     12.58, 11.32, 15.72, '2026-06-01', 'BERC order 2026/22', 'Education above 80 kW. Up to 80 kW it is LT-D1: 9.05 all day'),
('OFFICE_BUILDING', 'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Up to 80 kW. Above it is MT-2: 13.93 flat, 12.54 and 17.41'),
('OFFICE_FLOOR',    'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Up to 80 kW. Above it is MT-2: 13.93 flat, 12.54 and 17.41'),
('OTHER',           'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Shops and services up to 80 kW');

-- The monthly price steps of homes (migration 046), and what the bill adds to the energy charge.
INSERT INTO tariff_slabs (class_code, lifeline, upto_kwh, bdt_per_kwh, source) VALUES
('LT-A', 1, 50, 4.63, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 75, 5.26, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 200, 8.50, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 300, 9.10, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 400, 9.62, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 600, 15.01, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 9999999, 17.35, 'BERC order 2026/22, changed 4 June 2026');

INSERT INTO settings (setting_key, setting_value, description) VALUES
('home_demand_bdt_per_kw', '42', 'Home bill: demand charge per kW of sanctioned load and month'),
('vat_percent',            '5',  'Home bill: VAT on the energy and demand charge');

-- The rules of FR-10, plus rule 5 (SCRUM-77), comfort rules 6 to 8 (SCRUM-90) and the solar and grid rules 9 and 10 (CR-003) and the AC rules for empty rooms. created_by is the Super Admin from this seed.
INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT r.name, r.condition_key, r.action_key, r.priority, r.grace_minutes, 1,
       (SELECT id FROM users WHERE super_admin_flag = 1)
FROM (
    SELECT 'Pause EV chargers at high carbon' AS name, 'CARBON_HIGH' AS condition_key,
           'PAUSE_EV_CHARGERS' AS action_key, 1 AS priority, 0 AS grace_minutes
    UNION ALL SELECT 'Raise AC setpoint at high carbon', 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2, 0
    UNION ALL SELECT 'Lights off in empty zones', 'ZONE_EMPTY', 'LIGHTS_OFF', 3, 30
    UNION ALL SELECT 'Start delayed heavy loads at high solar', 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4, 0
    UNION ALL SELECT 'Lights on when a zone fills', 'ZONE_OCCUPIED', 'LIGHTS_ON_OCCUPIED', 5, 0
    UNION ALL SELECT 'Resume EV chargers when carbon is normal', 'CARBON_NOT_HIGH', 'RESUME_EV_CHARGERS', 6, 0
    UNION ALL SELECT 'Restore AC setpoint when carbon is normal', 'CARBON_NOT_HIGH', 'RESTORE_AC_SETPOINT', 7, 0
    UNION ALL SELECT 'AC on when an occupied room is hot', 'ZONE_OCCUPIED_AND_HOT', 'AC_ON_OCCUPIED', 8, 0
    UNION ALL SELECT 'Keep peak grid use under the limit', 'PEAK_OVER_LIMIT', 'PAUSE_EV_AT_PEAK', 2, 0
    UNION ALL SELECT 'Run EV chargers on surplus solar', 'SOLAR_SURPLUS', 'RUN_ON_SURPLUS_SOLAR', 9, 0
    UNION ALL SELECT 'AC off in empty zones', 'ZONE_EMPTY', 'AC_OFF_EMPTY', 10, 30
    UNION ALL SELECT 'AC back on when a zone fills', 'ZONE_OCCUPIED', 'AC_ON_RETURN', 11, 0
) AS r;

-- The Admins' suggestions for every other place start with the same rules.
INSERT INTO suggested_rules (name, condition_key, action_key, priority, grace_minutes)
SELECT name, condition_key, action_key, priority, grace_minutes FROM rules ORDER BY priority, id;

-- UIU weekday comes first so it keeps id 1. Exam week and holiday: SCRUM-82, picked with
-- POST /api/simulation/control.php {"action":"reset","scenario_id":N}.
INSERT INTO scenarios (name, csv_path) VALUES
('UIU weekday',   'uiu-weekday.csv'),
('UIU exam week', 'uiu-exam-week.csv'),
('UIU holiday',   'uiu-holiday.csv');

-- The simulated clock starts paused at midnight of a fixed demo day, at 1x.
INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
SELECT 1, id, '2026-12-21 00:00:00', 1, 0, NULL FROM scenarios WHERE csv_path = 'uiu-weekday.csv';

-- The second clock is the real time, for every place but UIU (CR-007). The first tick moves it to now.
INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
VALUES (2, NULL, DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00'), 1, 1, NULL);

COMMIT;
