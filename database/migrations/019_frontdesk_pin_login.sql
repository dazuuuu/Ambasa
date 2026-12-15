ALTER TABLE admin_users
    ADD COLUMN phone VARCHAR(20) NULL AFTER email,
    ADD COLUMN pin_hash VARCHAR(255) NULL AFTER password_hash;
