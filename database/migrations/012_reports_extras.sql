-- Travel manifest needs to show, per passenger, whether they're alighting at
-- an intermediate stop or riding to the final destination, and whether they
-- have luggage — neither was tracked before.
ALTER TABLE trip_passengers
    ADD COLUMN drop_off_office_id INT NULL AFTER phone,
    ADD COLUMN has_luggage TINYINT(1) NOT NULL DEFAULT 0 AFTER drop_off_office_id,
    ADD COLUMN luggage_description VARCHAR(255) NULL AFTER has_luggage;

ALTER TABLE trip_passengers
    ADD CONSTRAINT fk_trip_passengers_dropoff FOREIGN KEY (drop_off_office_id) REFERENCES offices(id);

-- A parcel is now sent on a specific physical trip (a bus on a date), not
-- just "between these two offices" — so that marking that trip's bus
-- arrived can bulk-notify every parcel riding on it in one action.
ALTER TABLE parcels
    ADD COLUMN trip_id INT UNSIGNED NULL AFTER destination_office_id,
    ADD COLUMN driver_received_at TIMESTAMP NULL,
    ADD COLUMN driver_delivered_at TIMESTAMP NULL;

ALTER TABLE parcels
    ADD CONSTRAINT fk_parcels_trip FOREIGN KEY (trip_id) REFERENCES trips(id);
