-- 040: a second clock (audit J3-3, CR-007). sim_state gets a second row: 1 is UIU's simulated clock, as before, and
-- 2 is the real time of day for every other place, so UIU's Play, speed and Reset no longer reach anybody else.
-- Import it before the new code: the new code needs row 2. The old code only reads and writes row 1, so it goes on
-- as before. The first tick of the new code hands the other places over to the real clock (SimulationRepository::startRealClock);
-- if you ever go back to the old code and forward again, run first: UPDATE sim_state SET started_at = NULL WHERE id = 2;
-- Safe to run twice, keeps all data. A fresh schema.sql and seed.sql import already has it.

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sim_state' AND COLUMN_NAME = 'started_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE sim_state ADD COLUMN started_at DATETIME NULL DEFAULT NULL COMMENT ''clock 2: when the other places began to follow the real time''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'sim_state' AND CONSTRAINT_NAME = 'chk_sim_state_single');
SET @sql := IF(@has = 1, 'ALTER TABLE sim_state DROP CONSTRAINT chk_sim_state_single', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'sim_state' AND CONSTRAINT_NAME = 'chk_sim_state_clock');
SET @sql := IF(@has = 0, 'ALTER TABLE sim_state ADD CONSTRAINT chk_sim_state_clock CHECK (id IN (1, 2))', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

INSERT IGNORE INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
VALUES (2, NULL, DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:00'), 1, 1, NULL);
