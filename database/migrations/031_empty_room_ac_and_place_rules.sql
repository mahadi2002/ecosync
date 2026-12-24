-- Two rules for the ACs of empty rooms, and a switch per place that lets the energy rules run there.
-- Safe to run twice, keeps all data. A fresh schema.sql and seed.sql import already has it.

SET NAMES utf8mb4;

-- Added only when no rule does this yet, so a renamed or switched-off copy is left as it is. A name that is taken
-- by another rule gets "(built in)" behind it.
INSERT IGNORE INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT IF(EXISTS (SELECT 1 FROM rules n WHERE n.name = r.name), CONCAT(r.name, ' (built in)'), r.name), r.condition_key, r.action_key, r.priority, r.grace_minutes, 1, (SELECT id FROM users WHERE super_admin_flag = 1)
FROM (
    SELECT 'AC off in empty zones' AS name, 'ZONE_EMPTY' AS condition_key, 'AC_OFF_EMPTY' AS action_key, 10 AS priority, 30 AS grace_minutes
    UNION ALL SELECT 'AC back on when a zone fills', 'ZONE_OCCUPIED', 'AC_ON_RETURN', 11, 0
) AS r
WHERE NOT EXISTS (SELECT 1 FROM rules x WHERE x.action_key = r.action_key);

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'auto_rules') = 1,
    'DO 0',
    'ALTER TABLE sites
        ADD COLUMN auto_rules TINYINT(1) NOT NULL DEFAULT 0
            COMMENT ''the owner lets the energy rules run here; the UIU building always has them'' AFTER parked_for');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
