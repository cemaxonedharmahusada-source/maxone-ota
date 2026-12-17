CREATE TABLE restaurant_order_fee_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  service_charge_percent TINYINT UNSIGNED NOT NULL DEFAULT 10,
  tax_percent TINYINT UNSIGNED NOT NULL DEFAULT 10,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO restaurant_order_fee_settings(id,service_charge_percent,tax_percent)
VALUES (1,10,10);
