USE maxone_ota;

-- Apply only after the already-applied 20261208_harden_restaurant_payments.sql.
-- Do not update existing rows; legacy profile evidence must be reviewed separately.
ALTER TABLE restaurant_orders
  ADD COLUMN IF NOT EXISTS order_fulfillment_status VARCHAR(24) NULL DEFAULT NULL,
  MODIFY COLUMN provider_profile VARCHAR(16) NOT NULL DEFAULT 'legacy_unknown';
