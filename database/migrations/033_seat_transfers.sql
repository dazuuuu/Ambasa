CREATE TABLE IF NOT EXISTS seat_transfers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    passenger_id INT UNSIGNED NOT NULL,
    receipt_number VARCHAR(30) NOT NULL,
    previous_name VARCHAR(150) NOT NULL,
    new_name VARCHAR(150) NOT NULL,
    transferred_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX transfer_date_user (created_at, transferred_by),
    INDEX transfer_passenger (passenger_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
