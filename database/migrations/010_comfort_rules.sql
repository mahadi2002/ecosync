-- SCRUM-90: comfort rules 6 to 8. They undo what a saving rule did once the reason is gone:
-- restart EV chargers a rule paused and put a raised setpoint back to 24 C when carbon is not
-- high, and switch on an occupied room's ACs when it is hot outside. Safe to run twice (unique name).

SET NAMES utf8mb4;

INSERT IGNORE INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
SELECT r.name, r.condition_key, r.action_key, r.priority, 0, 1, (SELECT id FROM users WHERE super_admin_flag = 1)
FROM (
    SELECT 'Resume EV chargers when carbon is normal' AS name, 'CARBON_NOT_HIGH' AS condition_key,
           'RESUME_EV_CHARGERS' AS action_key, 6 AS priority
    UNION ALL SELECT 'Restore AC setpoint when carbon is normal', 'CARBON_NOT_HIGH', 'RESTORE_AC_SETPOINT', 7
    UNION ALL SELECT 'AC on when an occupied room is hot', 'ZONE_OCCUPIED_AND_HOT', 'AC_ON_OCCUPIED', 8
) AS r;
