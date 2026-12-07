ALTER TABLE settings
  ADD COLUMN restaurant_logo VARCHAR(255) NULL AFTER logo;

ALTER TABLE restaurant_menu_items
  ADD COLUMN category ENUM('food','beverage') NOT NULL DEFAULT 'food' AFTER id,
  ADD COLUMN image VARCHAR(255) NULL AFTER description,
  ADD INDEX idx_restaurant_menu_category_available(category,is_available,sort_order);

UPDATE restaurant_menu_items
SET category='beverage'
WHERE LOWER(name) LIKE 'juice %';

ALTER TABLE promo_codes
  ADD COLUMN applies_to ENUM('room','restaurant') NOT NULL DEFAULT 'room' AFTER audience,
  ADD INDEX idx_promo_codes_applies_to(applies_to,is_active,promo_type);

ALTER TABLE restaurant_orders
  ADD COLUMN guest_account_id BIGINT UNSIGNED NULL AFTER invoice_number,
  ADD COLUMN promo_code_snapshot VARCHAR(32) NULL AFTER amount,
  ADD COLUMN promo_discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER promo_code_snapshot,
  ADD COLUMN payment_expires_at DATETIME NULL AFTER provider_txn_id,
  ADD INDEX idx_restaurant_order_guest(guest_account_id,created_at),
  ADD INDEX idx_restaurant_order_promo(promo_code_snapshot,payment_status),
  ADD CONSTRAINT fk_restaurant_order_guest
    FOREIGN KEY(guest_account_id) REFERENCES guest_accounts(id) ON DELETE SET NULL;

ALTER TABLE promo_claims
  ADD COLUMN redeemed_restaurant_order_id BIGINT UNSIGNED NULL AFTER redeemed_booking_id,
  ADD CONSTRAINT fk_promo_claims_restaurant_order
    FOREIGN KEY(redeemed_restaurant_order_id) REFERENCES restaurant_orders(id) ON DELETE SET NULL;
