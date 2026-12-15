-- Phase 1: routes are no longer just a straight line between two offices —
-- a route can pass through intermediate offices (stops) on the way to its
-- final destination, each with its own fare priced from the route's origin
-- (e.g. Nairobi -> Isiolo -> Mandera -> Moyale, each leg a different price).
-- The route's own `price` column stays the fare for the full origin -> final
-- destination trip; route_stops holds only the intermediate stops in order.

CREATE TABLE IF NOT EXISTS route_stops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    office_id INT NOT NULL,
    stop_order INT UNSIGNED NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_stop_order (route_id, stop_order),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
