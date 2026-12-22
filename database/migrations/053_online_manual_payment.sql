-- Lets a route show one or more office phone numbers to online customers on
-- the manual Paybill payment page, so they can call to confirm their payment.
CREATE TABLE IF NOT EXISTS route_phones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    phone VARCHAR(20) NOT NULL,
    label VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    INDEX (route_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- An online booking paid by manual Paybill (not the M-Pesa STK push) sits as
-- payment_status='pending', payment_method='manual' until a frontdesk/manager/
-- admin confirms the money landed and approves it here.
ALTER TABLE trip_passengers
    ADD COLUMN approved_by INT UNSIGNED NULL,
    ADD COLUMN approved_at DATETIME NULL;
