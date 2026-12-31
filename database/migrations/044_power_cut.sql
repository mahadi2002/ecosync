-- The power-cut drill. sites.power_cut_since: since when a place has no grid. devices.in_power_cut: what a device does then
-- (App\Energy\PowerCut::keeps). site_energy_minutes: the minutes without a grid, and the load nobody could supply.
-- Import it BEFORE the new code: the new code reads the columns, and the old code works with them.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'power_cut_since') = 1,
    'DO 0',
    'ALTER TABLE sites
        ADD COLUMN power_cut_since DATETIME NULL DEFAULT NULL COMMENT ''time of the place at which its grid went down; NULL = the grid is up''');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'in_power_cut') = 1,
    'DO 0',
    'ALTER TABLE devices
        ADD COLUMN in_power_cut ENUM(''KEEP'', ''SHED'') NULL DEFAULT NULL COMMENT ''without grid: keep or shed it; NULL = the default of its category''');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'site_energy_minutes' AND COLUMN_NAME = 'grid_down') = 1,
    'DO 0',
    'ALTER TABLE site_energy_minutes
        ADD COLUMN grid_down TINYINT(1) NOT NULL DEFAULT 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'site_energy_minutes' AND COLUMN_NAME = 'unserved_w') = 1,
    'DO 0',
    'ALTER TABLE site_energy_minutes
        ADD COLUMN unserved_w DECIMAL(9,1) NOT NULL DEFAULT 0 COMMENT ''load that neither sun nor battery could supply while the grid was down''');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
