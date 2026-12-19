-- SCRUM-77: rule 5 "Lights on when a zone fills". It switches back on only the lights
-- a rule switched off, when their zone is in use again. Safe to run twice (unique name).

SET NAMES utf8mb4;

INSERT IGNORE INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT 'Lights on when a zone fills', 'ZONE_OCCUPIED', 'LIGHTS_ON_OCCUPIED', 5, 0, 1,
       (SELECT id FROM users WHERE super_admin_flag = 1);
