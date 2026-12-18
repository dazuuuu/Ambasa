-- Inherit the office column's charset and collation on both MySQL and MariaDB.
CREATE TABLE main_locations (PRIMARY KEY (name)) ENGINE=InnoDB
AS SELECT DISTINCT main_location AS name FROM offices
WHERE main_location IS NOT NULL AND TRIM(main_location) <> '';

UPDATE offices SET main_location=NULL WHERE TRIM(main_location)='';
ALTER TABLE offices ADD CONSTRAINT fk_office_main_location
    FOREIGN KEY (main_location) REFERENCES main_locations(name);
