CREATE TABLE restaurant_menu_subgroups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category ENUM('food','beverage') NOT NULL,
  name VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_restaurant_menu_subgroups_category_name(category,name),
  INDEX idx_restaurant_menu_subgroups_category_order(category,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO restaurant_menu_subgroups(category,name,sort_order) VALUES
  ('food','Seikatsu',0),
  ('food','Middle East',10),
  ('food','Makanan Lainnya',100),
  ('beverage','Coffee',0),
  ('beverage','Non Coffee',10),
  ('beverage','Minuman Lainnya',100);

ALTER TABLE restaurant_menu_items
  ADD COLUMN subgroup_id INT UNSIGNED NULL AFTER category,
  ADD INDEX idx_restaurant_menu_subgroup_available(subgroup_id,is_available,sort_order,id);

UPDATE restaurant_menu_items AS menu
JOIN restaurant_menu_subgroups AS subgroup
  ON subgroup.category=menu.category
 AND subgroup.name=IF(menu.category='food','Makanan Lainnya','Minuman Lainnya')
SET menu.subgroup_id=subgroup.id;

ALTER TABLE restaurant_menu_items
  MODIFY COLUMN subgroup_id INT UNSIGNED NOT NULL,
  ADD CONSTRAINT fk_restaurant_menu_items_subgroup
    FOREIGN KEY(subgroup_id) REFERENCES restaurant_menu_subgroups(id) ON DELETE RESTRICT;

CREATE TABLE restaurant_menu_item_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  menu_item_id INT UNSIGNED NOT NULL,
  label VARCHAR(50) NOT NULL,
  price INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_restaurant_menu_item_variants_order(menu_item_id,sort_order,id),
  CONSTRAINT fk_restaurant_menu_item_variants_menu
    FOREIGN KEY(menu_item_id) REFERENCES restaurant_menu_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO restaurant_menu_item_variants(menu_item_id,label,price,sort_order)
SELECT id,COALESCE(NULLIF(TRIM(price_label),''),'Reguler'),price,0
FROM restaurant_menu_items;

INSERT INTO restaurant_menu_item_variants(menu_item_id,label,price,sort_order)
SELECT id,COALESCE(NULLIF(TRIM(price_2_label),''),'Varian 2'),price_2,1
FROM restaurant_menu_items
WHERE price_2 IS NOT NULL AND price_2_label IS NOT NULL;
