USE maxone_ota;

ALTER TABLE promos
  ADD COLUMN breakfast_guests SMALLINT UNSIGNED NOT NULL DEFAULT 2 AFTER breakfast_rate;

ALTER TABLE room_bookings
  ADD COLUMN breakfast_guest_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER breakfast_rate;

UPDATE room_bookings
SET breakfast_guest_count=guests
WHERE include_breakfast=1;
