USE maxone_ota;

ALTER TABLE promo_codes
  ADD COLUMN audience ENUM('all_users','new_users') NOT NULL DEFAULT 'all_users' AFTER promo_type;
