INSERT INTO sms_templates (template_key, label, category, body, placeholders)
VALUES (
    'ticket_manual_paid', 'Ticket paid (manual record)', 'ticket',
    'Ambasa Liner: Receipt {receipt} — {name}, seat(s) {seat}, {origin} to {destination}. Payment recorded (ref: {reference}). Thank you!',
    '{receipt},{name},{seat},{origin},{destination},{reference}'
)
ON DUPLICATE KEY UPDATE template_key = template_key;
