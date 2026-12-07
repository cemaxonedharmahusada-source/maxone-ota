UPDATE restaurant_menu_items
SET category='beverage'
WHERE category='food'
  AND LOWER(name) LIKE 'juice %';
