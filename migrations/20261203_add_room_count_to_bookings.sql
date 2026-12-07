USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN room_count SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER checkout;
