USE maxone_ota;

ALTER TABLE admins
  ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS is_superadmin TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE admins
  ALTER COLUMN is_superadmin SET DEFAULT 0;

CREATE TABLE IF NOT EXISTS admin_permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  permission_code VARCHAR(64) NOT NULL,
  granted_by_admin_id INT NULL,
  granted_at DATETIME NOT NULL,
  UNIQUE KEY uq_admin_permissions_admin_code (admin_id, permission_code),
  CONSTRAINT fk_admin_permissions_admin
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
  CONSTRAINT fk_admin_permissions_granted_by
    FOREIGN KEY (granted_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
