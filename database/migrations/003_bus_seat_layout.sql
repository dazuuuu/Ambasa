-- Custom per-bus seat layouts (driver/co-driver, seat labeller) instead of one
-- fixed 49-seat template. seat_layout stores {rows, cols, seats:[{row,col,label}]}.

ALTER TABLE buses
    ADD COLUMN driver_name VARCHAR(100) NULL AFTER plate_number,
    ADD COLUMN co_driver_name VARCHAR(100) NULL AFTER driver_name,
    ADD COLUMN seat_layout JSON NULL AFTER total_seats;

ALTER TABLE trip_passengers
    ADD COLUMN seat_label VARCHAR(20) NULL AFTER seat_number;
