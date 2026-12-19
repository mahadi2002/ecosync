-- SCRUM-111: household and office appliances. Adds the device categories FAN, REFRIGERATION,
-- ENTERTAINMENT, KITCHEN, WATER_PUMP and OTHER, and devices.watt_source, which says whether
-- rated_watt was read from the label in watts (LABEL), worked out from amps as 220 x A
-- (AMPS_ESTIMATE), or taken from the appliance catalogue's typical value (TYPICAL).
-- Existing devices keep their category and count as LABEL.
-- Safe to run twice, and it keeps all data. A fresh schema.sql import already has all of it.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'category'
      AND COLUMN_TYPE LIKE '%WATER_PUMP%');
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has = 0,
    'ALTER TABLE devices MODIFY COLUMN category ENUM(''HVAC'', ''LIGHTING'', ''EV_CHARGER'', ''IT_LOAD'', ''FAN'', ''REFRIGERATION'', ''ENTERTAINMENT'', ''KITCHEN'', ''WATER_PUMP'', ''OTHER'') NOT NULL',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'devices' AND COLUMN_NAME = 'watt_source');
SET @sql := IF(@has = 0,
    'ALTER TABLE devices ADD COLUMN watt_source ENUM(''LABEL'', ''AMPS_ESTIMATE'', ''TYPICAL'') NOT NULL DEFAULT ''LABEL'' COMMENT ''SCRUM-111: rated_watt from the label in W, estimated as 220 x A, or the catalogue typical value'' AFTER rated_watt',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
