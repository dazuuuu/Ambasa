ALTER TABLE admin_users
    ADD COLUMN otp_hash VARCHAR(255) NULL AFTER pin_hash,
    ADD COLUMN otp_expires_at DATETIME NULL AFTER otp_hash;
