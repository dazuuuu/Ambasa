-- Conductor portal: mark a passenger as having alighted (got off the bus),
-- and let a conductor confirm a parcel is physically loaded on the bus and
-- later that the bus has arrived with it at its destination office — a
-- separate step from the office actually receiving it (StaffRecords::receive).
ALTER TABLE trip_passengers ADD COLUMN alighted_at DATETIME NULL;
ALTER TABLE parcels
    ADD COLUMN conductor_loaded_at DATETIME NULL,
    ADD COLUMN conductor_loaded_by INT UNSIGNED NULL,
    ADD COLUMN conductor_arrived_at DATETIME NULL,
    ADD COLUMN conductor_arrived_by INT UNSIGNED NULL;
