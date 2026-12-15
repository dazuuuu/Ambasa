-- Real trip/seat booking & ticketing system: buses, scheduled trips, and the
-- passengers (with optional parcel) booked onto each trip's seats.

CREATE TABLE IF NOT EXISTS buses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    plate_number VARCHAR(30) NOT NULL UNIQUE,
    total_seats TINYINT UNSIGNED NOT NULL DEFAULT 49,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS trips (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bus_id INT UNSIGNED NOT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    travel_date DATE NOT NULL,
    departure_time TIME NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    status ENUM('scheduled', 'departed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS trip_passengers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    seat_number TINYINT UNSIGNED NOT NULL,
    passenger_name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    has_parcel TINYINT(1) NOT NULL DEFAULT 0,
    parcel_description VARCHAR(255) NULL,
    parcel_weight_kg DECIMAL(6,2) NULL,
    parcel_count TINYINT UNSIGNED NULL,
    parcel_price DECIMAL(8,2) NULL,
    channel ENUM('online', 'office') NOT NULL DEFAULT 'online',
    payment_method ENUM('mpesa', 'cash', 'pending') NOT NULL DEFAULT 'pending',
    payment_status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    amount DECIMAL(8,2) NOT NULL,
    amount_paid DECIMAL(8,2) NOT NULL DEFAULT 0,
    mpesa_checkout_id VARCHAR(60) NULL,
    mpesa_receipt VARCHAR(40) NULL,
    receipt_number VARCHAR(30) NOT NULL UNIQUE,
    group_token VARCHAR(40) NULL,
    boarded TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_trip_seat (trip_id, seat_number),
    FOREIGN KEY (trip_id) REFERENCES trips(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
