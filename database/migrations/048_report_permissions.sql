-- Lets an admin/superadmin restrict which reports a frontdesk or conductor
-- account can open: NULL/empty means "all reports" (the old behaviour).
ALTER TABLE admin_users ADD COLUMN report_permissions TEXT NULL AFTER permissions;
