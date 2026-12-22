-- Account roles (CR-002, accounts part): SUPER_ADMIN and ADMIN manage accounts, USER is an ordinary account that
-- owns its own Spaces. Adds 'USER' to users.role and makes it the default, turns every ordinary account (role ADMIN,
-- no Super Admin flag) into a USER, and adds users.last_login_at for the Users page.
-- Safe to run twice: the accounts are converted only on the first run (while the role list has no 'USER' yet), so an
-- Admin made after the first run stays an Admin. Keeps all data. A fresh schema.sql import already has all of it.
-- Order on the live server: back up, run this, upload the new code, then bin/assign-space-owner.php for the UIU account.

SET NAMES utf8mb4;

SET @first_run := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'
      AND COLUMN_TYPE NOT LIKE '%''USER''%');

SET @has := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_super_admin_flag');
SET @sql := IF(@has > 0, 'ALTER TABLE users DROP CONSTRAINT chk_users_super_admin_flag', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

ALTER TABLE users MODIFY COLUMN role ENUM('SUPER_ADMIN', 'ADMIN', 'USER') NOT NULL DEFAULT 'USER';

UPDATE users SET role = 'USER' WHERE @first_run = 1 AND role = 'ADMIN' AND super_admin_flag IS NULL;

ALTER TABLE users ADD CONSTRAINT chk_users_super_admin_flag CHECK (
    (role = 'SUPER_ADMIN' AND super_admin_flag IS NOT NULL AND super_admin_flag = 1)
    OR (role IN ('ADMIN', 'USER') AND super_admin_flag IS NULL)
);

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_login_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE users ADD COLUMN last_login_at DATETIME NULL DEFAULT NULL COMMENT ''CR-002: the last successful sign-in, for the Users page''',
    'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
