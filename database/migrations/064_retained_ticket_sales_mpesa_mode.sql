ALTER TABLE retained_ticket_sales
    ADD COLUMN mpesa_mode ENUM('paybill','agent') NULL AFTER amount_paid;
