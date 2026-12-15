-- Simple key/value store for sitewide toggles — starts with the online
-- booking on/off switch; more flags can reuse this table later.
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (setting_key, setting_value) VALUES ('online_booking_enabled', '1')
    ON DUPLICATE KEY UPDATE setting_key = setting_key;
