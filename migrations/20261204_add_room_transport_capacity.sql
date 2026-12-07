ALTER TABLE room_bookings
  ADD COLUMN transport_capacity TINYINT UNSIGNED NULL AFTER transport_rate;
