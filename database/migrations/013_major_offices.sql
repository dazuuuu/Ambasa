-- Major offices are the main termini a route can start or end at (e.g.
-- Nairobi, Moyale); small offices are the ones in between a route only
-- stops through. Routes pick their origin/destination from major offices
-- only; stops can be any office.
ALTER TABLE offices ADD COLUMN is_major TINYINT(1) NOT NULL DEFAULT 0 AFTER location;
