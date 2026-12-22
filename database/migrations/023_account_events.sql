-- CR-002, accounts part: an audit trail of what account managers do (approve, deactivate, reactivate, make or
-- unmake an Admin, resolve, reopen or reply to a reported problem): who did what to whom, and when. Run after 022.
-- Safe to run twice; a fresh schema.sql has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS account_events (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id  INT UNSIGNED NULL DEFAULT NULL COMMENT 'the Super Admin or Admin who acted',
    target_user_id INT UNSIGNED NULL DEFAULT NULL COMMENT 'the account acted on (for a report: its author)',
    action         ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
                        'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY') NOT NULL,
    report_id      INT UNSIGNED NULL DEFAULT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_account_events_time (created_at),
    KEY idx_account_events_actor (actor_user_id, created_at),
    CONSTRAINT fk_account_events_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_account_events_target FOREIGN KEY (target_user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_account_events_report FOREIGN KEY (report_id) REFERENCES problem_reports (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
