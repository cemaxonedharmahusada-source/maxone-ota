CREATE DATABASE IF NOT EXISTS maxone_ota CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE maxone_ota;
CREATE TABLE admins(id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80) UNIQUE NOT NULL, password_hash VARCHAR(255) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, is_superadmin TINYINT(1) NOT NULL DEFAULT 0, totp_secret_encrypted TEXT NULL, totp_enabled_at DATETIME NULL, totp_failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, totp_locked_until DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE guest_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  address VARCHAR(255) NULL,
  avatar_path VARCHAR(255) NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME NULL,
  email_verification_token_hash CHAR(64) NULL,
  email_verification_expires_at DATETIME NULL,
  email_verification_sent_at DATETIME NULL,
  email_verification_code_hash VARCHAR(255) NULL,
  email_verification_code_expires_at DATETIME NULL,
  email_verification_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  email_verification_code_sent_at DATETIME NULL,
  email_verification_send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  email_verification_send_window_started_at DATETIME NULL,
  phone_whatsapp_opted_in_at DATETIME NULL,
  phone_verified_at DATETIME NULL,
  phone_verification_code_hash VARCHAR(255) NULL,
  phone_verification_expires_at DATETIME NULL,
  phone_verification_sent_at DATETIME NULL,
  phone_verification_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  phone_verification_send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  phone_verification_send_window_started_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_guest_accounts_email (email),
  UNIQUE KEY uq_guest_accounts_verification_token (email_verification_token_hash),
  KEY idx_guest_accounts_phone_otp_sent_at (phone_verification_sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE guest_email_action_otps (
  guest_account_id BIGINT UNSIGNED NOT NULL,
  purpose VARCHAR(32) NOT NULL,
  code_hash VARCHAR(255) NULL,
  expires_at DATETIME NULL,
  sent_at DATETIME NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  send_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  send_window_started_at DATETIME NULL,
  PRIMARY KEY (guest_account_id, purpose),
  KEY idx_guest_email_action_otps_sent_at (sent_at),
  CONSTRAINT fk_guest_email_action_otps_account
    FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE guest_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attempt_key CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX idx_guest_login_attempts_key_time (attempt_key, attempted_at),
  INDEX idx_guest_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE settings(id INT PRIMARY KEY DEFAULT 1, hotel_name VARCHAR(160) NOT NULL, logo VARCHAR(255), restaurant_logo VARCHAR(255), hero_image VARCHAR(255), hero_image_dark VARCHAR(255), about_image VARCHAR(255), menu_pdf VARCHAR(255), tagline VARCHAR(255), tagline_en VARCHAR(255), tagline_zh VARCHAR(255), city VARCHAR(160), phone VARCHAR(40), landline VARCHAR(40), address TEXT, maps_query VARCHAR(255), email VARCHAR(160), visitor_athlete BIGINT UNSIGNED NOT NULL DEFAULT 250000, visitor_business BIGINT UNSIGNED NOT NULL DEFAULT 400000, visitor_government BIGINT UNSIGNED NOT NULL DEFAULT 200000, visitor_health BIGINT UNSIGNED NOT NULL DEFAULT 150000, breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000, transport_rate BIGINT UNSIGNED NOT NULL DEFAULT 200000, transport_hiace_rate BIGINT UNSIGNED NOT NULL DEFAULT 500000, extra_bed_rate BIGINT UNSIGNED NOT NULL DEFAULT 0, special_greetings_options_json LONGTEXT NULL);
CREATE TABLE integration_settings(id TINYINT UNSIGNED NOT NULL PRIMARY KEY, payment_config_encrypted MEDIUMTEXT NULL, channel_config_encrypted MEDIUMTEXT NULL, email_config_encrypted MEDIUMTEXT NULL, whatsapp_config_encrypted MEDIUMTEXT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);
INSERT INTO integration_settings(id) VALUES(1);
INSERT INTO settings(id,hotel_name,logo,restaurant_logo,hero_image,tagline,tagline_en,tagline_zh,city,phone,landline,address,maps_query,email,visitor_athlete,visitor_business,visitor_government,visitor_health,breakfast_rate,transport_rate,transport_hiace_rate,extra_bed_rate) VALUES(1,'MAXONE Hotel Dharmahusada',NULL,NULL,NULL,'Menginap Lebih. Merasakan Lebih.','Stay More. Feel More.','住得更多，感受更多。','Surabaya, Indonesia','+62 811-3309-958','031 5957230','Jl. Dharmahusada No.189, Mojo, Kec. Gubeng, Surabaya, Jawa Timur 60285','MAXONE Hotel Dharmahusada, Jl. Dharmahusada No.189, Mojo, Gubeng, Surabaya, Jawa Timur 60285, Indonesia','reservation.maxonedharmahusada@gmail.com',250000,400000,200000,150000,80000,200000,500000,0);
CREATE TABLE promos(id INT AUTO_INCREMENT PRIMARY KEY, tag VARCHAR(100), tag_en VARCHAR(100), tag_zh VARCHAR(100), title VARCHAR(180), title_en VARCHAR(180), title_zh VARCHAR(180), description TEXT, description_en TEXT, description_zh TEXT, amenities_json TEXT NULL, image VARCHAR(255), price_per_night BIGINT UNSIGNED NOT NULL DEFAULT 0, breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000, breakfast_guests SMALLINT UNSIGNED NOT NULL DEFAULT 2, max_adults SMALLINT UNSIGNED NOT NULL DEFAULT 6, inventory_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, is_available TINYINT(1) NOT NULL DEFAULT 1, dedge_room_code VARCHAR(64) NULL, dedge_rate_plan_code VARCHAR(64) NULL, sort_order INT DEFAULT 0);
CREATE TABLE room_inventory_overrides (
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
CREATE TABLE room_inventory_admin_audit (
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
CREATE TABLE room_images (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_type_id INT NOT NULL,
  image VARCHAR(255) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_room_images_room_order (room_type_id, sort_order, id),
  CONSTRAINT fk_room_images_room FOREIGN KEY (room_type_id) REFERENCES promos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE room_bookings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_number VARCHAR(32) NOT NULL UNIQUE,
  guest_account_id BIGINT UNSIGNED NULL,
  guest_name_snapshot VARCHAR(160) NULL,
  guest_email_snapshot VARCHAR(254) NULL,
  guest_phone_snapshot VARCHAR(40) NULL,
  guest_access_token_hash CHAR(64) NULL,
  room_type_id INT NOT NULL,
  room_name_snapshot VARCHAR(180) NULL,
  checkin DATE NOT NULL,
  checkout DATE NOT NULL,
  room_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  guests SMALLINT UNSIGNED NOT NULL,
  adults SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  children SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  room_preference ENUM('non_smoking','smoking') NOT NULL DEFAULT 'non_smoking',
  bed_preference ENUM('single','twin','double','king') NULL,
  extra_bed TINYINT(1) NOT NULL DEFAULT 0,
  extra_bed_rate BIGINT UNSIGNED NOT NULL DEFAULT 0,
  special_requests VARCHAR(500) NULL,
  include_breakfast TINYINT(1) NOT NULL DEFAULT 0,
  breakfast_rate BIGINT UNSIGNED NOT NULL DEFAULT 80000,
  breakfast_guest_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  transport_addon TINYINT(1) NOT NULL DEFAULT 0,
  transport_vehicle ENUM('avanza','hiace') NULL,
  transport_rate BIGINT UNSIGNED NOT NULL DEFAULT 200000,
  transport_capacity TINYINT UNSIGNED NULL,
  transport_pickup_name VARCHAR(160) NULL,
  transport_pickup_whatsapp VARCHAR(20) NULL,
  transport_pickup_address VARCHAR(500) NULL,
  transport_pickup_time TIME NULL,
  transport_maps_pin VARCHAR(1000) NULL,
  special_greetings_json LONGTEXT NULL,
  nightly_rates_json LONGTEXT NULL,
  promo_code_snapshot VARCHAR(32) NULL,
  promo_discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  amount BIGINT UNSIGNED NOT NULL,
  price_per_night BIGINT UNSIGNED NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'IDR',
  booking_status VARCHAR(24) NOT NULL DEFAULT 'pending',
  cancellation_status VARCHAR(24) NULL DEFAULT NULL,
  payment_status VARCHAR(12) NOT NULL DEFAULT 'pending',
  payment_provider VARCHAR(24) NOT NULL DEFAULT 'legacy',
  checkout_idempotency_key CHAR(64) NULL,
  checkout_payload_hash CHAR(64) NULL,
  checkout_scope_key CHAR(64) NOT NULL,
  payment_expires_at DATETIME NOT NULL,
  payment_url VARCHAR(500) NULL,
  provider_txn_id VARCHAR(100) NULL,
  manual_review_reason VARCHAR(64) NULL,
  provider_reconciled_at DATETIME NULL,
  paid_at DATETIME NULL,
  reservation_email_sent_at DATETIME NULL,
  reservation_email_claimed_at DATETIME NULL,
  confirmation_email_sent_at DATETIME NULL,
  confirmation_email_claimed_at DATETIME NULL,
  hotel_confirmation_email_sent_at DATETIME NULL,
  hotel_confirmation_email_claimed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_room_bookings_room_dates (room_type_id, checkin, checkout, payment_status),
  INDEX idx_room_bookings_guest (guest_account_id, created_at),
  INDEX idx_room_bookings_status_expiry (payment_status, payment_expires_at),
  UNIQUE INDEX uq_room_booking_checkout_idempotency (guest_account_id, checkout_idempotency_key),
  INDEX idx_room_booking_manual_review (booking_status, payment_status, manual_review_reason),
  INDEX idx_room_bookings_promo_usage (promo_code_snapshot, payment_status, booking_status, payment_expires_at, guest_account_id),
  CONSTRAINT fk_room_bookings_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_room_bookings_room FOREIGN KEY (room_type_id) REFERENCES promos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE room_payment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_booking_id BIGINT UNSIGNED NOT NULL,
  invoice_number VARCHAR(32) NOT NULL,
  event_fingerprint CHAR(64) NOT NULL,
  provider_status VARCHAR(16) NOT NULL,
  provider_transaction_id VARCHAR(100) NULL,
  amount BIGINT UNSIGNED NOT NULL,
  event_outcome VARCHAR(40) NOT NULL,
  received_at DATETIME NOT NULL,
  UNIQUE KEY uq_room_payment_event_fingerprint (event_fingerprint),
  INDEX idx_room_payment_events_booking (room_booking_id, received_at),
  INDEX idx_room_payment_events_transaction (provider_transaction_id),
  CONSTRAINT fk_room_payment_events_booking
    FOREIGN KEY (room_booking_id) REFERENCES room_bookings(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE admin_permissions (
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
CREATE TABLE room_booking_admin_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_booking_id BIGINT UNSIGNED NOT NULL,
  admin_id INT NOT NULL,
  action VARCHAR(32) NOT NULL,
  previous_booking_status VARCHAR(24) NOT NULL,
  resulting_booking_status VARCHAR(24) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  available_rooms SMALLINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_room_booking_admin_audit_booking (room_booking_id, created_at),
  INDEX idx_room_booking_admin_audit_admin (admin_id, created_at),
  CONSTRAINT fk_room_booking_admin_audit_booking
    FOREIGN KEY (room_booking_id) REFERENCES room_bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_room_booking_admin_audit_admin
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE facilities(id INT AUTO_INCREMENT PRIMARY KEY, icon VARCHAR(50), title VARCHAR(180), title_en VARCHAR(180), title_zh VARCHAR(180), description TEXT, description_en TEXT, description_zh TEXT, label VARCHAR(100), label_en VARCHAR(100), label_zh VARCHAR(100), sort_order INT DEFAULT 0);
CREATE TABLE gallery(id INT AUTO_INCREMENT PRIMARY KEY, category VARCHAR(32) NOT NULL DEFAULT 'room', title VARCHAR(180), title_en VARCHAR(180), title_zh VARCHAR(180), image VARCHAR(255), sort_order INT DEFAULT 0);
CREATE TABLE promo_banners (
  id INT AUTO_INCREMENT PRIMARY KEY,
  image VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_promo_banners_active_order (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE restaurant_menu_subgroups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category ENUM('food','beverage') NOT NULL,
  name VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_restaurant_menu_subgroups_category_name(category,name),
  INDEX idx_restaurant_menu_subgroups_category_order(category,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO restaurant_menu_subgroups(category,name,sort_order) VALUES
  ('food','Seikatsu',0),
  ('food','Middle East',10),
  ('food','Makanan Lainnya',100),
  ('beverage','Coffee',0),
  ('beverage','Non Coffee',10),
  ('beverage','Minuman Lainnya',100);
CREATE TABLE restaurant_menu_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category ENUM('food','beverage') NOT NULL DEFAULT 'food',
  subgroup_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(500),
  image VARCHAR(255),
  price INT UNSIGNED NOT NULL,
  price_label VARCHAR(50) NOT NULL DEFAULT 'Reguler',
  price_2_label VARCHAR(50) NULL,
  price_2 INT UNSIGNED NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  is_special TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_restaurant_menu_category_available(category,is_available,sort_order),
  INDEX idx_restaurant_menu_subgroup_available(subgroup_id,is_available,sort_order,id),
  INDEX idx_restaurant_menu_special_available(is_available,is_special,sort_order,id),
  CONSTRAINT fk_restaurant_menu_items_subgroup FOREIGN KEY(subgroup_id) REFERENCES restaurant_menu_subgroups(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE restaurant_menu_item_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  menu_item_id INT UNSIGNED NOT NULL,
  label VARCHAR(50) NOT NULL,
  price INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_restaurant_menu_item_variants_order(menu_item_id,sort_order,id),
  CONSTRAINT fk_restaurant_menu_item_variants_menu FOREIGN KEY(menu_item_id) REFERENCES restaurant_menu_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE promo_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL,
  promo_type ENUM('promo_code','voucher_claim') NOT NULL DEFAULT 'promo_code',
  audience ENUM('all_users','new_users','assigned_users') NOT NULL DEFAULT 'all_users',
  applies_to ENUM('room','restaurant') NOT NULL DEFAULT 'room',
  discount_type ENUM('fixed','percent') NOT NULL,
  discount_value BIGINT UNSIGNED NOT NULL,
  maximum_discount_amount BIGINT UNSIGNED NULL,
  valid_from DATE NULL,
  valid_until DATE NULL,
  minimum_transaction_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
  total_quota INT UNSIGNED NULL,
  per_account_limit SMALLINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_codes_code(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE promo_claims (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  promo_code_id BIGINT UNSIGNED NOT NULL,
  guest_account_id BIGINT UNSIGNED NOT NULL,
  redeemed_booking_id BIGINT UNSIGNED NULL,
  redeemed_restaurant_order_id BIGINT UNSIGNED NULL,
  claimed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_claim_guest (promo_code_id, guest_account_id),
  INDEX idx_promo_claims_quota (promo_code_id, claimed_at),
  CONSTRAINT fk_promo_claims_promo FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_claims_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_claims_booking FOREIGN KEY (redeemed_booking_id) REFERENCES room_bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE promo_voucher_assignments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  promo_code_id BIGINT UNSIGNED NOT NULL,
  guest_account_id BIGINT UNSIGNED NOT NULL,
  assigned_by_admin_id INT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_voucher_assignment (promo_code_id, guest_account_id),
  INDEX idx_promo_voucher_assignments_guest (guest_account_id, assigned_at),
  CONSTRAINT fk_promo_voucher_assignment_promo FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_voucher_assignment_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_promo_voucher_assignment_admin FOREIGN KEY (assigned_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE restaurant_orders(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_number VARCHAR(30) NOT NULL UNIQUE, guest_account_id BIGINT UNSIGNED NULL, guest VARCHAR(120) NOT NULL, delivery_time VARCHAR(80) NOT NULL, notes TEXT, amount BIGINT UNSIGNED NOT NULL, promo_code_snapshot VARCHAR(32) NULL, promo_discount_amount BIGINT UNSIGNED NOT NULL DEFAULT 0, service_charge_percent TINYINT UNSIGNED NOT NULL DEFAULT 0, service_charge_amount BIGINT UNSIGNED NOT NULL DEFAULT 0, tax_percent TINYINT UNSIGNED NOT NULL DEFAULT 0, tax_amount BIGINT UNSIGNED NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL DEFAULT 'IDR', payment_status VARCHAR(12) NOT NULL DEFAULT 'pending', order_fulfillment_status VARCHAR(24) NOT NULL DEFAULT 'pending', payment_url VARCHAR(500), provider_txn_id VARCHAR(100), provider_profile VARCHAR(16) NOT NULL DEFAULT 'legacy_unknown', receipt_session_hash CHAR(64) NULL, provider_reconciled_at DATETIME NULL, payment_expires_at DATETIME NULL, paid_at DATETIME, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_restaurant_order_status(payment_status), INDEX idx_restaurant_order_guest(guest_account_id,created_at), INDEX idx_restaurant_order_promo(promo_code_snapshot,payment_status), INDEX idx_restaurant_order_reconciliation(payment_status,provider_reconciled_at), CONSTRAINT fk_restaurant_order_guest FOREIGN KEY (guest_account_id) REFERENCES guest_accounts(id) ON DELETE SET NULL);
CREATE TABLE restaurant_order_fee_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  service_charge_percent TINYINT UNSIGNED NOT NULL DEFAULT 10,
  tax_percent TINYINT UNSIGNED NOT NULL DEFAULT 10,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO restaurant_order_fee_settings(id,service_charge_percent,tax_percent) VALUES (1,10,10);
CREATE TABLE restaurant_checkout_scopes(scope_hash CHAR(64) NOT NULL PRIMARY KEY, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE restaurant_checkout_idempotency(scope_hash CHAR(64) NOT NULL, idempotency_key CHAR(36) NOT NULL, payload_hash CHAR(64) NOT NULL, order_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, PRIMARY KEY(scope_hash,idempotency_key), UNIQUE KEY uq_restaurant_checkout_order(order_id), CONSTRAINT fk_restaurant_checkout_idempotency_order FOREIGN KEY(order_id) REFERENCES restaurant_orders(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE restaurant_payment_events(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, restaurant_order_id BIGINT UNSIGNED NOT NULL, invoice_number VARCHAR(30) NOT NULL, event_fingerprint CHAR(64) NOT NULL, provider_status VARCHAR(16) NOT NULL, provider_transaction_id VARCHAR(100) NULL, amount BIGINT UNSIGNED NOT NULL, event_outcome VARCHAR(40) NOT NULL, received_at DATETIME NOT NULL, UNIQUE KEY uq_restaurant_payment_event_fingerprint(event_fingerprint), INDEX idx_restaurant_payment_events_order(restaurant_order_id,received_at), INDEX idx_restaurant_payment_events_transaction(provider_transaction_id), CONSTRAINT fk_restaurant_payment_events_order FOREIGN KEY(restaurant_order_id) REFERENCES restaurant_orders(id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE order_cancellation_batches (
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
CREATE TABLE order_cancellation_events (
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
CREATE TABLE restaurant_order_items(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, menu_item_id INT UNSIGNED NULL, item_name VARCHAR(150) NOT NULL, quantity SMALLINT UNSIGNED NOT NULL, unit_price INT UNSIGNED NOT NULL, line_total BIGINT UNSIGNED NOT NULL, CONSTRAINT fk_restaurant_order_items_order FOREIGN KEY(order_id) REFERENCES restaurant_orders(id) ON DELETE CASCADE, CONSTRAINT fk_restaurant_order_items_menu FOREIGN KEY(menu_item_id) REFERENCES restaurant_menu_items(id) ON DELETE SET NULL);
ALTER TABLE promo_claims ADD CONSTRAINT fk_promo_claims_restaurant_order FOREIGN KEY(redeemed_restaurant_order_id) REFERENCES restaurant_orders(id) ON DELETE SET NULL;
CREATE TABLE site_content(id INT AUTO_INCREMENT PRIMARY KEY, content_key VARCHAR(100) UNIQUE, content_value TEXT);
INSERT INTO promos(tag,tag_en,tag_zh,title,title_en,title_zh,description,description_en,description_zh,amenities_json,image,max_adults,sort_order) VALUES
('KAMAR','ROOM','客房','Happiness Room','Happiness Room','Happiness Room','Kamar 18 m² dengan pilihan 1 king bed atau 2 single bed. Hubungi hotel untuk memastikan konfigurasi tempat tidur dan fasilitas.','18 m² room with a choice of one king bed or two single beds. Contact the hotel to confirm the bed configuration and amenities.','18 平方米客房，可选一张特大床或两张单人床。请联系酒店确认床型及设施。','["city_view","private_bathroom","hairdryer","shower","free_wifi","blackout_curtains","tea","tea_coffee_maker","window","wardrobe","separate_ac","flat_screen_tv"]','https://images.unsplash.com/photo-1566665797739-1674de7a421a?auto=format&fit=crop&w=1200&q=85',2,1),
('KAMAR','ROOM','客房','Love Room','Love Room','Love Room','Kamar 40 m² dengan 1 king bed. Hubungi hotel untuk memastikan fasilitas dan ketersediaan.','40 m² room with one king bed. Contact the hotel to confirm amenities and availability.','40 平方米客房，配有一张特大床。请联系酒店确认设施及房态。','["city_view","private_bathroom","hairdryer","shower","free_wifi","blackout_curtains","tea","tea_coffee_maker","window","wardrobe","separate_ac","flat_screen_tv"]','https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=900&q=85',6,2),
('KAMAR','ROOM','客房','Max Warmth Room','Max Warmth Room','Max Warmth Room','Kamar 42 m². Hubungi hotel untuk memastikan konfigurasi tempat tidur, fasilitas, dan ketersediaan.','42 m² room. Contact the hotel to confirm the bed configuration, amenities, and availability.','42 平方米客房。请联系酒店确认床型、设施及房态。','["city_view","private_bathroom","hairdryer","shower","free_wifi","blackout_curtains","tea","tea_coffee_maker","window","wardrobe","separate_ac","flat_screen_tv"]','https://images.unsplash.com/photo-1595576508898-0ad5c879a061?auto=format&fit=crop&w=900&q=85',2,3);
INSERT INTO facilities(icon,title,title_en,title_zh,description,description_en,description_zh,label,label_en,label_zh,sort_order) VALUES
('▤','Kamar Nyaman','Comfortable Rooms','舒适客房','Ruang istirahat nyaman untuk recharge setelah aktivitas.','Comfortable rooms to recharge after a busy day.','舒适的客房，让您在一天行程后尽情放松。','01 / MENGINAP','01 / STAY','01 / 入住',1),
('♨','Restoran','Restaurant','餐厅','Pilihan makanan dan minuman untuk menemani hari Anda.','Food and drinks to make your day even better.','精选餐饮，为您的每一天增添美好。','02 / MAKAN','02 / DINE','02 / 餐饮',2),
('⌁','Rapat & Acara','Meeting & Events','会议与活动','Ruang untuk pertemuan, acara, dan kebutuhan bisnis.','Spaces for meetings, events, and business needs.','满足会议、活动及商务需求的空间。','03 / TERHUBUNG','03 / CONNECT','03 / 会议',3),
('✧','Layanan Tamu','Guest Services','宾客服务','Bantuan tim hotel untuk membuat kunjungan lebih mudah.','Our team is here to make your visit easier.','酒店团队随时为您提供协助，让旅程更加轻松。','04 / LAYANAN','04 / SERVICE','04 / 服务',4);

ALTER TABLE settings
  ADD COLUMN hero_title_image_id VARCHAR(255) NULL AFTER hero_image,
  ADD COLUMN hero_title_image_en VARCHAR(255) NULL AFTER hero_title_image_id,
  ADD COLUMN hero_title_image_zh VARCHAR(255) NULL AFTER hero_title_image_en;

ALTER TABLE settings
  ADD COLUMN hero_designer_credit_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER hero_image;
