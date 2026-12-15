CREATE TABLE IF NOT EXISTS sms_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_key VARCHAR(60) NOT NULL UNIQUE,
    label VARCHAR(150) NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'general',
    body TEXT NOT NULL,
    placeholders VARCHAR(255) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO sms_templates (template_key, label, category, body, placeholders) VALUES
('ticket_booked', 'Ticket booked (online/office)', 'ticket', 'Ambasa Liner: Booking confirmed for {name}, seat {seat}, {origin} to {destination}. Receipt: {receipt}. Thank you!', '{name},{seat},{origin},{destination},{receipt}'),
('ticket_mpesa_paid', 'Ticket paid via M-Pesa', 'ticket', 'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, {origin} to {destination}. Paid KES {amount} (M-Pesa). Thank you!', '{receipt},{name},{seat},{origin},{destination},{amount}'),
('ticket_cash_paid', 'Ticket paid via cash', 'ticket', 'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, {origin} to {destination}. Paid KES {amount}. Thank you!', '{receipt},{name},{seat},{origin},{destination},{amount}'),
('trip_reminder', 'Departure reminder', 'ticket', 'Ambasa Liner: Reminder — {name}, your bus ({origin} to {destination}) departs at {time}. Seat {seat}. Receipt {receipt}.', '{name},{origin},{destination},{time},{seat},{receipt}'),
('parcel_booked', 'Parcel booked (sender)', 'parcel', 'Ambasa Liner: Parcel {item} booked, {origin} to {destination}. Pickup code: {code}. Keep this safe — the recipient needs it to collect the parcel. Receipt {receipt}.', '{item},{origin},{destination},{code},{receipt}'),
('parcel_arrived_recipient', 'Parcel arrived (recipient)', 'parcel', 'Ambasa Liner: A parcel ({item}) has arrived for you at our {destination} office. Pickup code: {code}. Bring your ID.', '{item},{destination},{code}'),
('parcel_arrived_sender', 'Parcel arrived (sender)', 'parcel', 'Ambasa Liner: Your parcel {code} ({item}) has arrived safely at our {destination} office.', '{code},{item},{destination}'),
('parcel_picked_up_recipient', 'Parcel picked up (recipient thank-you)', 'parcel', 'Ambasa Liner: You have successfully picked up parcel {code} ({item}). Thank you for choosing Ambasa Liner!', '{code},{item}'),
('parcel_picked_up_sender', 'Parcel picked up (sender notice)', 'parcel', 'Ambasa Liner: Your parcel {code} ({item}) has been picked up by the recipient. Thank you for trusting us with your delivery!', '{code},{item}'),
('office_closed', 'Office closed notice', 'notice', 'Ambasa Liner: Our {office} office will be closed on {date}. For urgent bookings or parcel collection, please contact us or visit another branch. Sorry for the inconvenience.', '{office},{date}'),
('promotion', 'Promotion / offer', 'marketing', 'Ambasa Liner: {offer_text} Book now and travel with us! T&Cs apply.', '{offer_text}')
ON DUPLICATE KEY UPDATE template_key = template_key;
