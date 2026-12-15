<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'email_settings.manage');
require_once __DIR__ . '/../includes/email-settings.php';
require_once __DIR__ . '/../includes/smtp-mailer.php';

function email_setting_secret(array $existing, string $key, string $field, string $clearField): string
{
    if (($_POST[$clearField] ?? '') === '1') {
        return '';
    }
    $rawValue = $_POST[$field] ?? '';
    if (!is_scalar($rawValue)) {
        throw new RuntimeException('Nilai rahasia email tidak valid.');
    }
    $submitted = trim((string)$rawValue);
    $storedValue = $existing[$key] ?? '';
    return $submitted !== '' ? $submitted : (is_string($storedValue) ? $storedValue : '');
}

$storedConfig = maxone_load_integration_config($pdo, 'email');
$defaults = [
    'SMTP_HOST' => '',
    'SMTP_PORT' => '587',
    'SMTP_ENCRYPTION' => 'tls',
    'SMTP_USERNAME' => '',
    'SMTP_PASSWORD' => '',
    'SMTP_FROM_EMAIL' => '',
    'SMTP_FROM_NAME' => 'MAXONE Hotel Dharmahusada',
    'HOTEL_BOOKING_NOTIFICATION_EMAIL' => '',
    'MAXONE_BOOKING_LINK_KEY' => '',
];
$effectiveConfig = array_merge($defaults, maxone_email_settings($pdo));
$hotelContactEmail = (string)($pdo->query('SELECT email FROM settings WHERE id=1')->fetchColumn() ?: '');
$msg = '';
$msgClass = 'info';
$formValues = [];

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    $msg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
    $msgClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true)
        ? $flash['class']
        : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $formValues = array_filter($_POST, static fn($value): bool => is_scalar($value));
    try {
        $nextConfig = $storedConfig;
        $textFields = [
            'SMTP_HOST',
            'SMTP_PORT',
            'SMTP_ENCRYPTION',
            'SMTP_USERNAME',
            'SMTP_FROM_EMAIL',
            'SMTP_FROM_NAME',
            'HOTEL_BOOKING_NOTIFICATION_EMAIL',
        ];
        foreach ($textFields as $key) {
            $rawValue = $_POST[$key] ?? ($storedConfig[$key] ?? $defaults[$key]);
            if (!is_scalar($rawValue)) {
                throw new RuntimeException('Pengaturan email tidak valid.');
            }
            $nextConfig[$key] = trim((string)$rawValue);
        }
        $nextConfig['SMTP_PASSWORD'] = email_setting_secret(
            $storedConfig,
            'SMTP_PASSWORD',
            'SMTP_PASSWORD',
            'clear_SMTP_PASSWORD'
        );
        $nextConfig['MAXONE_BOOKING_LINK_KEY'] = email_setting_secret(
            $storedConfig,
            'MAXONE_BOOKING_LINK_KEY',
            'MAXONE_BOOKING_LINK_KEY',
            'clear_MAXONE_BOOKING_LINK_KEY'
        );

        $port = $nextConfig['SMTP_PORT'];
        if ($port !== '' && (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535)) {
            throw new RuntimeException('Port SMTP harus berupa angka antara 1 dan 65535.');
        }
        if (mb_strlen($nextConfig['SMTP_HOST']) > 255
            || ($nextConfig['SMTP_HOST'] !== '' && preg_match('/^[a-z0-9.-]+$/iD', $nextConfig['SMTP_HOST']) !== 1)) {
            throw new RuntimeException('Host SMTP tidak valid.');
        }
        if ($nextConfig['SMTP_ENCRYPTION'] !== '' && !in_array($nextConfig['SMTP_ENCRYPTION'], ['tls', 'ssl'], true)) {
            throw new RuntimeException('Pilih enkripsi TLS atau SSL.');
        }
        foreach (['SMTP_FROM_EMAIL', 'HOTEL_BOOKING_NOTIFICATION_EMAIL'] as $emailField) {
            if ($nextConfig[$emailField] !== '' && filter_var($nextConfig[$emailField], FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Alamat email pengirim atau notifikasi hotel tidak valid.');
            }
        }
        if (mb_strlen($nextConfig['SMTP_USERNAME']) > 160
            || mb_strlen($nextConfig['SMTP_FROM_NAME']) > 160
            || mb_strlen($nextConfig['SMTP_PASSWORD']) > 4096
            || mb_strlen($nextConfig['MAXONE_BOOKING_LINK_KEY']) > 4096
            || strlen($nextConfig['SMTP_FROM_EMAIL']) > 254
            || strlen($nextConfig['HOTEL_BOOKING_NOTIFICATION_EMAIL']) > 254
            || preg_match('/[\r\n]/', $nextConfig['SMTP_FROM_NAME']) === 1) {
            throw new RuntimeException('Ada nilai pengaturan email yang melebihi batas.');
        }
        if ($nextConfig['MAXONE_BOOKING_LINK_KEY'] !== ''
            && strlen($nextConfig['MAXONE_BOOKING_LINK_KEY']) < 32) {
            throw new RuntimeException('Kunci tautan privat harus minimal 32 karakter.');
        }

        maxone_save_integration_config($pdo, 'email', $nextConfig);
        $_SESSION['admin_flash'] = [
            'message' => 'Pengaturan SMTP disimpan terenkripsi. Email reservasi akan dikirim saat konfigurasi lengkap.',
            'class' => 'success',
        ];
        header('Location: email-settings.php');
        exit;
    } catch (RuntimeException $e) {
        $msg = $e->getMessage();
        $msgClass = 'danger';
    } catch (Throwable $e) {
        error_log('Email settings save failed: ' . $e->getMessage());
        $msg = 'Pengaturan email tidak dapat disimpan. Periksa status database dan kunci enkripsi konfigurasi.';
        $msgClass = 'danger';
    }
}

$effectiveConfig = array_merge($defaults, maxone_email_settings($pdo));
$smtpReady = true;
$smtpStatus = 'SMTP lengkap.';
try {
    maxone_smtp_configuration($pdo);
} catch (RuntimeException $e) {
    $smtpReady = false;
    $smtpStatus = $e->getMessage();
}
$hotelRecipient = $effectiveConfig['HOTEL_BOOKING_NOTIFICATION_EMAIL'] !== ''
    ? $effectiveConfig['HOTEL_BOOKING_NOTIFICATION_EMAIL']
    : $hotelContactEmail;
$hotelRecipientReady = filter_var($hotelRecipient, FILTER_VALIDATE_EMAIL) !== false;
$linkKeyReady = strlen($effectiveConfig['MAXONE_BOOKING_LINK_KEY']) >= 32;
$environmentOverrides = [];
foreach (array_keys($defaults) as $key) {
    $value = getenv($key);
    if (is_string($value) && trim($value) !== '') {
        $environmentOverrides[] = $key;
    }
}

$adminPageTitle = 'Email & SMTP';
include __DIR__ . '/layout-header.php';
?>
<section class="content-header">
  <div class="admin-page-heading">
    <div><span class="admin-kicker">EMAIL TRANSAKSIONAL</span><h1>Email &amp; SMTP</h1><p>Konfigurasi SMTP ini digunakan bersama untuk OTP verifikasi akun tamu dan email reservasi.</p></div>
  </div>
</section>
<section class="content">
  <?php if ($msg !== ''): ?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$msgClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($msg)?></div><?php endif; ?>
  <?php if ($environmentOverrides): ?><div class="alert alert-info" role="status">Environment server mengesampingkan kolom berikut: <?=h(implode(', ', $environmentOverrides))?>.</div><?php endif; ?>
  <div class="alert <?=$smtpReady && $hotelRecipientReady && $linkKeyReady ? 'alert-success' : 'alert-warning'?>" role="status">
    <strong><?=$smtpReady && $hotelRecipientReady && $linkKeyReady ? 'Konfigurasi email siap.' : 'Konfigurasi email belum lengkap.'?></strong>
    SMTP: <?=h($smtpStatus)?>
    · Email hotel: <?=$hotelRecipientReady ? 'tersedia' : 'belum tersedia'?>
    · Kunci tautan privat: <?=$linkKeyReady ? 'tersedia' : 'belum tersedia'?>
    <div>Indikator ini memeriksa kelengkapan konfigurasi, bukan koneksi atau pengiriman aktual ke penyedia email.</div>
    <div>Untuk checkout tamu tanpa akun, URL publik website juga harus tersedia pada pengaturan Payment gateway.</div>
  </div>
  <div class="card admin-settings-card">
    <div class="card-header"><h3 class="card-title">Konfigurasi server SMTP</h3></div>
    <form method="post">
      <div class="card-body">
        <p class="form-text text-muted admin-form-wide">Untuk Brevo, gunakan host <code>smtp-relay.brevo.com</code>, port <code>587</code> dengan STARTTLS, username SMTP Brevo, SMTP key sebagai password, dan alamat pengirim yang sudah diverifikasi.</p>
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <div class="form-group"><label for="smtpHost">SMTP host</label><input class="form-control" id="smtpHost" name="SMTP_HOST" maxlength="255" value="<?=h($formValues['SMTP_HOST'] ?? $effectiveConfig['SMTP_HOST'])?>" placeholder="smtp.example.com" autocomplete="off" <?=in_array('SMTP_HOST', $environmentOverrides, true) ? 'disabled' : ''?>></div>
        <div class="form-group"><label for="smtpPort">SMTP port</label><input class="form-control" id="smtpPort" name="SMTP_PORT" type="number" min="1" max="65535" value="<?=h($formValues['SMTP_PORT'] ?? $effectiveConfig['SMTP_PORT'])?>" <?=in_array('SMTP_PORT', $environmentOverrides, true) ? 'disabled' : ''?>></div>
        <div class="form-group"><label for="smtpEncryption">Enkripsi koneksi</label><select class="form-control" id="smtpEncryption" name="SMTP_ENCRYPTION" <?=in_array('SMTP_ENCRYPTION', $environmentOverrides, true) ? 'disabled' : ''?>><option value="tls" <?=($formValues['SMTP_ENCRYPTION'] ?? $effectiveConfig['SMTP_ENCRYPTION']) === 'tls' ? 'selected' : ''?>>STARTTLS (TLS)</option><option value="ssl" <?=($formValues['SMTP_ENCRYPTION'] ?? $effectiveConfig['SMTP_ENCRYPTION']) === 'ssl' ? 'selected' : ''?>>SSL</option></select></div>
        <div class="form-group"><label for="smtpUsername">SMTP username / akun email</label><input class="form-control" id="smtpUsername" name="SMTP_USERNAME" maxlength="160" value="<?=h($formValues['SMTP_USERNAME'] ?? $effectiveConfig['SMTP_USERNAME'])?>" autocomplete="username" <?=in_array('SMTP_USERNAME', $environmentOverrides, true) ? 'disabled' : ''?>></div>
        <div class="form-group"><label for="smtpPassword">SMTP password / app password</label><input class="form-control" id="smtpPassword" name="SMTP_PASSWORD" type="password" maxlength="4096" autocomplete="new-password" placeholder="<?=in_array('SMTP_PASSWORD', $environmentOverrides, true) ? 'Diatur oleh environment server' : (!empty($effectiveConfig['SMTP_PASSWORD']) ? 'Tersimpan terenkripsi; kosongkan untuk mempertahankan' : 'Belum dikonfigurasi')?>" <?=in_array('SMTP_PASSWORD', $environmentOverrides, true) ? 'disabled' : ''?>><small class="form-text text-muted"><?=!empty($effectiveConfig['SMTP_PASSWORD']) ? 'Password tidak pernah ditampilkan kembali.' : 'Password akan dienkripsi sebelum disimpan.'?></small><?php if (!empty($storedConfig['SMTP_PASSWORD']) && !in_array('SMTP_PASSWORD', $environmentOverrides, true)): ?><label class="mt-2"><input type="checkbox" name="clear_SMTP_PASSWORD" value="1"> Hapus password tersimpan</label><?php endif; ?></div>
        <div class="form-group"><label for="smtpFromEmail">Alamat email pengirim</label><input class="form-control" id="smtpFromEmail" name="SMTP_FROM_EMAIL" type="email" maxlength="254" value="<?=h($formValues['SMTP_FROM_EMAIL'] ?? $effectiveConfig['SMTP_FROM_EMAIL'])?>" autocomplete="email" <?=in_array('SMTP_FROM_EMAIL', $environmentOverrides, true) ? 'disabled' : ''?>></div>
        <div class="form-group"><label for="smtpFromName">Nama pengirim</label><input class="form-control" id="smtpFromName" name="SMTP_FROM_NAME" maxlength="160" value="<?=h($formValues['SMTP_FROM_NAME'] ?? $effectiveConfig['SMTP_FROM_NAME'])?>" <?=in_array('SMTP_FROM_NAME', $environmentOverrides, true) ? 'disabled' : ''?>></div>
        <div class="form-group"><label for="hotelNotificationEmail">Email notifikasi hotel</label><input class="form-control" id="hotelNotificationEmail" name="HOTEL_BOOKING_NOTIFICATION_EMAIL" type="email" maxlength="254" value="<?=h($formValues['HOTEL_BOOKING_NOTIFICATION_EMAIL'] ?? ($effectiveConfig['HOTEL_BOOKING_NOTIFICATION_EMAIL'] ?: $hotelContactEmail))?>" placeholder="Gunakan email hotel di pengaturan identitas bila dikosongkan" <?=in_array('HOTEL_BOOKING_NOTIFICATION_EMAIL', $environmentOverrides, true) ? 'disabled' : ''?>><small class="form-text text-muted">Jika kosong, notifikasi booking dikirim ke alamat email hotel pada Identitas &amp; landing page.</small></div>
        <div class="form-group admin-form-wide"><label for="bookingLinkKey">Kunci tautan privat reservasi</label><input class="form-control" id="bookingLinkKey" name="MAXONE_BOOKING_LINK_KEY" type="password" minlength="32" maxlength="4096" autocomplete="new-password" placeholder="<?=in_array('MAXONE_BOOKING_LINK_KEY', $environmentOverrides, true) ? 'Diatur oleh environment server' : ($linkKeyReady ? 'Tersimpan terenkripsi; kosongkan untuk mempertahankan' : 'Minimal 32 karakter acak')?>" <?=in_array('MAXONE_BOOKING_LINK_KEY', $environmentOverrides, true) ? 'disabled' : ''?>><small class="form-text text-muted">Digunakan untuk mengamankan tautan status/bukti booking tamu tanpa akun. Jangan diganti setelah tautan reservasi dikirim.</small><?php if (!empty($storedConfig['MAXONE_BOOKING_LINK_KEY']) && !in_array('MAXONE_BOOKING_LINK_KEY', $environmentOverrides, true)): ?><label class="mt-2"><input type="checkbox" name="clear_MAXONE_BOOKING_LINK_KEY" value="1"> Hapus kunci tersimpan</label><?php endif; ?></div>
        <p class="form-text text-muted admin-form-wide">SMTP dan kunci privat disimpan terenkripsi. Buat backup aman untuk <code>config/.integration-key</code>; kehilangan kunci enkripsi dapat membuat konfigurasi tersimpan tidak terbaca.</p>
      </div>
      <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-lock mr-2"></i>Simpan pengaturan email</button></div>
    </form>
  </div>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
