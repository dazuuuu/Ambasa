-- A manual-Paybill online booking that's still pending 10 minutes after
-- booking gets one reminder SMS (payment details + office number to call),
-- separate from the approval SMS sent once staff confirm the payment.
ALTER TABLE trip_passengers
    ADD COLUMN reminder_sent_at DATETIME NULL;

INSERT INTO sms_templates (template_key, label, category, body, placeholders) VALUES
('booking_payment_reminder', 'Online booking payment reminder (10 min)', 'ticket',
 'Ambasa Liner: Your booking (receipt {receipt}) is still awaiting payment confirmation. Pay via Paybill {paybill}, account {account}, amount KES {amount}. Call {phone} to confirm.',
 '{receipt},{paybill},{account},{amount},{phone}')
ON DUPLICATE KEY UPDATE template_key = template_key;
