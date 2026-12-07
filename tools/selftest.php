<?php
/**
 * Uji instalasi Tahap 1 — jalankan dari terminal:
 *     php tools/selftest.php
 * Tidak mengubah data nyata (uji transaksi di-rollback). Hanya CLI.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/includes/db.php';

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
    if (!$ok) {
        $fail++;
    }
}

try {
    $pdo = hb_db();
    check('Koneksi SQLite & auto-install', true, HB_DB_PATH);

    $fk = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
    check('Foreign key aktif', $fk === 1);

    $counts = [
        'property_profile' => 1, 'rooms' => 4, 'rate_plans' => 12, 'promo_codes' => 3,
        'bookings' => 4, 'payments' => 4, 'admin_users' => 1,
    ];
    foreach ($counts as $table => $min) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        check("Tabel {$table} terisi", $n >= $min, "{$n} baris");
    }
    $sections = (int) $pdo->query('SELECT COUNT(*) FROM cms_sections')->fetchColumn();
    check('CMS sections terisi', $sections >= 15, "{$sections} section");

    $langs = (int) $pdo->query('SELECT COUNT(*) FROM room_translations')->fetchColumn();
    check('Terjemahan kamar ID/中文/EN', $langs === 12, "{$langs} baris");

    check('Setting check_in_time', hb_setting('check_in_time') === '14:00');
    check('Setting publik tidak memuat rahasia', !array_key_exists('doku_secret', hb_settings_public()));

    // Transaksi: rollback harus membatalkan perubahan & tidak menghabiskan nomor booking
    $before = (int) $pdo->query('SELECT COALESCE(MAX(last_number),0) FROM booking_counters')->fetchColumn();
    try {
        hb_tx(function (PDO $p): void {
            hb_next_booking_code($p);
            throw new RuntimeException('rollback test');
        });
    } catch (RuntimeException $e) {
        // diharapkan
    }
    $after = (int) $pdo->query('SELECT COALESCE(MAX(last_number),0) FROM booking_counters')->fetchColumn();
    check('Rollback membatalkan nomor booking', $before === $after, "{$before} -> {$after}");

    $code = hb_tx(function (PDO $p): string {
        $c = hb_next_booking_code($p);
        throw new LogicException($c); // dibatalkan, hanya untuk melihat format
    } );
} catch (LogicException $e) {
    check('Format kode booking HTL-<tahun><4 digit>', (bool) preg_match('/^HTL-\d{8}$/', $e->getMessage()), $e->getMessage());
} catch (Throwable $e) {
    check('Eksekusi uji', false, $e->getMessage());
}

// Konfigurasi rahasia termuat
try {
    $pay = hb_config('payment');
    $cm  = hb_config('channel_manager');
    check('config/payment.php termuat (mode ' . $pay['doku']['mode'] . ')', $pay['doku']['mode'] === 'simulation');
    check('config/channel_manager.php termuat (mode ' . $cm['mode'] . ')', $cm['mode'] === 'sandbox');
    check('Sinkronisasi D-EDGE default nonaktif', $cm['sync_enabled'] === false);
} catch (Throwable $e) {
    check('Memuat konfigurasi', false, $e->getMessage());
}

echo PHP_EOL . ($fail === 0 ? 'SEMUA UJI LULUS' : "{$fail} UJI GAGAL") . PHP_EOL;
exit($fail === 0 ? 0 : 1);
