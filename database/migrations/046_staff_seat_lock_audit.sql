-- Tracks who locked a trip's seats and when, so the Staff Seats report can
-- show it (the existing locked_seats/locked_seats_comment columns only held
-- the current state, not who set it).
ALTER TABLE trips
    ADD COLUMN locked_seats_by INT NULL AFTER locked_seats_comment,
    ADD COLUMN locked_seats_at DATETIME NULL AFTER locked_seats_by;
