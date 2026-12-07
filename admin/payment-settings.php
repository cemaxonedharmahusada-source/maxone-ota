<?php
require_once __DIR__ . '/../config.php';
admin_only();
require_once __DIR__ . '/../includes/integration-settings.php';

function payment_setting_url(string $value, string $label): void
{
  if ($value !== '' && (!filter_var($value, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true))) {
    throw new RuntimeException($label . ' harus berupa URL HTTP atau HTTPS yang valid.');
  }
}

function payment_setting_secret(array $existing, string $key, string $field, string $clearField): string
{
  if (($_POST[$clearField] ?? '') === '1') {
    return '';
  }
  $submitted = trim((string)($_POST[$field] ?? ''));
  return $submitted !== '' ? $submitted : (string)($existing[$key] ?? '');
}

$storedConfig = maxone_load_integration_config($pdo, 'payment');
$defaults = [
  'DOKU_MODE' => 'sandbox',
  'DOKU_CLIENT_ID' => '',
  'DOKU_SECRET_KEY' => '',
  'DOKU_SANDBOX_CLIENT_ID' => '',
  'DOKU_SANDBOX_SECRET_KEY' => '',
  'DOKU_LIVE_CLIENT_ID' => '',
  'DOKU_LIVE_SECRET_KEY' => '',
  'DOKU_SANDBOX_URL' => 'https://api-sandbox.doku.com',
  'DOKU_PRODUCTION_URL' => 'https://api.doku.com',
  'DOKU_LIVE_URL' => 'https://api.doku.com',
  'CALLBACK_URL' => '',
  'DOKU_PUBLIC_BASE_URL' => '',
  'PAYMENT_SIM_SECRET' => '',
  'DOKU_PAYMENT_EXPIRY_MINUTES' => 30,
  'DOKU_REQUEST_TIMEOUT_SECONDS' => 20,
];
$config = array_merge($defaults, $storedConfig);
$dokuModeEnvironment = getenv('DOKU_MODE');
$effectiveDokuMode = $dokuModeEnvironment !== false && $dokuModeEnvironment !== ''
  ? $dokuModeEnvironment
  : (string)$config['DOKU_MODE'];
if ($effectiveDokuMode === 'live') {
  $effectiveDokuMode = 'production';
}
$sandboxClientIdValue = (string)($config['DOKU_SANDBOX_CLIENT_ID'] ?: $config['DOKU_CLIENT_ID']);
$liveClientIdValue = (string)($config['DOKU_LIVE_CLIENT_ID'] ?: '');
$sandboxClientIdEnvironment = getenv('DOKU_SANDBOX_CLIENT_ID');
if ($sandboxClientIdEnvironment !== false && $sandboxClientIdEnvironment !== '') {
  $sandboxClientIdValue = $sandboxClientIdEnvironment;
}
$liveClientIdEnvironment = getenv('DOKU_LIVE_CLIENT_ID');
if ($liveClientIdEnvironment !== false && $liveClientIdEnvironment !== '') {
  $liveClientIdValue = $liveClientIdEnvironment;
}
$sandboxClientConfigured = $sandboxClientIdValue !== '' && $sandboxClientIdValue !== 'BRN-0000-0000000000000';
$liveClientConfigured = $liveClientIdValue !== '' && $liveClientIdValue !== 'BRN-0000-0000000000000';
$sandboxSecretConfigured = (string)($storedConfig['DOKU_SANDBOX_SECRET_KEY'] ?? '') !== ''
  && (string)$storedConfig['DOKU_SANDBOX_SECRET_KEY'] !== 'SK-change-me';
$sandboxSecretConfigured = $sandboxSecretConfigured
  || ((string)($storedConfig['DOKU_SECRET_KEY'] ?? '') !== '' && (string)$storedConfig['DOKU_SECRET_KEY'] !== 'SK-change-me')
  || (getenv('DOKU_SANDBOX_SECRET_KEY') !== false && getenv('DOKU_SANDBOX_SECRET_KEY') !== '' && getenv('DOKU_SANDBOX_SECRET_KEY') !== 'SK-change-me')
  || (getenv('DOKU_SECRET_KEY') !== false && getenv('DOKU_SECRET_KEY') !== '' && getenv('DOKU_SECRET_KEY') !== 'SK-change-me');
$liveSecretConfigured = (string)($storedConfig['DOKU_LIVE_SECRET_KEY'] ?? '') !== ''
  && (string)$storedConfig['DOKU_LIVE_SECRET_KEY'] !== 'SK-change-me';
$liveSecretConfigured = $liveSecretConfigured
  || (getenv('DOKU_LIVE_SECRET_KEY') !== false && getenv('DOKU_LIVE_SECRET_KEY') !== '' && getenv('DOKU_LIVE_SECRET_KEY') !== 'SK-change-me');
$providerDefinitions = [
  'qris' => [
    'title' => 'QRIS - provider terpisah',
    'description' => 'Contoh sesuai kebutuhan: QRIS Mandiri. Isi nama acquirer/provider dan kredensial API yang diberikan.',
    'fields' => [
      'provider_name' => ['Nama provider/acquirer', 'text'],
      'auth_type' => ['Jenis autentikasi (API key, Basic, OAuth2, dll.)', 'text'],
      'merchant_id' => ['Merchant ID', 'text'],
      'client_id' => ['Client ID / account ID', 'text'],
      'token_endpoint' => ['OAuth/token endpoint (jika diperlukan)', 'url'],
      'api_endpoint' => ['API endpoint', 'url'],
      'api_username' => ['API username', 'text'],
      'api_key' => ['API key', 'secret'],
      'api_password' => ['API password', 'secret'],
      'public_key' => ['Public key', 'secret'],
      'secret_key' => ['Secret key', 'secret'],
      'signing_key' => ['Private / signing key', 'secret'],
      'callback_url' => ['Notification / callback URL', 'url'],
      'return_url' => ['Return URL', 'url'],
      'webhook_secret' => ['Webhook secret', 'secret'],
      'extra_config_json' => ['Parameter tambahan provider (JSON object)', 'json'],
    ],
  ],
  'card_debit' => [
    'title' => 'Kartu kredit & debit internasional - provider terpisah',
    'description' => 'Isi detail gateway/acquirer kartu. Jangan masukkan nomor kartu atau data pemegang kartu.',
    'fields' => [
      'provider_name' => ['Nama gateway/acquirer', 'text'],
      'auth_type' => ['Jenis autentikasi (API key, Basic, OAuth2, dll.)', 'text'],
      'merchant_id' => ['Merchant ID', 'text'],
      'client_id' => ['Client ID / account ID', 'text'],
      'token_endpoint' => ['OAuth/token endpoint (jika diperlukan)', 'url'],
      'api_endpoint' => ['API endpoint', 'url'],
      'api_username' => ['API username', 'text'],
      'api_key' => ['API key', 'secret'],
      'api_password' => ['API password', 'secret'],
      'public_key' => ['Public key', 'secret'],
      'secret_key' => ['Secret key', 'secret'],
      'signing_key' => ['Private / signing key', 'secret'],
      'callback_url' => ['Notification / callback URL', 'url'],
      'return_url' => ['Return URL', 'url'],
      'webhook_secret' => ['Webhook secret', 'secret'],
      'extra_config_json' => ['Parameter tambahan provider (JSON object)', 'json'],
    ],
  ],
  'virtual_account' => [
    'title' => 'Virtual Account - bank lokal',
    'description' => 'Isi detail bank atau gateway VA. Tambahkan kode bank dan parameter khusus di konfigurasi JSON bila diminta provider.',
    'fields' => [
      'provider_name' => ['Nama bank/gateway VA', 'text'],
      'auth_type' => ['Jenis autentikasi (API key, Basic, OAuth2, dll.)', 'text'],
      'bank_codes' => ['Kode bank VA yang disediakan', 'text'],
      'merchant_id' => ['Merchant ID', 'text'],
      'client_id' => ['Client ID / account ID', 'text'],
      'token_endpoint' => ['OAuth/token endpoint (jika diperlukan)', 'url'],
      'api_endpoint' => ['API endpoint', 'url'],
      'api_username' => ['API username', 'text'],
      'api_key' => ['API key', 'secret'],
      'api_password' => ['API password', 'secret'],
      'public_key' => ['Public key', 'secret'],
      'secret_key' => ['Secret key', 'secret'],
      'signing_key' => ['Private / signing key', 'secret'],
      'callback_url' => ['Notification / callback URL', 'url'],
      'return_url' => ['Return URL', 'url'],
      'webhook_secret' => ['Webhook secret', 'secret'],
      'extra_config_json' => ['Parameter tambahan provider (JSON object)', 'json'],
    ],
  ],
];
$msg = '';
$msgClass = 'info';
$formValues = [];
$storedProviderProfiles = $storedConfig['PAYMENT_PROVIDER_PROFILES'] ?? [];
if (!is_array($storedProviderProfiles)) {
  throw new RuntimeException('Profil provider pembayaran tersimpan tidak valid.');
}
$providerFormValues = [];
foreach ($providerDefinitions as $profileKey => $definition) {
  $storedProfile = $storedProviderProfiles[$profileKey] ?? [];
  if (!is_array($storedProfile)) {
    $storedProfile = [];
  }
  $providerFormValues[$profileKey] = [
    'mode' => is_string($storedProfile['mode'] ?? null) ? $storedProfile['mode'] : 'sandbox',
    'fields' => is_array($storedProfile['fields'] ?? null) ? $storedProfile['fields'] : [],
  ];
}

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
  $flash = $_SESSION['admin_flash'];
  unset($_SESSION['admin_flash']);
  $msg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
  $msgClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $flash['class'] : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $formValues = array_filter($_POST, fn($value) => is_scalar($value));
  $postedProviderProfiles = $_POST['providers'] ?? $storedProviderProfiles;
  if (is_array($postedProviderProfiles)) {
    foreach ($providerDefinitions as $profileKey => $definition) {
      $postedProfile = $postedProviderProfiles[$profileKey] ?? [];
      if (is_array($postedProfile)) {
        $providerFormValues[$profileKey] = [
          'mode' => is_string($postedProfile['mode'] ?? null) ? $postedProfile['mode'] : 'sandbox',
          'fields' => is_array($postedProfile['fields'] ?? null) ? $postedProfile['fields'] : [],
        ];
      }
    }
  }
  try {
    $dokuMode = (string)($_POST['doku_mode'] ?? '');
    if (!in_array($dokuMode, ['sandbox', 'production'], true)) {
      throw new RuntimeException('Mode DOKU tidak valid.');
    }

    $sandboxClientId = trim((string)($_POST['doku_sandbox_client_id'] ?? ''));
    $liveClientId = trim((string)($_POST['doku_live_client_id'] ?? ''));
    if ($sandboxClientId === '') {
      $sandboxClientId = (string)($storedConfig['DOKU_SANDBOX_CLIENT_ID'] ?? $storedConfig['DOKU_CLIENT_ID'] ?? '');
    }
    if ($liveClientId === '') {
      $liveClientId = (string)($storedConfig['DOKU_LIVE_CLIENT_ID'] ?? '');
    }
    if (mb_strlen($sandboxClientId) > 160 || mb_strlen($liveClientId) > 160) {
      throw new RuntimeException('DOKU Client ID maksimal 160 karakter.');
    }
    $sandboxUrl = rtrim(trim((string)($_POST['doku_sandbox_url'] ?? '')), '/');
    $liveUrl = rtrim(trim((string)($_POST['doku_live_url'] ?? '')), '/');
    $callbackUrl = trim((string)($_POST['callback_url'] ?? ''));
    $publicBaseUrl = rtrim(trim((string)($_POST['public_base_url'] ?? '')), '/');
    payment_setting_url($sandboxUrl, 'URL DOKU sandbox');
    payment_setting_url($liveUrl, 'URL DOKU Live');
    payment_setting_url($callbackUrl, 'Callback URL');
    payment_setting_url($publicBaseUrl, 'URL publik website');
    $publicBaseHost = parse_url($publicBaseUrl, PHP_URL_HOST);
    if ($publicBaseUrl !== '' && is_string($publicBaseHost)
      && preg_match('/(^|\.)doku\.com$/i', $publicBaseHost) === 1) {
      throw new RuntimeException('URL publik website harus memakai domain hotel, bukan domain DOKU.');
    }
    foreach (['Sandbox' => $sandboxUrl, 'Live' => $liveUrl] as $modeLabel => $apiUrl) {
      if (strtolower((string)parse_url($apiUrl, PHP_URL_SCHEME)) !== 'https') {
        throw new RuntimeException('URL API DOKU ' . $modeLabel . ' harus menggunakan HTTPS.');
      }
    }
    if ($dokuMode === 'production' && (
      ($publicBaseUrl !== '' && strtolower((string)parse_url($publicBaseUrl, PHP_URL_SCHEME)) !== 'https')
      || ($callbackUrl !== '' && strtolower((string)parse_url($callbackUrl, PHP_URL_SCHEME)) !== 'https')
    )) {
      throw new RuntimeException('URL publik dan callback harus menggunakan HTTPS untuk mode production.');
    }

    $expiry = filter_var($_POST['doku_payment_expiry_minutes'] ?? null, FILTER_VALIDATE_INT);
    if ($expiry !== 30) {
      throw new RuntimeException('Masa berlaku pembayaran reservasi harus 30 menit.');
    }
    $requestTimeout = filter_var($_POST['doku_request_timeout_seconds'] ?? null, FILTER_VALIDATE_INT, [
      'options' => ['min_range' => 5, 'max_range' => 120],
    ]);
    if ($requestTimeout === false) {
      throw new RuntimeException('Timeout request DOKU harus antara 5 dan 120 detik.');
    }

    if (!is_array($postedProviderProfiles)) {
      throw new RuntimeException('Profil provider pembayaran tidak valid.');
    }
    $providerProfilesToSave = [];
    foreach ($providerDefinitions as $profileKey => $definition) {
      $input = $postedProviderProfiles[$profileKey] ?? [];
      if (!is_array($input) || !is_array($input['fields'] ?? [])) {
        throw new RuntimeException('Data profil ' . $definition['title'] . ' tidak valid.');
      }
      $profileMode = (string)($input['mode'] ?? 'sandbox');
      if (!in_array($profileMode, ['sandbox', 'production'], true)) {
        throw new RuntimeException('Mode profil ' . $definition['title'] . ' tidak valid.');
      }
      $existingProfile = $storedProviderProfiles[$profileKey] ?? [];
      if (!is_array($existingProfile)) {
        $existingProfile = [];
      }
      $existingFields = $existingProfile['fields'] ?? [];
      if (!is_array($existingFields)) {
        $existingFields = [];
      }
      $clearInputs = $input['clear'] ?? [];
      if (!is_array($clearInputs)) {
        throw new RuntimeException('Pengaturan penghapusan credential untuk ' . $definition['title'] . ' tidak valid.');
      }
      $fields = [];
      foreach ($definition['fields'] as $fieldName => [$label, $type]) {
        $rawValue = $input['fields'][$fieldName] ?? '';
        if (!is_scalar($rawValue)) {
          throw new RuntimeException($label . ' tidak valid.');
        }
        $value = trim((string)$rawValue);
        if ($type === 'secret' || $type === 'json') {
          $clearSecret = ($clearInputs[$fieldName] ?? '') === '1';
          if ($clearSecret) {
            $fields[$fieldName] = '';
          } elseif ($value !== '') {
            if ($type === 'json') {
              if (strlen($value) > 16000) {
                throw new RuntimeException($label . ' maksimal 16 KB.');
              }
              try {
                $decodedConfig = json_decode($value, false, 512, JSON_THROW_ON_ERROR);
              } catch (JsonException $e) {
                throw new RuntimeException($label . ' harus berisi JSON yang valid.');
              }
              if (!$decodedConfig instanceof stdClass) {
                throw new RuntimeException($label . ' harus berupa JSON object.');
              }
            }
            $fields[$fieldName] = $value;
          } else {
            $fields[$fieldName] = (string)($existingFields[$fieldName] ?? '');
          }
        } else {
          if (mb_strlen($value) > 500) {
            throw new RuntimeException($label . ' maksimal 500 karakter.');
          }
          if ($type === 'url') {
            payment_setting_url($value, $label);
            if ($value !== '' && $profileMode === 'production' && strtolower((string)parse_url($value, PHP_URL_SCHEME)) !== 'https') {
              throw new RuntimeException($label . ' harus menggunakan HTTPS untuk mode production.');
            }
          }
          $fields[$fieldName] = $value;
        }
      }
      $providerProfilesToSave[$profileKey] = ['mode' => $profileMode, 'fields' => $fields];
    }

    $sandboxSecretKey = payment_setting_secret(
      $storedConfig,
      'DOKU_SANDBOX_SECRET_KEY',
      'doku_sandbox_secret_key',
      'clear_doku_sandbox_secret_key'
    );
    if ($sandboxSecretKey === '' && ($_POST['clear_doku_sandbox_secret_key'] ?? '') !== '1') {
      $sandboxSecretKey = (string)($storedConfig['DOKU_SECRET_KEY'] ?? '');
    }
    $liveSecretKey = payment_setting_secret(
      $storedConfig,
      'DOKU_LIVE_SECRET_KEY',
      'doku_live_secret_key',
      'clear_doku_live_secret_key'
    );
    $legacySecretKey = payment_setting_secret(
      $storedConfig,
      'DOKU_SECRET_KEY',
      'doku_secret_key',
      'clear_doku_secret_key'
    );
    $config = [
      'DOKU_MODE' => $dokuMode,
      'DOKU_CLIENT_ID' => (string)($storedConfig['DOKU_CLIENT_ID'] ?? $sandboxClientId),
      'DOKU_SECRET_KEY' => $legacySecretKey,
      'DOKU_SANDBOX_CLIENT_ID' => $sandboxClientId,
      'DOKU_SANDBOX_SECRET_KEY' => $sandboxSecretKey,
      'DOKU_LIVE_CLIENT_ID' => $liveClientId,
      'DOKU_LIVE_SECRET_KEY' => $liveSecretKey,
      'DOKU_SANDBOX_URL' => $sandboxUrl,
      'DOKU_PRODUCTION_URL' => $liveUrl,
      'DOKU_LIVE_URL' => $liveUrl,
      'CALLBACK_URL' => $callbackUrl,
      'DOKU_PUBLIC_BASE_URL' => $publicBaseUrl,
      'PAYMENT_SIM_SECRET' => payment_setting_secret($storedConfig, 'PAYMENT_SIM_SECRET', 'payment_sim_secret', 'clear_payment_sim_secret'),
      'DOKU_PAYMENT_EXPIRY_MINUTES' => $expiry,
      'DOKU_REQUEST_TIMEOUT_SECONDS' => $requestTimeout,
      'PAYMENT_PROVIDER_PROFILES' => $providerProfilesToSave,
    ];
    if ($dokuMode === 'production') {
      $clientIdFromEnvironment = getenv('DOKU_LIVE_CLIENT_ID');
      $secretFromEnvironment = getenv('DOKU_LIVE_SECRET_KEY');
      $effectiveClientId = $clientIdFromEnvironment !== false && $clientIdFromEnvironment !== '' ? $clientIdFromEnvironment : $liveClientId;
      $effectiveSecret = $secretFromEnvironment !== false && $secretFromEnvironment !== '' ? $secretFromEnvironment : $liveSecretKey;
      $hasClientId = $effectiveClientId !== '' && $effectiveClientId !== 'BRN-0000-0000000000000';
      $hasSecret = $effectiveSecret !== '' && $effectiveSecret !== 'SK-change-me';
      if (!$hasClientId || !$hasSecret || $publicBaseUrl === '') {
        throw new RuntimeException('Mode production memerlukan Client ID, Secret Key, dan URL publik HTTPS.');
      }
    }

    maxone_save_integration_config($pdo, 'payment', $config);
    $_SESSION['admin_flash'] = ['message' => 'Konfigurasi pembayaran DOKU disimpan terenkripsi.', 'class' => 'success'];
    header('Location: payment-settings.php');
    exit;
  } catch (RuntimeException $e) {
    $msg = $e->getMessage();
    $msgClass = 'danger';
  } catch (Throwable $e) {
    error_log('Payment settings save failed: ' . $e->getMessage());
    $msg = 'Konfigurasi tidak dapat disimpan. Periksa izin folder config dan status database.';
    $msgClass = 'danger';
  }
}

?>
<?php
$adminPageTitle = 'Payment Gateway';
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">INTEGRASI PEMBAYARAN</span><h1>Payment gateway</h1><p>Atur DOKU Checkout dan metode pembayaran yang tersedia.</p></div></div></section>
    <section class="content">
      <?php if ($msg): ?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$msgClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($msg)?></div><?php endif; ?>
      <div class="alert alert-warning" role="note"><strong>Status integrasi:</strong> Pilih Sandbox untuk pengujian tanpa transaksi uang sungguhan atau Live untuk pembayaran pelanggan. Setiap mode menggunakan kredensial terpisah. Metode checkout mengikuti kanal yang diaktifkan di DOKU Back Office. Data kartu tidak disimpan di website.</div>
      <p class="text-muted">Kredensial disimpan terenkripsi di server. Backup file <code>config/.integration-key</code> dengan aman atau atur <code>MAXONE_CONFIG_KEY</code> sebagai Base64 dari kunci 32-byte di environment server. Kehilangan kunci membuat konfigurasi tidak dapat dibaca.</p>
      <?php if (($dokuModeEnvironment !== false && $dokuModeEnvironment !== '') || (getenv('DOKU_SANDBOX_CLIENT_ID') !== false && getenv('DOKU_SANDBOX_CLIENT_ID') !== '') || (getenv('DOKU_LIVE_CLIENT_ID') !== false && getenv('DOKU_LIVE_CLIENT_ID') !== '') || (getenv('DOKU_SANDBOX_SECRET_KEY') !== false && getenv('DOKU_SANDBOX_SECRET_KEY') !== '') || (getenv('DOKU_LIVE_SECRET_KEY') !== false && getenv('DOKU_LIVE_SECRET_KEY') !== '') || (getenv('DOKU_SANDBOX_URL') !== false && getenv('DOKU_SANDBOX_URL') !== '') || (getenv('DOKU_LIVE_URL') !== false && getenv('DOKU_LIVE_URL') !== '')): ?>
        <div class="alert alert-info" role="status">Sebagian kredensial DOKU diatur melalui environment server dan mengesampingkan nilai panel admin.</div>
      <?php endif; ?>
      <?php if ($effectiveDokuMode === 'simulation'): ?>
        <div class="alert alert-warning" role="status">Konfigurasi tersimpan masih memakai mode lama. Pilih Sandbox dan simpan untuk memakai DOKU Sandbox.</div>
      <?php elseif ($effectiveDokuMode === 'sandbox' && (!$sandboxClientConfigured || !$sandboxSecretConfigured)): ?>
        <div class="alert alert-warning" role="status">Kredensial DOKU Sandbox belum lengkap: Client ID <?= $sandboxClientConfigured ? 'tersedia' : 'belum tersedia' ?>, Secret Key <?= $sandboxSecretConfigured ? 'tersedia' : 'belum tersedia' ?>.</div>
      <?php elseif ($effectiveDokuMode === 'production' && (!$liveClientConfigured || !$liveSecretConfigured)): ?>
        <div class="alert alert-danger" role="alert">Mode Live belum siap: lengkapi kredensial Live. Jangan aktifkan mode ini sebelum melakukan pengujian Sandbox.</div>
      <?php endif; ?>
      <div class="card admin-settings-card">
        <div class="card-header"><h3 class="card-title">Kredensial & metode pembayaran DOKU</h3></div>
        <form method="post">
          <div class="card-body">
            <input type="hidden" name="csrf" value="<?=h(csrf())?>">
            <fieldset class="form-group admin-form-wide doku-mode-fieldset">
              <legend class="col-form-label pt-0">Mode transaksi DOKU</legend>
              <?php
                $selectedDokuMode = $formValues['doku_mode'] ?? $effectiveDokuMode;
                if (!in_array($selectedDokuMode, ['sandbox', 'production'], true)) {
                  $selectedDokuMode = 'sandbox';
                }
              ?>
              <div class="doku-mode-selector" role="radiogroup" aria-label="Pilih mode transaksi DOKU">
                <div class="doku-mode-toggle">
                  <input class="doku-mode-radio" id="dokuSandboxMode" type="radio" name="doku_mode" value="sandbox" <?=$selectedDokuMode === 'sandbox' ? 'checked' : ''?> required>
                  <label for="dokuSandboxMode"><strong>Sandbox</strong><small>Testing</small></label>
                  <input class="doku-mode-radio" id="dokuProductionMode" type="radio" name="doku_mode" value="production" <?=$selectedDokuMode === 'production' ? 'checked' : ''?>>
                  <label for="dokuProductionMode"><strong>Live</strong><small>Production</small></label>
                </div>
              </div>
              <small class="form-text text-muted">Sandbox dan Live memakai Client ID serta Secret Key yang berbeda.</small>
            </fieldset>
            <div data-doku-mode-fields="sandbox">
              <h4>Pengaturan DOKU Sandbox</h4>
              <div class="form-row">
                <div class="form-group col-lg-6"><label for="dokuSandboxClientId">Client ID Sandbox</label><input class="form-control" id="dokuSandboxClientId" name="doku_sandbox_client_id" maxlength="160" value="<?=h($formValues['doku_sandbox_client_id'] ?? $sandboxClientIdValue)?>" autocomplete="off"></div>
                <div class="form-group col-lg-6"><label for="dokuSandboxSecretKey">Secret Key Sandbox</label><input class="form-control" id="dokuSandboxSecretKey" name="doku_sandbox_secret_key" type="password" autocomplete="new-password" placeholder="<?=$sandboxSecretConfigured ? 'Tersimpan terenkripsi; kosongkan untuk mempertahankan' : 'Belum dikonfigurasi'?>"><small class="form-text text-muted"><?=$sandboxSecretConfigured ? 'Secret Sandbox tersimpan terenkripsi dan tidak ditampilkan.' : 'Secret akan dienkripsi saat disimpan.'?></small><?php if ($sandboxSecretConfigured): ?><label class="mt-2"><input type="checkbox" name="clear_doku_sandbox_secret_key" value="1"> Hapus Secret Key Sandbox</label><?php endif; ?></div>
              </div>
              <div class="form-group"><label for="dokuSandboxUrl">DOKU Sandbox API URL</label><input class="form-control" id="dokuSandboxUrl" type="url" name="doku_sandbox_url" value="<?=h($formValues['doku_sandbox_url'] ?? $config['DOKU_SANDBOX_URL'])?>" required data-mode-required></div>
            </div>
            <div data-doku-mode-fields="production">
              <h4>Pengaturan DOKU Live</h4>
              <div class="form-row">
                <div class="form-group col-lg-6"><label for="dokuLiveClientId">Client ID Live</label><input class="form-control" id="dokuLiveClientId" name="doku_live_client_id" maxlength="160" value="<?=h($formValues['doku_live_client_id'] ?? $liveClientIdValue)?>" autocomplete="off"></div>
                <div class="form-group col-lg-6"><label for="dokuLiveSecretKey">Secret Key Live</label><input class="form-control" id="dokuLiveSecretKey" name="doku_live_secret_key" type="password" autocomplete="new-password" placeholder="<?=$liveSecretConfigured ? 'Tersimpan terenkripsi; kosongkan untuk mempertahankan' : 'Belum dikonfigurasi'?>"><small class="form-text text-muted"><?=$liveSecretConfigured ? 'Secret Live tersimpan terenkripsi dan tidak ditampilkan.' : 'Secret akan dienkripsi saat disimpan.'?></small><?php if ($liveSecretConfigured): ?><label class="mt-2"><input type="checkbox" name="clear_doku_live_secret_key" value="1"> Hapus Secret Key Live</label><?php endif; ?></div>
              </div>
              <div class="form-group"><label for="dokuLiveUrl">DOKU Live API URL</label><input class="form-control" id="dokuLiveUrl" type="url" name="doku_live_url" value="<?=h($formValues['doku_live_url'] ?? $config['DOKU_LIVE_URL'])?>" required data-mode-required></div>
            </div>
            <div class="form-group admin-form-wide"><label>Metode pembayaran DOKU</label><small class="form-text text-muted">Daftar metode ditentukan di DOKU Back Office pada Pengaturan Halaman Checkout → Pengaturan Metode Pembayaran. Pilih di sana semua kanal aktif yang ingin ditawarkan. Website tidak mengirim allowlist metode sehingga pengaturan Back Office yang menentukan opsi yang tampil.</small></div>
            <div class="form-group"><label for="paymentExpiry">Batas pembayaran / kunci stok kamar</label><input class="form-control" id="paymentExpiry" type="number" name="doku_payment_expiry_minutes" min="30" max="30" step="1" value="30" readonly required><small class="form-text text-muted">Pembayaran menahan stok selama 30 menit. Status gagal/kedaluwarsa membatalkan booking dan melepas stok.</small></div>
            <div class="form-group"><label for="dokuTimeout">Timeout request DOKU (detik)</label><input class="form-control" id="dokuTimeout" type="number" name="doku_request_timeout_seconds" min="5" max="120" step="1" value="<?=h($formValues['doku_request_timeout_seconds'] ?? $config['DOKU_REQUEST_TIMEOUT_SECONDS'])?>" required><small class="form-text text-muted">Mengatur batas waktu koneksi dan respons API DOKU.</small></div>
            <div class="form-group"><label for="callbackUrl">Callback / notification URL (opsional)</label><input class="form-control" id="callbackUrl" type="url" name="callback_url" value="<?=h($formValues['callback_url'] ?? $config['CALLBACK_URL'])?>"><small class="form-text text-muted">Kosongkan untuk membentuk callback otomatis dari URL website.</small></div>
            <div class="form-group"><label for="publicBaseUrl">URL website untuk kembali dari DOKU (opsional di Sandbox)</label><input class="form-control" id="publicBaseUrl" type="url" name="public_base_url" value="<?=h($formValues['public_base_url'] ?? $config['DOKU_PUBLIC_BASE_URL'])?>" placeholder="https://domain-hotel.example"><small class="form-text text-muted">Isi domain hotel atau HTTPS tunnel yang mengarah ke website ini, bukan sandbox.doku.com. Kosongkan untuk pengujian localhost. Wajib HTTPS pada mode Live.</small></div>
          </div>
          <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-lock mr-2"></i>Simpan konfigurasi terenkripsi</button></div>
        </form>
      </div>
    </section>
    <script>
      (function () {
        var modeInputs = document.querySelectorAll('input[name="doku_mode"]');
        var modeFields = document.querySelectorAll('[data-doku-mode-fields]');
        var publicBaseUrl = document.getElementById('publicBaseUrl');

        function updateDokuModeFields() {
          var selectedMode = document.querySelector('input[name="doku_mode"]:checked');
          var mode = selectedMode ? selectedMode.value : '';
          modeFields.forEach(function (section) {
            var isVisible = section.getAttribute('data-doku-mode-fields') === mode;
            section.hidden = !isVisible;
            section.querySelectorAll('[data-mode-required]').forEach(function (input) {
              input.required = isVisible;
            });
            section.querySelectorAll('[name^="clear_"]').forEach(function (input) {
              input.disabled = !isVisible;
            });
          });
          if (publicBaseUrl) {
            publicBaseUrl.required = mode === 'production';
          }
        }

        modeInputs.forEach(function (input) {
          input.addEventListener('change', updateDokuModeFields);
        });
        updateDokuModeFields();
      })();
    </script>
<?php include __DIR__ . '/layout-footer.php'; ?>
