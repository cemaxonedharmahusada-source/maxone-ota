USE maxone_ota;

CREATE TABLE room_images (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_type_id INT NOT NULL,
  image VARCHAR(255) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_room_images_room_order (room_type_id, sort_order, id),
  CONSTRAINT fk_room_images_room FOREIGN KEY (room_type_id) REFERENCES promos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;