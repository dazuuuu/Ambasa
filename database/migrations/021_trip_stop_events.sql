-- Actual departure timestamp for a trip (separate from the scheduled
-- departure_time, which is just a time-of-day on the route template).
ALTER TABLE trips ADD COLUMN actual_departure_at DATETIME NULL AFTER status;

-- Per-trip, per-stop arrival/departure tracking, created lazily the first
-- time staff at that stop tick "arrived" or "departed" for a given trip.
CREATE TABLE IF NOT EXISTS trip_stop_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    office_id INT NOT NULL,
    arrived_at DATETIME NULL,
    departed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY trip_office (trip_id, office_id),
    FOREIGN KEY (trip_id) REFERENCES trips(id),
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
