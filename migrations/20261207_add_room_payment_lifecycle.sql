USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN IF NOT EXISTS checkout_idempotency_key CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS checkout_payload_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS manual_review_reason VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS provider_reconciled_at DATETIME NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_room_booking_checkout_idempotency (guest_account_id, checkout_idempotency_key),
  ADD INDEX IF NOT EXISTS idx_room_booking_manual_review (booking_status, payment_status, manual_review_reason);

CREATE TABLE IF NOT EXISTS room_payment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_booking_id BIGINT UNSIGNED NOT NULL,
  invoice_number VARCHAR(32) NOT NULL,
  event_fingerprint CHAR(64) NOT NULL,
  provider_status VARCHAR(16) NOT NULL,
  provider_transaction_id VARCHAR(100) NULL,
  amount BIGINT UNSIGNED NOT NULL,
  event_outcome VARCHAR(40) NOT NULL,
  received_at DATETIME NOT NULL,
  UNIQUE KEY uq_room_payment_event_fingerprint (event_fingerprint),
  INDEX idx_room_payment_events_booking (room_booking_id, received_at),
  INDEX idx_room_payment_events_transaction (provider_transaction_id),
  CONSTRAINT fk_room_payment_events_booking
    FOREIGN KEY (room_booking_id) REFERENCES room_bookings(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  permission_code VARCHAR(64) NOT NULL,
  granted_by_admin_id INT NULL,
  granted_at DATETIME NOT NULL,
  UNIQUE KEY uq_admin_permissions_admin_code (admin_id, permission_code),
  CONSTRAINT fk_admin_permissions_admin
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
  CONSTRAINT fk_admin_permissions_granted_by
    FOREIGN KEY (granted_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS room_booking_admin_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_booking_id BIGINT UNSIGNED NOT NULL,
  admin_id INT NOT NULL,
  action VARCHAR(32) NOT NULL,
  previous_booking_status VARCHAR(24) NOT NULL,
  resulting_booking_status VARCHAR(24) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  available_rooms SMALLINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_room_booking_admin_audit_booking (room_booking_id, created_at),
  INDEX idx_room_booking_admin_audit_admin (admin_id, created_at),
  CONSTRAINT fk_room_booking_admin_audit_booking
    FOREIGN KEY (room_booking_id) REFERENCES room_bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_room_booking_admin_audit_admin
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
