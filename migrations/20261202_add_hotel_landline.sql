USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN landline VARCHAR(40) NULL AFTER phone;
