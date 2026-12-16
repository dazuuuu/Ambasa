-- Links a pickup/drop-off point to a specific route, and distinguishes a
-- "major stop" (a key stage on that route, shown prominently) from an
-- ordinary drop-off point along it. A NULL route_id means the point is
-- general-purpose and offered on every route through its town, same as before.
ALTER TABLE pickup_points ADD COLUMN route_id INT NULL AFTER town;
ALTER TABLE pickup_points ADD COLUMN stop_type ENUM('major', 'dropoff') NOT NULL DEFAULT 'dropoff' AFTER route_id;
ALTER TABLE pickup_points ADD CONSTRAINT fk_pickup_points_route FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL;
