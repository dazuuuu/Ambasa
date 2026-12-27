-- A parcel dispatched as a standalone cargo run (not tied to a passenger
-- trip) needs its own vehicle reference — trip_id covers the "dispatch to
-- an existing trip" case, this covers "dispatch to a van" instead.
-- (Its foreign key is added in 069, once the column's type matches buses.id.)
ALTER TABLE parcels ADD COLUMN dispatched_bus_id INT NULL AFTER trip_id;
