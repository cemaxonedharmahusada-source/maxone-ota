ALTER TABLE restaurant_orders
  ADD COLUMN service_charge_percent TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER promo_discount_amount,
  ADD COLUMN service_charge_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER service_charge_percent,
  ADD COLUMN tax_percent TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER service_charge_amount,
  ADD COLUMN tax_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER tax_percent;
