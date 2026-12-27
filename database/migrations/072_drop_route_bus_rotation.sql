-- Auto bus-rotation was removed: trips no longer auto-assign a bus, so this
-- table (and its admin UI/backend) is dead. Drop it.
DROP TABLE IF EXISTS route_bus_rotation;
