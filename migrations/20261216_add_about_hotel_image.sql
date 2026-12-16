USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN about_image VARCHAR(255) NULL AFTER hero_image;
