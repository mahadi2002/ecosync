-- CR-003: solar first, then the battery, then the grid. Adds each place's grid settings
-- (sites.exports_to_grid, sites.peak_grid_limit_kw), the table site_energy_minutes with where every
-- simulated minute's power came from and went to, the peak window and prices in settings, the two
-- solar and grid rules, and solar, a battery and a peak limit for the UIU pilot floor.
-- Safe to run twice, keeps all data. A fresh schema.sql and seed.sql import already has all of it.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'exports_to_grid');
SET @sql := IF(@has = 0,
    'ALTER TABLE sites ADD COLUMN exports_to_grid TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''CR-003: surplus solar is sold to the grid (net metering); 0 = curtailed''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'peak_grid_limit_kw');
SET @sql := IF(@has = 0,
    'ALTER TABLE sites ADD COLUMN peak_grid_limit_kw DECIMAL(7,2) NULL DEFAULT NULL COMMENT ''CR-003: most kW to take from the grid in the peak hours; NULL = no limit''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS site_energy_minutes (
    site_id      INT UNSIGNED NOT NULL,
    minute_at    DATETIME NOT NULL COMMENT 'simulated minute',
    solar_w      DECIMAL(9,1) NOT NULL,
    load_w       DECIMAL(9,1) NOT NULL,
    solar_used_w DECIMAL(9,1) NOT NULL COMMENT 'solar used by the load directly',
    charge_w     DECIMAL(9,1) NOT NULL COMMENT 'solar into the battery',
    discharge_w  DECIMAL(9,1) NOT NULL COMMENT 'battery to the load',
    export_w     DECIMAL(9,1) NOT NULL COMMENT 'solar sold to the grid',
    curtailed_w  DECIMAL(9,1) NOT NULL COMMENT 'solar neither used, stored nor sold',
    import_w     DECIMAL(9,1) NOT NULL COMMENT 'bought from the grid',
    soc_wh       DECIMAL(10,1) NOT NULL COMMENT 'battery charge after the minute',
    peak         TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (site_id, minute_at),
    KEY idx_energy_minutes_time (minute_at),
    CONSTRAINT fk_energy_minutes_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('peak_start',               '17:00', 'Start of the grid peak hours (the battery is saved for them)'),
('peak_end',                 '23:00', 'End of the grid peak hours'),
('peak_tariff_bdt_per_kwh',  '12',    'Electricity price in BDT per kWh in the peak hours (set it from your bill)'),
('export_rate_bdt_per_kwh',  '6',     'What the distributor pays or credits per kWh of solar sent to the grid (set it from your agreement)');

INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT 'Keep peak grid use under the limit', 'PEAK_OVER_LIMIT', 'PAUSE_EV_AT_PEAK', 2, 0, 1,
       (SELECT id FROM users WHERE super_admin_flag = 1)
WHERE NOT EXISTS (SELECT 1 FROM rules WHERE name = 'Keep peak grid use under the limit');

INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT 'Run EV chargers on surplus solar', 'SOLAR_SURPLUS', 'RUN_ON_SURPLUS_SOLAR', 9, 0, 1,
       (SELECT id FROM users WHERE super_admin_flag = 1)
WHERE NOT EXISTS (SELECT 1 FROM rules WHERE name = 'Run EV chargers on surplus solar');

-- The pilot floor: 30 kW of panels, a 15 kWh battery and at most 6 kW from the grid in the peak hours.
UPDATE sites SET solar_kw = 30.00, battery_kwh = 15.00, peak_grid_limit_kw = 6.00
WHERE id = 1 AND solar_kw IS NULL AND battery_kwh IS NULL AND peak_grid_limit_kw IS NULL;
