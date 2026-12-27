-- 068 added dispatched_bus_id as a plain signed int, but buses.id is
-- int(10) unsigned — the mismatch is why its FK failed to attach (MySQL
-- error 150). Fix the column's type to match before adding the constraint.
-- (CHANGE COLUMN, not MODIFY: MigrationRunner's "already applied" check for
-- MODIFY ... NULL only looks at nullability, so it would wrongly skip this
-- as a no-op since the column was already nullable — the signed/unsigned
-- change would never actually run. CHANGE COLUMN isn't a shape it
-- recognizes, so it's always attempted, which is what this needs.)
ALTER TABLE parcels CHANGE COLUMN dispatched_bus_id dispatched_bus_id INT UNSIGNED NULL;
ALTER TABLE parcels ADD CONSTRAINT fk_parcels_dispatched_bus FOREIGN KEY (dispatched_bus_id) REFERENCES buses(id) ON DELETE SET NULL;
