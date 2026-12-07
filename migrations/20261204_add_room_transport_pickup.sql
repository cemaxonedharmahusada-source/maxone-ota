ALTER TABLE room_bookings
  ADD COLUMN transport_pickup_name VARCHAR(160) NULL AFTER transport_rate,
  ADD COLUMN transport_pickup_address VARCHAR(500) NULL AFTER transport_pickup_name,
  ADD COLUMN transport_pickup_time TIME NULL AFTER transport_pickup_address,
  ADD COLUMN transport_maps_pin VARCHAR(1000) NULL AFTER transport_pickup_time;
