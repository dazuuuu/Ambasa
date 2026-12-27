-- The old uniq_trip_seat(trip_id, seat_number) key blocked a seat from ever
-- being rebooked once reset: the reset ("failed") row is kept permanently
-- for the record, so it went on occupying that unique slot forever, and a
-- genuine new booking on the same seat would crash with a duplicate-key
-- error instead of being refused with a clear message. This generated
-- column is NULL for any failed/reset row (NULLs don't collide in a MySQL
-- unique index), so the unique constraint now only ever applies to the
-- single currently-active booking per seat per trip — still a hard,
-- DB-level guarantee that two active passengers can never share a seat.
ALTER TABLE trip_passengers
    ADD COLUMN IF NOT EXISTS active_seat_key VARCHAR(30)
        GENERATED ALWAYS AS (IF(payment_status <> 'failed', CONCAT(trip_id, '-', seat_number), NULL)) VIRTUAL;

-- The trip_id -> trips.id foreign key relies on an index starting with
-- trip_id; uniq_trip_seat was the only one, so a plain index must replace
-- it before that composite unique key can be dropped.
ALTER TABLE trip_passengers ADD INDEX IF NOT EXISTS idx_trip_id (trip_id);
ALTER TABLE trip_passengers DROP INDEX IF EXISTS uniq_trip_seat;
ALTER TABLE trip_passengers ADD UNIQUE KEY IF NOT EXISTS uniq_trip_seat_active (active_seat_key);
