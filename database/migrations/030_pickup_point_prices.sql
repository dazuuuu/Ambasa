-- Named pickup/drop-off places can have their own fare for the route segment.
ALTER TABLE pickup_points
    ADD COLUMN price DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER name;
