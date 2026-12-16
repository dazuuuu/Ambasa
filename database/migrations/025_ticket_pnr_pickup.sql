-- Each ticket now gets its own PNR (shown on the SMS so a customer can quote
-- it when tracking/inquiring) and an optional pickup point chosen at booking.
ALTER TABLE trip_passengers
    ADD COLUMN pnr VARCHAR(20) NULL,
    ADD COLUMN pickup_point VARCHAR(100) NULL;

-- Full structured ticket SMS (all caps, matches the printed-ticket format)
-- replaces the old one-line confirmations for every ticket trigger.
UPDATE sms_templates SET
    body = 'AMBASA LINER TICKET\nNAME:{name}\nROUTE:{origin} TO {destination}\nPICKUP:{pickup}\nTRAVEL DATE:{travel_date}\nDEPARTURE TIME:{departure_time}\nSEAT:{seat}\nPNR NO:{pnr}\nBOOKING ID:BTC{booking_id}\nCOST:{cost}',
    placeholders = '{name},{origin},{destination},{pickup},{travel_date},{departure_time},{seat},{pnr},{booking_id},{cost}'
WHERE template_key IN ('ticket_booked', 'ticket_mpesa_paid', 'ticket_manual_paid', 'ticket_cash_paid');

UPDATE sms_templates SET
    body = 'Dear customer, {code} has been booked for sending to {destination}. Thank you for using ambasaliner. Inquiry number {inquiry_phone}',
    placeholders = '{code},{destination},{inquiry_phone}'
WHERE template_key = 'parcel_booked_recipient';

INSERT INTO sms_templates (template_key, label, category, body, placeholders)
SELECT 'parcel_booked_recipient', 'Parcel booked (recipient notice)', 'parcel',
    'Dear customer, {code} has been booked for sending to {destination}. Thank you for using ambasaliner. Inquiry number {inquiry_phone}',
    '{code},{destination},{inquiry_phone}'
WHERE NOT EXISTS (SELECT 1 FROM sms_templates WHERE template_key = 'parcel_booked_recipient');

UPDATE sms_templates SET
    body = 'Dear customer your parcel {code} has been sent from {origin}. We will notify you when your parcel arrives in {destination} Office.Thank you for using ambasaliner. Inquiry number {inquiry_phone}',
    placeholders = '{code},{origin},{destination},{inquiry_phone}'
WHERE template_key = 'parcel_booked';

UPDATE sms_templates SET
    body = 'Your parcel through ambasaliner. {code} is ready for pick up from {destination}. Remember to carry your original national ID.You will need to show this SMS at the office to get your parcel.Inquiry number {inquiry_phone}',
    placeholders = '{code},{destination},{inquiry_phone}'
WHERE template_key = 'parcel_arrived_recipient';
