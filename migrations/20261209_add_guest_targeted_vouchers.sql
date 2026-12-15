USE maxone_ota;

ALTER TABLE promo_codes
  MODIFY COLUMN audience ENUM('all_users','new_users','assigned_users') NOT NULL DEFAULT 'all_users';

CREATE TABLE promo_voucher_assignments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  promo_code_id BIGINT UNSIGNED NOT NULL,
  guest_account_id BIGINT UNSIGNED NOT NULL,
  assigned_by_admin_id INT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_voucher_assignment (promo_code_id, guest_account_id),
  INDEX idx_promo_voucher_assignments_guest (guest_account_id, assigned_at),
  CONSTRAINT fk_promo_voucher_assignment_promo FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_voucher_assignment_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_promo_voucher_assignment_admin FOREIGN KEY (assigned_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
