-- Groups the items of one consignment (one waybill, several item rows)
-- together, and gives staff a saved price list per item name.
ALTER TABLE parcels
    ADD COLUMN group_token VARCHAR(64) NULL AFTER trip_id,
    ADD COLUMN waybill_number VARCHAR(30) NULL AFTER group_token,
    ADD COLUMN delivered_at_office VARCHAR(100) NULL AFTER waybill_number,
    ADD COLUMN weight DECIMAL(8,2) NULL AFTER quantity,
    ADD COLUMN at_owners_risk TINYINT(1) NOT NULL DEFAULT 0 AFTER weight,
    ADD COLUMN description TEXT NULL AFTER at_owners_risk,
    ADD INDEX parcels_group (group_token);

CREATE TABLE IF NOT EXISTS parcel_item_prices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(191) NOT NULL UNIQUE,
    price DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
