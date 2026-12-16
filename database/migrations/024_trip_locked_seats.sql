-- Lets office staff block specific seats on a trip from being sold at all
-- (mechanical fault, VIP hold, etc.), separate from booked/reserved. A
-- single comment explains the current lock (shown to staff, not customers).
ALTER TABLE trips
    ADD COLUMN locked_seats VARCHAR(500) NULL,
    ADD COLUMN locked_seats_comment VARCHAR(255) NULL;
