USE maxone_ota;

ALTER TABLE room_bookings
  DROP FOREIGN KEY fk_room_bookings_guest,
  MODIFY COLUMN guest_account_id BIGINT UNSIGNED NULL,
  ADD COLUMN guest_name_snapshot VARCHAR(160) NULL AFTER guest_account_id,
  ADD COLUMN guest_email_snapshot VARCHAR(254) NULL AFTER guest_name_snapshot,
  ADD COLUMN guest_phone_snapshot VARCHAR(40) NULL AFTER guest_email_snapshot,
  ADD COLUMN guest_access_token_hash CHAR(64) NULL AFTER guest_phone_snapshot,
  ADD COLUMN checkout_scope_key CHAR(64) NULL AFTER checkout_payload_hash,
  ADD COLUMN reservation_email_sent_at DATETIME NULL,
  ADD COLUMN reservation_email_claimed_at DATETIME NULL,
  ADD COLUMN confirmation_email_sent_at DATETIME NULL,
  ADD COLUMN confirmation_email_claimed_at DATETIME NULL;

UPDATE room_bookings
SET checkout_scope_key = SHA2(CONCAT('guest:', guest_account_id), 256)
WHERE checkout_scope_key IS NULL AND guest_account_id IS NOT NULL;

ALTER TABLE room_bookings
  MODIFY COLUMN checkout_scope_key CHAR(64) NOT NULL,
  ADD UNIQUE INDEX uq_room_booking_checkout_scope_idempotency (checkout_scope_key, checkout_idempotency_key),
  ADD CONSTRAINT fk_room_bookings_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE RESTRICT;
