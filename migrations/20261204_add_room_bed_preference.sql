ALTER TABLE room_bookings
  ADD COLUMN bed_preference ENUM('single','twin','double','king') NULL AFTER room_preference;
