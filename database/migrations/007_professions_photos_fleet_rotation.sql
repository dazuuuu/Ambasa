-- Professions (admin-defined HR categories: Driver, Cashier, Loader, ...),
-- profile pictures + suspend status for staff and admin accounts, richer
-- bus records (assigned driver/crew, photo, colour, notes, current office),
-- and the data a route/trip needs to know where a bus ends up so the next
-- day's trip can automatically start from wherever the bus actually is.

CREATE TABLE IF NOT EXISTS professions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    is_driver TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO professions (name, is_driver) SELECT 'Driver', 1 WHERE NOT EXISTS (SELECT 1 FROM professions WHERE name = 'Driver');
INSERT INTO professions (name, is_driver) SELECT 'Office Staff', 0 WHERE NOT EXISTS (SELECT 1 FROM professions WHERE name = 'Office Staff');

ALTER TABLE staff_members
    ADD COLUMN profession_id INT NULL AFTER profession,
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER license_document_path,
    ADD COLUMN status ENUM('active', 'suspended') NOT NULL DEFAULT 'active' AFTER photo_path;

UPDATE staff_members SET profession_id = (SELECT id FROM professions WHERE name = 'Driver') WHERE profession = 'driver' AND profession_id IS NULL;
UPDATE staff_members SET profession_id = (SELECT id FROM professions WHERE name = 'Office Staff') WHERE profession = 'employee' AND profession_id IS NULL;

ALTER TABLE admin_users
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER id_number,
    ADD COLUMN status ENUM('active', 'suspended') NOT NULL DEFAULT 'active' AFTER photo_path;

ALTER TABLE buses
    ADD COLUMN driver_staff_id INT NULL AFTER co_driver_name,
    ADD COLUMN crew_staff_id INT NULL AFTER driver_staff_id,
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER crew_staff_id,
    ADD COLUMN color VARCHAR(30) NULL AFTER photo_path,
    ADD COLUMN notes TEXT NULL AFTER color,
    ADD COLUMN current_office_id INT NULL AFTER notes;

ALTER TABLE routes
    ADD COLUMN arrival_office_id INT NULL AFTER office_id;

ALTER TABLE trips
    ADD COLUMN arrival_office_id INT NULL AFTER office_id,
    MODIFY COLUMN status ENUM('scheduled', 'departed', 'arrived', 'cancelled') NOT NULL DEFAULT 'scheduled';
