-- 038: one price model (audit J3-4, LEAD-3). The table tariffs holds the price of each place type's customer class
-- from the BERC retail tariff order 2026/22 of 3 June 2026 (as changed on 4 June), and savings_runs.price_note says
-- at which price a saving was counted; NULL = an older run, at the old price of BDT 8 all day.
-- Import it before the new code: the new code reads the table. The old code goes on with the settings
-- tariff_bdt_per_kwh and peak_tariff_bdt_per_kwh, which stay in the table for a way back.
-- Safe to run twice, keeps all data and every price you changed. A fresh schema.sql and seed.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tariffs (
    place_type     VARCHAR(20) NOT NULL COMMENT 'sites.type',
    class_code     VARCHAR(20) NOT NULL COMMENT 'customer class in the BERC order',
    class_name     VARCHAR(80) NOT NULL,
    flat_bdt       DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh when the hour is not known',
    off_peak_bdt   DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh outside the peak hours (settings peak_start, peak_end)',
    peak_bdt       DECIMAL(8,4) NOT NULL COMMENT 'BDT per kWh in the peak hours',
    effective_from DATE NOT NULL,
    source         VARCHAR(255) NOT NULL,
    note           VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (place_type),
    CONSTRAINT chk_tariffs_prices CHECK (flat_bdt >= 0 AND off_peak_bdt >= 0 AND peak_bdt >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tariffs (place_type, class_code, class_name, flat_bdt, off_peak_bdt, peak_bdt, effective_from, source, note) VALUES
('HOME',            'LT-A', 'Residential',                    8.00,  8.00,  8.00,  '2026-06-01', 'BERC order 2026/22, changed 4 June 2026', 'An average: the slabs run from 5.26 to 17.35, and a home using about 320 kWh a month pays 8.00 per kWh'),
('FLAT',            'LT-A', 'Residential',                    8.00,  8.00,  8.00,  '2026-06-01', 'BERC order 2026/22, changed 4 June 2026', 'An average: the slabs run from 5.26 to 17.35, and a home using about 320 kWh a month pays 8.00 per kWh'),
('SOCIETY',         'MT-1', 'Residential, 11 kV',             12.50, 11.25, 15.62, '2026-06-01', 'BERC order 2026/22', 'A residential building above 80 kW, for what is not on the flats'' own meters'),
('CAMPUS',          'MT-5', 'General (education), 11 kV',     12.58, 11.32, 15.72, '2026-06-01', 'BERC order 2026/22', 'Education above 80 kW. Up to 80 kW it is LT-D1: 9.05 all day'),
('OFFICE_BUILDING', 'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Up to 80 kW. Above it is MT-2: 13.93 flat, 12.54 and 17.41'),
('OFFICE_FLOOR',    'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Up to 80 kW. Above it is MT-2: 13.93 flat, 12.54 and 17.41'),
('OTHER',           'LT-E', 'Commercial and office',          15.36, 13.82, 18.43, '2026-06-01', 'BERC order 2026/22', 'Shops and services up to 80 kW');

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_runs' AND COLUMN_NAME = 'price_note');
SET @sql := IF(@has = 0,
    'ALTER TABLE savings_runs ADD COLUMN price_note VARCHAR(255) NULL DEFAULT NULL COMMENT ''the price the saving was counted at; NULL = an older run, BDT 8 all day'' AFTER by_rule',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

UPDATE settings SET description = 'Only read by the code before migration 038. Prices are in the table tariffs now'
WHERE setting_key IN ('tariff_bdt_per_kwh', 'peak_tariff_bdt_per_kwh');
