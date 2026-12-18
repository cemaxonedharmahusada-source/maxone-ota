USE maxone_ota;

CREATE TABLE IF NOT EXISTS room_inventory_overrides (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_type_id INT NOT NULL,
  stay_date DATE NOT NULL,
  units_total SMALLINT UNSIGNED NULL,
  price BIGINT UNSIGNED NULL,
  stop_sell TINYINT(1) NOT NULL DEFAULT 0,
  source VARCHAR(16) NOT NULL DEFAULT 'admin',
  updated_by_admin_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_room_inventory_overrides_room_date (room_type_id, stay_date),
  KEY idx_room_inventory_overrides_date (stay_date),
  CONSTRAINT fk_room_inventory_overrides_room_type
    FOREIGN KEY (room_type_id) REFERENCES promos(id) ON DELETE CASCADE,
  CONSTRAINT fk_room_inventory_overrides_admin
    FOREIGN KEY (updated_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE room_bookings
  ADD COLUMN IF NOT EXISTS nightly_rates_json LONGTEXT NULL;
