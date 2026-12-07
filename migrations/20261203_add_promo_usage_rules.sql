USE maxone_ota;

ALTER TABLE promo_codes
  ADD COLUMN valid_from DATE NULL AFTER discount_value,
  ADD COLUMN valid_until DATE NULL AFTER valid_from,
  ADD COLUMN minimum_transaction_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER valid_until,
  ADD COLUMN total_quota INT UNSIGNED NULL AFTER minimum_transaction_amount,
  ADD COLUMN per_account_limit SMALLINT UNSIGNED NULL AFTER total_quota;

ALTER TABLE room_bookings
  ADD INDEX idx_room_bookings_promo_usage
    (promo_code_snapshot, payment_status, booking_status, payment_expires_at, guest_account_id);
