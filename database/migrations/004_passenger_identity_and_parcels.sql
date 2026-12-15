-- Structured passenger identity fields, and a group-level parcel item list
-- (a booking can carry more than one parcel, captured once per group rather
-- than per passenger; it is priced and collected at the office on pickup).

ALTER TABLE trip_passengers
    ADD COLUMN id_number VARCHAR(30) NULL AFTER passenger_name,
    ADD COLUMN gender VARCHAR(10) NULL AFTER id_number;

CREATE TABLE IF NOT EXISTS booking_parcels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_token VARCHAR(64) NOT NULL,
    item_name VARCHAR(191) NOT NULL,
    quantity_kg DECIMAL(8,2) NULL,
    price DECIMAL(10,2) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (group_token)
);
