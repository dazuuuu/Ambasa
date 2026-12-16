-- Internal admin-to-admin notifications (office staff <-> their manager/admin,
-- and manager <-> manager), shown in an inbox page and popped up live via polling.
CREATE TABLE IF NOT EXISTS admin_notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id INT UNSIGNED NOT NULL,
    -- Exactly one of these three identifies the audience.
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
