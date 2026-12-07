USE maxone_ota;

ALTER TABLE guest_accounts
  ADD COLUMN avatar_path VARCHAR(255) NULL AFTER address;
