USE maxone_ota;

CREATE TABLE promo_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL,
  discount_type ENUM('fixed','percent') NOT NULL,
  discount_value BIGINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_codes_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE room_bookings
  ADD COLUMN promo_code_snapshot VARCHAR(32) NULL AFTER transport_rate,
  ADD COLUMN promo_discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER promo_code_snapshot;
