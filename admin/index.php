<?php
require '../config.php';
admin_only();

$sections = [
    'promos' => ['label' => 'Tipe Kamar', 'icon' => 'fa-bed', 'url' => 'manage.php?type=promos', 'has_images' => true],
    'facilities' => ['label' => 'Fasilitas', 'icon' => 'fa-concierge-bell', 'url' => 'manage.php?type=facilities', 'has_images' => false],
    'gallery' => ['label' => 'Galeri', 'icon' => 'fa-images', 'url' => 'manage.php?type=gallery', 'has_images' => true],
    'restaurant_menu_items' => ['label' => 'Menu Restoran', 'icon' => 'fa-utensils', 'url' => 'manage.php?type=restaurant_menu_items', 'has_images' => false],
];

foreach ($sections as $table => &$section) {
    $section['count'] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    if ($section['has_images']) {
        $section['image_count'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM `$table` WHERE image IS NOT NULL AND TRIM(image) <> ''"
        )->fetchColumn();
        $section['image_percent'] = $section['count'] > 0
            ? (int) round($section['image_count'] / $section['count'] * 100)
            : 0;
    } elseif ($table === 'restaurant_menu_items') {
        $section['available_count'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM restaurant_menu_items WHERE is_available=1'
        )->fetchColumn();
    }
}
unset($section);
?>
<?php
$adminPageTitle = 'Dashboard';
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header">
        <div class="dashboard-heading">
          <div>
            <h1>Dashboard</h1>
            <p class="text-muted mb-0">Ringkasan konten website MAXONE.</p>
          </div>
          <span class="dashboard-date"><i class="far fa-calendar-alt mr-2"></i><?=h(date('d/m/Y'))?></span>
        </div>
    </section>

    <section class="content">
        <div class="dashboard-welcome">
          <div>
            <span class="dashboard-eyebrow">PANEL ADMIN</span>
            <h2>Selamat datang, <?=h($_SESSION['admin_name'] ?? 'Admin')?>.</h2>
            <p>Kelola informasi hotel, tipe kamar, fasilitas, galeri, dan menu restoran dari satu tempat.</p>
          </div>
          <a class="btn dashboard-welcome-action" href="../index.php" target="_blank" rel="noopener">
            <i class="fas fa-external-link-alt mr-2"></i>Preview website
          </a>
          <i class="fas fa-hotel dashboard-welcome-icon" aria-hidden="true"></i>
        </div>

        <div class="dashboard-section-heading">
          <div>
            <h2>Konten website</h2>
            <p>Jumlah item dan kelengkapan gambar yang tersimpan.</p>
          </div>
        </div>

        <div class="row">
          <?php foreach ($sections as $section): ?>
            <div class="col-xl-4 col-md-6">
              <article class="dashboard-content-card">
                <div class="dashboard-card-top">
                  <span class="dashboard-card-icon"><i class="fas <?=h($section['icon'])?>"></i></span>
                  <?php if ($section['has_images']): ?>
                    <?php if ($section['count'] === 0): ?>
                      <span class="dashboard-status dashboard-status-neutral">Belum ada data</span>
                    <?php elseif ($section['count'] > $section['image_count']): ?>
                      <span class="dashboard-status dashboard-status-warning"><i class="fas fa-exclamation-circle mr-1"></i>Gambar belum lengkap</span>
                    <?php else: ?>
                      <span class="dashboard-status dashboard-status-ok"><i class="fas fa-check-circle mr-1"></i>Gambar lengkap</span>
                    <?php endif; ?>
                  <?php elseif (isset($section['available_count'])): ?>
                    <?php if ($section['count'] === 0): ?>
                      <span class="dashboard-status dashboard-status-neutral">Belum ada menu</span>
                    <?php elseif ($section['available_count'] === 0): ?>
                      <span class="dashboard-status dashboard-status-warning">Tidak tersedia</span>
                    <?php else: ?>
                      <span class="dashboard-status dashboard-status-ok">Siap dipesan</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="dashboard-status dashboard-status-neutral">Konten</span>
                  <?php endif; ?>
                </div>
                <div class="dashboard-card-count"><?=number_format($section['count'])?></div>
                <h3><?=h($section['label'])?></h3>
                <?php if ($section['has_images']): ?>
                  <div class="dashboard-media-summary">
                    <div class="d-flex justify-content-between">
                      <span>Gambar terisi</span>
                      <strong><?=$section['image_count']?> dari <?=$section['count']?></strong>
                    </div>
                    <div class="progress">
                      <div class="progress-bar" role="progressbar" style="width: <?=$section['image_percent']?>%" aria-valuenow="<?=$section['image_percent']?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                  </div>
                <?php elseif (isset($section['available_count'])): ?>
                  <p class="dashboard-card-description"><?=$section['available_count']?> menu dapat dipesan dari <?=$section['count']?> item.</p>
                <?php else: ?>
                  <p class="dashboard-card-description">Item fasilitas tersimpan di website.</p>
                <?php endif; ?>
                <a class="dashboard-card-link" href="<?=h($section['url'])?>">Kelola <?=h(strtolower($section['label']))?><i class="fas fa-arrow-right"></i></a>
              </article>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="dashboard-section-heading dashboard-quick-heading">
          <div>
            <h2>Akses cepat</h2>
            <p>Langsung menuju tugas yang sering digunakan.</p>
          </div>
        </div>
        <div class="dashboard-quick-links">
          <a href="manage.php?type=promos"><span><i class="fas fa-plus"></i></span><div><strong>Tambah tipe kamar</strong><small>Tambahkan kategori kamar</small></div><i class="fas fa-chevron-right"></i></a>
          <a href="manage.php?type=gallery"><span><i class="fas fa-images"></i></span><div><strong>Perbarui galeri</strong><small>Atur foto website</small></div><i class="fas fa-chevron-right"></i></a>
          <a href="manage.php?type=restaurant_menu_items"><span><i class="fas fa-utensils"></i></span><div><strong>Kelola menu restoran</strong><small>Atur nama, harga, dan ketersediaan</small></div><i class="fas fa-chevron-right"></i></a>
          <a href="restaurant-orders.php"><span><i class="fas fa-receipt"></i></span><div><strong>Lihat pesanan restoran</strong><small>Periksa item, catatan, total, dan status pembayaran</small></div><i class="fas fa-chevron-right"></i></a>
          <a href="manage.php?type=promo_codes"><span><i class="fas fa-ticket-alt"></i></span><div><strong>Kelola kode promo</strong><small>Atur potongan nominal atau persentase</small></div><i class="fas fa-chevron-right"></i></a>
          <a href="settings.php"><span><i class="fas fa-cog"></i></span><div><strong>Identitas & tarif reservasi</strong><small>Atur konten hotel, sarapan, dan penjemputan</small></div><i class="fas fa-chevron-right"></i></a>
        </div>
    </section>
<?php include __DIR__ . '/layout-footer.php'; ?>
