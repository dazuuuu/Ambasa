-- Lets a frontdesk/conductor account record that they handed cash on hand
-- over to a manager/admin/superadmin, for the My Sales "Cash Forward" feature.
CREATE TABLE IF NOT EXISTS cash_forwards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_user INT UNSIGNED NOT NULL,
    to_user INT UNSIGNED NOT NULL,
    forward_date DATE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    comment VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (from_user) REFERENCES admin_users(id),
    FOREIGN KEY (to_user) REFERENCES admin_users(id),
    INDEX cash_forwards_from_date (from_user, forward_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
