-- SCRUM-110: sites, floors and units above rooms (zones).
-- A site is a place someone manages (a home, a flat, an office building, a campus). A site has
-- floors, a floor has units (an office, a flat, a shop), and every zone belongs to one unit.
--
-- What this file does to an existing database:
--   1. creates the tables sites, floors and units;
--   2. adds zones.site_id and zones.unit_id;
--   3. makes the site "UIU campus" (type CAMPUS), one floor per distinct zones.floor value
--      ("Floor 0", "Floor 3", "Floor 4"), one unit per floor with the same name, and links
--      every zone to its unit. No zone, device or reading is touched apart from these links;
--   4. replaces the system-wide unique zone name (uk_zones_name) with a unique name per site.
--
-- Why zones.site_id: zone names are now unique per site, and MySQL cannot put a UNIQUE key
-- across a join (zone -> unit -> floor -> site). So the site is stored on the zone too, with
-- UNIQUE (site_id, name). It cannot drift from the unit: floors and units carry the site id
-- as well, and composite foreign keys tie each row to its parent's site:
--   units (floor_id, site_id) -> floors (id, site_id)
--   zones (unit_id, site_id)  -> units (id, site_id)
-- A zone pointing at a unit of another site is refused by the database, not only by PHP.
--
-- The default site is the first one (the lowest id). Both this file and seed.sql make
-- "UIU campus" first, and the scenario files name its zones and devices, so the simulation
-- looks names up inside that site (SiteRepository::DEFAULT_SITE_SQL).
--
-- Safe to run twice, and it keeps all data. A fresh schema.sql + seed.sql import already has
-- all of it. Run after 011.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS sites (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    type       ENUM('HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'CAMPUS') NOT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sites_created_by (created_by),
    CONSTRAINT fk_sites_created_by FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS floors (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_id    INT UNSIGNED NOT NULL,
    label      VARCHAR(50) NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_floors_site_label (site_id, label),
    UNIQUE KEY uk_floors_id_site (id, site_id),
    CONSTRAINT fk_floors_site FOREIGN KEY (site_id) REFERENCES sites (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS units (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    floor_id INT UNSIGNED NOT NULL,
    site_id  INT UNSIGNED NOT NULL,
    name     VARCHAR(100) NOT NULL,
    type     ENUM('OFFICE', 'FLAT', 'SHOP', 'LAB', 'COMMON_AREA', 'OTHER') NOT NULL DEFAULT 'OTHER',
    PRIMARY KEY (id),
    UNIQUE KEY uk_units_floor_name (floor_id, name),
    UNIQUE KEY uk_units_id_site (id, site_id),
    KEY idx_units_floor_site (floor_id, site_id),
    CONSTRAINT fk_units_floor FOREIGN KEY (floor_id, site_id) REFERENCES floors (id, site_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- zones.site_id and zones.unit_id, nullable while the rows are filled in below.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'site_id');
-- DO 0 is the no-op on the second run: unlike SELECT 1 it returns no result set.
SET @sql := IF(@has = 0,
    'ALTER TABLE zones ADD COLUMN site_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''SCRUM-110: kept in step with unit_id by fk_zones_unit_site'' AFTER id',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'unit_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE zones ADD COLUMN unit_id INT UNSIGNED NULL DEFAULT NULL AFTER site_id',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- The first site, only when there is none yet. A second run finds it and adds nothing.
INSERT INTO sites (name, type, created_by)
SELECT 'UIU campus', 'CAMPUS', NULL FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM sites);

SET @site := (SELECT MIN(id) FROM sites);

-- One floor per distinct zones.floor value of the zones that have no site yet. sort_order is
-- the floor number; text that is not a whole number sorts as 0 (CAST would warn, and strict
-- mode turns that warning into an error, so the REGEXP decides first).
INSERT INTO floors (site_id, label, sort_order)
SELECT DISTINCT @site, CONCAT('Floor ', z.floor),
       CASE WHEN z.floor REGEXP '^-?[0-9]{1,4}$' THEN CAST(z.floor AS SIGNED) ELSE 0 END
FROM zones z
WHERE z.site_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM floors f WHERE f.site_id = @site AND f.label = CONCAT('Floor ', z.floor));

-- One unit per such floor, with the floor's name.
INSERT INTO units (floor_id, site_id, name, type)
SELECT f.id, f.site_id, f.label, 'OTHER'
FROM floors f
WHERE f.site_id = @site
  AND f.label IN (SELECT CONCAT('Floor ', z.floor) FROM zones z WHERE z.site_id IS NULL)
  AND NOT EXISTS (SELECT 1 FROM units u WHERE u.floor_id = f.id AND u.name = f.label);

UPDATE zones z
JOIN floors f ON f.site_id = @site AND f.label = CONCAT('Floor ', z.floor)
JOIN units u ON u.floor_id = f.id AND u.name = f.label
SET z.site_id = f.site_id, z.unit_id = u.id
WHERE z.site_id IS NULL;

-- Every zone has a site now. unit_id stays nullable for now (a later ticket may tighten it).
SET @nullable := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'site_id' AND IS_NULLABLE = 'YES');
SET @sql := IF(@nullable = 1,
    'ALTER TABLE zones MODIFY COLUMN site_id INT UNSIGNED NOT NULL COMMENT ''SCRUM-110: kept in step with unit_id by fk_zones_unit_site''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Zone names: unique per site instead of system-wide. The new key comes first, so a zone name
-- is never unguarded between the two statements.
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND INDEX_NAME = 'uk_zones_site_name');
SET @sql := IF(@has = 0, 'ALTER TABLE zones ADD UNIQUE KEY uk_zones_site_name (site_id, name)', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND INDEX_NAME = 'uk_zones_name');
SET @sql := IF(@has > 0, 'ALTER TABLE zones DROP INDEX uk_zones_name', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND INDEX_NAME = 'idx_zones_unit_site');
SET @sql := IF(@has = 0, 'ALTER TABLE zones ADD KEY idx_zones_unit_site (unit_id, site_id)', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'zones'
      AND CONSTRAINT_NAME = 'fk_zones_site' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@has = 0,
    'ALTER TABLE zones ADD CONSTRAINT fk_zones_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE RESTRICT ON UPDATE CASCADE',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'zones'
      AND CONSTRAINT_NAME = 'fk_zones_unit_site' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@has = 0,
    'ALTER TABLE zones ADD CONSTRAINT fk_zones_unit_site FOREIGN KEY (unit_id, site_id) REFERENCES units (id, site_id) ON DELETE RESTRICT ON UPDATE CASCADE',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
