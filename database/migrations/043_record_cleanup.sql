-- Keep money separately only for a bookings-only cleanup.
CREATE TABLE retained_ticket_sales (
    id INT UNSIGNED PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL,
    channel VARCHAR(12) NOT NULL,
    payment_method VARCHAR(12) NOT NULL,
    payment_status VARCHAR(12) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    amount_paid DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contact directory entries contain no ticket, seat or payment details.
CREATE TABLE retained_contacts (
    passenger_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    last_activity DATETIME NOT NULL,
    PRIMARY KEY (passenger_name,phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Aggregate staff reports only. Never feed these into active collections.
CREATE TABLE staff_report_totals (
    seller INT UNSIGNED NOT NULL,
    sale_day DATE NOT NULL,
    kind VARCHAR(24) NOT NULL,
    method VARCHAR(16) NOT NULL,
    quantity INT NOT NULL,
    total DECIMAL(16,2) NOT NULL,
    INDEX staff_day (seller,sale_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cleanup_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED NOT NULL,
    scope VARCHAR(32) NOT NULL,
    counts TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
