USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN menu_pdf VARCHAR(255) NULL AFTER hero_image;
