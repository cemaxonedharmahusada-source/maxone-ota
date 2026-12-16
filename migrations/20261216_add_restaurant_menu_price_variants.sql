ALTER TABLE restaurant_menu_items
  ADD COLUMN price_label VARCHAR(50) NOT NULL DEFAULT 'Reguler' AFTER price,
  ADD COLUMN price_2_label VARCHAR(50) NULL AFTER price_label,
  ADD COLUMN price_2 INT UNSIGNED NULL AFTER price_2_label;
