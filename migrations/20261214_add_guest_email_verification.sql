USE maxone_ota;

ALTER TABLE guest_accounts
  ADD COLUMN email_verified_at DATETIME NULL,
  ADD COLUMN email_verification_token_hash CHAR(64) NULL,
  ADD COLUMN email_verification_expires_at DATETIME NULL,
  ADD COLUMN email_verification_sent_at DATETIME NULL,
  ADD UNIQUE KEY uq_guest_accounts_verification_token (email_verification_token_hash);

UPDATE guest_accounts
SET email_verified_at = COALESCE(email_verified_at, created_at)
WHERE email_verified_at IS NULL;
