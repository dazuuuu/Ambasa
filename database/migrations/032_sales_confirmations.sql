CREATE TABLE IF NOT EXISTS frontdesk_sales_confirmations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id INT UNSIGNED NOT NULL,
    office_id INT NULL,
    sale_date DATE NOT NULL,
    ticket_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
    parcel_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
    grand_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    confirmed_at DATETIME NULL,
    collected_by INT UNSIGNED NULL,
    collected_at DATETIME NULL,
    status ENUM('pending_collection', 'collected') NOT NULL DEFAULT 'pending_collection',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_frontdesk_sale_day (staff_id, sale_date),
    FOREIGN KEY (staff_id) REFERENCES admin_users(id),
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (collected_by) REFERENCES admin_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
