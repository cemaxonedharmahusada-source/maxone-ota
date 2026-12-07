USE maxone_ota;

ALTER TABLE gallery
  ADD COLUMN category VARCHAR(32) NOT NULL DEFAULT 'room' AFTER title;
