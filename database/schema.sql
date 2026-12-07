-- =====================================================================
-- MAXONE Private OTA — Database Schema (SQLite, portable ke MySQL)
-- =====================================================================
-- Konvensi:
--   * Tanggal   : VARCHAR(10)  'YYYY-MM-DD'
--   * Datetime  : VARCHAR(19)  'YYYY-MM-DD HH:MM:SS' (zona waktu Asia/Jakarta,
--                 diisi oleh PHP via hb_now(), bukan default SQL)
--   * Uang      : INTEGER (Rupiah utuh, tanpa desimal)
--   * Boolean   : INTEGER 0/1
--   * JSON      : TEXT (di MySQL boleh diganti tipe JSON)
--
-- Migrasi ke MySQL (InnoDB, utf8mb4) — hanya 3 penyesuaian:
--   1. INTEGER PRIMARY KEY AUTOINCREMENT  ->  INT AUTO_INCREMENT PRIMARY KEY
--   2. Kolom uang INTEGER                 ->  BIGINT
--   3. INSERT ... ON CONFLICT (di PHP)    ->  INSERT ... ON DUPLICATE KEY UPDATE
-- Foreign key SQLite aktif lewat PRAGMA foreign_keys = ON (diset di includes/db.php).
--
-- Status yang MENGUNCI stok (dipakai query ketersediaan):
--   bookings.status IN ('pending','confirmed','checked_in','checked_out')
--   dan, khusus 'pending', payment_expires_at masih di masa depan.
-- =====================================================================

-- ---------------------------------------------------------------------
-- Meta & penomoran
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS schema_meta (
  meta_key    VARCHAR(64) PRIMARY KEY,
  meta_value  TEXT
);

-- Penomoran kode booking atomik: HTL-<tahun><nomor 4 digit>, contoh HTL-20260001
CREATE TABLE IF NOT EXISTS booking_counters (
  counter_year  INTEGER PRIMARY KEY,
  last_number   INTEGER NOT NULL DEFAULT 0
);

-- ---------------------------------------------------------------------
-- Profil properti (hanya 1 baris, id = 1) & pengaturan
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS property_profile (
  id              INTEGER PRIMARY KEY CHECK (id = 1),
  name            VARCHAR(160) NOT NULL,
  tagline_id      VARCHAR(255),
  tagline_zh      VARCHAR(255),
  tagline_en      VARCHAR(255),
  description_id  TEXT,
  description_zh  TEXT,
  description_en  TEXT,
  city            VARCHAR(120),
  address_line    TEXT,
  maps_query      VARCHAR(255),
  latitude        REAL,
  longitude       REAL,
  star_rating     INTEGER,
  phone           VARCHAR(40),
  whatsapp        VARCHAR(40),
  email           VARCHAR(160),
  website         VARCHAR(255),
  timezone        VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
  currency        VARCHAR(3)  NOT NULL DEFAULT 'IDR',
  logo_header     VARCHAR(255),
  logo_footer     VARCHAR(255),
  updated_at      VARCHAR(19)
);

-- Pengaturan key/value. TIDAK menyimpan rahasia (rahasia ada di config/*.php).
-- is_public = 1 -> boleh dikirim ke front-end.
CREATE TABLE IF NOT EXISTS settings (
  setting_key    VARCHAR(80) PRIMARY KEY,
  setting_value  TEXT,
  setting_group  VARCHAR(32) NOT NULL DEFAULT 'general',
  is_public      INTEGER NOT NULL DEFAULT 0,
  updated_at     VARCHAR(19)
);
CREATE INDEX IF NOT EXISTS idx_settings_group ON settings(setting_group);

-- ---------------------------------------------------------------------
-- Kamar & rate plan
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rooms (
  id                 INTEGER PRIMARY KEY AUTOINCREMENT,
  code               VARCHAR(32) NOT NULL UNIQUE,
  slug               VARCHAR(80) NOT NULL UNIQUE,
  dedge_room_code    VARCHAR(64),
  base_price         INTEGER NOT NULL DEFAULT 0,
  strike_price       INTEGER,
  max_adults         INTEGER NOT NULL DEFAULT 2,
  max_children       INTEGER NOT NULL DEFAULT 0,
  total_units        INTEGER NOT NULL DEFAULT 1,
  status             VARCHAR(16) NOT NULL DEFAULT 'available'
                       CHECK (status IN ('available','unavailable','maintenance')),
  size_sqm           INTEGER,
  bed_type           VARCHAR(80),
  main_image         VARCHAR(255),
  gallery_json       TEXT,
  sort_order         INTEGER NOT NULL DEFAULT 0,
  is_active          INTEGER NOT NULL DEFAULT 1,
  created_at         VARCHAR(19),
  updated_at         VARCHAR(19)
);
CREATE INDEX IF NOT EXISTS idx_rooms_active ON rooms(is_active, status, sort_order);

CREATE TABLE IF NOT EXISTS room_translations (
  room_id            INTEGER NOT NULL,
  lang               VARCHAR(2) NOT NULL CHECK (lang IN ('id','zh','en')),
  name               VARCHAR(160) NOT NULL,
  short_description  VARCHAR(255),
  description        TEXT,
  amenities_json     TEXT,
  PRIMARY KEY (room_id, lang),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
);

-- Rate plan per kamar. is_addon = 1 untuk opsi tambahan (mis. Extra Bed).
-- price_mode:
--   per_room_night    : price_delta x malam x unit
--   per_person_night  : price_delta x dewasa x malam x unit
--   fixed_per_stay    : price_delta x unit (sekali per menginap)
-- price_delta adalah SELISIH terhadap harga kamar (0 untuk Room Only).
CREATE TABLE IF NOT EXISTS rate_plans (
  id                    INTEGER PRIMARY KEY AUTOINCREMENT,
  room_id               INTEGER NOT NULL,
  code                  VARCHAR(40) NOT NULL UNIQUE,
  plan_type             VARCHAR(16) NOT NULL DEFAULT 'room_only'
                          CHECK (plan_type IN ('room_only','breakfast','extra_bed','custom')),
  is_addon              INTEGER NOT NULL DEFAULT 0,
  price_mode            VARCHAR(20) NOT NULL DEFAULT 'per_room_night'
                          CHECK (price_mode IN ('per_room_night','per_person_night','fixed_per_stay')),
  price_delta           INTEGER NOT NULL DEFAULT 0,
  max_qty               INTEGER NOT NULL DEFAULT 1,
  includes_breakfast    INTEGER NOT NULL DEFAULT 0,
  is_refundable         INTEGER NOT NULL DEFAULT 1,
  dedge_rate_plan_code  VARCHAR(64),
  sort_order            INTEGER NOT NULL DEFAULT 0,
  is_active             INTEGER NOT NULL DEFAULT 1,
  created_at            VARCHAR(19),
  updated_at            VARCHAR(19),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_rate_plans_room ON rate_plans(room_id, is_active, sort_order);

CREATE TABLE IF NOT EXISTS rate_plan_translations (
  rate_plan_id  INTEGER NOT NULL,
  lang          VARCHAR(2) NOT NULL CHECK (lang IN ('id','zh','en')),
  name          VARCHAR(160) NOT NULL,
  description   VARCHAR(255),
  PRIMARY KEY (rate_plan_id, lang),
  FOREIGN KEY (rate_plan_id) REFERENCES rate_plans(id) ON DELETE CASCADE
);

-- Kalender harian: stok, harga khusus (seasonal), stop-sell.
-- Kolom NULL = pakai nilai default dari rooms.
CREATE TABLE IF NOT EXISTS room_inventory_overrides (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  room_id      INTEGER NOT NULL,
  stay_date    VARCHAR(10) NOT NULL,
  units_total  INTEGER,
  price        INTEGER,
  stop_sell    INTEGER NOT NULL DEFAULT 0,
  min_stay     INTEGER,
  note         VARCHAR(255),
  source       VARCHAR(16) NOT NULL DEFAULT 'admin' CHECK (source IN ('admin','dedge')),
  updated_at   VARCHAR(19),
  UNIQUE (room_id, stay_date),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_overrides_date ON room_inventory_overrides(stay_date);

-- ---------------------------------------------------------------------
-- Kode promo
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS promo_codes (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  code            VARCHAR(32) NOT NULL UNIQUE,
  description_id  VARCHAR(255),
  description_zh  VARCHAR(255),
  description_en  VARCHAR(255),
  discount_type   VARCHAR(8) NOT NULL CHECK (discount_type IN ('percent','fixed')),
  discount_value  INTEGER NOT NULL,
  max_discount    INTEGER,
  min_nights      INTEGER NOT NULL DEFAULT 1,
  min_amount      INTEGER NOT NULL DEFAULT 0,
  room_id         INTEGER,
  valid_from      VARCHAR(10),
  valid_to        VARCHAR(10),
  usage_limit     INTEGER,
  used_count      INTEGER NOT NULL DEFAULT 0,
  is_active       INTEGER NOT NULL DEFAULT 1,
  created_at      VARCHAR(19),
  updated_at      VARCHAR(19),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL
);

-- ---------------------------------------------------------------------
-- Booking, rincian, pembayaran
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
  id                  INTEGER PRIMARY KEY AUTOINCREMENT,
  booking_code        VARCHAR(24) NOT NULL UNIQUE,
  access_token        VARCHAR(64) NOT NULL,
  idempotency_key     VARCHAR(80) UNIQUE,
  source              VARCHAR(16) NOT NULL DEFAULT 'direct' CHECK (source IN ('direct','dedge','admin')),
  cm_reservation_id   VARCHAR(80),
  cm_channel          VARCHAR(80),
  status              VARCHAR(16) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending','confirmed','cancelled','checked_in','checked_out','no_show','expired')),
  room_id             INTEGER NOT NULL,
  rate_plan_id        INTEGER,
  addons_json         TEXT,
  check_in            VARCHAR(10) NOT NULL,
  check_out           VARCHAR(10) NOT NULL,
  nights              INTEGER NOT NULL,
  units               INTEGER NOT NULL DEFAULT 1,
  adults              INTEGER NOT NULL DEFAULT 1,
  children            INTEGER NOT NULL DEFAULT 0,
  guest_name          VARCHAR(160) NOT NULL,
  guest_email         VARCHAR(160) NOT NULL,
  guest_phone         VARCHAR(40) NOT NULL,
  guest_country       VARCHAR(80),
  arrival_time        VARCHAR(8),
  special_requests    TEXT,
  lang                VARCHAR(2) NOT NULL DEFAULT 'id',
  promo_code          VARCHAR(32),
  currency            VARCHAR(3) NOT NULL DEFAULT 'IDR',
  subtotal            INTEGER NOT NULL DEFAULT 0,
  addons_total        INTEGER NOT NULL DEFAULT 0,
  discount_total      INTEGER NOT NULL DEFAULT 0,
  service_total       INTEGER NOT NULL DEFAULT 0,
  tax_total           INTEGER NOT NULL DEFAULT 0,
  grand_total         INTEGER NOT NULL DEFAULT 0,
  payment_status      VARCHAR(12) NOT NULL DEFAULT 'pending'
                        CHECK (payment_status IN ('pending','paid','failed','expired','refunded','unpaid_hotel')),
  payment_method      VARCHAR(24),
  payment_expires_at  VARCHAR(19),
  cancelled_at        VARCHAR(19),
  cancel_reason       VARCHAR(255),
  admin_notes         TEXT,
  created_at          VARCHAR(19) NOT NULL,
  updated_at          VARCHAR(19),
  FOREIGN KEY (room_id)      REFERENCES rooms(id),
  FOREIGN KEY (rate_plan_id) REFERENCES rate_plans(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_bookings_room_dates ON bookings(room_id, check_in, check_out);
CREATE INDEX IF NOT EXISTS idx_bookings_status     ON bookings(status, payment_status);
CREATE INDEX IF NOT EXISTS idx_bookings_email      ON bookings(guest_email);
CREATE INDEX IF NOT EXISTS idx_bookings_created    ON bookings(created_at);
CREATE INDEX IF NOT EXISTS idx_bookings_cm         ON bookings(cm_reservation_id);

-- Rincian harga. item_type 'night' = 1 baris per malam (dipakai hitung stok per tanggal).
CREATE TABLE IF NOT EXISTS booking_items (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  booking_id   INTEGER NOT NULL,
  item_type    VARCHAR(12) NOT NULL CHECK (item_type IN ('night','extra','discount','service','tax')),
  stay_date    VARCHAR(10),
  room_id      INTEGER,
  description  VARCHAR(255) NOT NULL,
  quantity     INTEGER NOT NULL DEFAULT 1,
  unit_amount  INTEGER NOT NULL DEFAULT 0,
  amount       INTEGER NOT NULL DEFAULT 0,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_items_booking ON booking_items(booking_id);
CREATE INDEX IF NOT EXISTS idx_items_night   ON booking_items(room_id, stay_date, item_type);

-- Pembayaran. TIDAK PERNAH menyimpan nomor kartu penuh / CVV: hanya brand + 4 digit terakhir.
CREATE TABLE IF NOT EXISTS payments (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  payment_code      VARCHAR(40) NOT NULL UNIQUE,
  booking_id        INTEGER NOT NULL,
  provider          VARCHAR(8) NOT NULL CHECK (provider IN ('doku','cc','hotel')),
  method            VARCHAR(24) NOT NULL,
  amount            INTEGER NOT NULL,
  currency          VARCHAR(3) NOT NULL DEFAULT 'IDR',
  status            VARCHAR(10) NOT NULL DEFAULT 'pending'
                      CHECK (status IN ('pending','paid','failed','expired','refunded')),
  idempotency_key   VARCHAR(80) UNIQUE,
  provider_txn_id   VARCHAR(80),
  payment_reference VARCHAR(120),
  payment_url       VARCHAR(500),
  card_brand        VARCHAR(16),
  card_last4        VARCHAR(4),
  three_ds_status   VARCHAR(16),
  failure_reason    VARCHAR(255),
  request_summary   TEXT,
  response_summary  TEXT,
  expires_at        VARCHAR(19),
  paid_at           VARCHAR(19),
  created_at        VARCHAR(19) NOT NULL,
  updated_at        VARCHAR(19),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_payments_booking ON payments(booking_id);
CREATE INDEX IF NOT EXISTS idx_payments_status  ON payments(status, expires_at);
CREATE INDEX IF NOT EXISTS idx_payments_txn     ON payments(provider_txn_id);

-- Log transaksi & callback/webhook. UNIQUE(provider, event_id) -> callback ganda diabaikan (idempotent).
CREATE TABLE IF NOT EXISTS payment_logs (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  payment_id  INTEGER,
  provider    VARCHAR(8) NOT NULL,
  event_type  VARCHAR(40) NOT NULL,
  event_id    VARCHAR(100),
  status      VARCHAR(16),
  payload     TEXT,
  signature_ok INTEGER,
  created_at  VARCHAR(19) NOT NULL,
  UNIQUE (provider, event_id),
  FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_paylogs_payment ON payment_logs(payment_id);

-- ---------------------------------------------------------------------
-- Channel Manager (D-EDGE)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cm_sync_logs (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  provider         VARCHAR(16) NOT NULL DEFAULT 'dedge',
  direction        VARCHAR(8)  NOT NULL CHECK (direction IN ('outbound','inbound')),
  event_type       VARCHAR(40) NOT NULL,
  status           VARCHAR(10) NOT NULL CHECK (status IN ('simulated','success','failed')),
  entity_type      VARCHAR(16),
  entity_id        VARCHAR(64),
  external_event_id VARCHAR(100) UNIQUE,
  payload_summary  TEXT,
  response_summary TEXT,
  error_message    VARCHAR(500),
  created_at       VARCHAR(19) NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_cmlogs_created ON cm_sync_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_cmlogs_status  ON cm_sync_logs(status, direction);

-- ---------------------------------------------------------------------
-- CMS landing page (konten per bahasa disimpan sebagai JSON {id:{},zh:{},en:{}})
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cms_sections (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  section_key   VARCHAR(40) NOT NULL UNIQUE,
  label         VARCHAR(120) NOT NULL,
  sort_order    INTEGER NOT NULL DEFAULT 0,
  is_visible    INTEGER NOT NULL DEFAULT 1,
  image_path    VARCHAR(255),
  content_json  TEXT,
  updated_at    VARCHAR(19)
);

CREATE TABLE IF NOT EXISTS cms_items (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  section_id    INTEGER NOT NULL,
  item_key      VARCHAR(40),
  sort_order    INTEGER NOT NULL DEFAULT 0,
  is_active     INTEGER NOT NULL DEFAULT 1,
  image_path    VARCHAR(255),
  link_url      VARCHAR(255),
  meta_json     TEXT,
  content_json  TEXT,
  updated_at    VARCHAR(19),
  FOREIGN KEY (section_id) REFERENCES cms_sections(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_cms_items_section ON cms_items(section_id, is_active, sort_order);

-- ---------------------------------------------------------------------
-- Admin
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_users (
  id                   INTEGER PRIMARY KEY AUTOINCREMENT,
  username             VARCHAR(60) NOT NULL UNIQUE,
  display_name         VARCHAR(120),
  email                VARCHAR(160),
  password_hash        VARCHAR(255) NOT NULL,
  must_change_password INTEGER NOT NULL DEFAULT 0,
  is_active            INTEGER NOT NULL DEFAULT 1,
  failed_attempts      INTEGER NOT NULL DEFAULT 0,
  locked_until         VARCHAR(19),
  last_login_at        VARCHAR(19),
  created_at           VARCHAR(19),
  updated_at           VARCHAR(19)
);
