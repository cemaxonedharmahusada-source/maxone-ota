USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN transport_hiace_rate BIGINT UNSIGNED NOT NULL DEFAULT 500000 AFTER transport_rate;

UPDATE settings
SET transport_rate = 200000, transport_hiace_rate = 500000
WHERE id = 1;

ALTER TABLE room_bookings
  ADD COLUMN transport_vehicle ENUM('avanza','hiace') NULL AFTER transport_addon;
