-- Dedicated staff/employee/driver records, separate from admin_users (which
-- stays the table for accounts that can log in). Creating an "admin" here
-- still creates an admin_users row too, with a one-time temporary password
-- and a forced password change on first login.

CREATE TABLE IF NOT EXISTS staff_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    profession ENUM('driver', 'employee') NOT NULL,
    first_name VARCHAR(60) NOT NULL,
    middle_name VARCHAR(60) NULL,
    last_name VARCHAR(60) NULL,
    phone VARCHAR(20) NOT NULL,
    phone_secondary VARCHAR(20) NULL,
    id_number VARCHAR(30) NULL,
    id_document_path VARCHAR(255) NULL,
    license_document_path VARCHAR(255) NULL,
    years_experience SMALLINT UNSIGNED NULL,
    email VARCHAR(150) NULL,
    office_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE admin_users
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash,
    ADD COLUMN id_number VARCHAR(30) NULL AFTER office_id;
