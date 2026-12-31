-- "Ready by": so many kWh in the car by a time (App\Charging). One row per request.
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS charge_jobs (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id  INT UNSIGNED NOT NULL,
    target_kwh DECIMAL(6,2) NOT NULL,
    started_at DATETIME NOT NULL COMMENT 'time of the place; energy from here on counts',
    ready_at   DATETIME NOT NULL COMMENT 'time of the place by which the target must be in the car',
    was_on     TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the charger was not OFF before the request: it is given back like that',
    status     ENUM('ACTIVE', 'DONE', 'ENDED', 'MISSED', 'CANCELLED') NOT NULL DEFAULT 'ACTIVE' COMMENT 'DONE: full, the car is still there; ENDED: its time has come',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_charge_jobs_device (device_id, status),
    CONSTRAINT fk_charge_jobs_device FOREIGN KEY (device_id) REFERENCES devices (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_charge_jobs_user FOREIGN KEY (created_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_charge_jobs CHECK (target_kwh > 0 AND ready_at > started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
