USE maxone_ota;

ALTER TABLE guest_accounts
  ADD COLUMN email_verification_code_hash VARCHAR(255) NULL,
  ADD COLUMN email_verification_code_expires_at DATETIME NULL,
  ADD COLUMN email_verification_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN email_verification_code_sent_at DATETIME NULL,
  ADD COLUMN email_verification_send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN email_verification_send_window_started_at DATETIME NULL;
