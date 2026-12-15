ALTER TABLE restaurant_menu_items
  ADD COLUMN is_special TINYINT(1) NOT NULL DEFAULT 0 AFTER is_available,
  ADD INDEX idx_restaurant_menu_special_available(is_available,is_special,sort_order,id);
