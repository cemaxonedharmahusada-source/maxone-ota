USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN adults SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER guests,
  ADD COLUMN children SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER adults;

UPDATE room_bookings
SET adults = guests, children = 0;
