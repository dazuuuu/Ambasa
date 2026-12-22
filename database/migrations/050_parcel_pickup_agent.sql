-- Records which staff member handed a parcel to its recipient, so the
-- Parcel Collection Report can show the real counter agent instead of
-- whoever happened to receive the incoming batch.
ALTER TABLE parcels ADD COLUMN picked_up_by INT UNSIGNED NULL AFTER picked_up_at;
