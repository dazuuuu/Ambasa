-- A frontdesk-initiated request to cancel a paid booking. The seat/ticket
-- stays occupied until a manager/admin/superadmin approves it — approving
-- reuses the existing reset (trip_passengers.reset_backup) flow to actually
-- free the seat. The row is kept regardless of outcome, with the
-- passenger's name/seat captured at request time, so the history survives
-- even if the booking itself is later reset or its seat reassigned.
CREATE TABLE cancel_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    passenger_id INT UNSIGNED NOT NULL,
    trip_id INT UNSIGNED NOT NULL,
    passenger_name VARCHAR(150) NOT NULL,
    seat_label VARCHAR(20) NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(255) NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cancel_requests_passenger (passenger_id),
    INDEX idx_cancel_requests_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
