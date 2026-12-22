-- CR-002, accounts part: "Report a problem". A signed-in User sends a short report (subject up to 120 characters,
-- message up to 2000); the Super Admin and Admins see it on the Users page, mark it resolved or open again and may
-- leave a reply note the User reads. Never holds a Space's contents. Safe to run twice; a fresh schema.sql has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS problem_reports (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL COMMENT 'the User who reported it',
    subject    VARCHAR(120) NOT NULL,
    message    VARCHAR(2000) NOT NULL,
    status     ENUM('OPEN', 'RESOLVED') NOT NULL DEFAULT 'OPEN',
    reply      VARCHAR(2000) NULL DEFAULT NULL COMMENT 'a note from the Super Admin or an Admin, shown to the User',
    replied_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_problem_reports_user (user_id, created_at),
    KEY idx_problem_reports_status (status, created_at),
    CONSTRAINT fk_problem_reports_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_problem_reports_replied_by FOREIGN KEY (replied_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
