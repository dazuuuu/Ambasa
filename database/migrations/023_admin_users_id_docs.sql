-- Admin accounts: email becomes optional (login/reset is all by SMS to
-- `phone` now), and we add fields to match the office-staff creation form:
-- a second phone, an ID document photo, and an optional passport scan that
-- can be uploaded later by the staff member themselves.
ALTER TABLE admin_users
    MODIFY email VARCHAR(150) NULL,
    ADD COLUMN phone_secondary VARCHAR(20) NULL AFTER phone,
    ADD COLUMN id_document_path VARCHAR(255) NULL AFTER id_number,
    ADD COLUMN passport_path VARCHAR(255) NULL AFTER id_document_path;
