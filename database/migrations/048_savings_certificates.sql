-- Signed certificates of savings runs that anybody can check by QR code (App\Services\CertificateService).
-- Import it BEFORE the new code. Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS savings_certificates (
    code           CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'in the QR code and the link',
    savings_run_id INT UNSIGNED NOT NULL,
    payload        TEXT NOT NULL COMMENT 'the signed text, byte for byte: never JSON type, which may reorder it',
    signature      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC-SHA256 with var/app.key',
    issued_by      INT UNSIGNED NULL DEFAULT NULL,
    issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (code),
    UNIQUE KEY uk_certificates_run (savings_run_id),
    CONSTRAINT fk_certificates_run FOREIGN KEY (savings_run_id) REFERENCES savings_runs (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_certificates_user FOREIGN KEY (issued_by) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
