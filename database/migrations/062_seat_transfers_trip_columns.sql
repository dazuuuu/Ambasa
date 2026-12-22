ALTER TABLE seat_transfers
    ADD COLUMN from_trip_id INT UNSIGNED NULL AFTER new_name,
    ADD COLUMN to_trip_id INT UNSIGNED NULL AFTER from_trip_id;
