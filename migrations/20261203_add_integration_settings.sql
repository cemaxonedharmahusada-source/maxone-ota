USE maxone_ota;

CREATE TABLE IF NOT EXISTS integration_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  payment_config_encrypted MEDIUMTEXT NULL,
  channel_config_encrypted MEDIUMTEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT IGNORE INTO integration_settings (id) VALUES (1);
