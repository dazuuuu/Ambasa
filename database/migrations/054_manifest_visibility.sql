-- Manifest feature: a route can have more than one bus/trip on the same
-- date, each with its own driver and its own visibility — whether it's
-- offered to online customers, office/frontdesk staff, or both (default).
ALTER TABLE trips
    ADD COLUMN driver_staff_id INT NULL AFTER bus_id,
    ADD COLUMN visibility ENUM('both','online','office') NOT NULL DEFAULT 'both' AFTER status;
