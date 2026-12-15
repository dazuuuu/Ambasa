ALTER TABLE trip_passengers
    ADD COLUMN payment_reference VARCHAR(60) NULL AFTER mpesa_receipt;

ALTER TABLE trip_passengers
    MODIFY COLUMN payment_method ENUM('mpesa', 'cash', 'manual', 'pending') NOT NULL DEFAULT 'pending';
