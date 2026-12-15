USE maxone_ota;

ALTER TABLE integration_settings
  ADD COLUMN whatsapp_config_encrypted MEDIUMTEXT NULL;

ALTER TABLE guest_accounts
  ADD COLUMN phone_verified_at DATETIME NULL,
  ADD COLUMN phone_whatsapp_opted_in_at DATETIME NULL,
  ADD COLUMN phone_verification_code_hash VARCHAR(255) NULL,
  ADD COLUMN phone_verification_expires_at DATETIME NULL,
  ADD COLUMN phone_verification_sent_at DATETIME NULL,
  ADD COLUMN phone_verification_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN phone_verification_send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN phone_verification_send_window_started_at DATETIME NULL,
  ADD KEY idx_guest_accounts_phone_otp_sent_at (phone_verification_sent_at);
