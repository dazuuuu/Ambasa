-- Store one schedule per pair of major offices. Position runs from the lower ID.
CREATE TABLE IF NOT EXISTS point_fares (
    first_office_id INT NOT NULL,
    second_office_id INT NOT NULL,
    pickup_point_id INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    from_first DECIMAL(8,2) NULL,
    from_second DECIMAL(8,2) NULL,
    PRIMARY KEY (first_office_id,second_office_id,pickup_point_id),
    FOREIGN KEY (first_office_id) REFERENCES offices(id),
    FOREIGN KEY (second_office_id) REFERENCES offices(id),
    FOREIGN KEY (pickup_point_id) REFERENCES pickup_points(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE route_stops ADD COLUMN automatic TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN pickup_price DECIMAL(8,2) NULL;
