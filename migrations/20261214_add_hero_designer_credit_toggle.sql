USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN hero_designer_credit_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER hero_image;
