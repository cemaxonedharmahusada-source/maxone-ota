USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN special_greetings_options_json LONGTEXT NULL AFTER transport_hiace_rate;

ALTER TABLE room_bookings
  ADD COLUMN special_greetings_json LONGTEXT NULL AFTER transport_maps_pin;
