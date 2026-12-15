<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'd_edge.manage');
require_once __DIR__ . '/../includes/integration-settings.php';

function channel_setting_secret(array $existing, string $key, string $field, string $clearField): string
{
  if (($_POST[$clearField] ?? '') === '1') {
    return '';
  }
  $submitted = trim((string)($_POST[$field] ?? ''));
  return $submitted !== '' ? $submitted : (string)($existing[$key] ?? '');
}

function channel_setting_mode(string $mode): string
{
  if (in_array($mode, ['simulation', 'sandbox'], true)) {
    return 'sandbox';
  }
  if (in_array($mode, ['production', 'live'], true)) {
    return 'live';
  }
  throw new RuntimeException('Mode D-EDGE harus Sandbox atau Live.');
}

function channel_setting_webhook_url(): string
{
  $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
  if (!preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?$/iD', $host)) {
    return '';
  }

  $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
  $scheme = $secure ? 'https' : 'http';
  $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/channel-settings.php'));
  $basePath = rtrim(dirname(dirname($scriptPath)), '/.');
  return $scheme . '://' . $host . $basePath . '/api/dedge-webhook.php';
}

$storedConfig = maxone_load_integration_config($pdo, 'channel');
$defaults = [
  'CM_HOTEL_ID' => '',
  'CM_SYNC_ENABLED' => '0',
  'CM_MODE' => 'sandbox',
  'CM_API_USERNAME' => '',
  'CM_API_PASSWORD' => '',
  'CM_API_KEY' => '',
  'CM_API_SECRET' => '',
  'CM_ENDPOINT_URL' => '',
  'CM_WEBHOOK_SECRET' => '',
  'CM_TIMEOUT' => '20',
  'CM_ARI_PUSH_DAYS' => '365',
  'ROOM_AVAILABILITY_SOURCE' => 'manual',
];
$config = array_merge($defaults, $storedConfig);
$storedApiUsername = (string)($storedConfig['CM_API_USERNAME'] ?? $storedConfig['CM_API_KEY'] ?? '');
$storedApiPassword = (string)($storedConfig['CM_API_PASSWORD'] ?? $storedConfig['CM_API_SECRET'] ?? '');
$syncEnabledEnvironment = getenv('CM_SYNC_ENABLED');
$syncEnabledValue = $syncEnabledEnvironment !== false && $syncEnabledEnvironment !== ''
  ? $syncEnabledEnvironment
  : (string)$config['CM_SYNC_ENABLED'];
$syncEnabled = filter_var($syncEnabledValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($syncEnabled === null) {
  throw new RuntimeException('CM_SYNC_ENABLED harus berupa nilai boolean.');
}
$modeEnvironment = getenv('CM_MODE');
$modeValue = $modeEnvironment !== false && $modeEnvironment !== ''
  ? $modeEnvironment
  : (string)$config['CM_MODE'];
$channelMode = channel_setting_mode($modeValue);
$apiUsernameEnvironment = getenv('CM_API_USERNAME');
$legacyApiKeyEnvironment = getenv('CM_API_KEY');
$apiUsernameValue = $apiUsernameEnvironment !== false && $apiUsernameEnvironment !== ''
  ? $apiUsernameEnvironment
  : ($legacyApiKeyEnvironment !== false && $legacyApiKeyEnvironment !== '' ? $legacyApiKeyEnvironment : $storedApiUsername);
$apiPasswordEnvironment = getenv('CM_API_PASSWORD');
$legacyApiSecretEnvironment = getenv('CM_API_SECRET');
$apiPasswordConfigured = $storedApiPassword !== '' && $storedApiPassword !== 'change-me';
$apiPasswordConfigured = $apiPasswordConfigured
  || ($apiPasswordEnvironment !== false && $apiPasswordEnvironment !== '' && $apiPasswordEnvironment !== 'change-me')
  || ($legacyApiSecretEnvironment !== false && $legacyApiSecretEnvironment !== '' && $legacyApiSecretEnvironment !== 'change-me');
$apiUsernameConfigured = $apiUsernameValue !== '' && $apiUsernameValue !== 'change-me';
$hotelIdEnvironment = getenv('CM_HOTEL_ID');
$hotelIdValue = $hotelIdEnvironment !== false && $hotelIdEnvironment !== ''
  ? $hotelIdEnvironment
  : (string)$config['CM_HOTEL_ID'];
$endpointEnvironment = getenv('CM_ENDPOINT_URL');
$endpointValue = $endpointEnvironment !== false && $endpointEnvironment !== ''
  ? $endpointEnvironment
  : (string)$config['CM_ENDPOINT_URL'];
$msg = '';
$msgClass = 'info';
$formValues = [];

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
  $flash = $_SESSION['admin_flash'];
  unset($_SESSION['admin_flash']);
  $msg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
  $msgClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $flash['class'] : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $formValues = array_filter($_POST, fn($value) => is_scalar($value));
  try {
    $syncInput = $_POST['cm_sync_enabled'] ?? '0';
    if (!is_string($syncInput) || !in_array($syncInput, ['0', '1'], true)) {
      throw new RuntimeException('Status sinkronisasi D-EDGE tidak valid.');
    }
    $syncEnabled = $syncInput === '1';
    $channelMode = channel_setting_mode((string)($_POST['cm_mode'] ?? ''));
    $hotelId = trim((string)($_POST['cm_hotel_id'] ?? ''));
    $endpoint = rtrim(trim((string)($_POST['cm_endpoint_url'] ?? '')), '/');
    $apiUsernameInput = trim((string)($_POST['cm_api_username'] ?? ''));
    $apiUsername = ($_POST['clear_cm_api_username'] ?? '') === '1'
      ? ''
      : ($apiUsernameInput !== '' ? $apiUsernameInput : $storedApiUsername);
    $apiPassword = channel_setting_secret(
      ['CM_API_PASSWORD' => $storedApiPassword],
      'CM_API_PASSWORD',
      'cm_api_password',
      'clear_cm_api_password'
    );
    $timeout = filter_var($_POST['cm_timeout'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 5, 'max_range' => 120]]);
    $pushDays = filter_var($_POST['cm_ari_push_days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 730]]);
    $availabilitySource = (string)($_POST['room_availability_source'] ?? '');
    if (mb_strlen($hotelId) > 160) {
      throw new RuntimeException('Hotel/property ID terlalu panjang.');
    }
    if (!in_array($availabilitySource, ['manual', 'dedge'], true)) {
      throw new RuntimeException('Pilih sumber ketersediaan kamar yang valid.');
    }
    if ($endpoint !== '' && (!filter_var($endpoint, FILTER_VALIDATE_URL) || strtolower((string)parse_url($endpoint, PHP_URL_SCHEME)) !== 'https')) {
      throw new RuntimeException('Endpoint D-EDGE harus berupa URL HTTPS yang valid.');
    }
    if (mb_strlen($apiUsername) > 160 || mb_strlen($apiPassword) > 4096) {
      throw new RuntimeException('Username maksimal 160 karakter dan secret maksimal 4096 karakter.');
    }
    if ($timeout === false || $pushDays === false) {
      throw new RuntimeException('Timeout harus 5–120 detik dan horizon push ARI 1–730 hari.');
    }

    $config = [
      'CM_PROVIDER' => 'dedge',
      'CM_SYNC_ENABLED' => $syncEnabled ? '1' : '0',
      'CM_MODE' => $channelMode,
      'CM_HOTEL_ID' => $hotelId,
      'CM_API_USERNAME' => $apiUsername,
      'CM_API_PASSWORD' => $apiPassword,
      'CM_API_KEY' => $apiUsername,
      'CM_API_SECRET' => $apiPassword,
      'CM_ENDPOINT_URL' => $endpoint,
      'CM_WEBHOOK_SECRET' => channel_setting_secret($storedConfig, 'CM_WEBHOOK_SECRET', 'cm_webhook_secret', 'clear_cm_webhook_secret'),
      'CM_TIMEOUT' => (string)$timeout,
      'CM_ARI_PUSH_DAYS' => (string)$pushDays,
      'ROOM_AVAILABILITY_SOURCE' => $availabilitySource,
    ];
    maxone_save_integration_config($pdo, 'channel', $config);
    $_SESSION['admin_flash'] = ['message' => 'Pengaturan Integrasi D-EDGE disimpan terenkripsi. Sinkronisasi belum mengirim permintaan sampai adapter tersedia.', 'class' => 'success'];
    header('Location: channel-settings.php');
    exit;
  } catch (RuntimeException $e) {
    $msg = $e->getMessage();
    $msgClass = 'danger';
  } catch (Throwable $e) {
    error_log('D-EDGE settings save failed: ' . $e->getMessage());
    $msg = 'Pengaturan D-EDGE tidak dapat disimpan. Periksa izin folder config dan status database.';
    $msgClass = 'danger';
  }
}

$webhookSecretEnvironment = getenv('CM_WEBHOOK_SECRET');
$availabilitySourceEnvironment = getenv('ROOM_AVAILABILITY_SOURCE');
$availabilitySource = getenv('ROOM_AVAILABILITY_SOURCE') !== false && getenv('ROOM_AVAILABILITY_SOURCE') !== ''
  ? (string)getenv('ROOM_AVAILABILITY_SOURCE')
  : (string)($formValues['room_availability_source'] ?? $storedConfig['ROOM_AVAILABILITY_SOURCE'] ?? 'manual');
$webhookSecretConfigured = (string)($storedConfig['CM_WEBHOOK_SECRET'] ?? '') !== ''
  || ($webhookSecretEnvironment !== false && $webhookSecretEnvironment !== '' && $webhookSecretEnvironment !== 'dedge-webhook-secret-change-me');
$environmentOverrideNames = [
  'CM_SYNC_ENABLED', 'CM_MODE', 'CM_HOTEL_ID', 'CM_API_USERNAME', 'CM_API_PASSWORD',
  'CM_API_KEY', 'CM_API_SECRET', 'CM_ENDPOINT_URL', 'ROOM_AVAILABILITY_SOURCE',
];
$hasEnvironmentOverrides = false;
foreach ($environmentOverrideNames as $environmentName) {
  $environmentValue = getenv($environmentName);
  if ($environmentValue !== false && $environmentValue !== '') {
    $hasEnvironmentOverrides = true;
    break;
  }
}
$webhookUrl = channel_setting_webhook_url();
?>
<?php
$adminPageTitle = 'Integrasi D-EDGE';
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">CHANNEL MANAGER</span><h1>Integrasi D-EDGE</h1><p>Simpan konfigurasi untuk persiapan koneksi dan sinkronisasi.</p></div></div></section>
    <section class="content">
      <?php if ($msg): ?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$msgClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($msg)?></div><?php endif; ?>
      <div class="alert alert-warning" role="note"><strong>Adapter D-EDGE belum tersedia.</strong> <?=$syncEnabled ? 'Flag sinkronisasi aktif, tetapi belum ada permintaan keluar yang dikirim.' : 'Sinkronisasi default nonaktif.'?> Pengaturan ini hanya menyiapkan kredensial dan mode; ketersediaan reservasi manual tetap berjalan. Webhook belum memproses event sampai kontrak API dan verifikasi signature D-EDGE diterapkan.</div>
      <?php if ($hasEnvironmentOverrides): ?><div class="alert alert-info" role="status">Sebagian pengaturan D-EDGE diatur melalui environment server dan mengesampingkan nilai panel admin.</div><?php endif; ?>
      <div class="card admin-settings-card">
        <div class="card-header"><h3 class="card-title">Kredensial koneksi D-EDGE</h3></div>
        <form method="post">
          <div class="card-body">
            <input type="hidden" name="csrf" value="<?=h(csrf())?>">
            <div class="form-group admin-form-wide">
              <label for="cmSyncEnabled">Sinkronisasi D-EDGE</label>
              <div class="admin-checkbox-with-help">
                <div class="form-check form-switch">
                  <input type="hidden" name="cm_sync_enabled" value="0">
                  <input class="form-check-input" id="cmSyncEnabled" name="cm_sync_enabled" type="checkbox" role="switch" value="1" <?=$syncEnabled ? 'checked' : ''?>>
                  <label class="form-check-label" for="cmSyncEnabled">Aktifkan sinkronisasi D-EDGE</label>
                  <span class="badge <?=$syncEnabled ? 'bg-success' : 'bg-secondary'?>" id="cmSyncEnabledStatus" role="status" aria-live="polite"><?=$syncEnabled ? 'Aktif' : 'Nonaktif'?></span>
                </div>
                <small class="form-text text-muted">Default nonaktif. Saat adapter tersedia, operasi sinkronisasi harus melewati gerbang konfigurasi ini.</small>
              </div>
            </div>
            <div class="form-group"><label for="cmMode">Mode D-EDGE</label><select class="form-control" id="cmMode" name="cm_mode" required><option value="sandbox" <?=$channelMode === 'sandbox' ? 'selected' : ''?>>Sandbox</option><option value="live" <?=$channelMode === 'live' ? 'selected' : ''?>>Live</option></select><small class="form-text text-muted">Mode ini belum membuat koneksi sampai adapter tersedia.</small></div>
            <div class="form-group"><label for="cmHotelId">Hotel Code / Property ID</label><input class="form-control" id="cmHotelId" name="cm_hotel_id" maxlength="160" value="<?=h($formValues['cm_hotel_id'] ?? $hotelIdValue)?>"></div>
            <div class="form-group"><label for="cmApiUsername">API Username / Client ID</label><input class="form-control" id="cmApiUsername" name="cm_api_username" maxlength="160" value="<?=h($formValues['cm_api_username'] ?? $apiUsernameValue)?>" autocomplete="off" placeholder="<?=$apiUsernameConfigured ? '' : 'Belum dikonfigurasi'?>"><?php if ($apiUsernameConfigured): ?><label class="mt-2"><input type="checkbox" name="clear_cm_api_username" value="1"> Hapus username tersimpan</label><?php endif; ?></div>
            <div class="form-group"><label for="cmApiPassword">API Password / Secret Key</label><input class="form-control" id="cmApiPassword" name="cm_api_password" type="password" autocomplete="new-password" placeholder="<?=$apiPasswordConfigured ? 'Tersimpan terenkripsi; kosongkan untuk mempertahankan' : 'Belum dikonfigurasi'?>"><small class="form-text text-muted"><?=$apiPasswordConfigured ? 'Secret tersimpan terenkripsi dan tidak ditampilkan.' : 'Secret akan dienkripsi sebelum disimpan.'?></small><?php if ($apiPasswordConfigured): ?><label class="mt-2"><input type="checkbox" name="clear_cm_api_password" value="1"> Hapus password / secret tersimpan</label><?php endif; ?></div>
            <div class="form-group"><label for="cmEndpointUrl">Endpoint URL</label><input class="form-control" id="cmEndpointUrl" type="url" name="cm_endpoint_url" value="<?=h($formValues['cm_endpoint_url'] ?? $endpointValue)?>" placeholder="https://..."><small class="form-text text-muted">Gunakan HTTPS. Belum dipanggil sampai adapter D-EDGE tersedia.</small></div>
            <div class="form-group admin-form-wide">
              <label for="dedgeWebhookUrl">Webhook URL (Read-Only)</label>
              <div class="input-group">
                <input class="form-control" id="dedgeWebhookUrl" value="<?=h($webhookUrl)?>" readonly>
                <button class="btn btn-outline-primary" id="copyDedgeWebhook" type="button" <?=$webhookUrl === '' ? 'disabled' : ''?>>Copy</button>
              </div>
              <small class="form-text text-muted">Daftarkan setelah adapter webhook tersedia dan gunakan URL HTTPS publik. URL ini saat ini hanya kerangka; event belum diproses.</small>
              <span class="form-text text-muted" id="copyDedgeWebhookStatus" role="status" aria-live="polite"></span>
            </div>
            <div class="form-group"><label for="cmWebhookSecret">Webhook secret</label><input class="form-control" id="cmWebhookSecret" name="cm_webhook_secret" type="password" autocomplete="new-password" placeholder="<?=$webhookSecretConfigured ? 'Sudah tersimpan; kosongkan untuk mempertahankan' : 'Belum dikonfigurasi'?>"><?php if ($webhookSecretConfigured): ?><label class="mt-2"><input type="checkbox" name="clear_cm_webhook_secret" value="1"> Hapus webhook secret tersimpan</label><?php endif; ?></div>
            <div class="form-group"><label for="roomAvailabilitySource">Sumber ketersediaan reservasi</label><select class="form-control" id="roomAvailabilitySource" name="room_availability_source"><option value="manual" <?=$availabilitySource==='manual'?'selected':''?>>Manual — harga & inventori katalog</option><option value="dedge" <?=$availabilitySource==='dedge'?'selected':''?>>D-EDGE — adapter belum tersedia</option></select><small class="form-text text-muted">Tetap pilih Manual untuk testing. Sumber D-EDGE akan mengembalikan unavailable hingga adapter tersedia.</small></div>
            <div class="form-group"><label for="cmTimeout">Timeout koneksi (detik)</label><input class="form-control" id="cmTimeout" type="number" name="cm_timeout" min="5" max="120" step="1" value="<?=h($formValues['cm_timeout'] ?? $config['CM_TIMEOUT'])?>" required></div>
            <div class="form-group"><label for="cmPushDays">Horizon sinkronisasi ARI (hari)</label><input class="form-control" id="cmPushDays" type="number" name="cm_ari_push_days" min="1" max="730" step="1" value="<?=h($formValues['cm_ari_push_days'] ?? $config['CM_ARI_PUSH_DAYS'])?>" required></div>
            <p class="form-text text-muted">Kredensial disimpan terenkripsi di server. Backup file <code>config/.integration-key</code> dengan aman atau atur <code>MAXONE_CONFIG_KEY</code> di environment server; kehilangan kunci membuat konfigurasi tidak dapat dibaca.</p>
          </div>
          <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-lock mr-2"></i>Simpan pengaturan terenkripsi</button></div>
        </form>
      </div>
    </section>
    <script>
      (() => {
        const syncToggle = document.getElementById('cmSyncEnabled');
        const syncStatus = document.getElementById('cmSyncEnabledStatus');
        if (syncToggle && syncStatus) {
          syncToggle.addEventListener('change', () => {
            syncStatus.textContent = syncToggle.checked ? 'Aktif' : 'Nonaktif';
            syncStatus.classList.toggle('bg-success', syncToggle.checked);
            syncStatus.classList.toggle('bg-secondary', !syncToggle.checked);
          });
        }
        const field = document.getElementById('dedgeWebhookUrl');
        const button = document.getElementById('copyDedgeWebhook');
        const status = document.getElementById('copyDedgeWebhookStatus');
        if (!field || !button || !status) return;
        button.addEventListener('click', async () => {
          try {
            if (navigator.clipboard && window.isSecureContext) {
              await navigator.clipboard.writeText(field.value);
            } else {
              field.focus();
              field.select();
              if (!document.execCommand('copy')) throw new Error('Clipboard copy was rejected.');
            }
            status.textContent = 'Webhook URL berhasil disalin.';
            window.showAppToast?.(status.textContent);
          } catch (error) {
            console.error('Unable to copy the D-EDGE webhook URL.', error);
            status.textContent = 'URL tidak dapat disalin. Salin teks pada kolom secara manual.';
          }
        });
      })();
    </script>
<?php include __DIR__ . '/layout-footer.php'; ?>
