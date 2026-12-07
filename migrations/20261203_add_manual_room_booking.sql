USE maxone_ota;

ALTER TABLE promos
  ADD COLUMN price_per_night BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER image,
  ADD COLUMN inventory_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER price_per_night,
  ADD COLUMN is_available TINYINT(1) NOT NULL DEFAULT 1 AFTER inventory_count,
  ADD COLUMN dedge_room_code VARCHAR(64) NULL AFTER is_available,
  ADD COLUMN dedge_rate_plan_code VARCHAR(64) NULL AFTER dedge_room_code;

CREATE TABLE IF NOT EXISTS room_bookings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_number VARCHAR(32) NOT NULL UNIQUE,
  guest_account_id BIGINT UNSIGNED NOT NULL,
  room_type_id INT NOT NULL,
  checkin DATE NOT NULL,
  checkout DATE NOT NULL,
  guests SMALLINT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'IDR',
  booking_status VARCHAR(24) NOT NULL DEFAULT 'pending',
  payment_status VARCHAR(12) NOT NULL DEFAULT 'pending',
  payment_expires_at DATETIME NOT NULL,
  payment_url VARCHAR(500) NULL,
  provider_txn_id VARCHAR(100) NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_room_bookings_room_dates (room_type_id, checkin, checkout, payment_status),
  INDEX idx_room_bookings_guest (guest_account_id, created_at),
  INDEX idx_room_bookings_status_expiry (payment_status, payment_expires_at),
  CONSTRAINT fk_room_bookings_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_room_bookings_room FOREIGN KEY (room_type_id) REFERENCES promos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
