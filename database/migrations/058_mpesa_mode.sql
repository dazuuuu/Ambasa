ALTER TABLE trip_passengers ADD COLUMN mpesa_mode ENUM('paybill', 'agent') NULL AFTER payment_reference;
ALTER TABLE parcels ADD COLUMN mpesa_mode ENUM('paybill', 'agent') NULL AFTER payment_reference;
