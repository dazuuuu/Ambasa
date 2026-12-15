-- Phase 2: a route can be served by more than one bus, rotating in a fixed
-- order instead of always the same single bus. E.g. Nairobi -> Moyale can
-- rotate Bus A / Bus C every other day, so the fleet keeps moving (a bus
-- that just arrived somewhere is free to run the return leg of a different
-- route) without anyone re-assigning buses by hand every day.
-- With no rows here for a route, routes.bus_id is still used as-is.

CREATE TABLE IF NOT EXISTS route_bus_rotation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    bus_id INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_bus_position (route_id, position),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
