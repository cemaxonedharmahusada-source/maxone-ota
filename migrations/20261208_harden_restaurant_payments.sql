USE maxone_ota;

ALTER TABLE restaurant_orders
  ADD COLUMN IF NOT EXISTS provider_profile VARCHAR(16) NOT NULL DEFAULT 'legacy_unknown',
  ADD COLUMN IF NOT EXISTS receipt_session_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS provider_reconciled_at DATETIME NULL,
  ADD INDEX IF NOT EXISTS idx_restaurant_order_reconciliation (payment_status, provider_reconciled_at);

CREATE TABLE IF NOT EXISTS restaurant_checkout_scopes (
  scope_hash CHAR(64) NOT NULL PRIMARY KEY,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restaurant_checkout_idempotency (
  scope_hash CHAR(64) NOT NULL,
  idempotency_key CHAR(36) NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (scope_hash, idempotency_key),
  UNIQUE KEY uq_restaurant_checkout_order (order_id),
  CONSTRAINT fk_restaurant_checkout_idempotency_order
    FOREIGN KEY (order_id) REFERENCES restaurant_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restaurant_payment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  restaurant_order_id BIGINT UNSIGNED NOT NULL,
  invoice_number VARCHAR(30) NOT NULL,
  event_fingerprint CHAR(64) NOT NULL,
  provider_status VARCHAR(16) NOT NULL,
  provider_transaction_id VARCHAR(100) NULL,
  amount BIGINT UNSIGNED NOT NULL,
  event_outcome VARCHAR(40) NOT NULL,
  received_at DATETIME NOT NULL,
  UNIQUE KEY uq_restaurant_payment_event_fingerprint (event_fingerprint),
  INDEX idx_restaurant_payment_events_order (restaurant_order_id, received_at),
  INDEX idx_restaurant_payment_events_transaction (provider_transaction_id),
  CONSTRAINT fk_restaurant_payment_events_order
    FOREIGN KEY (restaurant_order_id) REFERENCES restaurant_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
