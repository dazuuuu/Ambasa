-- Per-trip conductor override, mirroring the existing per-trip driver_staff_id
-- column — a bus's default crew (buses.crew_staff_id) can be overridden for
-- one specific day's manifest without changing the bus's own default.
ALTER TABLE trips ADD COLUMN conductor_staff_id INT NULL AFTER driver_staff_id;
ALTER TABLE trips ADD CONSTRAINT fk_trips_conductor FOREIGN KEY (conductor_staff_id) REFERENCES staff_members(id) ON DELETE SET NULL;
