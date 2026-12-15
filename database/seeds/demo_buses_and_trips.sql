-- Optional demo data — a couple of buses and a few upcoming trips so the
-- booking flow has something to show. Not run automatically by migrate.php;
-- apply by hand only if you want sample data:
--   mysql -u USER -p DATABASE < database/seeds/demo_buses_and_trips.sql

INSERT IGNORE INTO buses (id, name, plate_number, total_seats) VALUES
  (1, 'Ambasa Liner — Scania Touring', 'KDB 221X', 49),
  (2, 'Ambasa Liner — Zhongtong', 'KDC 884Y', 49);

INSERT INTO trips (bus_id, origin, destination, travel_date, departure_time, price) VALUES
  (1, 'Nairobi', 'Moyale', CURDATE() + INTERVAL 1 DAY, '19:00:00', 2500),
  (2, 'Nairobi', 'Moyale', CURDATE() + INTERVAL 2 DAY, '19:30:00', 2500),
  (1, 'Moyale', 'Nairobi', CURDATE() + INTERVAL 1 DAY, '18:00:00', 2500),
  (2, 'Moyale', 'Nairobi', CURDATE() + INTERVAL 2 DAY, '18:30:00', 2500);
