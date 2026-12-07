USE maxone_ota;

ALTER TABLE settings
  ADD COLUMN breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000 AFTER visitor_health,
  ADD COLUMN transport_rate BIGINT UNSIGNED NOT NULL DEFAULT 100000 AFTER breakfast_rate;

ALTER TABLE room_bookings
  ADD COLUMN include_breakfast TINYINT(1) NOT NULL DEFAULT 0 AFTER guests,
  ADD COLUMN breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000 AFTER include_breakfast,
  ADD COLUMN transport_addon TINYINT(1) NOT NULL DEFAULT 0 AFTER breakfast_rate,
  ADD COLUMN transport_rate BIGINT UNSIGNED NOT NULL DEFAULT 100000 AFTER transport_addon;
