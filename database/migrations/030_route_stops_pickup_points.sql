-- Lets a route stop be priced to either a real office OR a named
-- pickup/drop-off point (a street/stage, from the pickup_points table),
-- not just offices as before.
ALTER TABLE route_stops MODIFY office_id INT NULL;
ALTER TABLE route_stops ADD COLUMN pickup_point_id INT NULL AFTER office_id;
ALTER TABLE route_stops ADD COLUMN stop_name VARCHAR(150) NULL AFTER pickup_point_id;
ALTER TABLE route_stops ADD CONSTRAINT fk_route_stops_pickup_point FOREIGN KEY (pickup_point_id) REFERENCES pickup_points(id);

UPDATE route_stops rs JOIN offices o ON o.id = rs.office_id SET rs.stop_name = o.name WHERE rs.stop_name IS NULL;
