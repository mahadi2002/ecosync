-- EcoSync demo data (SCRUM-7). Run after schema.sql, on an empty database.
-- Contents: 1 Super Admin, 4 UIU zones, 12 devices, 5 settings.

SET NAMES utf8mb4;
START TRANSACTION;

-- The first Super Admin comes from this file (FR-01). The hash is the output of
-- PHP password_hash() for the demo password in README.md. Local demo only:
-- change it with  php database/set_password.php superadmin@ecosync.local
INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES
('EcoSync Super Admin', 'superadmin@ecosync.local', '$2y$10$hdolH.1LE982S2f7FluWQeSvWsEsbndzEMMN1z1C0fYwr25SxCyvC', 'SUPER_ADMIN', 1, 'ACTIVE');

-- qr_token is generated on import, so no working QR secret is stored in Git.
INSERT INTO zones (id, name, floor, type, description, qr_token) VALUES
(1, 'Room 301',       '3', 'CLASSROOM', 'Classroom, follows the class routine', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(2, 'Room 302',       '3', 'CLASSROOM', 'Classroom, follows the class routine', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(3, 'Lab 4',          '4', 'LAB',       'Computer lab with 30 PCs and the floor server rack', MD5(CONCAT(UUID(), RAND(), NOW(6)))),
(4, 'Faculty Office', '4', 'OFFICE',    'Shared faculty office', MD5(CONCAT(UUID(), RAND(), NOW(6))));

-- rated_watt is the total for the group (Lights-301 = 12 tubes x 20 W).
-- energy_kwh = rated_watt x active_hours / 1000.
INSERT INTO devices (zone_id, name, category, rated_watt, priority, safety_critical, state, active_hours, energy_kwh) VALUES
(1, 'AC-301',             'HVAC',     1500, 'LOW',  0, 'ON',  4.00,  6.000),
(1, 'Lights-301',         'LIGHTING',  240, 'LOW',  0, 'ON',  5.00,  1.200),
(1, 'Projector-301',      'IT_LOAD',   300, 'LOW',  0, 'OFF', 2.00,  0.600),
(2, 'AC-302',             'HVAC',     1500, 'LOW',  0, 'OFF', 3.00,  4.500),
(2, 'Lights-302',         'LIGHTING',  240, 'LOW',  0, 'OFF', 3.00,  0.720),
(3, 'AC-Lab4',            'HVAC',     2000, 'HIGH', 0, 'ON',  6.00, 12.000),
(3, 'Lights-Lab4',        'LIGHTING',  360, 'LOW',  0, 'ON',  6.00,  2.160),
(3, 'PCs-Lab4',           'IT_LOAD',  4500, 'LOW',  0, 'OFF', 2.00,  9.000),
(3, 'Server Rack',        'IT_LOAD',  1200, 'HIGH', 1, 'ON', 24.00, 28.800),
(4, 'AC-Faculty',         'HVAC',     1200, 'LOW',  0, 'OFF', 2.00,  2.400),
(4, 'Lights-Faculty',     'LIGHTING',  160, 'LOW',  0, 'ON',  5.00,  0.800),
(4, 'Network Switch',     'IT_LOAD',   150, 'HIGH', 1, 'ON', 24.00,  3.600);

INSERT INTO settings (setting_key, setting_value, description) VALUES
('carbon_factor_kg_per_kwh', '0.55',  'kg CO2 per kWh, used for savings'),
('tariff_bdt_per_kwh',       '8',     'Electricity price in BDT per kWh'),
('working_hours_start',      '09:00', 'Start of working hours'),
('working_hours_end',        '18:00', 'End of working hours'),
('override_minutes',         '60',    'How long a manual switch beats the rules');

COMMIT;
