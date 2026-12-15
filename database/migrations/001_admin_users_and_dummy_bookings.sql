-- Admin accounts (superadmin + limited admins) and the sample "bookings" table
-- used for the dashboard's demo charts.

CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('superadmin', 'admin') NOT NULL DEFAULT 'admin',
    -- Comma-separated feature keys for a limited 'admin' account, e.g. "dashboard,routes,bookings".
    -- Ignored for 'superadmin', which always has every feature plus user management.
    permissions VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    destination_slug VARCHAR(100) NOT NULL,
    passenger_name VARCHAR(150) NOT NULL,
    amount DECIMAL(8,2) NOT NULL,
    payment_method ENUM('cash', 'card', 'mobile_money') NOT NULL DEFAULT 'mobile_money',
    status ENUM('confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    travel_date DATE NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
