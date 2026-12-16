USE maxone_ota;

CREATE TABLE guest_email_action_otps (
  guest_account_id BIGINT UNSIGNED NOT NULL,
  purpose VARCHAR(32) NOT NULL,
  code_hash VARCHAR(255) NULL,
  expires_at DATETIME NULL,
  sent_at DATETIME NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  send_window_started_at DATETIME NULL,
  PRIMARY KEY (guest_account_id, purpose),
  KEY idx_guest_email_action_otps_sent_at (sent_at),
  CONSTRAINT fk_guest_email_action_otps_account
    FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
