<?php
/**
 * MAXONE Private OTA — Database bootstrap (SQLite via PDO)
 *
 * Cara pakai (dari index.php, admin.php, atau api/*.php):
 *     require_once __DIR__ . '/includes/db.php';
 *     $pdo = hb_db();               // koneksi + auto-install saat pertama kali
 *
 * Semua fungsi memakai prefix hb_ agar TIDAK bentrok dengan fungsi asli
 * landing page (mis. e() di index.php).
 */
declare(strict_types=1);

if (!defined('HB_APP')) {
    define('HB_APP', true);
}
if (!defined('HB_ROOT')) {
    define('HB_ROOT', dirname(__DIR__));
}
if (!defined('HB_DB_PATH')) {
    define('HB_DB_PATH', HB_ROOT . '/database/hotel_ota.sqlite');
}
if (!defined('HB_SCHEMA_PATH')) {
    define('HB_SCHEMA_PATH', HB_ROOT . '/database/schema.sql');
}
if (!defined('HB_UPLOAD_DIR')) {
    define('HB_UPLOAD_DIR', HB_ROOT . '/assets/uploads');
}
if (!defined('HB_SCHEMA_VERSION')) {
    define('HB_SCHEMA_VERSION', '1.0.0');
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/seed.php';

// ---------------------------------------------------------------------
// Utilitas dasar
// ---------------------------------------------------------------------

/** Waktu sekarang (Asia/Jakarta) dalam format database. */
function hb_now(): string
{
    return date('Y-m-d H:i:s');
}

/** Escape output HTML (pengganti aman; tidak bentrok dengan e() milik index.php). */
function hb_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON encode untuk disimpan ke database (UTF-8 apa adanya, tanpa escape slash). */
function hb_json_encode($value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** JSON decode aman: jika kosong/rusak, kembalikan $default. */
function hb_json_decode(?string $json, $default = [])
{
    if ($json === null || $json === '') {
        return $default;
    }
    try {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return $default;
    }
}

/** Muat file konfigurasi rahasia: hb_config('payment') atau hb_config('channel_manager'). */
function hb_config(string $name): array
{
    static $cache = [];
    if (!in_array($name, ['payment', 'channel_manager'], true)) {
        throw new InvalidArgumentException('Konfigurasi tidak dikenal: ' . $name);
    }
    if (!isset($cache[$name])) {
        $cache[$name] = require HB_ROOT . '/config/' . $name . '.php';
    }
    return $cache[$name];
}

// ---------------------------------------------------------------------
// Koneksi & inisialisasi
// ---------------------------------------------------------------------

/** Koneksi PDO singleton. Pertama kali dipanggil akan membuat database + data awal. */
function hb_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException(
            'Ekstensi PHP "pdo_sqlite" belum aktif. Di XAMPP: buka php.ini lalu aktifkan extension=pdo_sqlite dan extension=sqlite3, kemudian restart Apache.'
        );
    }

    $dir = dirname(HB_DB_PATH);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder database tidak dapat dibuat: ' . $dir);
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Folder database tidak dapat ditulis (cek izin): ' . $dir);
    }

    $conn = new PDO('sqlite:' . HB_DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 10,
    ]);

    $conn->exec('PRAGMA foreign_keys = ON');
    $conn->exec('PRAGMA busy_timeout = 8000');
    try {
        $conn->exec('PRAGMA journal_mode = WAL');
        $conn->exec('PRAGMA synchronous = NORMAL');
    } catch (Throwable $e) {
        // Beberapa filesystem tidak mendukung WAL; lanjut dengan mode default.
    }

    $pdo = $conn;
    hb_bootstrap($pdo);
    return $pdo;
}

/**
 * Pasang schema + data awal bila belum ada. Aman dipanggil berulang dan
 * aman terhadap request paralel (dikunci dengan BEGIN IMMEDIATE).
 */
function hb_bootstrap(PDO $pdo): void
{
    // Jalur cepat: sudah terpasang & ter-seed.
    $hasMeta = (int) $pdo->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'schema_meta'"
    )->fetchColumn();
    if ($hasMeta > 0) {
        $seeded = $pdo->query("SELECT meta_value FROM schema_meta WHERE meta_key = 'seeded_at'")->fetchColumn();
        if ($seeded) {
            return;
        }
    }

    $sql = file_get_contents(HB_SCHEMA_PATH);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('File schema tidak ditemukan / kosong: ' . HB_SCHEMA_PATH);
    }

    $adminPassword = null;
    $pdo->exec('BEGIN IMMEDIATE');
    $committed = false;
    try {
        // Pasang schema (idempotent: semua pakai IF NOT EXISTS).
        $pdo->exec($sql);

        // Cek ulang setelah memegang kunci: request lain mungkin sudah selesai lebih dulu.
        $seeded = $pdo->query("SELECT meta_value FROM schema_meta WHERE meta_key = 'seeded_at'")->fetchColumn();
        if (!$seeded) {
            $result = hb_seed_all($pdo);
            $adminPassword = $result['admin_password'];

            $meta = $pdo->prepare(
                'INSERT INTO schema_meta (meta_key, meta_value) VALUES (:k, :v)'
            );
            $meta->execute([':k' => 'schema_version', ':v' => HB_SCHEMA_VERSION]);
            $meta->execute([':k' => 'seeded_at', ':v' => hb_now()]);
        }

        $pdo->exec('COMMIT');
        $committed = true;
    } catch (Throwable $e) {
        if (!$committed) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable $ignore) {
            }
        }
        throw $e;
    }

    if ($adminPassword !== null) {
        hb_write_initial_admin_file('admin', $adminPassword);
    }
}

/** Simpan password admin awal ke file lokal (di folder database/ yang diproteksi). */
function hb_write_initial_admin_file(string $username, string $password): void
{
    $path = HB_ROOT . '/database/INITIAL_ADMIN_PASSWORD.txt';
    $body = "MAXONE Private OTA — kredensial admin awal\n"
        . "Username : {$username}\n"
        . "Password : {$password}\n"
        . "Segera login ke admin.php, ganti password, lalu HAPUS file ini.\n";
    if (@file_put_contents($path, $body, LOCK_EX) !== false) {
        @chmod($path, 0600);
    }
}

/**
 * Jalankan $fn di dalam transaksi atomik (BEGIN IMMEDIATE = kunci tulis di awal,
 * sehingga cek stok + insert booking tidak bisa saling menyalip -> anti overbooking).
 * Pemanggilan bersarang otomatis ikut transaksi luar.
 *
 * @template T
 * @param callable(PDO):T $fn
 * @return T
 */
function hb_tx(callable $fn, ?PDO $pdo = null)
{
    static $depth = 0;
    $pdo = $pdo ?? hb_db();

    if ($depth > 0) {
        return $fn($pdo);
    }

    $depth++;
    $committed = false;
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        $result = $fn($pdo);
        $pdo->exec('COMMIT');
        $committed = true;
        return $result;
    } catch (Throwable $e) {
        if (!$committed) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable $ignore) {
            }
        }
        throw $e;
    } finally {
        $depth--;
    }
}

// ---------------------------------------------------------------------
// Pengaturan (tabel settings)
// ---------------------------------------------------------------------

/** Semua pengaturan sebagai array key => value (di-cache per request). */
function hb_settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (hb_db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache;
}

function hb_setting(string $key, ?string $default = null): ?string
{
    $all = hb_settings_all();
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

/** Ubah satu pengaturan. Grup/is_public hanya dipakai saat key belum ada. */
function hb_set_setting(string $key, string $value, string $group = 'general', int $public = 0): void
{
    $pdo = hb_db();
    $update = $pdo->prepare(
        'UPDATE settings SET setting_value = :v, updated_at = :t WHERE setting_key = :k'
    );
    $update->execute([':v' => $value, ':t' => hb_now(), ':k' => $key]);

    if ($update->rowCount() === 0) {
        $insert = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value, setting_group, is_public, updated_at)
             VALUES (:k, :v, :g, :p, :t)'
        );
        $insert->execute([':k' => $key, ':v' => $value, ':g' => $group, ':p' => $public, ':t' => hb_now()]);
    }
    hb_settings_all(true);
}

/** Pengaturan yang aman dikirim ke browser (is_public = 1). */
function hb_settings_public(): array
{
    $out = [];
    foreach (hb_db()->query('SELECT setting_key, setting_value FROM settings WHERE is_public = 1') as $row) {
        $out[$row['setting_key']] = $row['setting_value'];
    }
    return $out;
}

// ---------------------------------------------------------------------
// Kode booking
// ---------------------------------------------------------------------

/**
 * Buat kode booking unik berurutan: HTL-<tahun><4 digit>, contoh HTL-20260001.
 * WAJIB dipanggil di dalam hb_tx() agar nomor atomik.
 */
function hb_next_booking_code(PDO $pdo, ?int $year = null): string
{
    $year   = $year ?? (int) date('Y');
    $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) hb_setting('booking_prefix', 'HTL')));
    if ($prefix === '' || $prefix === null) {
        $prefix = 'HTL';
    }

    $pdo->prepare('INSERT OR IGNORE INTO booking_counters (counter_year, last_number) VALUES (:y, 0)')
        ->execute([':y' => $year]);
    $pdo->prepare('UPDATE booking_counters SET last_number = last_number + 1 WHERE counter_year = :y')
        ->execute([':y' => $year]);

    $stmt = $pdo->prepare('SELECT last_number FROM booking_counters WHERE counter_year = :y');
    $stmt->execute([':y' => $year]);
    $number = (int) $stmt->fetchColumn();

    return sprintf('%s-%d%04d', $prefix, $year, $number);
}

// ---------------------------------------------------------------------
// Reset data demo (dipakai tombol "Reset Data Demo" di admin)
// ---------------------------------------------------------------------

/**
 * Hapus seluruh data operasional + konten, lalu isi ulang data demo bawaan.
 * Akun admin TIDAK dihapus.
 */
function hb_reset_demo_data(): void
{
    hb_tx(function (PDO $pdo): void {
        $tables = [
            'payment_logs', 'payments', 'booking_items', 'bookings', 'booking_counters',
            'promo_codes', 'room_inventory_overrides', 'rate_plan_translations', 'rate_plans',
            'room_translations', 'rooms', 'cm_sync_logs', 'cms_items', 'cms_sections',
            'settings', 'property_profile',
        ];
        foreach ($tables as $table) {
            $pdo->exec('DELETE FROM ' . $table);
        }
        // Reset penghitung AUTOINCREMENT (tabel admin_users sengaja tidak disentuh).
        $pdo->exec(
            "DELETE FROM sqlite_sequence WHERE name IN ('payment_logs','payments','booking_items','bookings',
             'promo_codes','room_inventory_overrides','rate_plan_translations','rate_plans','room_translations',
             'rooms','cm_sync_logs','cms_items','cms_sections')"
        );
        hb_seed_all($pdo);
    });
    hb_settings_all(true);
}
