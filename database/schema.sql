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
    -- Optional — sign-in and every credential reset go by SMS to `phone` now.
    email VARCHAR(150) NULL UNIQUE,
    -- Stored sign-in name for the unified login page; NULL until a
    -- superadmin manually generates one via "Reset login".
    username VARCHAR(50) NULL UNIQUE,
    phone VARCHAR(20) NULL,
    phone_secondary VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    -- Frontdesk and conductors can keep their PIN alongside a chosen password.
    pin_hash VARCHAR(255) NULL,
    staff_verified_at DATETIME NULL,
    -- One-time code texted during the forced first-login reset flow (any
    -- tier): must_change_password -> OTP -> new PIN/password.
    otp_hash VARCHAR(255) NULL,
    otp_expires_at DATETIME NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    role ENUM('superadmin', 'admin') NOT NULL DEFAULT 'admin',
    -- Explicit tier/type, since Manager and Admin share the same permission
    -- set and Conductor (PIN login, like Frontdesk) would otherwise be
    -- indistinguishable from Frontdesk by permissions alone.
    account_type ENUM('frontdesk', 'manager', 'admin', 'superadmin', 'conductor') NULL,
    office_id INT NULL,
    id_number VARCHAR(30) NULL,
    -- Photo of their ID card, taken/uploaded at account creation.
    id_document_path VARCHAR(255) NULL,
    -- Optional — can be left blank and uploaded later by the staff member themselves.
    passport_path VARCHAR(255) NULL,
    photo_path VARCHAR(255) NULL,
    status ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    -- Comma-separated feature keys for a limited 'admin' account, e.g. "dashboard,routes,bookings".
    -- Ignored for 'superadmin', which always has every feature plus user management.
    permissions VARCHAR(255) NULL,
    report_permissions TEXT NULL,
    printer_paper_size ENUM('thermal80', 'a4') NOT NULL DEFAULT 'thermal80',
    printer_auto_print TINYINT(1) NOT NULL DEFAULT 1,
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
    -- Set once this staff record is "converted" into a real admin_users login
    -- (Frontdesk or Conductor), so it isn't converted twice.
    admin_user_id INT UNSIGNED NULL,
    years_experience SMALLINT UNSIGNED NULL,
    email VARCHAR(150) NULL,
    office_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (profession_id) REFERENCES professions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS main_locations (
    name VARCHAR(100) PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO main_locations (name) VALUES ('Nairobi'), ('Moyale');

CREATE TABLE IF NOT EXISTS offices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    main_location VARCHAR(100) NULL,
    FOREIGN KEY (main_location) REFERENCES main_locations(name),
    location VARCHAR(150) NULL,
    -- Major offices are route termini (origin/destination); small offices are stops only.
    is_major TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO offices (name, main_location, is_major)
SELECT CONCAT(town, ' Office'), town, 1
FROM (SELECT 'Nairobi' AS town UNION ALL SELECT 'Moyale') AS termini
WHERE NOT EXISTS (SELECT 1 FROM offices);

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
    -- Per-trip driver, auto-filled from the bus's default driver but
    -- overridable when assigning it from the Manifest page.
    driver_staff_id INT NULL,
    office_id INT NULL,
    arrival_office_id INT NULL,
    route_id INT NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    travel_date DATE NOT NULL,
    departure_time TIME NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    status ENUM('scheduled', 'departed', 'arrived', 'cancelled') NOT NULL DEFAULT 'scheduled',
    -- Which channel this specific bus/trip is offered on — lets two buses on
    -- the same route/date be restricted differently (default both).
    visibility ENUM('both','online','office') NOT NULL DEFAULT 'both',
    -- Actual departure moment, ticked by Manager/Frontdesk at the origin office — distinct
    -- from departure_time, which is only the route's scheduled time-of-day.
    actual_departure_at DATETIME NULL,
    -- Comma-separated seat numbers office staff have blocked from sale on this
    -- trip (mechanical fault, VIP hold, etc.), with one shared comment shown
    -- to staff explaining why.
    locked_seats VARCHAR(500) NULL,
    locked_seats_comment VARCHAR(255) NULL,
    locked_seats_by INT NULL,
    locked_seats_at DATETIME NULL,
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

CREATE TABLE IF NOT EXISTS pickup_points (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    town VARCHAR(100) NOT NULL,
    -- NULL = general-purpose, offered on every route through this town, same
    -- fare everywhere. Set = this point only applies to (and is priced for)
    -- that one route — the same name can exist twice, once per direction,
    -- each with its own fare.
    route_id INT NULL,
    stop_type ENUM('major', 'dropoff') NOT NULL DEFAULT 'dropoff',
    name VARCHAR(150) NOT NULL,
    price DECIMAL(8,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (town),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Store one schedule per pair of major offices. Position runs from the lower ID.
CREATE TABLE IF NOT EXISTS point_fares (
    first_office_id INT NOT NULL,
    second_office_id INT NOT NULL,
    pickup_point_id INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    from_first DECIMAL(8,2) NULL,
    from_second DECIMAL(8,2) NULL,
    to_first DECIMAL(8,2) NULL,
    to_second DECIMAL(8,2) NULL,
    PRIMARY KEY (first_office_id,second_office_id,pickup_point_id),
    FOREIGN KEY (first_office_id) REFERENCES offices(id),
    FOREIGN KEY (second_office_id) REFERENCES offices(id),
    FOREIGN KEY (pickup_point_id) REFERENCES pickup_points(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Intermediate stops a route passes through on the way to its final
-- destination, each with its own fare priced from the route's origin.
CREATE TABLE IF NOT EXISTS route_stops (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    -- A stop is either a real office OR a named pickup/drop-off point
    -- (a street/stage from pickup_points) — exactly one of these two is set.
    office_id INT NULL,
    pickup_point_id INT UNSIGNED NULL,
    stop_name VARCHAR(150) NULL,
    stop_order INT UNSIGNED NOT NULL,
    automatic TINYINT(1) NOT NULL DEFAULT 0,
    pickup_price DECIMAL(8,2) NULL,
    price DECIMAL(8,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_stop_order (route_id, stop_order),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    FOREIGN KEY (office_id) REFERENCES offices(id),
    FOREIGN KEY (pickup_point_id) REFERENCES pickup_points(id)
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

-- Lets a route show one or more office phone numbers to online customers on
-- the manual Paybill payment page, so they can call to confirm their payment.
CREATE TABLE IF NOT EXISTS route_phones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    phone VARCHAR(20) NOT NULL,
    label VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
    INDEX (route_id)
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
    created_by INT NULL,
    reprint_count INT NOT NULL DEFAULT 0,
    last_reprinted_at TIMESTAMP NULL,
    last_reprinted_by INT NULL,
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
    -- Shown on the ticket SMS for the customer to quote when inquiring/tracking.
    pnr VARCHAR(20) NULL,
    -- Chosen at booking — where within the origin area they want picked up
    -- (from pickup_points, or freely typed for a flexible cross-office booking).
    pickup_point VARCHAR(100) NULL,
    -- Same idea at the destination end.
    dropoff_point VARCHAR(100) NULL,
    boarded TINYINT(1) NOT NULL DEFAULT 0,
    -- Conductor ticks this once the passenger has got off the bus at their stop.
    alighted_at DATETIME NULL,
    -- An online booking paid by manual Paybill (payment_method='manual') sits
    -- pending until a frontdesk/manager/admin confirms the money landed and
    -- approves it here.
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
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
    group_token VARCHAR(64) NULL,
    waybill_number VARCHAR(30) NULL,
    delivered_at_office VARCHAR(100) NULL,
    driver_received_at TIMESTAMP NULL,
    driver_delivered_at TIMESTAMP NULL,
    origin VARCHAR(100) NOT NULL,
    destination VARCHAR(100) NOT NULL,
    item_name VARCHAR(191) NOT NULL,
    packaging_type VARCHAR(100) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    weight DECIMAL(8,2) NULL,
    at_owners_risk TINYINT(1) NOT NULL DEFAULT 0,
    description TEXT NULL,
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
    reprint_count INT NOT NULL DEFAULT 0,
    last_reprinted_at TIMESTAMP NULL,
    last_reprinted_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    picked_up_at TIMESTAMP NULL,
    picked_up_by INT UNSIGNED NULL,
    -- Conductor confirms it's physically loaded on the bus, then that the
    -- bus has arrived with it — a separate step from the office actually
    -- receiving it (see received_by/received_at below).
    conductor_loaded_at DATETIME NULL,
    conductor_loaded_by INT UNSIGNED NULL,
    conductor_arrived_at DATETIME NULL,
    conductor_arrived_by INT UNSIGNED NULL,
    FOREIGN KEY (origin_office_id) REFERENCES offices(id),
    FOREIGN KEY (destination_office_id) REFERENCES offices(id),
    FOREIGN KEY (trip_id) REFERENCES trips(id),
    INDEX parcels_group (group_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Saved price per item name, so staff can look up a standard price while
-- booking a consignment instead of guessing every time.
CREATE TABLE IF NOT EXISTS parcel_item_prices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(191) NOT NULL UNIQUE,
    price DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

-- Internal admin-to-admin notifications (office staff <-> their manager/admin,
-- and manager <-> manager), shown in an inbox page and popped up live via polling.
CREATE TABLE IF NOT EXISTS admin_notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id INT UNSIGNED NOT NULL,
    recipient_id INT UNSIGNED NULL,
    recipient_office_id INT NULL,
    recipient_scope ENUM('user', 'office_staff', 'managers') NOT NULL DEFAULT 'user',
    message VARCHAR(500) NOT NULL,
    delivered_to TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES admin_users(id),
    FOREIGN KEY (recipient_id) REFERENCES admin_users(id),
    FOREIGN KEY (recipient_office_id) REFERENCES offices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_notification_reads (
    notification_id INT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id, admin_id),
    FOREIGN KEY (notification_id) REFERENCES admin_notifications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

CREATE TABLE IF NOT EXISTS website_content (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('home','services','blog') NOT NULL,
    title VARCHAR(150) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    image_path VARCHAR(160) NULL,
    price DECIMAL(10,2) NULL,
    published_at DATETIME NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX website_public (kind, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO website_content (id, kind, title, body, published_at)
VALUES (1, 'home', 'Your Journey of Exploration Begins Here!',
    'Experience the comfort of Kenya’s open road as you travel the Nairobi–Marsabit–Moyale corridor with Ambasa Liner — reliable coaches, friendly crew, every single day.', NOW())
ON DUPLICATE KEY UPDATE id = id;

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
ALTER TABLE parcels ADD COLUMN received_by INT UNSIGNED NULL,
    ADD COLUMN received_at DATETIME NULL,
    ADD INDEX parcels_received (received_by,received_at),
    ADD INDEX parcels_sent (recorded_by,created_at);

CREATE TABLE passenger_profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    passenger_name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL DEFAULT '',
    id_number VARCHAR(30) NOT NULL DEFAULT '',
    gender VARCHAR(10) NOT NULL DEFAULT '',
    last_booking INT UNSIGNED NOT NULL,
    UNIQUE KEY profile_details (passenger_name,phone,id_number,gender)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO passenger_profiles (passenger_name,phone,id_number,gender,last_booking)
SELECT TRIM(passenger_name),COALESCE(phone,''),COALESCE(id_number,''),COALESCE(gender,''),MAX(id)
FROM trip_passengers WHERE payment_status!='failed' AND TRIM(passenger_name)!=''
GROUP BY TRIM(passenger_name),COALESCE(phone,''),COALESCE(id_number,''),COALESCE(gender,'');

ALTER TABLE expenses
    ADD approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    ADD reviewed_by INT UNSIGNED NULL,
    ADD reviewed_at DATETIME NULL,
    ADD review_note VARCHAR(255) NULL,
    ADD desk_expense TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX expense_review (recorded_by,office_id,expense_date,approval_status);
UPDATE expenses SET approval_status='approved', review_note='Recorded before expense review was introduced';
ALTER TABLE frontdesk_sales_confirmations
    ADD approved_expenses DECIMAL(12,2) NOT NULL DEFAULT 0,
    ADD net_collected DECIMAL(12,2) NULL;

ALTER TABLE parcels ADD COLUMN payment_reference VARCHAR(60) NULL;

ALTER TABLE admin_notifications
    ADD event_type ENUM('message','departure','confirmed','collected') NOT NULL DEFAULT 'message',
    ADD sale_date DATE NULL,
    ADD INDEX notification_events (event_type,recipient_office_id,id);
ALTER TABLE admin_notification_reads ADD deleted_at DATETIME NULL;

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
