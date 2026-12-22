ALTER TABLE admin_users ADD COLUMN staff_verified_at DATETIME NULL AFTER pin_hash;

-- Established PIN users have already completed onboarding.
UPDATE admin_users SET staff_verified_at = NOW()
WHERE pin_hash IS NOT NULL AND must_change_password = 0 AND role = 'admin'
  AND (account_type IS NULL OR account_type IN ('frontdesk','conductor'));
