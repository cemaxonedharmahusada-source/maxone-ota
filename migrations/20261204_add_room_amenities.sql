USE maxone_ota;

ALTER TABLE promos
  ADD COLUMN amenities_json TEXT NULL AFTER description_zh;

UPDATE promos
SET amenities_json='["city_view","private_bathroom","hairdryer","shower","free_wifi","blackout_curtains","tea","tea_coffee_maker","window","wardrobe","separate_ac","flat_screen_tv"]'
WHERE amenities_json IS NULL OR amenities_json='';
