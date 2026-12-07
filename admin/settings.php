<?php
require_once __DIR__ . '/../config.php';
admin_only();

function upload_settings_image($fieldName, $imageLabel)
{
  if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
    return null;
  }

  $file = $_FILES[$fieldName];
  if ($file['error'] !== UPLOAD_ERR_OK) {
    throw new RuntimeException('Upload ' . $imageLabel . ' gagal. Silakan coba kembali.');
  }
  if ($file['size'] > 5 * 1024 * 1024) {
    throw new RuntimeException('Ukuran ' . $imageLabel . ' maksimal 5 MB.');
  }

  $imageInfo = getimagesize($file['tmp_name']);
  if ($imageInfo === false) {
    throw new RuntimeException('File ' . $imageLabel . ' harus berupa gambar yang valid.');
  }

  $extensions = [
    IMAGETYPE_JPEG => 'jpg',
    IMAGETYPE_PNG => 'png',
    IMAGETYPE_WEBP => 'webp',
  ];
  if (!isset($extensions[$imageInfo[2]])) {
    throw new RuntimeException('Format ' . $imageLabel . ' harus JPG, PNG, atau WEBP.');
  }

  $uploadDirectory = realpath(__DIR__ . '/../uploads');
  if ($uploadDirectory === false || !is_writable($uploadDirectory)) {
    throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan ' . $imageLabel . '.');
  }

  $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$imageInfo[2]];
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
  if (!preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', (string)$imagePath)) {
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
  'transport_rate' => 100000,
  'extra_bed_rate' => 0,
];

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
      'transport_rate' => 'Tarif penjemputan',
      'extra_bed_rate' => 'Tarif extra bed',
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
    $extraBedRateToSave = $bookingRatesToSave['extra_bed_rate'];

    foreach (['logo_file' => 'logo', 'restaurant_logo_file' => 'restaurant_logo', 'banner_file' => 'hero_image'] as $fieldName => $column) {
      $imageLabel = $column === 'logo' ? 'logo' : ($column === 'restaurant_logo' ? 'logo restoran' : 'banner');
      $uploadedImage = upload_settings_image($fieldName, $imageLabel);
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
      'UPDATE settings SET hotel_name=?, tagline=?, tagline_en=?, tagline_zh=?, city=?, phone=?, landline=?, email=?, address=?, maps_query=?, logo=?, restaurant_logo=?, hero_image=?, menu_pdf=?, visitor_athlete=?, visitor_business=?, visitor_government=?, visitor_health=?, breakfast_rate=?, transport_rate=?, extra_bed_rate=? WHERE id=?'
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
      $newMenuPdf,
      $visitorCountsToSave['visitor_athlete'],
      $visitorCountsToSave['visitor_business'],
      $visitorCountsToSave['visitor_government'],
      $visitorCountsToSave['visitor_health'],
      $bookingRatesToSave['breakfast_rate'],
      $bookingRatesToSave['transport_rate'],
      $extraBedRateToSave,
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
        delete_settings_image($uploadedImage, $column === 'logo' ? 'Logo hotel' : ($column === 'restaurant_logo' ? 'Logo restoran' : 'Banner'));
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
        delete_settings_image($oldImages[$column], $column === 'logo' ? 'Logo hotel' : ($column === 'restaurant_logo' ? 'Logo restoran' : 'Banner'));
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
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">PREFERENSI WEBSITE</span><h1>Identitas & landing page</h1><p>Kelola konten dan informasi hotel serta tarif paket sarapan dan penjemputan ke hotel.</p></div></div></section>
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
                <label for="bannerImageFile">Gambar banner utama</label>
                <input type="file" id="bannerImageFile" name="banner_file" class="form-control-file" accept="image/jpeg,image/png,image/webp">
                <small class="form-text text-muted">Format JPG, PNG, atau WEBP. Maksimal 5 MB. Crop banner menggunakan rasio 16:9.</small>
                <div class="mt-2">
                  <img id="bannerCropPreview" class="banner-crop-preview" alt="Pratinjau crop banner" style="display:none">
                </div>
                <button type="button" class="btn btn-secondary btn-sm mt-2" id="bannerCropBtn" style="display:none">Crop banner</button>
                <small id="bannerCropStatus" class="form-text text-muted"></small>
                <?php if (!empty($s['hero_image'])): ?>
                  <p class="mt-2 mb-1">Banner saat ini:</p>
                  <img class="current-image-preview banner-current-preview" src="<?=h(settings_image_src($s['hero_image']))?>" alt="Banner saat ini">
                <?php endif; ?>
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
                <h4>Paket kamar & layanan tambahan</h4>
                <small class="form-text text-muted">Tarif sarapan dihitung per tamu per malam. Tarif penjemputan dihitung satu kali per booking untuk layanan satu arah ke hotel di Surabaya.</small>
              </div>
              <div class="form-group"><label for="breakfastRate">Include Breakfast (Rp / tamu / malam)</label><input class="form-control" id="breakfastRate" type="number" name="breakfast_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['breakfast_rate'] ?? $s['breakfast_rate'] ?? $bookingRateDefaults['breakfast_rate'])?>" required></div>
              <div class="form-group"><label for="transportRate">Penjemputan ke hotel (Rp / booking satu arah)</label><input class="form-control" id="transportRate" type="number" name="transport_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['transport_rate'] ?? $s['transport_rate'] ?? $bookingRateDefaults['transport_rate'])?>" required></div>
              <div class="form-group"><label for="extraBedRate">Extra bed (Rp / kamar / malam)</label><input class="form-control" id="extraBedRate" type="number" name="extra_bed_rate" min="0" max="999999999999" step="1" value="<?=h($formValues['extra_bed_rate'] ?? $s['extra_bed_rate'] ?? $bookingRateDefaults['extra_bed_rate'])?>" required><small class="form-text text-muted">Ditambahkan untuk setiap kamar per malam jika tamu memilih extra bed.</small></div>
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
const logoInput = document.getElementById('hotelLogo');
const logoPreview = document.getElementById('logoPreview');
const logoPreviewEmpty = document.getElementById('logoPreviewEmpty');
let logoPreviewUrl = '';
const restaurantLogoInput = document.getElementById('restaurantLogo');
const restaurantLogoPreview = document.getElementById('restaurantLogoPreview');
const restaurantLogoPreviewEmpty = document.getElementById('restaurantLogoPreviewEmpty');
let restaurantLogoPreviewUrl = '';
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
const bannerInput = document.getElementById('bannerImageFile');
const bannerPreview = document.getElementById('bannerCropPreview');
const bannerCropBtn = document.getElementById('bannerCropBtn');
const bannerCropStatus = document.getElementById('bannerCropStatus');
let bannerCropper;
let bannerPreviewUrl = '';
bannerInput.addEventListener('change', () => {
  if (bannerCropper) {
    bannerCropper.destroy();
    bannerCropper = null;
  }
  if (bannerPreviewUrl) URL.revokeObjectURL(bannerPreviewUrl);

  const file = bannerInput.files[0];
  if (!file) {
    bannerPreview.removeAttribute('src');
    bannerPreview.style.display = 'none';
    bannerCropBtn.style.display = 'none';
    bannerCropStatus.textContent = '';
    return;
  }

  bannerPreviewUrl = URL.createObjectURL(file);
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
    bannerCropper = new Cropper(bannerPreview, { viewMode: 1, autoCropArea: 0.9, aspectRatio: 16 / 9 });
  };
});
bannerCropBtn.addEventListener('click', () => {
  if (!bannerCropper) {
    bannerCropStatus.textContent = 'Cropper belum siap atau tidak dapat dimuat.';
    return;
  }
  bannerCropper.getCroppedCanvas({ width: 1600, height: 900 }).toBlob(blob => {
    if (!blob) {
      bannerCropStatus.textContent = 'Gagal membuat hasil crop. Silakan coba lagi.';
      return;
    }
    const croppedFile = new File([blob], 'banner-cropped.jpg', { type: 'image/jpeg' });
    const transfer = new DataTransfer();
    transfer.items.add(croppedFile);
    bannerInput.files = transfer.files;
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
  if (bannerPreviewUrl) URL.revokeObjectURL(bannerPreviewUrl);
});
</script>
<?php include __DIR__ . '/layout-footer.php'; ?>
