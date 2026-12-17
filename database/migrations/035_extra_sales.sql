CREATE TABLE IF NOT EXISTS extra_sales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt CHAR(24) NOT NULL UNIQUE,
    seller_id INT UNSIGNED NOT NULL,
    category ENUM('vouchers','cargo','upgrades','luggage','other') NOT NULL,
    ticket_id INT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method ENUM('cash','mpesa') NOT NULL,
    mpesa_reference VARCHAR(32) NULL UNIQUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX seller_date (seller_id,created_at),
    INDEX date_seller (created_at,seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
