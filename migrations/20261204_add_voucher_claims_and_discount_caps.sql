USE maxone_ota;

ALTER TABLE promo_codes
  ADD COLUMN promo_type ENUM('promo_code','voucher_claim') NOT NULL DEFAULT 'promo_code' AFTER code,
  ADD COLUMN maximum_discount_amount BIGINT UNSIGNED NULL AFTER discount_value;

CREATE TABLE promo_claims (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  promo_code_id BIGINT UNSIGNED NOT NULL,
  guest_account_id BIGINT UNSIGNED NOT NULL,
  redeemed_booking_id BIGINT UNSIGNED NULL,
  claimed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_claim_guest (promo_code_id, guest_account_id),
  INDEX idx_promo_claims_quota (promo_code_id, claimed_at),
  CONSTRAINT fk_promo_claims_promo FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_claims_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_claims_booking FOREIGN KEY (redeemed_booking_id) REFERENCES room_bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
