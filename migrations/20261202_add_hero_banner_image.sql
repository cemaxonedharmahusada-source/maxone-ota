USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN hero_image VARCHAR(255) NULL AFTER logo;
