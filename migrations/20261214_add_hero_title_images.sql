USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN hero_title_image_id VARCHAR(255) NULL AFTER hero_image,
  ADD COLUMN hero_title_image_en VARCHAR(255) NULL AFTER hero_title_image_id,
  ADD COLUMN hero_title_image_zh VARCHAR(255) NULL AFTER hero_title_image_en;
