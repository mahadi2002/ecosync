-- Outdoor air quality on the Eco Board: external_cache may hold the source AIR (Open-Meteo Air Quality)
-- next to WEATHER and CARBON. Safe to run twice, keeps all data. A fresh schema.sql import already allows it.

SET NAMES utf8mb4;

SET @clause := (SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_external_cache_source' LIMIT 1);
SET @sql := CASE
    WHEN @clause LIKE '%''AIR''%' THEN 'DO 0'
    WHEN @clause IS NULL THEN 'ALTER TABLE external_cache ADD CONSTRAINT chk_external_cache_source CHECK (source IN (''WEATHER'', ''CARBON'', ''AIR''))'
    ELSE 'ALTER TABLE external_cache DROP CONSTRAINT chk_external_cache_source, ADD CONSTRAINT chk_external_cache_source CHECK (source IN (''WEATHER'', ''CARBON'', ''AIR''))'
END;
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
