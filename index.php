<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/guest-auth.php';
require_once __DIR__.'/includes/room-booking.php';
if (!defined('HB_APP')) define('HB_APP',true);
$bookingPaymentConfig=require __DIR__.'/config/payment.php';
$bookingPaymentMode=$bookingPaymentConfig['doku']['mode'];
$guestAccount=guest_auth_current_user($pdo);
$guestSuccessNotice=is_string($_SESSION['guest_success_notice']??null)?$_SESSION['guest_success_notice']:'';
unset($_SESSION['guest_success_notice']);
$guestAvatarSrc=$guestAccount!==null?guest_auth_avatar_src($guestAccount['avatar_path']??null):null;
$guestAccountIsNew=$guestAccount!==null&&maxone_room_booking_guest_is_new($pdo,(int)$guestAccount['id']);
$guestAuthTriggerAttributes=$guestAccount===null?' data-guest-auth-trigger aria-haspopup="dialog" aria-controls="guestAuthModal" aria-expanded="false"':'';
$guestProfileTriggerAttributes=$guestAccount!==null?' data-profile-drawer-trigger aria-controls="guestProfileDrawer" aria-haspopup="dialog"':$guestAuthTriggerAttributes;
$voucherToday=(new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$claimableVoucherSql="SELECT p.id,p.code,p.audience,p.applies_to,p.discount_type,p.discount_value,p.maximum_discount_amount,
                             p.minimum_transaction_amount,p.valid_until,c.id AS claim_id
                      FROM promo_codes p ";
$claimableVoucherParams=[];
if($guestAccount!==null){
  $claimableVoucherSql.="LEFT JOIN promo_claims c ON c.promo_code_id=p.id AND c.guest_account_id=? ";
  $claimableVoucherParams[]=(int)$guestAccount['id'];
}else{
  $claimableVoucherSql.="LEFT JOIN promo_claims c ON 1=0 ";
}
$claimableVoucherSql.="WHERE p.promo_type='voucher_claim'
                       AND p.applies_to='room'
                       AND p.is_active=1
                       AND (
                         ((p.valid_from IS NULL OR p.valid_from<=?)
                          AND (p.valid_until IS NULL OR p.valid_until>=?)
                          AND (p.total_quota IS NULL OR
                               (SELECT COUNT(*) FROM promo_claims quota_claims WHERE quota_claims.promo_code_id=p.id)<p.total_quota)
                         )
                         OR c.id IS NOT NULL
                       )";
$claimableVoucherParams[]=$voucherToday;
$claimableVoucherParams[]=$voucherToday;
if($guestAccount!==null){
  $claimableVoucherSql.=" AND (p.audience='all_users' OR (p.audience='new_users' AND ?=1) OR c.id IS NOT NULL)";
  $claimableVoucherParams[]=$guestAccountIsNew?1:0;
}
$claimableVoucherSql.=' ORDER BY p.id DESC';
$claimableVoucherQuery=$pdo->prepare($claimableVoucherSql);
$claimableVoucherQuery->execute($claimableVoucherParams);
$landingVouchers=[];
foreach($claimableVoucherQuery->fetchAll() as $claimableVoucher){
  $audience=$claimableVoucher['audience'];
  if(!in_array($audience,['new_users','all_users'],true)){
    throw new UnexpectedValueException('Promo voucher has an unknown audience.');
  }
  if(count($landingVouchers)<24){
    $landingVouchers[]=$claimableVoucher;
  }
}
$claimableVoucherCount=count($landingVouchers);
$supportedLanguages=['id','en','zh'];
if(isset($_GET['lang'])&&is_string($_GET['lang'])&&in_array($_GET['lang'],$supportedLanguages,true)){$_SESSION['site_lang']=$_GET['lang'];}
$lang=$_SESSION['site_lang']??'id';
if(!is_string($lang)||!in_array($lang,$supportedLanguages,true))$lang='id';
$languageCodes=['id'=>'ID','en'=>'GB','zh'=>'CN'];
$bookingUnavailableLabels=['id'=>'— belum tersedia online','en'=>'— not available online','zh'=>'— 暂不可在线预订'];
$settings=$pdo->query('SELECT * FROM settings WHERE id=1')->fetch();
$visitorCounts=[
  'athlete'=>(int)($settings['visitor_athlete']??250000),
  'business'=>(int)($settings['visitor_business']??400000),
  'government'=>(int)($settings['visitor_government']??200000),
  'health'=>(int)($settings['visitor_health']??150000)
];
$promos=$pdo->query('SELECT * FROM promos ORDER BY sort_order,id')->fetchAll();
$promoBanners=$pdo->query("SELECT image FROM promo_banners WHERE is_active=1 AND image<>'' ORDER BY sort_order,id")->fetchAll();
$roomImagesById=[];
$roomImagesQuery=$pdo->query('SELECT room_type_id,image FROM room_images ORDER BY room_type_id,sort_order,id');
foreach($roomImagesQuery->fetchAll() as $roomImageRow){
  $roomImagesById[(int)$roomImageRow['room_type_id']][]=$roomImageRow['image'];
}
$promoFallbackImages=[
  'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1200&q=85',
  'https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=900&q=85',
  'https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=900&q=85'
];
$galleryItems=$pdo->query("SELECT category,title,title_en,title_zh,image FROM gallery WHERE image IS NOT NULL AND image<>'' AND category IN ('room','restaurant','event','guest_service') ORDER BY sort_order,id")->fetchAll();
$roomGalleryImages=[];
foreach($galleryItems as $galleryItem){
  if($galleryItem['category']==='room')$roomGalleryImages[]=$galleryItem['image'];
}
$roomGalleryImages=array_values(array_unique($roomGalleryImages));
$galleryCategoryNames=[
  'room'=>['id'=>'Kamar','en'=>'Rooms','zh'=>'客房'],
  'restaurant'=>['id'=>'Restoran','en'=>'Restaurant','zh'=>'餐厅'],
  'event'=>['id'=>'Event','en'=>'Events','zh'=>'活动空间'],
  'guest_service'=>['id'=>'Layanan Tamu','en'=>'Guest Services','zh'=>'宾客服务']
];
$galleryCategoryKeys=[
  'room'=>'gallery_category_room',
  'restaurant'=>'gallery_category_restaurant',
  'event'=>'gallery_category_event',
  'guest_service'=>'gallery_category_guest_service'
];
$galleryGroups=[
  'room'=>['categories'=>['room'],'title_key'=>'gallery_group_room','description_key'=>'gallery_group_room_description','fallback_image'=>$promoFallbackImages[0]],
  'restaurant'=>['categories'=>['restaurant'],'title_key'=>'gallery_group_restaurant','description_key'=>'gallery_group_restaurant_description','fallback_image'=>$promoFallbackImages[2]],
  'other'=>['categories'=>['event','guest_service'],'title_key'=>'gallery_group_other','description_key'=>'gallery_group_other_description','fallback_image'=>$promoFallbackImages[1]]
];
$galleryGroupNames=[
  'room'=>['id'=>'Kamar','en'=>'Rooms','zh'=>'客房'],
  'restaurant'=>['id'=>'Restoran','en'=>'Restaurant','zh'=>'餐厅'],
  'other'=>['id'=>'Layanan Lain','en'=>'Other Services','zh'=>'其他服务']
];
$galleryCategoryGroups=[];
$galleryGroupCovers=[];
foreach($galleryGroups as $group=>$definition){
  foreach($definition['categories'] as $category)$galleryCategoryGroups[$category]=$group;
}
foreach($galleryItems as $galleryItem){
  $group=$galleryCategoryGroups[$galleryItem['category']]??null;
  if($group!==null&&!isset($galleryGroupCovers[$group]))$galleryGroupCovers[$group]=$galleryItem['image'];
}
foreach($galleryGroups as $group=>$definition){
  if(!isset($galleryGroupCovers[$group]))$galleryGroupCovers[$group]=$definition['fallback_image'];
}
// MAXONE Hotel Dharmahusada — single-property OTA landing page
$hotel = [
  'name' => 'MAXONE Hotel Dharmahusada',
  'logo' => '',
  'hero_image' => '',
  'tagline_id' => 'Menginap Lebih. Merasakan Lebih.',
  'tagline_en' => 'Stay More. Feel More.',
  'tagline_zh' => '住得更多，感受更多。',
  'city' => 'Surabaya, Indonesia',
  'phone' => '+62 811-3309-958',
  'landline' => '031 5957230',
  'address' => 'Jl. Dharmahusada No.189, Mojo, Kec. Gubeng, Surabaya, Jawa Timur 60285',
  'maps_query' => 'MAXONE Hotel Dharmahusada, Jl. Dharmahusada No.189, Mojo, Gubeng, Surabaya, Jawa Timur 60285, Indonesia',
  'email' => 'reservation.maxonedharmahusada@gmail.com'
];
if($settings){$hotel['name']=$settings['hotel_name'];$hotel['logo']=$settings['logo']??'';$hotel['hero_image']=$settings['hero_image']??'';$hotel['tagline_id']=$settings['tagline']?:$hotel['tagline_id'];$hotel['tagline_en']=($settings['tagline_en']??'')?:$hotel['tagline_id'];$hotel['tagline_zh']=($settings['tagline_zh']??'')?:$hotel['tagline_id'];$hotel['city']=$settings['city'];$hotel['phone']=$settings['phone'];$hotel['landline']=$settings['landline']??$hotel['landline'];$hotel['address']=$settings['address'];$hotel['maps_query']=$settings['maps_query'];$hotel['email']=$settings['email']?:$hotel['email'];}
$hotel['tagline']=$hotel['tagline_'.$lang];
$wa = preg_replace('/[^0-9]/', '', $hotel['phone']);
$tel = preg_replace('/[^0-9+]/', '', $hotel['landline'] ?: $hotel['phone']);
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function localized_content($row,$field,$lang){$translated=$row[$field.'_'.$lang]??'';return $translated!==''?$translated:($row[$field]??'');}
$metaDescriptions=[
  'id'=>'Pesan kamar, nikmati fasilitas, pesan makanan dan transportasi di '.$hotel['name'].'.',
  'en'=>'Book a room and enjoy dining, facilities, and transport at '.$hotel['name'].'.',
  'zh'=>'预订客房，体验餐饮、酒店设施及交通服务。'.$hotel['name'].'。'
];
$titleSuffix=['id'=>'Reservasi Resmi','en'=>'Official Booking','zh'=>'官方预订'];
?>
<!doctype html>
<html lang="<?=h($lang)?>">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#1494c6">
  <meta name="description" content="<?=e($metaDescriptions[$lang])?>">
  <title><?=e($hotel['name'])?> | <?=e($titleSuffix[$lang])?></title>
  <script>document.documentElement.classList.add('has-page-loader');if(localStorage.getItem('maxone-theme')==='dark'){document.documentElement.dataset.theme='dark';}</script>
  <script>
    const pageNavigation=performance.getEntriesByType('navigation')[0];
    if(pageNavigation&&pageNavigation.type==='reload'){
      if(window.location.hash)history.replaceState(null,'',window.location.pathname+window.location.search);
      const previousScrollRestoration='scrollRestoration' in history?history.scrollRestoration:null;
      if(previousScrollRestoration!==null)history.scrollRestoration='manual';
      if(previousScrollRestoration!==null){
        window.addEventListener('pagehide',()=>{
          history.scrollRestoration=previousScrollRestoration;
        },{once:true});
      }
      window.addEventListener('pageshow',()=>{
        const root=document.documentElement;
        const previousScrollBehavior=root.style.scrollBehavior;
        root.style.scrollBehavior='auto';
        window.scrollTo(0,0);
        root.style.scrollBehavior=previousScrollBehavior;
      },{once:true});
    }
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/css/rooms.css?v=<?=filemtime(__DIR__.'/assets/css/rooms.css')?>"><link rel="stylesheet" href="assets/css/theme.css?v=<?=filemtime(__DIR__.'/assets/css/theme.css')?>"><link rel="stylesheet" href="assets/css/guest-account.css?v=<?=filemtime(__DIR__.'/assets/css/guest-account.css')?>"><link rel="stylesheet" href="assets/css/voucher-carousel.css?v=<?=filemtime(__DIR__.'/assets/css/voucher-carousel.css')?>"><link rel="stylesheet" href="assets/css/notifications.css?v=<?=filemtime(__DIR__.'/assets/css/notifications.css')?>"><link rel="stylesheet" href="assets/css/loading.css?v=<?=filemtime(__DIR__.'/assets/css/loading.css')?>">
</head>
<body>
<?php $pageLoaderVariant='landing'; include __DIR__.'/includes/page-loader.php'; ?>
<?php if($guestSuccessNotice!==''):?><span data-app-toast="<?=e($guestSuccessNotice)?>" hidden></span><?php endif;?>
<header class="topbar">
  <a class="brand" href="#home"><?php if($hotel['logo']):?><img class="brand-logo" src="<?=e($hotel['logo'])?>" alt="<?=e($hotel['name'])?>"><?php else:?><span><b>MAXONE</b><small>DHARMAHUSADA</small></span><?php endif;?></a>
  <button class="nav-toggle" aria-label="Buka navigasi" data-i18n-aria="nav_toggle" id="navToggle">☰</button>
  <nav id="mainNav"><a href="#rooms" data-i18n="nav_rooms">Tipe Kamar</a><a href="#about" data-i18n="nav_about">Tentang</a><a href="#facilities" data-i18n="nav_gallery">Galeri</a><a href="#reviews" data-i18n="nav_reviews">Ulasan</a><a href="#contact" data-i18n="nav_contact">Kontak</a><a class="my-vouchers-nav-link" href="<?=$guestAccount?'guest-profile.php#guest-vouchers':'guest-login.php'?>" data-i18n="nav_my_vouchers"<?=$guestProfileTriggerAttributes?>>Voucher Saya</a><a class="guest-nav-link" href="<?=$guestAccount?'guest-profile.php':'guest-login.php'?>" data-i18n="<?=$guestAccount?'nav_guest_profile':'nav_guest_login'?>"<?=$guestProfileTriggerAttributes?>><?=$guestAccount?'Akun':'Masuk'?></a></nav>
  <?php if($guestAccount):?>
    <a class="button button-small nav-cta nav-profile-link" href="guest-profile.php" aria-label="Profil tamu: <?=e($guestAccount['full_name'])?>"<?=$guestProfileTriggerAttributes?>><?php if($guestAvatarSrc!==null):?><img class="nav-profile-avatar" src="<?=e($guestAvatarSrc)?>" alt=""><?php else:?><svg class="profile-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><circle cx="12" cy="9" r="3.1"/><path d="M5.8 18.7c.8-2.8 3-4.2 6.2-4.2s5.4 1.4 6.2 4.2"/></svg><?php endif;?><span class="nav-profile-greeting">Hi! <?=e($guestAccount['full_name'])?></span></a>
  <?php else:?>
    <a class="button button-small nav-cta" href="guest-login.php" data-i18n="nav_guest_login"<?=$guestAuthTriggerAttributes?>>Masuk <span aria-hidden="true">↗</span></a>
  <?php endif;?>
  <div class="site-controls">
    <div class="language-switcher" id="languageSwitcher">
    <button class="language-trigger" id="languageToggle" type="button" aria-label="Pilih bahasa" data-i18n-aria="language_select" aria-controls="languageMenu" aria-expanded="false">
      <svg class="language-globe" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18M5.64 5.64a12 12 0 0 0 12.72 12.72M18.36 5.64A12 12 0 0 1 5.64 18.36"/></svg>
      <span id="languageCurrent"><?=e($languageCodes[$lang])?></span>
    </button>
    <div class="language-menu" id="languageMenu" role="group" aria-label="Pilih bahasa" data-i18n-aria="language_select" hidden>
      <button class="language-option" type="button" data-language="id" aria-label="Bahasa Indonesia" data-i18n-aria="language_id" aria-pressed="<?=$lang==='id'?'true':'false'?>"><img src="assets/images/flags/id.svg" alt="" aria-hidden="true"><span class="language-country-code">ID</span><span class="language-option-label" data-i18n="language_id">Bahasa Indonesia</span></button>
      <button class="language-option" type="button" data-language="en" aria-label="Bahasa Inggris" data-i18n-aria="language_en" aria-pressed="<?=$lang==='en'?'true':'false'?>"><img src="assets/images/flags/gb.svg" alt="" aria-hidden="true"><span class="language-country-code">GB</span><span class="language-option-label" data-i18n="language_en">Bahasa Inggris</span></button>
      <button class="language-option" type="button" data-language="zh" aria-label="Bahasa Mandarin" data-i18n-aria="language_zh" aria-pressed="<?=$lang==='zh'?'true':'false'?>"><img src="assets/images/flags/cn.svg" alt="" aria-hidden="true"><span class="language-country-code">CN</span><span class="language-option-label" data-i18n="language_zh">Bahasa Mandarin</span></button>
    </div>
    </div>
    <button class="theme-toggle" id="themeToggle" type="button" aria-label="Aktifkan tema gelap" data-i18n-aria="theme_enable_dark" aria-pressed="false"><span id="themeIcon" aria-hidden="true">☾</span><span id="themeLabel">Gelap</span></button>
  </div>
</header>
<main>
<section class="hero" id="home">
  <div class="hero-bg<?=$hotel['hero_image'] ? ' hero-bg-custom' : ''?>"><?php if($hotel['hero_image']):?><img src="<?=e($hotel['hero_image'])?>" alt=""><?php endif;?></div><div class="hero-shade"></div>
  <div class="hero-content wrap">
    <h1 class="hero-title-elegant"><span data-i18n="hero_title_one">Close to</span><br><em data-i18n="hero_title_two">everything.</em></h1>
    <p data-i18n="hero_description">Temukan kenyamanan menginap, pengalaman kuliner, dan layanan terbaik di jantung Surabaya.</p>
    <div class="hero-actions"><a class="button" href="#booking"><span data-i18n="hero_book">Pesan kamar</span><span>↗</span></a><a class="text-link" href="#about"><span data-i18n="hero_discover">Discover MAXONE</span><span>→</span></a></div>
  </div>
</section>

<section class="booking-section wrap" id="booking">
  <form class="booking-panel glass-light" id="bookingForm" data-guest-authenticated="<?=$guestAccount!==null?'true':'false'?>" data-csrf="<?=e(csrf())?>">
    <label class="booking-field"><span data-i18n="form_checkin">Check-in</span><input type="date" name="checkin" required></label>
    <label class="booking-field"><span data-i18n="form_checkout">Check-out</span><input type="date" name="checkout" required></label>
    <label class="booking-field"><span data-i18n="form_rooms">Jumlah kamar</span><input type="number" name="rooms" min="1" max="10" step="1" value="1" inputmode="numeric" required></label>
    <label class="booking-field"><span data-i18n="form_guests">Jumlah tamu</span><input type="number" name="guests" min="1" max="20" step="1" value="2" inputmode="numeric" required></label>
    <button class="button booking-sticky-compact" type="button" aria-label="Buka formulir reservasi" data-i18n-aria="booking_open_form"><span data-i18n="book_stay">Pesan kamar</span><span aria-hidden="true">↗</span></button>
    <button class="button booking-submit" type="submit"><span data-i18n="booking_submit">Check Availability</span><span>→</span></button>
  </form>
  <div class="booking-sticky-spacer" aria-hidden="true" hidden></div>
  <div class="booking-integration-result" id="bookingIntegrationResult" hidden>
    <p id="bookingAvailabilityStatus" role="status" aria-live="polite" tabindex="-1"></p>
    <div class="booking-room-results" id="bookingRoomResults" role="list" aria-label="Tipe kamar tersedia" data-i18n-aria="booking_room_results" data-room-gallery="<?=e(json_encode($roomGalleryImages,JSON_UNESCAPED_SLASHES))?>" data-room-fallback="<?=e($promoFallbackImages[0])?>" hidden></div>
    <div class="booking-selection-details" id="bookingSelectionDetails" hidden>
      <div class="booking-quote" id="bookingQuote" hidden>
        <span data-i18n="booking_quote_label">Total harga kamar</span>
        <del class="booking-quote-original-amount" id="bookingQuoteOriginalAmount" hidden></del>
        <strong id="bookingQuoteAmount"></strong>
        <small id="bookingQuoteDetails"></small>
        <ul class="booking-quote-breakdown" id="bookingQuoteBreakdown"></ul>
      </div>
      <div class="booking-promo" id="bookingPromoSection" hidden>
        <label for="bookingPromoCode" data-i18n="booking_promo_label">Kode promo</label>
        <div class="booking-promo-controls">
          <div class="booking-promo-code-field">
            <input id="bookingPromoCode" type="text" maxlength="32" autocomplete="off" autocapitalize="characters" placeholder="Masukkan kode promo" data-i18n-placeholder="booking_promo_placeholder" disabled>
            <button class="booking-promo-remove" id="bookingPromoRemove" type="button" aria-label="Hapus promo yang diterapkan" data-i18n-aria="booking_promo_remove" hidden>×</button>
          </div>
          <button class="button button-dark" id="bookingPromoApply" type="button" data-i18n="booking_promo_apply" disabled>Terapkan</button>
        </div>
        <div class="booking-claimed-vouchers" id="bookingClaimedVouchers" hidden>
          <strong class="booking-claimed-vouchers-heading" data-i18n="booking_vouchers_available">Voucher aktif di akun Anda</strong>
          <p class="booking-claimed-vouchers-status" id="bookingClaimedVoucherStatus" role="status" aria-live="polite" hidden></p>
          <div class="landing-voucher-carousel booking-claimed-voucher-carousel">
            <button class="voucher-carousel-previous" type="button" aria-label="Voucher sebelumnya" data-i18n-aria="voucher_carousel_previous" aria-controls="bookingClaimedVoucherTrack" data-carousel-previous hidden>‹</button>
            <div class="landing-voucher-track booking-claimed-voucher-track" id="bookingClaimedVoucherTrack" tabindex="0" aria-label="Voucher aktif di akun Anda" data-i18n-aria="booking_vouchers_available"></div>
            <button class="voucher-carousel-next" type="button" aria-label="Voucher berikutnya" data-i18n-aria="voucher_carousel_next" aria-controls="bookingClaimedVoucherTrack" data-carousel-next hidden>›</button>
          </div>
        </div>
        <small id="bookingPromoStatus" role="status" aria-live="polite"></small>
      </div>
      <section class="booking-guest-details" id="bookingGuestDetails" aria-labelledby="bookingGuestDetailsTitle" hidden>
        <h3 id="bookingGuestDetailsTitle" data-i18n="booking_guest_details_title">Permintaan tamu</h3>
        <label for="bookingSpecialRequests" data-i18n="booking_special_requests_label">Permintaan Khusus (opsional)</label>
        <textarea id="bookingSpecialRequests" name="special_requests" maxlength="500" rows="3" placeholder="Contoh: kamar berdekatan atau kebutuhan khusus lainnya" data-i18n-placeholder="booking_special_requests_placeholder"></textarea>
      </section>
      <fieldset class="booking-payment-options" id="bookingPaymentOptions" disabled hidden>
        <legend data-i18n="payment_methods_label">Metode pembayaran</legend>
        <label class="payment-method-option"><input type="radio" name="payment_method" value="<?=$bookingPaymentMode==='simulation'?'simulation':'doku'?>" checked><span class="payment-brand-doku" aria-hidden="true"><?=$bookingPaymentMode==='simulation'?'UJI':'ONLINE'?></span><span data-i18n="<?=$bookingPaymentMode==='simulation'?'payment_simulation':'payment_doku'?>"><?=$bookingPaymentMode==='simulation'?'Selesaikan pembayaran simulasi lokal':'Pembayaran online aman'?></span></label>
        <small data-i18n="<?=$bookingPaymentMode==='simulation'?'payment_simulation_note':'payment_pending'?>"><?=$bookingPaymentMode==='simulation'?'Mode uji lokal: tidak ada uang yang ditagihkan dan bukan transaksi DOKU.':'Opsi pembayaran aktif setelah ketersediaan kamar berhasil dikonfirmasi.'?></small>
      </fieldset>
      <button class="button button-dark booking-payment-submit" id="bookingPaymentSubmit" type="button" disabled hidden><span data-i18n="booking_pay">Lanjutkan ke pembayaran</span><span aria-hidden="true">→</span></button>
    </div>
  </div>
  <dialog class="booking-pickup-dialog" id="bookingPickupDialog" aria-labelledby="bookingPickupDialogTitle">
    <form class="booking-pickup-form" id="bookingPickupForm">
      <h2 id="bookingPickupDialogTitle" data-i18n="booking_pickup_dialog_title">Detail penjemputan ke hotel</h2>
      <p class="booking-pickup-note" data-i18n="booking_pickup_dialog_note">Layanan hanya penjemputan ke hotel di wilayah Surabaya. Pengantaran kembali tidak termasuk. Tanggal penjemputan mengikuti tanggal check-in.</p>
      <label for="bookingPickupName" data-i18n="booking_pickup_name">Nama</label>
      <input id="bookingPickupName" name="transport_pickup_name" type="text" maxlength="160" autocomplete="name" required>
      <fieldset class="booking-pickup-capacity-picker">
        <legend data-i18n="booking_pickup_capacity_label">Kapasitas mobil</legend>
        <div class="booking-pickup-capacity-options">
          <label class="booking-pickup-capacity-option">
            <input type="radio" name="transport_capacity" value="6" required>
            <span data-i18n="booking_pickup_capacity_six">Maks. 6 orang</span>
          </label>
          <label class="booking-pickup-capacity-option">
            <input type="radio" name="transport_capacity" value="16" required>
            <span data-i18n="booking_pickup_capacity_sixteen">Maks. 16 orang</span>
          </label>
        </div>
        <small id="bookingPickupCapacityStatus" role="status" aria-live="polite"></small>
      </fieldset>
      <label for="bookingPickupAddress" data-i18n="booking_pickup_address">Alamat penjemputan (Surabaya)</label>
      <div class="booking-pickup-address-field">
        <input id="bookingPickupAddress" name="transport_pickup_address" type="text" maxlength="500" autocomplete="off" aria-autocomplete="list" aria-controls="bookingPickupAddressSuggestions" aria-expanded="false" required>
        <div id="bookingPickupAddressSuggestions" class="booking-pickup-address-suggestions" role="listbox" hidden></div>
        <small id="bookingPickupAddressStatus" class="booking-pickup-address-status" role="status" aria-live="polite" data-i18n="booking_pickup_address_help">Mulai ketik nama tempat atau alamat di Surabaya.</small>
      </div>
      <fieldset class="booking-pickup-time-picker">
        <legend data-i18n="booking_pickup_time">Jam penjemputan</legend>
        <div class="booking-pickup-time-wheels" role="group" aria-label="Pilih jam dan menit penjemputan" data-i18n-aria="booking_pickup_time_group">
          <div id="bookingPickupHourWheel" class="booking-pickup-time-wheel" role="listbox" tabindex="0" aria-label="Jam" data-i18n-aria="booking_pickup_hour"></div>
          <span class="booking-pickup-time-separator" aria-hidden="true">:</span>
          <div id="bookingPickupMinuteWheel" class="booking-pickup-time-wheel" role="listbox" tabindex="0" aria-label="Menit" data-i18n-aria="booking_pickup_minute"></div>
        </div>
        <div id="bookingPickupTimePeriodButtons" class="booking-pickup-time-period-buttons" role="group" aria-label="Pilih periode waktu penjemputan" data-i18n-aria="booking_pickup_period_group">
          <button type="button" class="booking-pickup-time-period-button" data-pickup-time-period="day" data-pickup-time-hour="12" aria-pressed="false" data-i18n="booking_pickup_period_day">Siang</button>
          <button type="button" class="booking-pickup-time-period-button" data-pickup-time-period="night" data-pickup-time-hour="18" aria-pressed="false" data-i18n="booking_pickup_period_night">Malam</button>
        </div>
        <small id="bookingPickupPeriodStatus" role="status" aria-live="polite" data-i18n="booking_pickup_period_required">Pilih tombol Siang atau Malam yang sesuai dengan jam.</small>
        <input id="bookingPickupTimePeriod" name="transport_time_period" type="hidden">
        <input id="bookingPickupTime" name="transport_pickup_time" type="hidden">
        <small id="bookingPickupTimeStatus" role="status" aria-live="polite" data-i18n="booking_pickup_time_auto_saved">Jam dan menit tersimpan otomatis saat dipilih.</small>
      </fieldset>
      <strong class="booking-pickup-map-label" data-i18n="booking_pickup_map_label">Pin lokasi penjemputan</strong>
      <p class="booking-pickup-map-help" data-i18n="booking_pickup_maps_help">Geser pin atau klik peta untuk memilih titik penjemputan. Pin awal berada di MAXONE.</p>
      <div id="bookingPickupMap" class="booking-pickup-map" role="application" aria-label="Peta pin lokasi penjemputan"></div>
      <div id="bookingPickupMapStatus" class="booking-pickup-map-status" role="status" aria-live="polite" data-i18n="booking_pickup_map_loading">Memuat peta penjemputan...</div>
      <output id="bookingPickupCoordinates" class="booking-pickup-coordinates" aria-live="polite"></output>
      <input id="bookingPickupMapsPin" name="transport_maps_pin" type="hidden">
      <label class="booking-pickup-area-confirmation">
        <input id="bookingPickupAreaConfirmed" name="transport_area_confirmed" type="checkbox" required>
        <span data-i18n="booking_pickup_area_confirmation">Saya memastikan titik penjemputan berada di wilayah Surabaya dan memahami layanan hanya satu arah ke hotel.</span>
      </label>
      <div class="booking-pickup-actions">
        <button class="booking-pickup-cancel" type="button" data-transport-pickup-cancel data-i18n="booking_pickup_cancel">Batal</button>
        <button class="button" type="submit" data-i18n="booking_pickup_save">Simpan detail penjemputan</button>
      </div>
    </form>
  </dialog>
</section>

<?php if($claimableVoucherCount>0):?>
<section class="landing-vouchers-section" aria-labelledby="landingVouchersTitle">
  <div class="wrap">
    <div class="landing-vouchers-heading">
      <div>
        <span class="eyebrow dark" data-i18n="voucher_carousel_eyebrow">PENAWARAN KHUSUS</span>
        <h2 id="landingVouchersTitle" data-i18n="voucher_carousel_title">Voucher spesial untuk reservasi</h2>
        <p data-i18n="voucher_carousel_description">Klaim voucher di sini, lalu gunakan saat reservasi. Voucher tersimpan di akun Anda.</p>
      </div>
    </div>
    <div class="landing-voucher-carousel">
      <div class="landing-voucher-track" id="landingVoucherTrack" tabindex="0" aria-label="Voucher yang dapat diklaim" data-i18n-aria="voucher_carousel_label">
        <?php foreach($landingVouchers as $voucher):
          $voucherDiscount=$voucher['discount_type']==='percent'
            ?(int)$voucher['discount_value'].'%'
            :'Rp '.number_format((int)$voucher['discount_value'],0,',','.');
          $voucherClaimed=$guestAccount!==null&&$voucher['claim_id']!==null;
        ?>
        <article class="landing-voucher-card<?=$voucherClaimed?' is-claimed':''?>">
          <?php if($voucher['audience']==='new_users'): ?>
            <span class="landing-voucher-category" data-i18n="voucher_new_user_badge">Khusus pengguna baru</span>
          <?php endif; ?>
          <div class="landing-voucher-card-main">
            <span class="landing-voucher-icon<?=$voucher['discount_type']==='percent'?'':' landing-voucher-icon-fixed'?>" aria-hidden="true"><?=$voucher['discount_type']==='percent'?'%':'Rp'?></span>
            <div>
              <h3><span data-i18n="voucher_card_discount">Diskon</span> <?=$voucherDiscount?> <span data-i18n="voucher_card_booking">untuk reservasi kamar</span></h3>
              <p>
                <?php if((int)$voucher['minimum_transaction_amount']>0): ?>
                  Min. transaksi Rp <?=number_format((int)$voucher['minimum_transaction_amount'],0,',','.')?>
                <?php else: ?>
                  <span data-i18n="voucher_card_no_minimum">Tanpa minimum transaksi</span>
                <?php endif; ?>
                <?php if($voucher['discount_type']==='percent'&&$voucher['maximum_discount_amount']!==null): ?>
                  · maks. Rp <?=number_format((int)$voucher['maximum_discount_amount'],0,',','.')?>
                <?php endif; ?>
                <?php if($voucher['valid_until']!==null): ?>
                  · <span data-i18n="voucher_card_until">s.d.</span> <?=e($voucher['valid_until'])?>
                <?php endif; ?>
              </p>
            </div>
          </div>
          <div class="landing-voucher-card-footer">
            <?php if($guestAccount!==null): ?>
              <?php if($voucherClaimed): ?>
                <div class="landing-voucher-code-details">
                  <strong class="landing-voucher-code"><?=e($voucher['code'])?></strong>
                </div>
                <span class="landing-voucher-claimed" data-i18n="voucher_card_claimed">Voucher diklaim</span>
              <?php else: ?>
                <form method="post" action="api/claim-voucher.php" data-voucher-claim>
                  <input type="hidden" name="csrf" value="<?=e(csrf())?>">
                  <input type="hidden" name="promo_code" value="<?=e($voucher['code'])?>">
                  <button type="submit" class="landing-voucher-claim" data-i18n="voucher_card_claim">Klaim voucher</button>
                </form>
              <?php endif; ?>
            <?php else: ?>
              <div class="landing-voucher-code-details">
                <strong class="landing-voucher-code"><?=e($voucher['code'])?></strong>
                <span class="landing-voucher-login-note" data-i18n="voucher_card_login_note">Salin kode, lalu masuk atau daftar untuk klaim.</span>
                <small class="landing-voucher-copy-status" role="status" aria-live="polite" data-voucher-copy-status></small>
              </div>
              <button class="landing-voucher-claim" type="button" data-voucher-copy data-voucher-code="<?=e($voucher['code'])?>" data-i18n="voucher_card_copy">COPY</button>
            <?php endif; ?>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <button class="voucher-carousel-previous" type="button" aria-label="Lihat voucher sebelumnya" data-i18n-aria="voucher_carousel_previous" aria-controls="landingVoucherTrack" data-carousel-previous disabled>‹</button>
      <button class="voucher-carousel-next" type="button" aria-label="Lihat voucher berikutnya" data-i18n-aria="voucher_carousel_next" aria-controls="landingVoucherTrack" data-carousel-next disabled>›</button>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if($promoBanners!==[]): ?>
<section class="landing-promo-banner-section" aria-label="Banner promo" data-i18n-aria="promo_banner_carousel">
  <div class="wrap">
    <div class="landing-promo-banner-carousel">
      <div class="landing-promo-banner-track" id="landingPromoBannerTrack" tabindex="0">
        <?php foreach($promoBanners as $promoBanner): ?>
          <div class="landing-promo-banner-slide" data-promo-banner-slide>
            <img class="landing-promo-banner-image" src="<?=e($promoBanner['image'])?>" alt="" loading="lazy" decoding="async" onerror="this.closest('.landing-promo-banner-slide').hidden=true;">
          </div>
        <?php endforeach; ?>
      </div>
      <button class="voucher-carousel-previous" type="button" aria-label="Lihat promo sebelumnya" data-i18n-aria="promo_banner_previous" aria-controls="landingPromoBannerTrack" data-carousel-previous disabled>‹</button>
      <button class="voucher-carousel-next" type="button" aria-label="Lihat promo berikutnya" data-i18n-aria="promo_banner_next" aria-controls="landingPromoBannerTrack" data-carousel-next disabled>›</button>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section wrap" id="rooms">
  <div class="section-heading"><div><span class="eyebrow dark" data-i18n="rooms_eyebrow">ROOM COLLECTION</span><h2><span data-i18n="rooms_title_one">Pilih</span> <em data-i18n="rooms_title_two">tipe kamar.</em></h2></div><p data-i18n="rooms_description">Temukan kamar yang sesuai untuk pengalaman menginap Anda. Pilih kartu untuk melihat detail.</p></div>
  <div class="promo-grid">
    <?php foreach($promos as $i=>$p): $fallback=$promoFallbackImages[$i%count($promoFallbackImages)]; $fallbackAlt=$promoFallbackImages[($i+1)%count($promoFallbackImages)]; $image=$p['image']?:$fallback; $roomTag=localized_content($p,'tag',$lang); $roomTitle=localized_content($p,'title',$lang); $roomDescription=localized_content($p,'description',$lang); $roomImages=array_values(array_unique(array_merge([$image],$roomImagesById[(int)$p['id']]??[],$roomGalleryImages))); ?><button type="button" class="promo-card room-card <?=$i===0?'promo-main':''?>" data-room-open data-room-tag="<?=e($roomTag)?>" data-room-title="<?=e($roomTitle)?>" data-room-description="<?=e($roomDescription)?>" data-room-image="<?=e($image)?>" data-room-images="<?=e(json_encode($roomImages,JSON_UNESCAPED_SLASHES))?>" data-room-fallback="<?=e($fallbackAlt)?>" data-i18n-aria="room_open" aria-label="<?=e($roomTitle)?>"><img src="<?=e($image)?>" alt="" onerror="if(!this.dataset.fallback){this.dataset.fallback='1';this.src='<?=e($fallbackAlt)?>';}else{this.onerror=null;this.style.display='none';}"><span class="promo-overlay"><span class="tag"><?=e($roomTag)?></span><span class="room-card-title"><?=e($roomTitle)?></span><span class="room-card-description"><?=e($roomDescription)?></span><span class="round-arrow" aria-hidden="true">↗</span></span></button><?php endforeach;?>
  </div>
</section>

<section class="service-section wrap" id="services"><div class="section-heading"><div><span class="eyebrow dark" data-i18n="services_eyebrow">MORE THAN A ROOM</span><h2><span data-i18n="services_title_one">Your stay,</span> <em data-i18n="services_title_two">your way.</em></h2></div><p data-i18n="services_description">Layanan tambahan yang bisa dipesan dengan mudah melalui tim hotel.</p></div>
 <div class="service-grid">
  <article class="service-card transport"><div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><g class="car-motion-lines"><path d="M2 23h4M0 29h5M2 35h4"/></g><g class="transport-car"><path d="M6 29h36l-3.5-11.2A4 4 0 0 0 34.7 15H13.3a4 4 0 0 0-3.8 2.8L6 29Z"/><path d="M6 29v8a3 3 0 0 0 3 3h2m26 0h2a3 3 0 0 0 3-3v-8M6 34h36M12 21h24"/><g class="transport-wheel transport-wheel-front"><circle cx="16" cy="36" r="3"/><path d="M16 34.5v3M14.5 36h3"/></g><g class="transport-wheel transport-wheel-rear"><circle cx="32" cy="36" r="3"/><path d="M32 34.5v3M30.5 36h3"/></g></g></svg></div><div><span class="tag dark-tag" data-i18n="transport_tag">TRANSPORT SERVICE</span><h3><span data-i18n="transport_title_one">Move around</span><br><span data-i18n="transport_title_two">with ease.</span></h3><p data-i18n="transport_description">Butuh airport transfer atau transportasi selama di Surabaya? Kirim permintaan perjalanan Anda.</p><button class="button button-dark" data-open="transportModal"><span data-i18n="transport_button">Order Transport</span><span>↗</span></button></div></article>
  <article class="service-card dining" id="dining"><div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><path d="M5 38h38"/><g class="cloche-food"><path d="M16 32c0-3 2-5 5-5 1-3 5-3 6 0 3 0 5 2 5 5"/></g><g class="cloche-lid"><path d="M10 31c0-9 6.3-16 14-16s14 7 14 16H10Z"/><path d="M24 15V9"/><circle cx="24" cy="8" r="2"/></g></svg></div><div><span class="tag dark-tag" data-i18n="dining_tag">RESTAURANT ORDER</span><h3><span data-i18n="dining_title_one">Something good</span><br><span data-i18n="dining_title_two">is cooking.</span></h3><p data-i18n="dining_description">Pesan makanan atau minuman dari restoran hotel untuk dinikmati selama menginap.</p><a class="button button-dark" href="restaurant.php"><span data-i18n="dining_button">Order Food & Drink</span><span>↗</span></a></div></article>
 </div>
</section>

<section class="about-section" id="about">
  <div class="wrap about-grid">
    <div class="about-copy">
      <span class="eyebrow" data-i18n="about_eyebrow">OUR GUESTS</span>
      <h2><span data-i18n="about_title_one">A place for every</span> <em data-i18n="about_title_two">journey.</em></h2>
    </div>
    <div class="visitor-stats" role="list" aria-label="Jumlah tamu berdasarkan kategori" data-i18n-aria="visitor_stats_label">
      <article class="visitor-stat-card" role="listitem">
        <span class="visitor-stat-icon"><svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="30" cy="8" r="4"/><path d="m23 17 7-3 5 5 6 1M22 18l-6 8 8 5-4 9m4-9 9 6 6 7m-17-18 8 4 4-6M9 29l7-3"/></svg></span>
        <strong data-visitor-counter data-counter-target="<?=e($visitorCounts['athlete'])?>"><?=number_format($visitorCounts['athlete'],0,',','.')?></strong>
        <span data-i18n="visitor_athlete">Athletes</span>
      </article>
      <article class="visitor-stat-card" role="listitem">
        <span class="visitor-stat-icon"><svg viewBox="0 0 48 48" aria-hidden="true"><rect x="7" y="16" width="34" height="25" rx="4"/><path d="M17 16v-5a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v5M7 25h34m-21 0v4h8v-4"/></svg></span>
        <strong data-visitor-counter data-counter-target="<?=e($visitorCounts['business'])?>"><?=number_format($visitorCounts['business'],0,',','.')?></strong>
        <span data-i18n="visitor_business">Business travelers</span>
      </article>
      <article class="visitor-stat-card" role="listitem">
        <span class="visitor-stat-icon"><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M6 41h36M10 41V20h28v21M7 20 24 8l17 12M18 27v4m12-4v4M18 36v5m12-5v5"/></svg></span>
        <strong data-visitor-counter data-counter-target="<?=e($visitorCounts['government'])?>"><?=number_format($visitorCounts['government'],0,',','.')?></strong>
        <span data-i18n="visitor_government">Government guests</span>
      </article>
      <article class="visitor-stat-card" role="listitem">
        <span class="visitor-stat-icon"><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M24 41S7 31 7 19a9 9 0 0 1 17-4 9 9 0 0 1 17 4c0 12-17 22-17 22Z"/><path d="M24 19v13m-6.5-6.5h13"/></svg></span>
        <strong data-visitor-counter data-counter-target="<?=e($visitorCounts['health'])?>"><?=number_format($visitorCounts['health'],0,',','.')?></strong>
        <span data-i18n="visitor_health">Health trips</span>
      </article>
    </div>
  </div>
</section>

<section class="section wrap gallery-category-section" id="facilities"><div class="section-heading"><div><span class="eyebrow dark" data-i18n="facilities_eyebrow">MADE FOR YOUR COMFORT</span><h2><em data-i18n="gallery_section_title">Galeri</em></h2></div><p data-i18n="facilities_description">Pilih kategori untuk melihat galeri kamar, restoran, dan layanan lainnya.</p></div>
 <div class="gallery-group-grid" role="group" aria-label="Kelompok galeri" data-i18n-aria="gallery_groups_label">
  <?php foreach($galleryGroups as $group=>$definition):?>
   <?php $panelId='galleryPhotoPanel-'.preg_replace('/[^a-z0-9_-]/i','-',(string)$group);$gridId='galleryPhotoGrid-'.preg_replace('/[^a-z0-9_-]/i','-',(string)$group);?>
   <article class="gallery-group-item" data-gallery-group-item>
    <button class="gallery-group-card" type="button" data-gallery-group-button="<?=e($group)?>" aria-controls="<?=e($panelId)?>" aria-expanded="false">
     <img class="gallery-group-cover" src="<?=e($galleryGroupCovers[$group])?>" alt="" loading="lazy">
     <span class="gallery-group-content">
      <span class="gallery-group-eyebrow" data-i18n="gallery_group_eyebrow">JELAJAHI GALERI</span>
      <strong class="gallery-group-title" data-i18n="<?=$definition['title_key']?>"><?=e($galleryGroupNames[$group][$lang])?></strong>
      <span class="gallery-group-description" data-i18n="<?=$definition['description_key']?>"></span>
      <span class="gallery-group-cta"><span data-i18n="gallery_group_cta">Lihat foto</span><span aria-hidden="true">↗</span></span>
     </span>
    </button>
    <div class="gallery-photo-panel" id="<?=e($panelId)?>" role="region" aria-labelledby="galleryPanelTitle-<?=e($group)?>" aria-live="polite" hidden>
     <div class="gallery-photo-panel-heading">
      <div class="gallery-panel-heading-copy">
       <h3 class="gallery-panel-title" id="galleryPanelTitle-<?=e($group)?>" data-i18n="<?=$definition['title_key']?>"><?=e($galleryGroupNames[$group][$lang])?></h3>
       <p class="gallery-scroll-hint" data-i18n="gallery_scroll_hint" hidden>Geser ke samping untuk melihat foto</p>
      </div>
      <div class="gallery-panel-controls">
       <button class="gallery-scroll-button" type="button" data-gallery-scroll="previous" aria-controls="<?=e($gridId)?>" aria-label="Foto sebelumnya" data-i18n-aria="gallery_previous" hidden>←</button>
       <button class="gallery-scroll-button" type="button" data-gallery-scroll="next" aria-controls="<?=e($gridId)?>" aria-label="Foto berikutnya" data-i18n-aria="gallery_next" hidden>→</button>
       <button class="gallery-panel-close" type="button" aria-label="Tutup galeri" data-i18n-aria="gallery_close">×</button>
      </div>
     </div>
     <div class="gallery-grid needs-gallery-grid" id="<?=e($gridId)?>">
      <?php foreach($galleryItems as $galleryItem):
        $category=$galleryItem['category'];
        $itemGroup=$galleryCategoryGroups[$category];
        if($itemGroup!==$group)continue;
        $categoryName=$galleryCategoryNames[$category][$lang];
        $galleryTitle=localized_content($galleryItem,'title',$lang);
        if($galleryTitle==='')$galleryTitle=$categoryName;
      ?>
       <article class="gallery-item gallery-photo-card">
        <div class="gallery-photo-image"><img src="<?=e($galleryItem['image'])?>" alt="<?=e($galleryTitle)?>" loading="lazy"></div>
        <div class="gallery-photo-meta">
         <div class="gallery-category-pill" data-i18n="<?=$galleryCategoryKeys[$category]?>"><?=e($categoryName)?></div>
         <h4 class="gallery-photo-title"><?=e($galleryTitle)?></h4>
        </div>
       </article>
      <?php endforeach;?>
     </div>
     <p class="gallery-empty-state" data-i18n="gallery_empty_group" hidden>Belum ada foto dalam kelompok ini.</p>
    </div>
   </article>
  <?php endforeach;?>
 </div>
</section>

<section class="review-section" id="reviews"><div class="wrap review-grid"><div><span class="eyebrow" data-i18n="reviews_eyebrow">GUEST STORIES</span><h2><span data-i18n="reviews_title_one">Good memories</span> <span data-i18n="reviews_title_two">travel</span> <em data-i18n="reviews_title_three">far.</em></h2><p data-i18n="reviews_description">Lihat ulasan dan pengalaman tamu melalui Google Maps.</p><a class="button" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>"><span data-i18n="reviews_button">Read Google Reviews</span><span>↗</span></a></div><div class="review-glass glass-card"><div class="google-g">G</div><div class="rating">★★★★★</div><h3 data-i18n="reviews_card_title">Guest reviews</h3><p data-i18n="reviews_card_text">Pengalaman nyata dari para tamu membantu kami terus memberikan pelayanan yang lebih baik.</p><a href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>" target="_blank" rel="noopener" class="glass-link"><span data-i18n="reviews_map_link">View on Google Maps</span><b>↗</b></a></div></div></section>

<section class="map-section wrap" id="contact"><div class="map-copy"><span class="eyebrow dark" data-i18n="contact_eyebrow">FIND YOUR WAY HERE</span><h2><span data-i18n="contact_title_one">Meet us in</span> <em data-i18n="contact_title_two">Surabaya.</em></h2><p><?=e($hotel['address'])?></p><a class="text-link" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>"><span data-i18n="contact_directions">Get directions</span><span>↗</span></a><div class="contact-lines"><a href="https://wa.me/<?=$wa?>"><span data-i18n="contact_whatsapp">WhatsApp Reservation</span> ↗</a><a href="tel:<?=$tel?>"><span data-i18n="contact_call">Call hotel</span> ↗</a><a href="mailto:<?=e($hotel['email'])?>"><span data-i18n="contact_email">Email us</span> ↗</a></div></div><div class="map-frame"><iframe title="Lokasi MAXONE Hotel Dharmahusada" data-i18n-title="map_title" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=<?=urlencode($hotel['maps_query'])?>&output=embed"></iframe><div class="map-label glass-card"><b><?=e($hotel['name'])?></b><span><?=e($hotel['city'])?></span></div></div></section>
</main>
<footer><div class="wrap footer-top"><a class="brand footer-brand" href="#home"><?php if($hotel['logo']):?><img class="brand-logo" src="<?=e($hotel['logo'])?>" alt="<?=e($hotel['name'])?>"><?php else:?><span><b>MAXONE</b><small>DHARMAHUSADA</small></span><?php endif;?></a><p><?=e($hotel['tagline'])?><br><span data-i18n="footer_message">Thank you for making us part of your journey.</span></p><a class="button" href="#booking"><span data-i18n="footer_book">Book your stay</span><span>↗</span></a></div><div class="wrap footer-bottom"><span>© <?=date('Y')?> <?=e($hotel['name'])?>. <span data-i18n="footer_rights">All rights reserved.</span></span><span data-i18n="footer_location">Official Website · Surabaya, Indonesia</span></div></footer>

<div class="modal guest-auth-modal" id="guestAuthModal" aria-hidden="true"><section class="modal-box guest-auth-dialog" id="guestAuthDialog" role="dialog" aria-modal="true" aria-label="Akun tamu" data-i18n-aria="guest_auth_dialog"><div class="guest-auth-toolbar"><button class="modal-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close">×</button></div><div class="guest-auth-content" id="guestAuthContent" aria-live="polite"><p class="guest-account-intro" role="status" data-i18n="guest_auth_loading">Memuat formulir akun...</p></div></section></div>
<div class="modal voucher-claim-modal" id="voucherClaimModal" aria-hidden="true"><section class="modal-box voucher-claim-dialog" role="dialog" aria-modal="true" aria-labelledby="voucherClaimTitle" aria-describedby="voucherClaimMessage"><button class="modal-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close">×</button><span class="eyebrow dark" data-i18n="voucher_claim_eyebrow">VOUCHER</span><h2 id="voucherClaimTitle" data-i18n="voucher_claim_success_title">Voucher berhasil diklaim!</h2><p id="voucherClaimMessage" role="status" aria-live="polite"></p><a class="button button-dark" id="voucherClaimBookLink" href="#booking" data-i18n="voucher_claim_book" hidden>Ayo pesan kamar</a></section></div>
<div class="modal" id="transportModal" aria-hidden="true"><div class="modal-box glass-light"><button class="modal-close" aria-label="Close" data-i18n-aria="modal_close">×</button><span class="eyebrow dark" data-i18n="transport_modal_eyebrow">TRANSPORT REQUEST</span><h2 data-i18n="transport_modal_title">Where to next?</h2><form id="transportForm"><label><span data-i18n="form_name">Nama</span><input name="name" required placeholder="Nama Anda" data-i18n-placeholder="placeholder_name"></label><label class="datetime-picker-field"><span data-i18n="form_datetime">Tanggal & waktu</span><input type="datetime-local" name="datetime" required></label><label><span data-i18n="form_route">Pick-up & tujuan</span><input name="route" required placeholder="Contoh: Hotel ke Bandara Juanda" data-i18n-placeholder="placeholder_route"></label><label><span data-i18n="form_pax">Jumlah penumpang</span><select name="pax"><option data-i18n="pax_one">1 orang</option><option data-i18n="pax_two">2 orang</option><option data-i18n="pax_three">3 orang</option><option data-i18n="pax_four">4 orang</option><option data-i18n="pax_five">5+ orang</option></select></label><label><span data-i18n="form_notes">Catatan</span><textarea name="notes" placeholder="Flight number / kebutuhan khusus" data-i18n-placeholder="placeholder_transport_notes"></textarea></label><button class="button button-dark" type="submit"><span data-i18n="transport_submit">Send transport request</span> ↗</button></form></div></div>
<div class="modal room-modal" id="roomModal" aria-hidden="true"><div class="room-modal-box glass-card" role="dialog" aria-modal="true" aria-labelledby="roomModalTitle" aria-describedby="roomModalDescription"><button class="modal-close room-modal-close" type="button" aria-label="Tutup detail kamar" data-i18n-aria="room_close">×</button><div class="room-modal-visual"><div class="room-modal-carousel" id="roomModalCarousel" aria-label="Foto kamar" data-i18n-aria="room_photos_label"><div class="room-modal-track" id="roomModalTrack"></div></div><span class="room-modal-image-shade"></span><div class="room-modal-photo-controls"><button class="room-photo-control" id="roomPhotoPrevious" type="button" aria-label="Foto kamar sebelumnya" data-i18n-aria="room_photo_previous">←</button><span class="room-photo-count" id="roomModalPhotoCount" aria-live="polite"></span><button class="room-photo-control" id="roomPhotoNext" type="button" aria-label="Foto kamar berikutnya" data-i18n-aria="room_photo_next">→</button></div></div><div class="room-modal-content"><span class="room-modal-eyebrow" data-i18n="room_modal_eyebrow">DETAIL TIPE KAMAR</span><span class="room-modal-tag" id="roomModalTag"></span><h2 id="roomModalTitle"></h2><span class="room-modal-facilities-label" data-i18n="booking_room_facilities">Fasilitas & informasi kamar</span><p id="roomModalDescription"></p><a class="button room-booking-link" id="roomBookingLink" href="#booking"><span data-i18n="room_booking">Tanya ketersediaan</span><span>↗</span></a><span class="room-modal-note" data-i18n="room_modal_note">Reservasi langsung melalui tim MAXONE.</span></div></div></div>
<?php if($guestAccount):?>
<div class="profile-drawer-backdrop" id="guestProfileDrawer" aria-hidden="true" hidden>
  <section class="profile-drawer" role="dialog" aria-modal="true" aria-labelledby="guestProfileDrawerTitle" tabindex="-1">
    <header class="profile-drawer-header">
      <button class="profile-drawer-back" id="guestProfileDrawerBack" type="button"><span aria-hidden="true">←</span> Kembali ke website</button>
      <h2 id="guestProfileDrawerTitle">Profil tamu</h2>
      <button class="profile-drawer-close" id="guestProfileDrawerClose" type="button" aria-label="Tutup profil">×</button>
    </header>
    <iframe class="profile-drawer-frame" id="guestProfileDrawerFrame" title="Profil tamu"></iframe>
  </section>
</div>
<?php endif;?>
<script src="assets/js/notifications.js?v=<?=filemtime(__DIR__.'/assets/js/notifications.js')?>" defer></script>
<?php if($guestAccount):?><script src="assets/js/profile-drawer.js?v=<?=filemtime(__DIR__.'/assets/js/profile-drawer.js')?>" defer></script><?php endif;?>
<script>window.HOTEL_WA = <?=json_encode($wa)?>;window.SITE_LANG=<?=json_encode($lang)?>;</script><script src="assets/app.js?v=<?=filemtime(__DIR__.'/assets/app.js')?>"></script>
</body></html>
