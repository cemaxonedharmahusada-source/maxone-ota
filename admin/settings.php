<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/room-booking.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'hotel_settings.manage');

function upload_settings_image($fieldName, $imageLabel, $allowVideo = false)
{
  if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
    return null;
  }

  $file = $_FILES[$fieldName];
  if ($file['error'] !== UPLOAD_ERR_OK) {
    throw new RuntimeException('Upload ' . $imageLabel . ' gagal. Silakan coba kembali.');
  }
  $isMp4 = $allowVideo && strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) === 'mp4';
  $maxFileSize = $isMp4 ? 30 * 1024 * 1024 : 5 * 1024 * 1024;
  if ((int)$file['size'] < 1 || (int)$file['size'] > $maxFileSize) {
    throw new RuntimeException($isMp4 ? 'Ukuran video ' . $imageLabel . ' maksimal 30 MB.' : 'Ukuran ' . $imageLabel . ' maksimal 5 MB.');
  }

  if ($isMp4) {
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    if ($fileInfo->file($file['tmp_name']) !== 'video/mp4') {
      throw new RuntimeException('File ' . $imageLabel . ' harus berupa video MP4 yang valid.');
    }
    $extension = 'mp4';
  } else {
    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
      $fileType = $allowVideo ? 'gambar yang valid atau video MP4.' : 'gambar yang valid.';
      throw new RuntimeException('File ' . $imageLabel . ' harus berupa ' . $fileType);
    }

    $extensions = [
      IMAGETYPE_JPEG => 'jpg',
      IMAGETYPE_PNG => 'png',
      IMAGETYPE_WEBP => 'webp',
    ];
    if (!isset($extensions[$imageInfo[2]])) {
      $formats = $allowVideo ? 'JPG, PNG, WEBP, atau MP4.' : 'JPG, PNG, atau WEBP.';
      throw new RuntimeException('Format ' . $imageLabel . ' harus ' . $formats);
    }
    $extension = $extensions[$imageInfo[2]];
  }

  $uploadDirectory = realpath(__DIR__ . '/../uploads');
  if ($uploadDirectory === false || !is_writable($uploadDirectory)) {
    throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan ' . $imageLabel . '.');
  }

  $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
  if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
    throw new RuntimeException($imageLabel . ' tidak dapat disimpan. Periksa izin folder uploads.');
  }

  return 'uploads/' . $fileName;
}

function upload_settings_pdf($fieldName)
{
  if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
    return null;
  }

  $file = $_FILES[$fieldName];
  if ($file['error'] !== UPLOAD_ERR_OK) {
    throw new RuntimeException('Upload menu restoran gagal. Silakan coba kembali.');
  }
  if ($file['size'] > 20 * 1024 * 1024) {
    throw new RuntimeException('Ukuran PDF menu restoran maksimal 20 MB.');
  }

  $fileInfo = new finfo(FILEINFO_MIME_TYPE);
  if ($fileInfo->file($file['tmp_name']) !== 'application/pdf' || file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') {
    throw new RuntimeException('Menu restoran harus berupa file PDF yang valid.');
  }

  $uploadDirectory = realpath(__DIR__ . '/../uploads');
  if ($uploadDirectory === false || !is_writable($uploadDirectory)) {
    throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan menu restoran.');
  }

  $fileName = bin2hex(random_bytes(16)) . '.pdf';
  if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
    throw new RuntimeException('Menu restoran tidak dapat disimpan. Periksa izin folder uploads.');
  }

  return 'uploads/' . $fileName;
}

function delete_settings_image($imagePath, $imageLabel)
{
  if (!preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp|mp4)$~D', (string)$imagePath)) {
    return;
  }

  $uploadDirectory = realpath(__DIR__ . '/../uploads');
  $imageFile = realpath(__DIR__ . '/../' . $imagePath);
  if ($uploadDirectory === false || $imageFile === false || dirname($imageFile) !== $uploadDirectory) {
    return;
  }
  if (!unlink($imageFile)) {
    throw new RuntimeException($imageLabel . ' lama tidak dapat dihapus.');
  }
}

function settings_image_label($column)
{
  $labels = [
    'logo' => 'Logo hotel',
    'restaurant_logo' => 'Logo restoran',
    'hero_image' => 'Banner',
    'hero_image_dark' => 'Banner tema gelap',
    'about_image' => 'Foto About Hotel',
    'hero_title_image_id' => 'Judul utama Indonesia',
    'hero_title_image_en' => 'Judul utama Inggris',
    'hero_title_image_zh' => 'Judul utama Mandarin',
  ];
  return $labels[$column] ?? 'Gambar';
}

function delete_settings_pdf($filePath)
{
  if (!preg_match('~^uploads/[a-f0-9]{32}\.pdf$~D', (string)$filePath)) {
    return;
  }

  $uploadDirectory = realpath(__DIR__ . '/../uploads');
  $pdfFile = realpath(__DIR__ . '/../' . $filePath);
  if ($uploadDirectory === false || $pdfFile === false || dirname($pdfFile) !== $uploadDirectory) {
    return;
  }
  if (!unlink($pdfFile)) {
    throw new RuntimeException('PDF menu restoran lama tidak dapat dihapus.');
  }
}

function settings_image_src($imagePath)
{
  if ((string)$imagePath === '') {
    return '';
  }
  if (preg_match('~^https?://~i', (string)$imagePath)) {
    return $imagePath;
  }
  return '../' . ltrim((string)$imagePath, '/\\');
}

function settings_media_is_mp4($mediaPath)
{
  return preg_match('~\.mp4(?:[?#].*)?$~i', (string)$mediaPath) === 1;
}

$s = $pdo->query('SELECT * FROM settings LIMIT 1')->fetch();
if (!$s) {
  throw new RuntimeException('Pengaturan hotel belum tersedia di database.');
}
$visitorDefaults = [
  'visitor_athlete' => 250000,
  'visitor_business' => 400000,
  'visitor_government' => 200000,
  'visitor_health' => 150000,
];
$bookingRateDefaults = [
  'breakfast_rate' => 80000,
  'transport_rate' => 200000,
  'transport_hiace_rate' => 500000,
];
$specialGreetingDefaults = maxone_room_booking_special_greetings_defaults();
$storedSpecialGreetings = (string)($s['special_greetings_options_json'] ?? '');
$specialGreetingsFormValues = maxone_room_booking_special_greetings_catalog(
  $storedSpecialGreetings !== '' ? $storedSpecialGreetings : null
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $postedSpecialGreetings = $_POST['special_greetings_options'] ?? [];
  $specialGreetingsFormValues = [];
  if (is_array($postedSpecialGreetings)) {
    foreach ($postedSpecialGreetings as $id => $postedOption) {
      if (!is_string($id) || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $id) !== 1 || !is_array($postedOption)) {
        continue;
      }
      $default = $specialGreetingDefaults[$id] ?? [
        'id' => $id,
        'name' => '',
        'description' => '',
        'price' => 0,
        'active' => false,
        'sort_order' => 0,
      ];
      $value = $default;
      foreach (['name', 'description', 'price', 'sort_order'] as $field) {
        if (is_scalar($postedOption[$field] ?? null)) {
          $value[$field] = (string)$postedOption[$field];
        }
      }
      $value['active'] = ($postedOption['active'] ?? '0') === '1';
      $specialGreetingsFormValues[$id] = $value;
    }
  }
}

$msg = '';
$msgClass = 'info';
if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
  $flash = $_SESSION['admin_flash'];
  unset($_SESSION['admin_flash']);
  $msg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
  $flashClass = $flash['class'] ?? 'info';
  $msgClass = in_array($flashClass, ['success', 'warning', 'info', 'danger'], true)
    ? $flashClass
    : 'info';
}
$formValues = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $formValues = array_filter($_POST, fn($value) => is_scalar($value));
  $oldImages = [
    'logo' => (string)($s['logo'] ?? ''),
    'restaurant_logo' => (string)($s['restaurant_logo'] ?? ''),
    'hero_image' => (string)($s['hero_image'] ?? ''),
    'hero_image_dark' => (string)($s['hero_image_dark'] ?? ''),
    'about_image' => (string)($s['about_image'] ?? ''),
    'hero_title_image_id' => (string)($s['hero_title_image_id'] ?? ''),
    'hero_title_image_en' => (string)($s['hero_title_image_en'] ?? ''),
    'hero_title_image_zh' => (string)($s['hero_title_image_zh'] ?? ''),
  ];
  $newImages = $oldImages;
  $oldMenuPdf = (string)($s['menu_pdf'] ?? '');
  $newMenuPdf = $oldMenuPdf;
  $deleteMenuPdf = ($_POST['delete_menu_pdf'] ?? '') === '1';
  $uploadedImages = [];
  $uploadedMenuPdf = null;
  $saved = false;

  try {
    $settingValues = [];
    $fieldLimits = [
      'hotel_name' => 160,
      'tagline' => 255,
      'tagline_en' => 255,
      'tagline_zh' => 255,
      'city' => 160,
      'phone' => 40,
      'landline' => 40,
      'email' => 160,
      'maps_query' => 255,
    ];
    foreach ($fieldLimits as $fieldName => $maxLength) {
      $settingValues[$fieldName] = trim((string)($_POST[$fieldName] ?? ''));
      if (mb_strlen($settingValues[$fieldName]) > $maxLength) {
        throw new RuntimeException(ucfirst(str_replace('_', ' ', $fieldName)) . ' terlalu panjang.');
      }
    }
    $settingValues['address'] = trim((string)($_POST['address'] ?? ''));
    if ($settingValues['hotel_name'] === '') {
      throw new RuntimeException('Nama hotel wajib diisi.');
    }
    if ($settingValues['email'] !== '' && !filter_var($settingValues['email'], FILTER_VALIDATE_EMAIL)) {
      throw new RuntimeException('Format email tidak valid.');
    }
    $visitorCountsToSave = [];
    foreach ([
      'visitor_athlete' => 'Atlet',
      'visitor_business' => 'Tamu bisnis',
      'visitor_government' => 'Tamu pemerintahan',
      'visitor_health' => 'Perjalanan kesehatan',
    ] as $fieldName => $label) {
      $rawCount = $_POST[$fieldName] ?? null;
      $count = is_scalar($rawCount)
        ? filter_var((string)$rawCount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000000]])
        : false;
      if ($count === false) {
        throw new RuntimeException('Jumlah '.$label.' harus berupa bilangan bulat antara 0 dan 1.000.000.000.');
      }
      $visitorCountsToSave[$fieldName] = $count;
    }
    $bookingRatesToSave = [];
    foreach ([
      'breakfast_rate' => 'Tarif sarapan',
      'transport_rate' => 'Tarif penjemputan Avanza',
      'transport_hiace_rate' => 'Tarif penjemputan Hiace',
    ] as $fieldName => $label) {
      $rawRate = $_POST[$fieldName] ?? null;
      $rate = is_scalar($rawRate)
        ? filter_var((string)$rawRate, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999999999]])
        : false;
      if ($rate === false) {
        throw new RuntimeException($label.' harus berupa bilangan bulat antara 0 dan Rp999.999.999.999.');
      }
      $bookingRatesToSave[$fieldName] = $rate;
    }
    $postedSpecialGreetings = $_POST['special_greetings_options'] ?? [];
    if (($_POST['special_greetings_options_present'] ?? null) !== '1'
      || !is_array($postedSpecialGreetings)
      || count($postedSpecialGreetings) > maxone_room_booking_special_greetings_limit()) {
      throw new RuntimeException('Pengaturan opsi Special Greetings tidak valid.');
    }
    $specialGreetingsToSave = [];
    foreach ($postedSpecialGreetings as $id => $postedOption) {
      if (!is_string($id) || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $id) !== 1 || !is_array($postedOption)) {
        throw new RuntimeException('Identitas opsi Special Greetings tidak valid.');
      }
      $nameRaw = $postedOption['name'] ?? null;
      $descriptionRaw = $postedOption['description'] ?? null;
      $name = is_string($nameRaw) ? trim($nameRaw) : '';
      $description = is_string($descriptionRaw) ? trim($descriptionRaw) : '';
      $priceRaw = $postedOption['price'] ?? null;
      $price = is_scalar($priceRaw)
        ? filter_var((string)$priceRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999999999]])
        : false;
      $sortOrderRaw = $postedOption['sort_order'] ?? null;
      $sortOrder = is_scalar($sortOrderRaw)
        ? filter_var((string)$sortOrderRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]])
        : false;
      $activeRaw = $postedOption['active'] ?? '0';
      if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)
        || $description === '' || mb_strlen($description) > 500
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $description)
        || $price === false || $sortOrder === false
        || !is_string($activeRaw) || !in_array($activeRaw, ['0', '1'], true)) {
        throw new RuntimeException('Nama, deskripsi, harga, urutan, atau status opsi '.$name.' tidak valid.');
      }
      $specialGreetingsToSave[$id] = [
        'id' => $id,
        'name' => $name,
        'description' => $description,
        'price' => $price,
        'active' => $activeRaw === '1',
        'sort_order' => $sortOrder,
      ];
    }
    $specialGreetingsFormValues = $specialGreetingsToSave;
    $specialGreetingsJson = json_encode(
      $specialGreetingsToSave,
      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
    $heroDesignerCreditRaw = $_POST['hero_designer_credit_enabled'] ?? '0';
    if (!is_string($heroDesignerCreditRaw) || !in_array($heroDesignerCreditRaw, ['0', '1'], true)) {
      throw new RuntimeException('Status kredit arsitek About Hotel tidak valid.');
    }
    $heroDesignerCreditToSave = (int)$heroDesignerCreditRaw;

    $imageUploads = [
      'logo_file' => ['column' => 'logo', 'label' => 'logo', 'allow_video' => false],
      'restaurant_logo_file' => ['column' => 'restaurant_logo', 'label' => 'logo restoran', 'allow_video' => false],
      'banner_file' => ['column' => 'hero_image', 'label' => 'banner', 'allow_video' => true],
      'banner_dark_file' => ['column' => 'hero_image_dark', 'label' => 'banner tema gelap', 'allow_video' => true],
      'about_image_file' => ['column' => 'about_image', 'label' => 'foto About Hotel', 'allow_video' => false],
      'hero_title_image_id_file' => ['column' => 'hero_title_image_id', 'label' => 'judul utama Indonesia', 'allow_video' => false],
      'hero_title_image_en_file' => ['column' => 'hero_title_image_en', 'label' => 'judul utama Inggris', 'allow_video' => false],
      'hero_title_image_zh_file' => ['column' => 'hero_title_image_zh', 'label' => 'judul utama Mandarin', 'allow_video' => false],
    ];
    foreach ($imageUploads as $fieldName => $upload) {
      $column = $upload['column'];
      $uploadedImage = upload_settings_image($fieldName, $upload['label'], $upload['allow_video']);
      if ($uploadedImage !== null) {
        $newImages[$column] = $uploadedImage;
        $uploadedImages[$column] = $uploadedImage;
      }
    }
    $uploadedMenuPdf = upload_settings_pdf('menu_pdf_file');
    if ($deleteMenuPdf && $uploadedMenuPdf !== null) {
      throw new RuntimeException('Pilih hapus PDF atau unggah PDF pengganti, bukan keduanya.');
    }
    if ($uploadedMenuPdf !== null) {
      $newMenuPdf = $uploadedMenuPdf;
    } elseif ($deleteMenuPdf) {
      $newMenuPdf = null;
    }

    $q = $pdo->prepare(
      'UPDATE settings SET hotel_name=?, tagline=?, tagline_en=?, tagline_zh=?, city=?, phone=?, landline=?, email=?, address=?, maps_query=?, logo=?, restaurant_logo=?, hero_image=?, hero_image_dark=?, about_image=?, hero_designer_credit_enabled=?, hero_title_image_id=?, hero_title_image_en=?, hero_title_image_zh=?, menu_pdf=?, special_greetings_options_json=?, visitor_athlete=?, visitor_business=?, visitor_government=?, visitor_health=?, breakfast_rate=?, transport_rate=?, transport_hiace_rate=? WHERE id=?'
    );
    $q->execute([
      $settingValues['hotel_name'],
      $settingValues['tagline'],
      $settingValues['tagline_en'],
      $settingValues['tagline_zh'],
      $settingValues['city'],
      $settingValues['phone'],
      $settingValues['landline'],
      $settingValues['email'],
      $settingValues['address'],
      $settingValues['maps_query'],
      $newImages['logo'],
      $newImages['restaurant_logo'],
      $newImages['hero_image'],
      $newImages['hero_image_dark'],
      $newImages['about_image'],
      $heroDesignerCreditToSave,
      $newImages['hero_title_image_id'],
      $newImages['hero_title_image_en'],
      $newImages['hero_title_image_zh'],
      $newMenuPdf,
      $specialGreetingsJson,
      $visitorCountsToSave['visitor_athlete'],
      $visitorCountsToSave['visitor_business'],
      $visitorCountsToSave['visitor_government'],
      $visitorCountsToSave['visitor_health'],
      $bookingRatesToSave['breakfast_rate'],
      $bookingRatesToSave['transport_rate'],
      $bookingRatesToSave['transport_hiace_rate'],
      $s['id'],
    ]);
    $saved = true;
    $msg = 'Pengaturan disimpan.';
    $msgClass = 'success';
  } catch (Throwable $e) {
    $msg = $e->getMessage();
    $msgClass = 'danger';
    foreach ($uploadedImages as $column => $uploadedImage) {
      try {
        delete_settings_image($uploadedImage, settings_image_label($column));
      } catch (Throwable $cleanupError) {
        $msg .= ' ' . $cleanupError->getMessage();
      }
    }
    if ($uploadedMenuPdf !== null) {
      try {
        delete_settings_pdf($uploadedMenuPdf);
      } catch (Throwable $cleanupError) {
        $msg .= ' ' . $cleanupError->getMessage();
      }
    }
  }

  if ($saved) {
    foreach ($uploadedImages as $column => $uploadedImage) {
      if ($oldImages[$column] === '' || $oldImages[$column] === $newImages[$column]) {
        continue;
      }
      try {
        delete_settings_image($oldImages[$column], settings_image_label($column));
      } catch (Throwable $e) {
        $msg = 'Pengaturan tersimpan, tetapi ' . $e->getMessage();
        $msgClass = 'warning';
      }
    }
    if ($oldMenuPdf !== '' && $oldMenuPdf !== $newMenuPdf) {
      try {
        delete_settings_pdf($oldMenuPdf);
      } catch (Throwable $e) {
        $msg = 'Pengaturan tersimpan, tetapi ' . $e->getMessage();
        $msgClass = 'warning';
      }
    }
    $s = $pdo->query('SELECT * FROM settings LIMIT 1')->fetch();
    $_SESSION['admin_flash'] = ['message' => $msg, 'class' => $msgClass];
    header('Location: settings.php');
    exit;
  }
}
?>
<?php
$adminPageTitle = 'Identitas & Landing Page';
$adminUseCropper = true;
$heroDesignerCreditEnabled = (int)($formValues['hero_designer_credit_enabled'] ?? $s['hero_designer_credit_enabled'] ?? 1) === 1;
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">PREFERENSI WEBSITE</span><h1>Identitas & landing page</h1><p>Kelola konten hotel, harga paket sarapan, dan layanan penjemputan.</p></div></div></section>
    <section class="content">
        <?php if ($msg): ?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$msgClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($msg)?></div><?php endif; ?>
        <div class="card admin-settings-card">
          <div class="card-header"><h3 class="card-title">Informasi hotel, media, dan kontak</h3></div>
          <form method="post" enctype="multipart/form-data">
            <div class="card-body">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <div class="form-group admin-form-wide">
                <label for="hotelLogo">Logo hotel</label>
                <input type="file" id="hotelLogo" name="logo_file" class="form-control-file" accept="image/jpeg,image/png,image/webp">
                <small class="form-text text-muted">Format JPG, PNG, atau WEBP. Maksimal 5 MB. Logo tampil di header dan footer website.</small>
                <div class="settings-logo-preview">
                  <img id="logoPreview" src="<?=h(settings_image_src($s['logo'] ?? ''))?>" data-original-src="<?=h(settings_image_src($s['logo'] ?? ''))?>" alt="Pratinjau logo hotel" <?=empty($s['logo']) ? 'hidden' : ''?>>
                  <span id="logoPreviewEmpty" <?=empty($s['logo']) ? '' : 'hidden'?>>Belum ada logo yang diunggah.</span>
                </div>
              </div>
              <div class="form-group admin-form-wide">
                <label for="restaurantLogo">Logo restoran</label>
                <input type="file" id="restaurantLogo" name="restaurant_logo_file" class="form-control-file" accept="image/jpeg,image/png,image/webp">
                <small class="form-text text-muted">Format JPG, PNG, atau WEBP. Maksimal 5 MB. Logo ini tampil pada halaman menu dan struk restoran.</small>
                <div class="settings-logo-preview">
                  <img id="restaurantLogoPreview" src="<?=h(settings_image_src($s['restaurant_logo'] ?? ''))?>" data-original-src="<?=h(settings_image_src($s['restaurant_logo'] ?? ''))?>" alt="Pratinjau logo restoran" <?=empty($s['restaurant_logo']) ? 'hidden' : ''?>>
                  <span id="restaurantLogoPreviewEmpty" <?=empty($s['restaurant_logo']) ? '' : 'hidden'?>>Belum ada logo restoran yang diunggah.</span>
                </div>
              </div>
              <div class="form-group admin-form-wide">
                <label for="bannerImageFile">Banner hero tema terang</label>
                <input type="file" id="bannerImageFile" name="banner_file" class="form-control-file" accept="image/jpeg,image/png,image/webp,video/mp4,.mp4">
                <small class="form-text text-muted">JPG, PNG, atau WEBP maksimal 5 MB; video MP4 maksimal 30 MB. Crop gambar menggunakan rasio 16:7.</small>
                <?php if (!empty($s['hero_image'])): ?>
                  <p class="mt-2 mb-1">Banner tema terang saat ini:</p>
                  <?php if (settings_media_is_mp4($s['hero_image'])): ?>
                    <video class="current-image-preview banner-current-preview" src="<?=h(settings_image_src($s['hero_image']))?>" controls muted playsinline preload="metadata"></video>
                  <?php else: ?>
                    <img class="current-image-preview banner-current-preview" src="<?=h(settings_image_src($s['hero_image']))?>" alt="Banner tema terang saat ini">
                  <?php endif; ?>
                <?php endif; ?>
                <label for="bannerDarkImageFile" class="mt-3">Banner hero tema gelap</label>
                <input type="file" id="bannerDarkImageFile" name="banner_dark_file" class="form-control-file" accept="image/jpeg,image/png,image/webp,video/mp4,.mp4">
                <small class="form-text text-muted">Jika hanya satu banner diisi, banner tersebut digunakan untuk tema terang dan gelap.</small>
                <?php if (!empty($s['hero_image_dark'])): ?>
                  <p class="mt-2 mb-1">Banner tema gelap saat ini:</p>
                  <?php if (settings_media_is_mp4($s['hero_image_dark'])): ?>
                    <video class="current-image-preview banner-current-preview" src="<?=h(settings_image_src($s['hero_image_dark']))?>" controls muted playsinline preload="metadata"></video>
                  <?php else: ?>
                    <img class="current-image-preview banner-current-preview" src="<?=h(settings_image_src($s['hero_image_dark']))?>" alt="Banner tema gelap saat ini">
                  <?php endif; ?>
                <?php endif; ?>
                <div class="admin-image-crop-stage admin-image-crop-stage--banner mt-2" id="bannerCropStage" hidden>
                  <img id="bannerCropPreview" class="banner-crop-preview" alt="Pratinjau crop banner" style="display:none">
                  <video id="bannerVideoPreview" class="banner-crop-preview" controls muted playsinline preload="metadata" style="display:none"></video>
                </div>
                <button type="button" class="btn btn-secondary btn-sm mt-2" id="bannerCropBtn" style="display:none">Crop banner</button>
                <small id="bannerCropStatus" class="form-text text-muted">Pratinjau dan crop berlaku untuk banner yang terakhir dipilih.</small>
              </div>
              <div class="form-group admin-form-wide">
                <label for="aboutHotelImage">Foto About Hotel</label>
                <input type="file" id="aboutHotelImage" name="about_image_file" class="form-control-file" accept="image/jpeg,image/png,image/webp">
                <small class="form-text text-muted">Foto ini diatur terpisah dari banner hero. Format JPG, PNG, atau WEBP, maksimal 5 MB.</small>
                <div class="settings-logo-preview">
                  <img id="aboutHotelImagePreview" src="<?=h(settings_image_src($s['about_image'] ?? ''))?>" data-original-src="<?=h(settings_image_src($s['about_image'] ?? ''))?>" alt="Pratinjau foto About Hotel" <?=empty($s['about_image']) ? 'hidden' : ''?>>
                  <span id="aboutHotelImagePreviewEmpty" <?=empty($s['about_image']) ? '' : 'hidden'?>>Belum ada foto About Hotel yang diunggah.</span>
                </div>
              </div>
              <div class="form-group admin-form-wide">
                <label for="heroDesignerCreditEnabled">Kredit arsitek di About Hotel</label>
                <div class="admin-checkbox-with-help">
                  <div class="form-check form-switch">
                    <input type="hidden" name="hero_designer_credit_enabled" value="0">
                    <input class="form-check-input" id="heroDesignerCreditEnabled" name="hero_designer_credit_enabled" type="checkbox" role="switch" value="1" <?=$heroDesignerCreditEnabled ? 'checked' : ''?>>
                    <label class="form-check-label" for="heroDesignerCreditEnabled">Tampilkan Designed by pada About Hotel</label>
                    <span class="badge <?=$heroDesignerCreditEnabled ? 'bg-success' : 'bg-secondary'?>"><?=$heroDesignerCreditEnabled ? 'Aktif' : 'Nonaktif'?></span>
                  </div>
                  <small class="form-text text-muted">Aktifkan atau sembunyikan kredit arsitek pada foto About Hotel.</small>
                </div>
              </div>
              <div class="form-group admin-form-wide">
                <h4>Gambar judul utama</h4>
                <small class="form-text text-muted">Unggah gambar PNG transparan atau JPG/WEBP, maksimal 5 MB. Atur crop bebas mengikuti bentuk logo dan pratinjau hasilnya sebelum disimpan. Bila gambar Inggris atau Mandarin belum diunggah, website memakai judul teks terjemahan sebagai fallback.</small>
                <?php
                  $heroTitleImageFields = [
                    ['column' => 'hero_title_image_id', 'input' => 'heroTitleImageId', 'name' => 'hero_title_image_id_file', 'label' => 'Indonesia', 'alt' => 'Dekat kemana-mana'],
                    ['column' => 'hero_title_image_en', 'input' => 'heroTitleImageEn', 'name' => 'hero_title_image_en_file', 'label' => 'English', 'alt' => 'Close to everything'],
                    ['column' => 'hero_title_image_zh', 'input' => 'heroTitleImageZh', 'name' => 'hero_title_image_zh_file', 'label' => '中文 (Mandarin)', 'alt' => '近在咫尺'],
                  ];
                ?>
                <div class="settings-title-image-grid">
                  <?php foreach ($heroTitleImageFields as $titleImageField): ?>
                    <?php $titleImagePath = (string)($s[$titleImageField['column']] ?? ''); ?>
                    <div class="settings-title-image-field">
                      <label for="<?=h($titleImageField['input'])?>">Judul utama — <?=h($titleImageField['label'])?></label>
                      <input type="file" id="<?=h($titleImageField['input'])?>" name="<?=h($titleImageField['name'])?>" class="form-control-file" accept="image/jpeg,image/png,image/webp">
                      <div class="settings-title-image-preview">
                        <img
                          id="<?=h($titleImageField['input'])?>Preview"
                          src="<?=h(settings_image_src($titleImagePath))?>"
                          data-original-src="<?=h(settings_image_src($titleImagePath))?>"
                          alt="Pratinjau judul <?=h($titleImageField['alt'])?>"
                          <?= $titleImagePath === '' ? 'hidden' : '' ?>>
                        <span id="<?=h($titleImageField['input'])?>PreviewEmpty" <?= $titleImagePath === '' ? '' : 'hidden' ?>>Belum ada gambar yang diunggah.</span>
                      </div>
                      <button type="button" id="<?=h($titleImageField['input'])?>CropBtn" class="btn btn-secondary btn-sm mt-2" aria-controls="<?=h($titleImageField['input'])?>Preview" hidden>Terapkan crop</button>
                      <small id="<?=h($titleImageField['input'])?>CropStatus" class="form-text text-muted settings-title-image-status" aria-live="polite"></small>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="form-group admin-form-wide">
                <label for="restaurantMenuPdf">Menu restoran (PDF)</label>
                <input type="file" id="restaurantMenuPdf" name="menu_pdf_file" class="form-control-file" accept="application/pdf,.pdf">
                <small class="form-text text-muted">Format PDF, maksimal 20 MB. Tautan menu akan ditampilkan di halaman restoran.</small>
                <?php if (!empty($s['menu_pdf'])): ?>
                  <p class="mt-2 mb-1">Menu saat ini:</p>
                  <div class="admin-current-file">
                    <a href="../<?=h(ltrim((string)$s['menu_pdf'], '/\\'))?>" target="_blank" rel="noopener"><i class="far fa-file-pdf mr-2"></i>Lihat PDF menu</a>
                    <label class="admin-delete-file"><input type="checkbox" name="delete_menu_pdf" value="1"> Hapus PDF saat menyimpan</label>
                  </div>
                <?php endif; ?>
              </div>
              <div class="form-group admin-form-wide">
                <h4>Paket kamar & penjemputan</h4>
                <small class="form-text text-muted">Harga Room Only dan Breakfast yang berlaku diatur per tipe kamar pada menu Kelola Konten. Tarif sarapan ini hanya menjadi nilai awal untuk tipe kamar baru. Penjemputan dihitung satu kali per booking untuk layanan satu arah ke hotel di Surabaya; pilih harga berdasarkan kendaraan.</small>
              </div>
              <div class="form-group"><label for="breakfastRate">Tarif default Breakfast untuk tipe kamar baru (Rp / tamu / malam)</label><input class="form-control" id="breakfastRate" type="number" name="breakfast_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['breakfast_rate'] ?? $s['breakfast_rate'] ?? $bookingRateDefaults['breakfast_rate'])?>" required></div>
              <div class="form-group"><label for="transportRate">Avanza (Rp / booking satu arah)</label><input class="form-control" id="transportRate" type="number" name="transport_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['transport_rate'] ?? $s['transport_rate'] ?? $bookingRateDefaults['transport_rate'])?>" required></div>
              <div class="form-group"><label for="transportHiaceRate">Hiace (Rp / booking satu arah)</label><input class="form-control" id="transportHiaceRate" type="number" name="transport_hiace_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['transport_hiace_rate'] ?? $s['transport_hiace_rate'] ?? $bookingRateDefaults['transport_hiace_rate'])?>" required></div>
              <div class="form-group admin-form-wide">
                <h4>Special Greetings</h4>
                <small class="form-text text-muted">Aktifkan pilihan yang tersedia. Harga dihitung satu kali per kamar untuk masa menginap, bukan per malam. Tamu dapat memilih beberapa opsi.</small>
                <input type="hidden" name="special_greetings_options_present" value="1">
                <button class="btn btn-outline-primary btn-sm mt-2" id="addSpecialGreetingOption" type="button" data-max-options="<?=maxone_room_booking_special_greetings_limit()?>">
                  <i class="fas fa-plus mr-1" aria-hidden="true"></i>Tambah opsi
                </button>
                <div class="table-responsive mt-2">
                  <table class="table table-bordered" id="specialGreetingsTable">
                    <thead><tr><th>Aktif</th><th>Nama</th><th>Deskripsi</th><th>Harga / kamar / masa inap</th><th>Urutan tampilan</th><th>Aksi</th></tr></thead>
                    <tbody id="specialGreetingsOptions">
                      <?php foreach ($specialGreetingsFormValues as $greetingId => $greeting):
                        $greetingPrefix = 'special_greetings_options[' . $greetingId . ']';
                      ?>
                        <tr data-special-greeting-row data-option-id="<?=h($greetingId)?>">
                          <td class="text-center align-middle">
                            <input type="checkbox" name="<?=h($greetingPrefix)?>[active]" value="1" aria-label="Aktifkan <?=h($greeting['name'])?>" <?=!empty($greeting['active']) ? 'checked' : ''?>>
                          </td>
                          <td><input class="form-control" name="<?=h($greetingPrefix)?>[name]" value="<?=h((string)$greeting['name'])?>" maxlength="80" required></td>
                          <td><textarea class="form-control" name="<?=h($greetingPrefix)?>[description]" maxlength="500" rows="2" required><?=h((string)$greeting['description'])?></textarea></td>
                          <td><input class="form-control" type="number" name="<?=h($greetingPrefix)?>[price]" min="0" max="999999999999" step="1" value="<?=h((string)$greeting['price'])?>" required></td>
                          <td><input class="form-control" type="number" name="<?=h($greetingPrefix)?>[sort_order]" min="0" max="9999" step="1" value="<?=h((string)$greeting['sort_order'])?>" required></td>
                          <td><button class="btn btn-outline-danger btn-sm" type="button" data-remove-special-greeting aria-label="Hapus opsi <?=h($greeting['name'])?>"><i class="fas fa-trash" aria-hidden="true"></i> Hapus</button></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <small class="form-text text-muted">Maksimal <?=maxone_room_booking_special_greetings_limit()?> opsi. Angka urutan lebih kecil ditampilkan lebih dahulu. Opsi yang dihapus tidak mengubah snapshot booking lama.</small>
                <template id="specialGreetingOptionTemplate">
                  <tr data-special-greeting-row>
                    <td class="text-center align-middle"><input type="checkbox" name="special_greetings_options[__ID__][active]" value="1" aria-label="Aktifkan opsi baru"></td>
                    <td><input class="form-control" name="special_greetings_options[__ID__][name]" maxlength="80" required></td>
                    <td><textarea class="form-control" name="special_greetings_options[__ID__][description]" maxlength="500" rows="2" required></textarea></td>
                    <td><input class="form-control" type="number" name="special_greetings_options[__ID__][price]" min="0" max="999999999999" step="1" value="0" required></td>
                    <td><input class="form-control" type="number" name="special_greetings_options[__ID__][sort_order]" min="0" max="9999" step="1" value="10" required></td>
                    <td><button class="btn btn-outline-danger btn-sm" type="button" data-remove-special-greeting aria-label="Hapus opsi baru"><i class="fas fa-trash" aria-hidden="true"></i> Hapus</button></td>
                  </tr>
                </template>
              </div>
              <div class="form-group admin-form-wide">
                <h4>Statistik tamu menginap</h4>
                <small class="form-text text-muted">Angka awal berjumlah 1.000.000 dan bersifat sementara. Perubahan di sini akan langsung tampil pada bagian “OUR GUESTS”. Maksimal 1.000.000.000 per kategori.</small>
              </div>
              <div class="form-group"><label for="visitorAthlete">Tamu atlet</label><input class="form-control" id="visitorAthlete" type="number" name="visitor_athlete" min="0" max="1000000000" step="1" value="<?=h($formValues['visitor_athlete'] ?? $s['visitor_athlete'] ?? $visitorDefaults['visitor_athlete'])?>" required></div>
              <div class="form-group"><label for="visitorBusiness">Tamu bisnis</label><input class="form-control" id="visitorBusiness" type="number" name="visitor_business" min="0" max="1000000000" step="1" value="<?=h($formValues['visitor_business'] ?? $s['visitor_business'] ?? $visitorDefaults['visitor_business'])?>" required></div>
              <div class="form-group"><label for="visitorGovernment">Tamu pemerintahan</label><input class="form-control" id="visitorGovernment" type="number" name="visitor_government" min="0" max="1000000000" step="1" value="<?=h($formValues['visitor_government'] ?? $s['visitor_government'] ?? $visitorDefaults['visitor_government'])?>" required></div>
              <div class="form-group"><label for="visitorHealth">Perjalanan kesehatan</label><input class="form-control" id="visitorHealth" type="number" name="visitor_health" min="0" max="1000000000" step="1" value="<?=h($formValues['visitor_health'] ?? $s['visitor_health'] ?? $visitorDefaults['visitor_health'])?>" required></div>
              <div class="form-group"><label for="hotelName">Nama hotel</label><input class="form-control" id="hotelName" name="hotel_name" value="<?=h($formValues['hotel_name'] ?? $s['hotel_name'])?>" required></div>
              <div class="form-group"><label for="taglineId">Slogan (Indonesia)</label><input class="form-control" id="taglineId" name="tagline" value="<?=h($formValues['tagline'] ?? $s['tagline'])?>"></div>
              <div class="form-group"><label for="taglineEn">Slogan (English)</label><input class="form-control" id="taglineEn" name="tagline_en" value="<?=h($formValues['tagline_en'] ?? $s['tagline_en'] ?? '')?>"></div>
              <div class="form-group"><label for="taglineZh">Slogan (中文)</label><input class="form-control" id="taglineZh" name="tagline_zh" value="<?=h($formValues['tagline_zh'] ?? $s['tagline_zh'] ?? '')?>"></div>
              <div class="form-group"><label for="hotelCity">Kota</label><input class="form-control" id="hotelCity" name="city" value="<?=h($formValues['city'] ?? $s['city'])?>"></div>
              <div class="form-group"><label for="hotelPhone">WhatsApp reservasi</label><input class="form-control" id="hotelPhone" name="phone" value="<?=h($formValues['phone'] ?? $s['phone'])?>"></div>
              <div class="form-group"><label for="hotelLandline">Telepon hotel</label><input class="form-control" id="hotelLandline" name="landline" value="<?=h($formValues['landline'] ?? $s['landline'] ?? '')?>"></div>
              <div class="form-group"><label for="hotelEmail">Email</label><input class="form-control" id="hotelEmail" type="email" name="email" value="<?=h($formValues['email'] ?? $s['email'])?>"></div>
              <div class="form-group admin-form-wide"><label for="hotelAddress">Alamat</label><textarea class="form-control" id="hotelAddress" name="address"><?=h($formValues['address'] ?? $s['address'])?></textarea></div>
              <div class="form-group"><label for="mapsQuery">Google Maps query</label><input class="form-control" id="mapsQuery" name="maps_query" value="<?=h($formValues['maps_query'] ?? $s['maps_query'])?>"></div>
            </div>
            <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-check mr-2"></i>Simpan pengaturan</button></div>
          </form>
        </div>
    </section>
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script>
const specialGreetingsOptions = document.getElementById('specialGreetingsOptions');
const addSpecialGreetingOption = document.getElementById('addSpecialGreetingOption');
const specialGreetingOptionTemplate = document.getElementById('specialGreetingOptionTemplate');
const updateSpecialGreetingAddButton = () => {
  if (addSpecialGreetingOption && specialGreetingsOptions) {
    addSpecialGreetingOption.disabled = specialGreetingsOptions.querySelectorAll('[data-special-greeting-row]').length
      >= Number(addSpecialGreetingOption.dataset.maxOptions);
  }
};
addSpecialGreetingOption?.addEventListener('click', () => {
  if (!specialGreetingsOptions || !specialGreetingOptionTemplate) return;
  const row = specialGreetingOptionTemplate.content.firstElementChild.cloneNode(true);
  const bytes = new Uint8Array(12);
  window.crypto.getRandomValues(bytes);
  const optionId = `sg_${Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')}`;
  row.dataset.optionId = optionId;
  row.querySelectorAll('[name]').forEach(input => {
    input.name = input.name.replaceAll('__ID__', optionId);
  });
  const orderInputs = [...specialGreetingsOptions.querySelectorAll('input[name$="[sort_order]"]')];
  const nextOrder = orderInputs.reduce((maximum, input) => Math.max(maximum, Number(input.value) || 0), 0) + 10;
  row.querySelector('input[name$="[sort_order]"]').value = String(Math.min(nextOrder, 9999));
  specialGreetingsOptions.append(row);
  updateSpecialGreetingAddButton();
  row.querySelector('input[name$="[name]"]').focus();
});
specialGreetingsOptions?.addEventListener('click', event => {
  if (!(event.target instanceof Element)) return;
  const removeButton = event.target.closest('[data-remove-special-greeting]');
  if (!removeButton) return;
  removeButton.closest('[data-special-greeting-row]')?.remove();
  updateSpecialGreetingAddButton();
});
updateSpecialGreetingAddButton();
const logoInput = document.getElementById('hotelLogo');
const logoPreview = document.getElementById('logoPreview');
const logoPreviewEmpty = document.getElementById('logoPreviewEmpty');
let logoPreviewUrl = '';
const restaurantLogoInput = document.getElementById('restaurantLogo');
const restaurantLogoPreview = document.getElementById('restaurantLogoPreview');
const restaurantLogoPreviewEmpty = document.getElementById('restaurantLogoPreviewEmpty');
let restaurantLogoPreviewUrl = '';
const aboutHotelImageInput = document.getElementById('aboutHotelImage');
const aboutHotelImagePreview = document.getElementById('aboutHotelImagePreview');
const aboutHotelImagePreviewEmpty = document.getElementById('aboutHotelImagePreviewEmpty');
let aboutHotelImagePreviewUrl = '';
const bindLogoPreview = (input, preview, empty, currentUrl) => {
  input.addEventListener('change', () => {
  if (currentUrl.value) URL.revokeObjectURL(currentUrl.value);
  const file = input.files[0];
  if (!file) {
    const originalSrc = preview.dataset.originalSrc;
    if (originalSrc) {
      preview.src = originalSrc;
      preview.hidden = false;
      empty.hidden = true;
    } else {
      preview.removeAttribute('src');
      preview.hidden = true;
      empty.hidden = false;
    }
    return;
  }
  currentUrl.value = URL.createObjectURL(file);
  preview.src = currentUrl.value;
  preview.hidden = false;
  empty.hidden = true;
  });
};
bindLogoPreview(logoInput, logoPreview, logoPreviewEmpty, {get value(){return logoPreviewUrl;},set value(value){logoPreviewUrl=value;}});
bindLogoPreview(restaurantLogoInput, restaurantLogoPreview, restaurantLogoPreviewEmpty, {get value(){return restaurantLogoPreviewUrl;},set value(value){restaurantLogoPreviewUrl=value;}});
bindLogoPreview(aboutHotelImageInput, aboutHotelImagePreview, aboutHotelImagePreviewEmpty, {get value(){return aboutHotelImagePreviewUrl;},set value(value){aboutHotelImagePreviewUrl=value;}});
const heroTitleImageEditors=[];
const heroTitleImageTypeByExtension={jpg:'image/jpeg',jpeg:'image/jpeg',png:'image/png',webp:'image/webp'};
const heroTitleImageExtensionByType={'image/jpeg':'jpg','image/png':'png','image/webp':'webp'};
for(const languageSuffix of ['Id','En','Zh']){
  const editor={
    language:languageSuffix,
    input:document.getElementById(`heroTitleImage${languageSuffix}`),
    preview:document.getElementById(`heroTitleImage${languageSuffix}Preview`),
    empty:document.getElementById(`heroTitleImage${languageSuffix}PreviewEmpty`),
    previewStage:document.getElementById(`heroTitleImage${languageSuffix}Preview`).closest('.settings-title-image-preview'),
    cropButton:document.getElementById(`heroTitleImage${languageSuffix}CropBtn`),
    status:document.getElementById(`heroTitleImage${languageSuffix}CropStatus`),
    cropper:null,
    previewUrl:'',
    outputType:'',
  };
  editor.input.addEventListener('change',()=>{
    if(editor.cropper){
      editor.cropper.destroy();
      editor.cropper=null;
    }
    editor.preview.onload=null;
    editor.preview.onerror=null;
    if(editor.previewUrl){
      URL.revokeObjectURL(editor.previewUrl);
      editor.previewUrl='';
    }
    editor.previewStage.classList.remove('is-cropping');
    editor.status.textContent='';
    editor.cropButton.hidden=true;
    editor.cropButton.disabled=false;
    const file=editor.input.files[0];
    if(!file){
      const originalSrc=editor.preview.dataset.originalSrc;
      if(originalSrc){
        editor.preview.src=originalSrc;
        editor.preview.hidden=false;
        editor.empty.hidden=true;
      }else{
        editor.preview.removeAttribute('src');
        editor.preview.hidden=true;
        editor.empty.hidden=false;
      }
      return;
    }

    editor.previewStage.classList.add('is-cropping');
    editor.previewUrl=URL.createObjectURL(file);
    editor.preview.src=editor.previewUrl;
    editor.preview.hidden=false;
    editor.empty.hidden=true;
    editor.cropButton.hidden=false;
    editor.preview.onerror=()=>{
      editor.preview.onerror=null;
      editor.cropButton.disabled=true;
      editor.status.textContent='Gambar tidak dapat ditampilkan. Pilih file gambar yang valid.';
    };
    const extension=(file.name.split('.').pop()||'').toLowerCase();
    editor.outputType=heroTitleImageExtensionByType[file.type]
      ? file.type
      : (heroTitleImageTypeByExtension[extension]||'');
    if(!editor.outputType){
      editor.cropButton.disabled=true;
      editor.status.textContent='Pilih gambar JPG, PNG, atau WEBP untuk menggunakan crop.';
      return;
    }

    editor.preview.onload=()=>{
      editor.preview.onload=null;
      editor.preview.onerror=null;
      if(typeof Cropper==='undefined'){
        editor.cropButton.disabled=true;
        editor.status.textContent='Editor crop tidak dapat dimuat. Pratinjau tersedia, dan gambar asli tetap dapat diunggah.';
        return;
      }
      try{
        editor.cropper=new Cropper(editor.preview,{viewMode:1,autoCropArea:0.9,aspectRatio:NaN});
        editor.status.textContent='Atur area crop agar mengikuti bentuk logo, lalu terapkan crop.';
      }catch(error){
        editor.cropButton.disabled=true;
        editor.status.textContent='Editor crop gagal dibuka. Gambar asli tetap dapat diunggah.';
        console.error('Gagal membuka cropper gambar judul utama.',error);
      }
    };
  });
  editor.cropButton.addEventListener('click',()=>{
    if(!editor.cropper){
      editor.status.textContent='Editor crop belum siap. Pilih ulang gambar atau unggah gambar asli.';
      return;
    }
    const cropData=editor.cropper.getData(true);
    const cropWidth=Math.round(cropData.width);
    const cropHeight=Math.round(cropData.height);
    if(!Number.isFinite(cropWidth)||!Number.isFinite(cropHeight)||cropWidth<1||cropHeight<1){
      editor.status.textContent='Area crop tidak valid. Silakan atur ulang gambar.';
      return;
    }
    const outputScale=Math.min(1,1600/Math.max(cropWidth,cropHeight));
    const outputWidth=Math.max(1,Math.round(cropWidth*outputScale));
    const outputHeight=Math.max(1,Math.round(cropHeight*outputScale));
    const canvas=editor.cropper.getCroppedCanvas({
      width:outputWidth,
      height:outputHeight,
    });
    if(!canvas){
      editor.status.textContent='Gagal membuat hasil crop. Gambar asli tetap dapat diunggah.';
      return;
    }
    editor.cropButton.disabled=true;
    canvas.toBlob(blob=>{
      if(!blob){
        editor.cropButton.disabled=false;
        editor.status.textContent='Gagal membuat hasil crop. Silakan coba lagi.';
        return;
      }
      if(blob.size>5*1024*1024){
        editor.cropButton.disabled=false;
        editor.status.textContent='Hasil crop melebihi batas 5 MB. Perkecil area crop atau gunakan gambar lain.';
        return;
      }
      const extension=heroTitleImageExtensionByType[editor.outputType];
      const croppedFile=new File([blob],`hero-title-${editor.language.toLowerCase()}-cropped.${extension}`,{type:editor.outputType});
      const transfer=new DataTransfer();
      transfer.items.add(croppedFile);
      editor.input.files=transfer.files;
      editor.cropper.destroy();
      editor.cropper=null;
      const previousUrl=editor.previewUrl;
      editor.previewUrl=URL.createObjectURL(blob);
      editor.preview.src=editor.previewUrl;
      if(previousUrl)URL.revokeObjectURL(previousUrl);
      editor.previewStage.classList.remove('is-cropping');
      editor.cropButton.hidden=true;
      editor.cropButton.disabled=false;
      editor.status.textContent='Crop diterapkan. Pratinjau sudah diperbarui; klik Simpan pengaturan untuk menerapkannya.';
    },editor.outputType,editor.outputType==='image/png'?undefined:0.9);
  });
  heroTitleImageEditors.push(editor);
}
const bannerInputs = [
  document.getElementById('bannerImageFile'),
  document.getElementById('bannerDarkImageFile'),
].filter(Boolean);
const bannerCropStage = document.getElementById('bannerCropStage');
const bannerPreview = document.getElementById('bannerCropPreview');
const bannerVideoPreview = document.getElementById('bannerVideoPreview');
const bannerCropBtn = document.getElementById('bannerCropBtn');
const bannerCropStatus = document.getElementById('bannerCropStatus');
let bannerCropper;
let bannerPreviewUrl = '';
let activeBannerInput = null;
bannerInputs.forEach(bannerInput => bannerInput.addEventListener('change', () => {
  activeBannerInput = bannerInput;
  if (bannerCropper) {
    bannerCropper.destroy();
    bannerCropper = null;
  }
  bannerPreview.onload = null;
  bannerVideoPreview.pause();
  bannerVideoPreview.removeAttribute('src');
  bannerVideoPreview.load();
  bannerVideoPreview.style.display = 'none';
  if (bannerPreviewUrl) URL.revokeObjectURL(bannerPreviewUrl);

  const file = bannerInput.files[0];
  if (!file) {
    bannerCropStage.hidden = true;
    bannerPreview.removeAttribute('src');
    bannerPreview.style.display = 'none';
    bannerCropBtn.style.display = 'none';
    bannerCropStatus.textContent = '';
    return;
  }

  bannerPreviewUrl = URL.createObjectURL(file);
  if (file.type === 'video/mp4' || /\.mp4$/i.test(file.name)) {
    bannerCropStage.hidden = false;
    bannerPreview.removeAttribute('src');
    bannerPreview.style.display = 'none';
    bannerVideoPreview.src = bannerPreviewUrl;
    bannerVideoPreview.style.display = 'block';
    bannerCropBtn.style.display = 'none';
    bannerCropStatus.textContent = 'Pratinjau video MP4. Crop hanya tersedia untuk gambar.';
    return;
  }

  bannerCropStage.hidden = false;
  bannerPreview.src = bannerPreviewUrl;
  bannerPreview.style.display = 'block';
  bannerCropBtn.style.display = 'inline-block';
  bannerCropStatus.textContent = '';
  bannerPreview.onload = () => {
    bannerPreview.onload = null;
    if (typeof Cropper === 'undefined') {
      bannerCropStatus.textContent = 'Cropper tidak dapat dimuat. Gambar asli tetap dapat diunggah.';
      return;
    }
    bannerCropper = new Cropper(bannerPreview, { viewMode: 1, autoCropArea: 0.9, aspectRatio: 16 / 7 });
  };
}));
bannerCropBtn.addEventListener('click', () => {
  if (!bannerCropper || !activeBannerInput) {
    bannerCropStatus.textContent = 'Cropper belum siap atau tidak dapat dimuat.';
    return;
  }
  bannerCropper.getCroppedCanvas({ width: 1600, height: 700 }).toBlob(blob => {
    if (!blob) {
      bannerCropStatus.textContent = 'Gagal membuat hasil crop. Silakan coba lagi.';
      return;
    }
    const croppedFile = new File([blob], 'banner-cropped.jpg', { type: 'image/jpeg' });
    const transfer = new DataTransfer();
    transfer.items.add(croppedFile);
    activeBannerInput.files = transfer.files;
    bannerCropper.destroy();
    bannerCropper = null;
    if (bannerPreviewUrl) URL.revokeObjectURL(bannerPreviewUrl);
    bannerPreviewUrl = URL.createObjectURL(blob);
    bannerPreview.src = bannerPreviewUrl;
    bannerCropBtn.style.display = 'none';
    bannerCropStatus.textContent = 'Crop diterapkan. Klik Simpan pengaturan untuk menerapkan banner.';
  }, 'image/jpeg', 0.9);
});
window.addEventListener('beforeunload', () => {
  if (logoPreviewUrl) URL.revokeObjectURL(logoPreviewUrl);
  if (restaurantLogoPreviewUrl) URL.revokeObjectURL(restaurantLogoPreviewUrl);
  if (aboutHotelImagePreviewUrl) URL.revokeObjectURL(aboutHotelImagePreviewUrl);
  heroTitleImageEditors.forEach(editor => {
    if(editor.cropper)editor.cropper.destroy();
    if(editor.previewUrl)URL.revokeObjectURL(editor.previewUrl);
  });
  bannerVideoPreview.pause();
  if (bannerPreviewUrl) URL.revokeObjectURL(bannerPreviewUrl);
});
</script>
<?php include __DIR__ . '/layout-footer.php'; ?>
