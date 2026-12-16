-- Named boarding/drop-off stops within a town (e.g. "Biashara Street",
-- "Industrial Area") — NOT offices, just places along a route where
-- passengers like to be picked up or dropped. Used as the pickup/drop-off
-- choice on both the public booking form and the office walk-in form.
CREATE TABLE IF NOT EXISTS pickup_points (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Matches a trip's origin/destination string (e.g. "Nairobi", "Moyale"),
    -- so the point can be offered only when relevant to that trip.
    town VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (town)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE trip_passengers
    ADD COLUMN dropoff_point VARCHAR(100) NULL AFTER pickup_point;
