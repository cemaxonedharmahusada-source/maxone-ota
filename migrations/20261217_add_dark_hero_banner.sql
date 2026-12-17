USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN hero_image_dark VARCHAR(255) NULL AFTER hero_image;
