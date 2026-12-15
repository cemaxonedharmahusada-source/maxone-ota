USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN transport_pickup_whatsapp VARCHAR(20) NULL AFTER transport_pickup_name;
