-- Parcel sending/receiving: sender picks a route, describes the item, gives
-- recipient + drop-off office, pays, gets a unique pickup code by SMS. The
-- drop-off office later notifies the recipient and verifies their ID before
-- release. Lost parcels can be investigated, and a refund books a company
-- expense rather than silently vanishing from the books.

CREATE TABLE IF NOT EXISTS parcels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parcel_code VARCHAR(20) NOT NULL UNIQUE,
    receipt_number VARCHAR(30) NOT NULL UNIQUE,

    origin_office_id INT NULL,
    destination_office_id INT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,

    item_name VARCHAR(191) NOT NULL,
    packaging_type VARCHAR(100) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    cost DECIMAL(10,2) NOT NULL,

    sender_name VARCHAR(150) NOT NULL,
    sender_id_number VARCHAR(30) NULL,
    sender_phone VARCHAR(20) NOT NULL,

    recipient_name VARCHAR(150) NOT NULL,
    recipient_id_number VARCHAR(30) NULL,
    recipient_phone VARCHAR(20) NOT NULL,

    payment_method ENUM('mpesa', 'cash', 'pending') NOT NULL DEFAULT 'pending',
    payment_status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
    mpesa_checkout_id VARCHAR(60) NULL,
    mpesa_receipt VARCHAR(40) NULL,

    status ENUM('in_transit', 'arrived', 'picked_up', 'lost', 'refunded') NOT NULL DEFAULT 'in_transit',
    investigation_notes TEXT NULL,
    recorded_by INT NULL,

    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    picked_up_at TIMESTAMP NULL,

    FOREIGN KEY (origin_office_id) REFERENCES offices(id),
    FOREIGN KEY (destination_office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
