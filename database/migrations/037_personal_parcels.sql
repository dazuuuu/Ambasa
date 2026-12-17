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
