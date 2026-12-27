-- Routes and trips no longer require a bus. A route is just a fixed
-- schedule/fare template; a trip is just that schedule on one date. Which
-- actual vehicle runs it is a separate, same-day decision superadmin/admin/
-- manager makes later (Assign Bus) — booking and ticketing must work fully
-- before that decision is made.
ALTER TABLE routes MODIFY COLUMN bus_id INT UNSIGNED NULL;
ALTER TABLE trips MODIFY COLUMN bus_id INT UNSIGNED NULL;
