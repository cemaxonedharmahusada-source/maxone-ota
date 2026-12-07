USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN room_name_snapshot VARCHAR(180) NULL AFTER room_type_id,
  ADD COLUMN price_per_night BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount,
  ADD COLUMN payment_provider VARCHAR(24) NOT NULL DEFAULT 'legacy' AFTER payment_status;
