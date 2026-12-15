<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'payment_settings.manage');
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
  $rawValue = $_POST[$field] ?? '';
  if (!is_scalar($rawValue)) {
    throw new RuntimeException('Nilai kredensial DOKU tidak valid.');
  }
  $submitted = trim((string)$rawValue);
  return $submitted !== '' ? $submitted : (string)($existing[$key] ?? '');
}

function payment_setting_value(array $existing, string $key, string $field): string
{
  $rawValue = $_POST[$field] ?? '';
  if (!is_scalar($rawValue)) {
    throw new RuntimeException('Nilai kredensial DOKU tidak valid.');
  }
  $submitted = trim((string)$rawValue);
  return $submitted !== '' ? $submitted : (string)($existing[$key] ?? '');
}

function payment_setting_environment(string $key): string
{
  $value = getenv($key);
  return $value === false ? '' : trim($value);
}

$storedConfig = maxone_load_integration_config($pdo, 'payment');
$storedSandboxClientId = (string)($storedConfig['DOKU_SANDBOX_CLIENT_ID'] ?? $storedConfig['DOKU_CLIENT_ID'] ?? '');
$storedSandboxSecretKey = (string)($storedConfig['DOKU_SANDBOX_SECRET_KEY'] ?? $storedConfig['DOKU_SECRET_KEY'] ?? '');
$storedLiveClientId = (string)($storedConfig['DOKU_LIVE_CLIENT_ID'] ?? '');
$storedLiveSecretKey = (string)($storedConfig['DOKU_LIVE_SECRET_KEY'] ?? '');
$defaults = [
  'DOKU_MODE' => 'sandbox',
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
$sandboxClientIdValue = payment_setting_environment('DOKU_SANDBOX_CLIENT_ID');
if ($sandboxClientIdValue === '') {
  $sandboxClientIdValue = payment_setting_environment('DOKU_CLIENT_ID');
}
$sandboxClientIdValue = $sandboxClientIdValue !== '' ? $sandboxClientIdValue : $storedSandboxClientId;
$liveClientIdValue = payment_setting_environment('DOKU_LIVE_CLIENT_ID');
$liveClientIdValue = $liveClientIdValue !== '' ? $liveClientIdValue : $storedLiveClientId;
$environmentSecretPlaceholder = 'SK-change-me';
$sandboxSecretValue = payment_setting_environment('DOKU_SANDBOX_SECRET_KEY');
if ($sandboxSecretValue === '') {
  $sandboxSecretValue = payment_setting_environment('DOKU_SECRET_KEY');
}
$sandboxSecretValue = $sandboxSecretValue !== '' ? $sandboxSecretValue : $storedSandboxSecretKey;
$sandboxSecretConfigured = $sandboxSecretValue !== '' && $sandboxSecretValue !== $environmentSecretPlaceholder;
$liveSecretValue = payment_setting_environment('DOKU_LIVE_SECRET_KEY');
$liveSecretValue = $liveSecretValue !== '' ? $liveSecretValue : $storedLiveSecretKey;
$liveSecretConfigured = $liveSecretValue !== '' && $liveSecretValue !== $environmentSecretPlaceholder;
$sandboxClientConfigured = $sandboxClientIdValue !== '' && $sandboxClientIdValue !== 'BRN-0000-0000000000000';
$liveClientConfigured = $liveClientIdValue !== '' && $liveClientIdValue !== 'BRN-0000-0000000000000';
$sandboxClientFromEnvironment = payment_setting_environment('DOKU_SANDBOX_CLIENT_ID') !== ''
  || payment_setting_environment('DOKU_CLIENT_ID') !== '';
$sandboxSecretFromEnvironment = payment_setting_environment('DOKU_SANDBOX_SECRET_KEY') !== ''
  || payment_setting_environment('DOKU_SECRET_KEY') !== '';
$liveClientFromEnvironment = payment_setting_environment('DOKU_LIVE_CLIENT_ID') !== '';
$liveSecretFromEnvironment = payment_setting_environment('DOKU_LIVE_SECRET_KEY') !== '';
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
  $credentialPostFields = [
    'doku_client_id',
    'doku_secret_key',
    'doku_sandbox_client_id',
    'doku_sandbox_secret_key',
    'clear_doku_sandbox_secret_key',
    'doku_live_client_id',
    'doku_live_secret_key',
    'clear_doku_live_secret_key',
    'clear_doku_secret_key',
  ];
  $formValues = array_filter(
    $_POST,
    static fn($value, $key) => is_scalar($value) && !in_array($key, $credentialPostFields, true),
    ARRAY_FILTER_USE_BOTH
  );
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

    $sandboxClientId = payment_setting_value($storedConfig, 'DOKU_SANDBOX_CLIENT_ID', 'doku_sandbox_client_id');
    if ($sandboxClientId === '' && $storedSandboxClientId !== '') {
      $sandboxClientId = $storedSandboxClientId;
    }
    $sandboxSecretKey = payment_setting_secret(
      array_merge($storedConfig, ['DOKU_SANDBOX_SECRET_KEY' => $storedSandboxSecretKey]),
      'DOKU_SANDBOX_SECRET_KEY',
      'doku_sandbox_secret_key',
      'clear_doku_sandbox_secret_key'
    );
    $liveClientId = payment_setting_value($storedConfig, 'DOKU_LIVE_CLIENT_ID', 'doku_live_client_id');
    $liveSecretKey = payment_setting_secret(
      array_merge($storedConfig, ['DOKU_LIVE_SECRET_KEY' => $storedLiveSecretKey]),
      'DOKU_LIVE_SECRET_KEY',
      'doku_live_secret_key',
      'clear_doku_live_secret_key'
    );
    if (mb_strlen($sandboxClientId) > 160 || mb_strlen($liveClientId) > 160) {
      throw new RuntimeException('DOKU Client ID maksimal 160 karakter.');
    }
    if (strlen($sandboxSecretKey) > 500 || strlen($liveSecretKey) > 500) {
      throw new RuntimeException('DOKU Secret Key maksimal 500 karakter.');
    }
    foreach ([$sandboxClientId, $sandboxSecretKey, $liveClientId, $liveSecretKey] as $credentialValue) {
      if (preg_match('/[\x00-\x1F\x7F]/', $credentialValue) === 1) {
        throw new RuntimeException('Kredensial DOKU tidak boleh mengandung karakter kontrol.');
      }
    }
    $effectiveLiveClientId = payment_setting_environment('DOKU_LIVE_CLIENT_ID') ?: $liveClientId;
    $effectiveLiveSecretKey = payment_setting_environment('DOKU_LIVE_SECRET_KEY') ?: $liveSecretKey;
    $sandboxUrl = rtrim(trim((string)($_POST['doku_sandbox_url'] ?? '')), '/');
    $liveUrl = rtrim(trim((string)($_POST['doku_live_url'] ?? '')), '/');
    $callbackUrl = trim((string)($_POST['callback_url'] ?? ''));
    $publicBaseUrl = rtrim(trim((string)($_POST['public_base_url'] ?? '')), '/');
    if (preg_match('~/index\.php$~i', $publicBaseUrl) === 1) {
      $publicBaseUrl = substr($publicBaseUrl, 0, -strlen('/index.php'));
    }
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

    $config = [
      'DOKU_MODE' => $dokuMode,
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
      $hasClientId = $effectiveLiveClientId !== '' && $effectiveLiveClientId !== 'BRN-0000-0000000000000';
      $hasSecret = $effectiveLiveSecretKey !== '' && $effectiveLiveSecretKey !== $environmentSecretPlaceholder;
      if (!$hasClientId || !$hasSecret || $publicBaseUrl === '') {
        throw new RuntimeException('Mode production memerlukan Client ID, Secret Key, dan URL publik HTTPS.');
      }
    }

    maxone_save_integration_config($pdo, 'payment', $config);
    $_SESSION['admin_flash'] = ['message' => 'Pengaturan pembayaran disimpan. Kredensial DOKU disimpan terenkripsi.', 'class' => 'success'];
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
      <p class="text-muted">Client ID dan Secret Key DOKU dapat diatur di panel ini. Kredensial disimpan terenkripsi dan tidak pernah ditampilkan kembali; membiarkan kolom Secret Key kosong akan mempertahankan nilai tersimpan. Environment proses PHP/Apache, jika diatur, akan menjadi prioritas.</p>
      <p class="text-muted">Konfigurasi integrasi disimpan terenkripsi. Jaga kunci <code>config/.integration-key</code> atau environment <code>MAXONE_CONFIG_KEY</code> tetap aman dan sertakan dalam backup terenkripsi.</p>
      <?php if (($dokuModeEnvironment !== false && $dokuModeEnvironment !== '') || (getenv('DOKU_SANDBOX_CLIENT_ID') !== false && getenv('DOKU_SANDBOX_CLIENT_ID') !== '') || (getenv('DOKU_LIVE_CLIENT_ID') !== false && getenv('DOKU_LIVE_CLIENT_ID') !== '') || (getenv('DOKU_SANDBOX_SECRET_KEY') !== false && getenv('DOKU_SANDBOX_SECRET_KEY') !== '') || (getenv('DOKU_LIVE_SECRET_KEY') !== false && getenv('DOKU_LIVE_SECRET_KEY') !== '') || (getenv('DOKU_SANDBOX_URL') !== false && getenv('DOKU_SANDBOX_URL') !== '') || (getenv('DOKU_LIVE_URL') !== false && getenv('DOKU_LIVE_URL') !== '')): ?>
        <div class="alert alert-info" role="status">Environment server mengesampingkan nilai panel untuk pengaturan DOKU yang tersedia di environment.</div>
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
              <p>Client ID: <?=$sandboxClientConfigured ? ($sandboxClientFromEnvironment ? 'aktif dari environment.' : 'tersimpan/tersedia.') : 'belum tersedia.'?> Secret Key: <?=$sandboxSecretConfigured ? ($sandboxSecretFromEnvironment ? 'aktif dari environment.' : 'tersimpan terenkripsi.') : 'belum tersedia.'?></p>
              <div class="form-group"><label for="dokuSandboxClientId">DOKU Sandbox Client ID</label><input class="form-control" id="dokuSandboxClientId" type="text" name="doku_sandbox_client_id" maxlength="160" autocomplete="off" value="<?=h($formValues['doku_sandbox_client_id'] ?? $storedSandboxClientId)?>"></div>
              <div class="form-group"><label for="dokuSandboxSecretKey">DOKU Sandbox Secret Key</label><input class="form-control" id="dokuSandboxSecretKey" type="password" name="doku_sandbox_secret_key" maxlength="500" autocomplete="new-password" placeholder="<?=$storedSandboxSecretKey !== '' ? 'Tersimpan terenkripsi — kosongkan untuk mempertahankan' : ($sandboxSecretFromEnvironment ? 'Aktif dari environment — isi hanya untuk mengganti panel' : 'Masukkan Secret Key Sandbox')?>"></div>
              <?php if ($storedSandboxSecretKey !== ''): ?><label class="form-check-label"><input type="checkbox" name="clear_doku_sandbox_secret_key" value="1"> Hapus Secret Key Sandbox tersimpan</label><?php endif; ?>
              <small class="form-text text-muted">Nilai disimpan terenkripsi. Variabel environment jika tersedia akan mengesampingkan nilai panel.</small>
              <div class="form-group"><label for="dokuSandboxUrl">DOKU Sandbox API URL</label><input class="form-control" id="dokuSandboxUrl" type="url" name="doku_sandbox_url" value="<?=h($formValues['doku_sandbox_url'] ?? $config['DOKU_SANDBOX_URL'])?>" required data-mode-required></div>
            </div>
            <div data-doku-mode-fields="production">
              <h4>Pengaturan DOKU Live</h4>
              <p>Client ID: <?=$liveClientConfigured ? ($liveClientFromEnvironment ? 'aktif dari environment.' : 'tersimpan/tersedia.') : 'belum tersedia.'?> Secret Key: <?=$liveSecretConfigured ? ($liveSecretFromEnvironment ? 'aktif dari environment.' : 'tersimpan terenkripsi.') : 'belum tersedia.'?></p>
              <div class="form-group"><label for="dokuLiveClientId">DOKU Live Client ID</label><input class="form-control" id="dokuLiveClientId" type="text" name="doku_live_client_id" maxlength="160" autocomplete="off" value="<?=h($formValues['doku_live_client_id'] ?? $storedLiveClientId)?>"></div>
              <div class="form-group"><label for="dokuLiveSecretKey">DOKU Live Secret Key</label><input class="form-control" id="dokuLiveSecretKey" type="password" name="doku_live_secret_key" maxlength="500" autocomplete="new-password" placeholder="<?=$storedLiveSecretKey !== '' ? 'Tersimpan terenkripsi — kosongkan untuk mempertahankan' : ($liveSecretFromEnvironment ? 'Aktif dari environment — isi hanya untuk mengganti panel' : 'Masukkan Secret Key Live')?>"></div>
              <?php if ($storedLiveSecretKey !== ''): ?><label class="form-check-label"><input type="checkbox" name="clear_doku_live_secret_key" value="1"> Hapus Secret Key Live tersimpan</label><?php endif; ?>
              <small class="form-text text-muted">Nilai disimpan terenkripsi. Environment server jika tersedia akan mengesampingkan nilai panel.</small>
              <div class="form-group"><label for="dokuLiveUrl">DOKU Live API URL</label><input class="form-control" id="dokuLiveUrl" type="url" name="doku_live_url" value="<?=h($formValues['doku_live_url'] ?? $config['DOKU_LIVE_URL'])?>" required data-mode-required></div>
            </div>
            <div class="form-group admin-form-wide"><label>Metode pembayaran DOKU</label><small class="form-text text-muted">Daftar metode ditentukan di DOKU Back Office pada Pengaturan Halaman Checkout → Pengaturan Metode Pembayaran. Pilih di sana semua kanal aktif yang ingin ditawarkan. Website tidak mengirim allowlist metode sehingga pengaturan Back Office yang menentukan opsi yang tampil.</small></div>
            <div class="form-group"><label for="paymentExpiry">Batas pembayaran / kunci stok kamar</label><input class="form-control" id="paymentExpiry" type="number" name="doku_payment_expiry_minutes" min="30" max="30" step="1" value="30" readonly required><small class="form-text text-muted">Pembayaran menahan stok selama 30 menit. Status gagal/kedaluwarsa membatalkan booking dan melepas stok.</small></div>
            <div class="form-group"><label for="dokuTimeout">Timeout request DOKU (detik)</label><input class="form-control" id="dokuTimeout" type="number" name="doku_request_timeout_seconds" min="5" max="120" step="1" value="<?=h($formValues['doku_request_timeout_seconds'] ?? $config['DOKU_REQUEST_TIMEOUT_SECONDS'])?>" required><small class="form-text text-muted">Mengatur batas waktu koneksi dan respons API DOKU.</small></div>
            <div class="form-group"><label for="callbackUrl">Callback / notification URL</label><input class="form-control" id="callbackUrl" type="url" name="callback_url" value="<?=h($formValues['callback_url'] ?? $config['CALLBACK_URL'])?>"><small class="form-text text-muted">Untuk membuat checkout DOKU, URL notifikasi publik HTTPS wajib tersedia: isi URL langsung ke <code>/api/doku-payment-notification.php</code>, atau kosongkan agar dibentuk otomatis dari URL website publik di bawah. Endpoint harus dapat dijangkau DOKU.</small></div>
            <div class="form-group"><label for="publicBaseUrl">URL website untuk kembali dari DOKU</label><input class="form-control" id="publicBaseUrl" type="url" name="public_base_url" value="<?=h($formValues['public_base_url'] ?? $config['DOKU_PUBLIC_BASE_URL'])?>" placeholder="https://domain-hotel.example"><small class="form-text text-muted">Masukkan alamat dasar website tanpa <code>/index.php</code>, misalnya <code>http://localhost/maxone-ota</code>. Gunakan domain hotel atau HTTPS tunnel yang mengarah ke website ini, bukan domain DOKU. Jika dikosongkan, URL callback publik HTTPS harus diisi langsung di atas. Alamat localhost sendiri tidak dapat menerima notifikasi DOKU.</small></div>
          </div>
          <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-lock mr-2"></i>Simpan pengaturan pembayaran</button></div>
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
