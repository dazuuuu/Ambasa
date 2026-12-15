-- Doubles as a general office inbox: a complaint, or a "send a parcel"
-- pre-request a customer submits online before dropping the parcel off in
-- person to be priced and booked by staff. Routed the same way either kind.
CREATE TABLE IF NOT EXISTS complaints (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('complaint', 'send_request') NOT NULL DEFAULT 'complaint',
    office_id INT NULL,
    parcel_code VARCHAR(40) NULL,
    customer_name VARCHAR(150) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
