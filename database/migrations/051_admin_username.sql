-- A stored, deterministic sign-in name for the unified login page (admin,
-- manager, frontdesk, conductor). NULL until a superadmin manually generates
-- one for an account via "Reset login"; until then, sign-in still falls back
-- to matching any word of the person's name (the old behaviour).
ALTER TABLE admin_users ADD COLUMN username VARCHAR(50) NULL UNIQUE AFTER email;
