USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN logo VARCHAR(255) NULL AFTER hotel_name;
