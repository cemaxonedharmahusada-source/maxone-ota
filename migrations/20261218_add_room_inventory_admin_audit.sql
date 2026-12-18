USE maxone_ota;

CREATE TABLE IF NOT EXISTS room_inventory_admin_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_type_id INT NOT NULL,
  room_type_title VARCHAR(180) NOT NULL,
  stay_date DATE NOT NULL,
  admin_id INT NULL,
  action VARCHAR(16) NOT NULL,
  changes_json LONGTEXT NOT NULL,
  batch_id CHAR(32) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_room_inventory_audit_date (stay_date, created_at),
  INDEX idx_room_inventory_audit_room_date (room_type_id, stay_date, created_at),
  INDEX idx_room_inventory_audit_batch (batch_id, created_at),
  INDEX idx_room_inventory_audit_admin (admin_id, created_at),
  CONSTRAINT fk_room_inventory_audit_admin
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
