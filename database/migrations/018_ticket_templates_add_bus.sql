UPDATE sms_templates SET
    body = 'Ambasa Liner: Booking confirmed for {name}, seat {seat}, bus {bus}, {origin} to {destination}. Receipt: {receipt}. Thank you!',
    placeholders = '{name},{seat},{bus},{origin},{destination},{receipt}'
WHERE template_key = 'ticket_booked';

UPDATE sms_templates SET
    body = 'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, bus {bus}, {origin} to {destination}. Paid KES {amount} (M-Pesa). Thank you!',
    placeholders = '{receipt},{name},{seat},{bus},{origin},{destination},{amount}'
WHERE template_key = 'ticket_mpesa_paid';

UPDATE sms_templates SET
    body = 'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, bus {bus}, {origin} to {destination}. Paid KES {amount}. Thank you!',
    placeholders = '{receipt},{name},{seat},{bus},{origin},{destination},{amount}'
WHERE template_key = 'ticket_cash_paid';

UPDATE sms_templates SET
    body = 'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, bus {bus}, {origin} to {destination}. Payment recorded (ref: {reference}). Thank you!',
    placeholders = '{receipt},{name},{seat},{bus},{origin},{destination},{reference}'
WHERE template_key = 'ticket_manual_paid';
