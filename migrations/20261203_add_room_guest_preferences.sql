USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN room_preference ENUM('non_smoking','smoking') NOT NULL DEFAULT 'non_smoking' AFTER guests,
  ADD COLUMN special_requests VARCHAR(500) NULL AFTER room_preference;
