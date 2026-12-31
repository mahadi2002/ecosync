-- The monthly price steps of homes (class LT-A), for a bill like the one from the distributor (App\Energy\SlabBill).
-- The table tariffs and its average home price stay as they are. Import it BEFORE the new code.
-- Safe to run twice, keeps every price you changed. A fresh schema.sql and seed.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tariff_slabs (
    class_code  VARCHAR(20) NOT NULL COMMENT 'customer class in the BERC order, as tariffs.class_code',
    lifeline    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = the price of every kWh of a month that stays within upto_kwh',
    upto_kwh    DECIMAL(9,2) NOT NULL COMMENT 'the slab ends here; 9999999 = no end',
    bdt_per_kwh DECIMAL(8,4) NOT NULL,
    source      VARCHAR(255) NOT NULL,
    PRIMARY KEY (class_code, lifeline, upto_kwh)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tariff_slabs (class_code, lifeline, upto_kwh, bdt_per_kwh, source) VALUES
('LT-A', 1, 50, 4.63, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 75, 5.26, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 200, 8.50, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 300, 9.10, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 400, 9.62, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 600, 15.01, 'BERC order 2026/22, changed 4 June 2026'),
('LT-A', 0, 9999999, 17.35, 'BERC order 2026/22, changed 4 June 2026');

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('home_demand_bdt_per_kw', '42', 'Home bill: demand charge per kW of sanctioned load and month'),
('vat_percent',            '5',  'Home bill: VAT on the energy and demand charge');
