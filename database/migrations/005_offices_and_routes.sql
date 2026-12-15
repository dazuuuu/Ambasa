-- Offices (Nairobi, Moyale, and any others the superadmin adds later), staff
-- tied to an office, and scheduled Routes: recurring templates ("Bus A
-- leaves Moyale office at 19:00 for Nairobi, KES 2500") that trips are
-- generated from every day, instead of one-off trips typed in by hand.

CREATE TABLE IF NOT EXISTS offices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    location VARCHAR(150) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE admin_users
    ADD COLUMN office_id INT NULL AFTER role;

ALTER TABLE trips
    ADD COLUMN office_id INT NULL AFTER bus_id,
    ADD COLUMN route_id INT NULL AFTER office_id;

CREATE TABLE IF NOT EXISTS routes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT NOT NULL,
    bus_id INT UNSIGNED NOT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    departure_time TIME NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO offices (name, location)
SELECT 'Nairobi Office', 'Nairobi'
WHERE NOT EXISTS (SELECT 1 FROM offices WHERE name = 'Nairobi Office');

INSERT INTO offices (name, location)
SELECT 'Moyale Office', 'Moyale'
WHERE NOT EXISTS (SELECT 1 FROM offices WHERE name = 'Moyale Office');
