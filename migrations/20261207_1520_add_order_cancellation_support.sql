USE maxone_ota;

ALTER TABLE room_bookings
  ADD COLUMN IF NOT EXISTS cancellation_status VARCHAR(24) NULL DEFAULT NULL;

ALTER TABLE restaurant_orders
  ADD COLUMN IF NOT EXISTS order_fulfillment_status VARCHAR(24) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS order_cancellation_batches (
  batch_id CHAR(36) NOT NULL PRIMARY KEY,
  authorization_source VARCHAR(64) NOT NULL,
  snapshot_sha256 CHAR(64) NOT NULL,
  status VARCHAR(16) NOT NULL,
  started_at DATETIME(6) NOT NULL,
  completed_at DATETIME(6) NULL,
  room_order_count INT UNSIGNED NOT NULL DEFAULT 0,
  restaurant_order_count INT UNSIGNED NOT NULL DEFAULT 0,
  payment_unknown_count INT UNSIGNED NOT NULL DEFAULT 0,
  paid_manual_refund_count INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_cancellation_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  batch_id CHAR(36) NOT NULL,
  order_type VARCHAR(16) NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  invoice_number VARCHAR(32) NOT NULL,
  previous_order_status VARCHAR(24) NULL,
  resulting_order_status VARCHAR(24) NULL,
  previous_cancellation_status VARCHAR(24) NULL,
  resulting_cancellation_status VARCHAR(24) NULL,
  previous_payment_status VARCHAR(16) NOT NULL,
  resulting_payment_status VARCHAR(16) NOT NULL,
  manual_action VARCHAR(40) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_order_cancellation_event (batch_id, order_type, order_id),
  INDEX idx_order_cancellation_invoice (invoice_number, created_at),
  CONSTRAINT fk_order_cancellation_event_batch
    FOREIGN KEY (batch_id) REFERENCES order_cancellation_batches(batch_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
