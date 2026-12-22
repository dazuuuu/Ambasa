ALTER TABLE trip_passengers
    ADD COLUMN removed_at DATETIME NULL AFTER reset_backup,
    ADD COLUMN removed_by INT UNSIGNED NULL AFTER removed_at,
    ADD COLUMN removed_reason VARCHAR(255) NULL AFTER removed_by;
