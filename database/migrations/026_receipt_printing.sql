-- Receipt reprinting/verification trail + per-account printer preferences.
ALTER TABLE trip_passengers
    ADD COLUMN created_by INT NULL AFTER channel,
    ADD COLUMN reprint_count INT NOT NULL DEFAULT 0 AFTER created_by,
    ADD COLUMN last_reprinted_at TIMESTAMP NULL AFTER reprint_count,
    ADD COLUMN last_reprinted_by INT NULL AFTER last_reprinted_at;

ALTER TABLE parcels
    ADD COLUMN reprint_count INT NOT NULL DEFAULT 0 AFTER recorded_by,
    ADD COLUMN last_reprinted_at TIMESTAMP NULL AFTER reprint_count,
    ADD COLUMN last_reprinted_by INT NULL AFTER last_reprinted_at;

ALTER TABLE admin_users
    ADD COLUMN printer_paper_size ENUM('thermal80', 'a4') NOT NULL DEFAULT 'thermal80' AFTER permissions,
    ADD COLUMN printer_auto_print TINYINT(1) NOT NULL DEFAULT 1 AFTER printer_paper_size;

INSERT INTO settings (setting_key, setting_value) VALUES ('receipt_logo_path', '/assets/img/logo-ambasa-liner.png')
    ON DUPLICATE KEY UPDATE setting_value = setting_value;
