-- Rules of each place. rules.site_id: whose rule it is (NULL: the UIU building's, as before); the other new columns say what an
-- owner's own rule acts on and when. suggested_rules: the list the Admins offer, starting with the UIU building's rules.
-- A place that let the UIU rules run (sites.auto_rules) gets its own copy of them, so it goes on as before.
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql + seed.sql import already has it.

SET NAMES utf8mb4;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rules' AND COLUMN_NAME = 'site_id') = 1,
    'DO 0',
    'ALTER TABLE rules
        ADD COLUMN site_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''the place whose rule it is; NULL = the UIU building'',
        ADD COLUMN suggested_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''the suggestion it was added from'',
        ADD COLUMN zone_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''only in this room; NULL = every room of the place'',
        ADD COLUMN target_category VARCHAR(20) NULL DEFAULT NULL COMMENT ''TURN_OFF and TURN_ON: which kind of device'',
        ADD COLUMN target_device_id INT UNSIGNED NULL DEFAULT NULL COMMENT ''TURN_OFF and TURN_ON: only this device'',
        ADD COLUMN from_time TIME NULL DEFAULT NULL COMMENT ''only from this time of day'',
        ADD COLUMN to_time TIME NULL DEFAULT NULL COMMENT ''until this time; before from_time = the next morning'',
        ADD COLUMN name_scope INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''site_id, or 0 for the UIU building: one name per place'',
        DROP INDEX uq_rules_name,
        ADD UNIQUE KEY uq_rules_scope_name (name_scope, name),
        ADD KEY idx_rules_site (site_id),
        ADD KEY idx_rules_zone (zone_id),
        ADD KEY idx_rules_device (target_device_id),
        ADD CONSTRAINT fk_rules_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE,
        ADD CONSTRAINT fk_rules_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE CASCADE ON UPDATE CASCADE,
        ADD CONSTRAINT fk_rules_device FOREIGN KEY (target_device_id) REFERENCES devices (id) ON DELETE CASCADE ON UPDATE CASCADE');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS suggested_rules (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    condition_key VARCHAR(40) NOT NULL,
    action_key    VARCHAR(40) NOT NULL,
    priority      SMALLINT UNSIGNED NOT NULL,
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    offered       TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: kept, but no longer shown to users',
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_suggested_rules_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Only the first time, while the list is empty: a later run must not bring back what somebody removed.
SET @first := (SELECT COUNT(*) = 0 FROM suggested_rules);

INSERT INTO suggested_rules (name, condition_key, action_key, priority, grace_minutes)
SELECT name, condition_key, action_key, priority, grace_minutes FROM rules WHERE site_id IS NULL AND @first = 1 ORDER BY priority, id;

INSERT INTO rules (site_id, name_scope, suggested_id, name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT s.id, s.id, g.id, r.name, r.condition_key, r.action_key, r.priority, r.grace_minutes, 1, s.created_by
FROM sites s
JOIN rules r ON r.site_id IS NULL AND r.enabled = 1
LEFT JOIN suggested_rules g ON g.name = r.name
WHERE @first = 1 AND s.auto_rules = 1 AND s.parked_for IS NULL AND s.id <> (SELECT MIN(m.id) FROM sites m);
