-- Ambasa Liner — full cumulative schema, kept as a single reference file.
--
-- To actually set up or migrate a database (including moving this project to a
-- new host), don't run this file directly — use database/migrations/ instead:
--   php database/migrate.php
-- That runs each numbered migration once and tracks what's applied, so it's
-- safe to re-run on an existing database too.

CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    -- Only set for Frontdesk accounts, who sign in with a PIN (texted to `phone`) at /staff/login
    -- instead of a password. Managers and Admins keep using password_hash via /admin.
    pin_hash VARCHAR(255) NULL,
    -- One-time code texted during the forced first-login reset flow (any
    -- tier): must_change_password -> OTP -> new PIN/password.
    otp_hash VARCHAR(255) NULL,
    otp_expires_at DATETIME NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    role ENUM('superadmin', 'admin') NOT NULL DEFAULT 'admin',
    office_id INT NULL,
    id_number VARCHAR(30) NULL,
    photo_path VARCHAR(255) NULL,
    status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    -- Comma-separated feature keys for a limited 'admin' account, e.g. "dashboard,routes,bookings".
    -- Ignored for 'superadmin', which always has every feature plus user management.
    permissions VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Drivers and office employees: HR-style records, no login. Creating an
-- "admin" through the same Staff page instead creates an admin_users row.
CREATE TABLE IF NOT EXISTS professions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    is_driver TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    profession ENUM('driver', 'employee') NOT NULL,
    profession_id INT NULL,
    first_name VARCHAR(60) NOT NULL,
    middle_name VARCHAR(60) NULL,
    last_name VARCHAR(60) NULL,
    phone VARCHAR(20) NOT NULL,
    phone_secondary VARCHAR(20) NULL,
    id_number VARCHAR(30) NULL,
    id_document_path VARCHAR(255) NULL,
    license_document_path VARCHAR(255) NULL,
    photo_path VARCHAR(255) NULL,
    status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    years_experience SMALLINT UNSIGNED NULL,
    email VARCHAR(150) NULL,
    office_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (profession_id) REFERENCES professions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS offices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    location VARCHAR(150) NULL,
    -- Major offices are route termini (origin/destination); small offices are stops only.
    is_major TINYINT(1) NOT NULL DEFAULT 0,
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

-- --- Real trip/seat booking & ticketing system ------------------------------

CREATE TABLE IF NOT EXISTS buses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    plate_number VARCHAR(30) NOT NULL UNIQUE,
    driver_name VARCHAR(100) NULL,
    co_driver_name VARCHAR(100) NULL,
    driver_staff_id INT NULL,
    crew_staff_id INT NULL,
    photo_path VARCHAR(255) NULL,
    color VARCHAR(30) NULL,
    notes TEXT NULL,
    current_office_id INT NULL,
    total_seats TINYINT UNSIGNED NOT NULL DEFAULT 49,
    -- {rows, cols, seats:[{row,col,label}]} from the admin seat labeller. NULL = auto 2-2 grid.
    seat_layout JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS trips (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bus_id INT UNSIGNED NOT NULL,
    office_id INT NULL,
    arrival_office_id INT NULL,
    route_id INT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    travel_date DATE NOT NULL,
    departure_time TIME NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    status ENUM('scheduled', 'departed', 'arrived', 'cancelled') NOT NULL DEFAULT 'scheduled',
    -- Actual departure moment, ticked by Manager/Frontdesk at the origin office — distinct
    -- from departure_time, which is only the route's scheduled time-of-day.
    actual_departure_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Per-trip, per-stop arrival/departure tracking as the bus physically
-- reaches each office along its route — created lazily the first time
-- staff at that stop tick "arrived" or "departed" for a given trip.
CREATE TABLE IF NOT EXISTS trip_stop_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    office_id INT NOT NULL,
    arrived_at DATETIME NULL,
    departed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY trip_office (trip_id, office_id),
    FOREIGN KEY (trip_id) REFERENCES trips(id),
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recurring scheduled route templates: trips are generated from these every
-- day (database/generate_trips.php), instead of being typed in by hand.
CREATE TABLE IF NOT EXISTS routes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT NOT NULL,
    arrival_office_id INT NULL,
    bus_id INT UNSIGNED NOT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    departure_time TIME NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Intermediate stops a route passes through on the way to its final
-- destination, each with its own fare priced from the route's origin.
CREATE TABLE IF NOT EXISTS route_stops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    office_id INT NOT NULL,
    stop_order INT UNSIGNED NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_stop_order (route_id, stop_order),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A route's rotating fleet: an ordered list of buses that take turns
-- running it, day by day. With no rows, routes.bus_id is used as-is.
CREATE TABLE IF NOT EXISTS route_bus_rotation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    bus_id INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_bus_position (route_id, position),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    FOREIGN KEY (bus_id) REFERENCES buses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS trip_passengers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trip_id INT UNSIGNED NOT NULL,
    seat_number TINYINT UNSIGNED NOT NULL,
    seat_label VARCHAR(20) NULL,
    passenger_name VARCHAR(150) NOT NULL,
    id_number VARCHAR(30) NULL,
    gender VARCHAR(10) NULL,
    phone VARCHAR(20) NULL,
    -- NULL = rides to the trip's final destination; set = alights at this stop office along the way.
    drop_off_office_id INT NULL,
    has_luggage TINYINT(1) NOT NULL DEFAULT 0,
    luggage_description VARCHAR(255) NULL,
    has_parcel TINYINT(1) NOT NULL DEFAULT 0,
    parcel_description VARCHAR(255) NULL,
    parcel_weight_kg DECIMAL(6,2) NULL,
    parcel_count TINYINT UNSIGNED NULL,
    parcel_price DECIMAL(8,2) NULL,
    channel ENUM('online', 'office') NOT NULL DEFAULT 'online',
    payment_method ENUM('mpesa', 'cash', 'manual', 'pending') NOT NULL DEFAULT 'pending',
    payment_status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    amount DECIMAL(8,2) NOT NULL,
    amount_paid DECIMAL(8,2) NOT NULL DEFAULT 0,
    mpesa_checkout_id VARCHAR(60) NULL,
    mpesa_receipt VARCHAR(40) NULL,
    -- Reference/code for a manually recorded payment (till number, bank ref,
    -- paybill confirmation typed in from another phone, etc.) — distinct
    -- from mpesa_receipt, which is only ever filled by the STK push flow.
    payment_reference VARCHAR(60) NULL,
    receipt_number VARCHAR(30) NOT NULL UNIQUE,
    group_token VARCHAR(40) NULL,
    boarded TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_trip_seat (trip_id, seat_number),
    FOREIGN KEY (trip_id) REFERENCES trips(id),
    FOREIGN KEY (drop_off_office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Office-level running costs (fuel, repairs, allowances...), so Reports can
-- show real revenue vs expense, not just revenue.
CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    office_id INT NULL,
    category VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    amount DECIMAL(10,2) NOT NULL,
    expense_date DATE NOT NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Parcel sending/receiving: sender picks a route, describes the item, gives
-- recipient + drop-off office, pays, gets a unique pickup code by SMS.
CREATE TABLE IF NOT EXISTS parcels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parcel_code VARCHAR(20) NOT NULL UNIQUE,
    receipt_number VARCHAR(30) NOT NULL UNIQUE,
    origin_office_id INT NULL,
    destination_office_id INT NULL,
    trip_id INT UNSIGNED NULL,
    driver_received_at TIMESTAMP NULL,
    driver_delivered_at TIMESTAMP NULL,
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
    FOREIGN KEY (destination_office_id) REFERENCES offices(id),
    FOREIGN KEY (trip_id) REFERENCES trips(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simple key/value store for sitewide toggles — starts with the online
-- booking on/off switch; more flags can reuse this table later.
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One or more parcels for a booking group, captured once at booking time and
-- priced/collected at the office on pickup.
CREATE TABLE IF NOT EXISTS booking_parcels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_token VARCHAR(64) NOT NULL,
    item_name VARCHAR(191) NOT NULL,
    quantity_kg DECIMAL(8,2) NULL,
    price DECIMAL(10,2) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (group_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sms_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_key VARCHAR(60) NOT NULL UNIQUE,
    label VARCHAR(150) NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'general',
    body TEXT NOT NULL,
    placeholders VARCHAR(255) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
