USE maxone_ota;

ALTER TABLE integration_settings
  ADD COLUMN email_config_encrypted MEDIUMTEXT NULL AFTER channel_config_encrypted;

ALTER TABLE room_bookings
  ADD COLUMN hotel_confirmation_email_sent_at DATETIME NULL,
  ADD COLUMN hotel_confirmation_email_claimed_at DATETIME NULL;
