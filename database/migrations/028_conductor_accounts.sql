-- Explicit account tier/type (frontdesk, manager, admin, superadmin, conductor)
-- instead of inferring it from permission counts — needed now that Conductor
-- is a new PIN-login tier that would otherwise look identical to Frontdesk.
ALTER TABLE admin_users
    ADD COLUMN account_type ENUM('frontdesk', 'manager', 'admin', 'superadmin', 'conductor') NULL AFTER role;

UPDATE admin_users SET account_type = 'superadmin' WHERE role = 'superadmin';
UPDATE admin_users SET account_type = 'frontdesk' WHERE account_type IS NULL AND pin_hash IS NOT NULL;
UPDATE admin_users SET account_type = 'admin' WHERE account_type IS NULL AND permissions IS NOT NULL AND permissions != '';
UPDATE admin_users SET account_type = 'frontdesk' WHERE account_type IS NULL;

-- Links a staff_members HR record to the admin_users login account created
-- from it (via "Convert to Frontdesk/Conductor"), so it isn't converted twice
-- and so a conductor's login maps back to their crew assignment on buses.
ALTER TABLE staff_members
    ADD COLUMN admin_user_id INT UNSIGNED NULL AFTER status,
    ADD FOREIGN KEY (admin_user_id) REFERENCES admin_users(id);
