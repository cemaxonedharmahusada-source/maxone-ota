<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/guest-auth.php';
require_once __DIR__.'/includes/room-booking.php';
if (!defined('HB_APP')) define('HB_APP',true);
require_once __DIR__ . '/includes/payment-config-loader.php';
$bookingPaymentConfig = maxone_load_payment_config(__DIR__);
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
  $claimableVoucherSql.=" AND (p.audience<>'assigned_users' OR EXISTS (
    SELECT 1 FROM promo_voucher_assignments assignment
    WHERE assignment.promo_code_id=p.id AND assignment.guest_account_id=c.guest_account_id
  ))";
  $claimableVoucherSql.=" AND (p.audience='all_users' OR (p.audience='new_users' AND ?=1) OR c.id IS NOT NULL)";
  $claimableVoucherParams[]=$guestAccountIsNew?1:0;
}else{
  $claimableVoucherSql.=" AND p.audience='all_users'";
}
$claimableVoucherSql.=' ORDER BY p.id DESC';
$claimableVoucherQuery=$pdo->prepare($claimableVoucherSql);
$claimableVoucherQuery->execute($claimableVoucherParams);
$landingVouchers=[];
foreach($claimableVoucherQuery->fetchAll() as $claimableVoucher){
  $audience=$claimableVoucher['audience'];
  if(!in_array($audience,['new_users','all_users','assigned_users'],true)){
    throw new UnexpectedValueException('Promo voucher has an unknown audience.');
  }
  if(count($landingVouchers)<24){
    $landingVouchers[]=$claimableVoucher;
  }
}
$claimableVoucherCount=count($landingVouchers);
$supportedLanguages=['id','en','zh','th','ja'];
if(isset($_COOKIE['maxone-language'])&&is_string($_COOKIE['maxone-language'])&&in_array($_COOKIE['maxone-language'],$supportedLanguages,true)){
  $_SESSION['site_lang']=$_COOKIE['maxone-language'];
}
if(isset($_GET['lang'])&&is_string($_GET['lang'])&&in_array($_GET['lang'],$supportedLanguages,true)){$_SESSION['site_lang']=$_GET['lang'];}
$lang=$_SESSION['site_lang']??'id';
if(!is_string($lang)||!in_array($lang,$supportedLanguages,true))$lang='id';
$languageCodes=['id'=>'ID','en'=>'GB','zh'=>'CN','th'=>'TH','ja'=>'JP'];
$bookingUnavailableLabels=['id'=>'— belum tersedia online','en'=>'— not available online','zh'=>'— 暂不可在线预订','th'=>'— ยังไม่พร้อมให้จองออนไลน์','ja'=>'— オンライン予約不可'];
if($guestAccount!==null&&in_array($lang,['th','ja'],true)){
  $_SESSION['site_lang']='id';
  $lang='id';
}
$settings=$pdo->query('SELECT * FROM settings WHERE id=1')->fetch();
$restaurantLogo=trim((string)($settings['restaurant_logo']??''));
if($restaurantLogo==='')$restaurantLogo=trim((string)($settings['logo']??''));
$heroDesignerCreditEnabled = (int)($settings['hero_designer_credit_enabled'] ?? 1) === 1;
$heroTitleImage = in_array($lang, ['id', 'en', 'zh'], true)
  ? trim((string)($settings['hero_title_image_' . $lang] ?? ''))
  : '';
$heroTitleImageAlt = [
  'id' => 'Dekat kemana-mana',
  'en' => 'Close to everything',
  'zh' => '近在咫尺',
][$lang] ?? '';
$nearbyDestinationGroups=[
  ['id'=>'walking','title'=>'Jarak Berjalan Kaki','title_key'=>'nearby_walk_title','places'=>['Superindo','Bu Rudy','Gudeg Bu Har','Soto Tapak Siring','Tahu Tek Pak Jayen','SWK Dharmahusada']],
  ['id'=>'sports','title'=>'KONI & Tempat Olahraga','title_key'=>'nearby_sports_title','places'=>['Lapangan Jatim Seger','Panahan','Judo','Tenis meja','Taekwondo','Bulutangkis','Renang','Basket','Hoki','Soft ball','Panjat tebing']],
  ['id'=>'universities','title'=>'Universitas','title_key'=>'nearby_university_title','places'=>['Universitas Airlangga','Universitas Muhammadiyah','Institut Teknologi Sepuluh Nopember (ITS) (+5 menit)','Universitas Widya Mandala']],
  ['id'=>'malls','title'=>'Mall','title_key'=>'nearby_mall_title','places'=>['Grand City','WTC (+5 menit)','Delta Plaza','Tunjungan Plaza 1-6 (+7 menit)','Galaxy Mall']],
  ['id'=>'hospitals','title'=>'Rumah Sakit','title_key'=>'nearby_hospital_title','places'=>['RSUD Dr. Soetomo','Rumah Sakit Husada Utama','Rumah Sakit Waron','Rumah Sakit Airlangga (+5 menit)']],
  ['id'=>'other','title'=>'Lokasi Lain','title_key'=>'nearby_other_title','places'=>[
    'Stasiun Kereta Gubeng',
    'Balai Kota / Alun-alun',
    ['label'=>'SPBU terdekat','label_key'=>'nearby_gas_station','search'=>'SPBU near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM berbagai bank terdekat','label_key'=>'nearby_atm_all','search'=>'ATM near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM BCA terdekat','label_key'=>'nearby_atm_bca','search'=>'ATM BCA near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM Mandiri terdekat','label_key'=>'nearby_atm_mandiri','search'=>'ATM Mandiri near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM BNI terdekat','label_key'=>'nearby_atm_bni','search'=>'ATM BNI near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM BRI terdekat','label_key'=>'nearby_atm_bri','search'=>'ATM BRI near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM BTN terdekat','label_key'=>'nearby_atm_btn','search'=>'ATM BTN near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM CIMB Niaga terdekat','label_key'=>'nearby_atm_cimb','search'=>'ATM CIMB Niaga near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM BSI terdekat','label_key'=>'nearby_atm_bsi','search'=>'ATM BSI near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'ATM Bank Jatim terdekat','label_key'=>'nearby_atm_bank_jatim','search'=>'ATM Bank Jatim near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'Indomaret terdekat','label_key'=>'nearby_indomaret','search'=>'Indomaret near MAXONE Hotel Dharmahusada Surabaya'],
    ['label'=>'Alfamart terdekat','label_key'=>'nearby_alfamart','search'=>'Alfamart near MAXONE Hotel Dharmahusada Surabaya']
  ]]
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
  'about_image' => '',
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
if($settings){$hotel['name']=$settings['hotel_name'];$hotel['logo']=$settings['logo']??'';$hotel['hero_image']=$settings['hero_image']??'';$hotel['about_image']=$settings['about_image']??'';$hotel['tagline_id']=$settings['tagline']?:$hotel['tagline_id'];$hotel['tagline_en']=($settings['tagline_en']??'')?:$hotel['tagline_id'];$hotel['tagline_zh']=($settings['tagline_zh']??'')?:$hotel['tagline_id'];$hotel['city']=$settings['city'];$hotel['phone']=$settings['phone'];$hotel['landline']=$settings['landline']??$hotel['landline'];$hotel['address']=$settings['address'];$hotel['maps_query']=$settings['maps_query'];$hotel['email']=$settings['email']?:$hotel['email'];}
$directionsOrigin=trim((string)($hotel['maps_query']??''));
if($directionsOrigin==='')$directionsOrigin=trim(($hotel['name']?:'MAXONE Hotel Dharmahusada').', '.($hotel['address']?:'Surabaya'));
$heroLightImage=trim((string)($settings['hero_image']??''));
$heroDarkImage=trim((string)($settings['hero_image_dark']??''));
if($heroLightImage===''||$heroDarkImage===''){
  $sharedHeroImage=$heroLightImage!==''?$heroLightImage:$heroDarkImage;
  $heroLightImage=$sharedHeroImage;
  $heroDarkImage=$sharedHeroImage;
}
$heroHasCustomMedia=$heroLightImage!=='';
$heroHasThemeSpecificMedia=$heroLightImage!==''&&$heroDarkImage!==''&&$heroLightImage!==$heroDarkImage;
$heroMediaIsMp4=preg_match('~\.mp4(?:[?#].*)?$~i',(string)$heroLightImage)===1;
$hotel['about_image']=trim((string)$hotel['about_image'])?:$galleryGroupCovers['room'];
$hotel['tagline']=$hotel['tagline_'.$lang]??$hotel['tagline']??'';
$wa = preg_replace('/[^0-9]/', '', $hotel['phone']);
$transportWhatsappTemplates=[
  'id'=>'Halo, saya ingin bertanya tentang pemesanan transportasi hotel. Mohon informasikan ketersediaan, pilihan kendaraan, dan tarifnya.',
  'en'=>'Hello, I would like to ask about booking hotel transportation. Please share availability, vehicle options, and rates.',
  'zh'=>'您好，我想咨询预订酒店交通服务。请告知可用时间、车型和价格。'
];
$laundryWhatsappTemplates=[
 'id'=>'Halo, saya ingin bertanya tentang layanan laundry di '.$hotel['name'].'. Mohon informasikan jenis layanan, tarif, estimasi selesai, dan ketersediaan. Nama / nomor kamar: __. Jenis dan jumlah pakaian: __. Waktu penjemputan yang diinginkan: __. Catatan: __. Terima kasih.',
 'en'=>'Hello, I would like to ask about laundry service at '.$hotel['name'].'. Please share the service options, prices, estimated completion time, and availability. Name / room number: __. Type and quantity of clothing: __. Preferred pickup time: __. Notes: __. Thank you.',
 'zh'=>'您好，我想咨询 '.$hotel['name'].' 的洗衣服务。请告知服务类型、价格、预计完成时间及可用情况。姓名／房间号：__。衣物类型和数量：__。希望取件时间：__。备注：__。谢谢。',
 'th'=>'สวัสดี ขอสอบถามบริการซักรีดที่ '.$hotel['name'].' กรุณาแจ้งประเภทบริการ ราคา ระยะเวลาดำเนินการโดยประมาณ และช่วงเวลาที่ให้บริการ ชื่อ / หมายเลขห้อง: __ ประเภทและจำนวนเสื้อผ้า: __ เวลารับผ้าที่ต้องการ: __ หมายเหตุ: __ ขอบคุณ',
 'ja'=>'こんにちは、'.$hotel['name'].'のランドリーサービスについて問い合わせたいです。サービス内容、料金、仕上がり予定時間、利用可能状況を教えてください。お名前／部屋番号：__。衣類の種類と点数：__。希望する集荷時間：__。備考：__。よろしくお願いいたします。'
];
$spaWhatsappTemplates=[
 'id'=>'Halo, saya ingin bertanya tentang layanan SPA di '.$hotel['name'].'. Mohon informasikan pilihan treatment, harga, jadwal, dan ketersediaannya. Nama: __. Tanggal dan waktu: __. Jumlah tamu: __. Terima kasih.',
 'en'=>'Hello, I would like to ask about SPA services at '.$hotel['name'].'. Please share the available treatments, prices, schedule, and availability. Name: __. Preferred date and time: __. Number of guests: __. Thank you.',
 'zh'=>'您好，我想咨询 '.$hotel['name'].' 的 SPA 服务。请告知可选护理项目、价格、时间安排及可预约情况。姓名：__。日期和时间：__。人数：__。谢谢。',
 'th'=>'สวัสดี ขอสอบถามเกี่ยวกับบริการสปาที่ '.$hotel['name'].' กรุณาแจ้งรายการทรีตเมนต์ ราคา วันและเวลาทำการ และช่วงเวลาที่ยังว่าง ชื่อ: __ วันที่และเวลาที่ต้องการ: __ จำนวนผู้รับบริการ: __ ขอบคุณ',
 'ja'=>'こんにちは、'.$hotel['name'].'のスパサービスについて問い合わせたいです。利用できるトリートメント、料金、営業時間、空き状況を教えてください。お名前：__。希望日時：__。人数：__。よろしくお願いいたします。'
];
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
  <meta name="theme-color" content="#10243d">
  <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
  <meta name="description" content="<?=e($metaDescriptions[$lang]??$metaDescriptions['id'])?>">
  <title><?=e($hotel['name'])?> | <?=e($titleSuffix[$lang]??$titleSuffix['id'])?></title>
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
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/css/rooms.css?v=<?=filemtime(__DIR__.'/assets/css/rooms.css')?>"><link rel="stylesheet" href="assets/css/theme.css?v=<?=filemtime(__DIR__.'/assets/css/theme.css')?>"><link rel="stylesheet" href="assets/css/guest-account.css?v=<?=filemtime(__DIR__.'/assets/css/guest-account.css')?>"><link rel="stylesheet" href="assets/css/voucher-carousel.css?v=<?=filemtime(__DIR__.'/assets/css/voucher-carousel.css')?>"><link rel="stylesheet" href="assets/css/notifications.css?v=<?=filemtime(__DIR__.'/assets/css/notifications.css')?>"><link rel="stylesheet" href="assets/css/loading.css?v=<?=filemtime(__DIR__.'/assets/css/loading.css')?>"><link rel="stylesheet" href="assets/css/room-pending-payment.css?v=<?=filemtime(__DIR__.'/assets/css/room-pending-payment.css')?>"><link rel="stylesheet" href="assets/css/typography.css?v=<?=filemtime(__DIR__.'/assets/css/typography.css')?>">
  <link rel="stylesheet" href="assets/css/restaurant-pending-payment.css?v=<?=filemtime(__DIR__ . '/assets/css/restaurant-pending-payment.css')?>">
  <link rel="stylesheet" href="assets/css/mobile-ux.css?v=<?=filemtime(__DIR__ . '/assets/css/mobile-ux.css')?>">
  <link rel="stylesheet" href="assets/css/home-services.css?v=<?=filemtime(__DIR__ . '/assets/css/home-services.css')?>">
  <link rel="stylesheet" href="assets/css/landing-refresh.css?v=<?=filemtime(__DIR__ . '/assets/css/landing-refresh.css')?>">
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
    <div class="language-switcher" id="languageSwitcher" translate="no">
    <button class="language-trigger" id="languageToggle" type="button" aria-label="Pilih bahasa" data-i18n-aria="language_select" aria-controls="languageMenu" aria-expanded="false">
      <svg class="language-globe" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18M5.64 5.64a12 12 0 0 0 12.72 12.72M18.36 5.64A12 12 0 0 1 5.64 18.36"/></svg>
      <span id="languageCurrent"><?=e($languageCodes[$lang])?></span>
    </button>
    <div class="language-menu" id="languageMenu" role="group" aria-label="Pilih bahasa" data-i18n-aria="language_select" hidden>
      <button class="language-option" type="button" data-language="id" aria-label="Bahasa Indonesia" data-i18n-aria="language_id" aria-pressed="<?=$lang==='id'?'true':'false'?>"><img src="assets/images/flags/id.svg" alt="" aria-hidden="true"><span class="language-country-code">ID</span><span class="language-option-label" data-i18n="language_id">Bahasa Indonesia</span></button>
      <button class="language-option" type="button" data-language="en" aria-label="Bahasa Inggris" data-i18n-aria="language_en" aria-pressed="<?=$lang==='en'?'true':'false'?>"><img src="assets/images/flags/gb.svg" alt="" aria-hidden="true"><span class="language-country-code">GB</span><span class="language-option-label" data-i18n="language_en">Bahasa Inggris</span></button>
      <button class="language-option" type="button" data-language="zh" aria-label="Bahasa Mandarin" data-i18n-aria="language_zh" aria-pressed="<?=$lang==='zh'?'true':'false'?>"><img src="assets/images/flags/cn.svg" alt="" aria-hidden="true"><span class="language-country-code">CN</span><span class="language-option-label" data-i18n="language_zh">Bahasa Mandarin</span></button>
      <?php if($guestAccount===null):?>
      <button class="language-option" type="button" data-language="th" aria-label="ภาษาไทย" aria-pressed="<?=$lang==='th'?'true':'false'?>"><img src="assets/images/flags/th.svg" alt="" aria-hidden="true"><span class="language-country-code">TH</span><span class="language-option-label">ภาษาไทย</span></button>
      <button class="language-option" type="button" data-language="ja" aria-label="日本語" aria-pressed="<?=$lang==='ja'?'true':'false'?>"><img src="assets/images/flags/jp.svg" alt="" aria-hidden="true"><span class="language-country-code">JP</span><span class="language-option-label">日本語</span></button>
      <?php endif;?>
    </div>
    </div>
    <button class="theme-toggle" id="themeToggle" type="button" aria-label="Aktifkan tema gelap" data-i18n-aria="theme_enable_dark" aria-pressed="false"><span id="themeIcon" aria-hidden="true">☾</span><span id="themeLabel">Gelap</span></button>
  </div>
</header>
<?php if($guestAccount): $roomPendingInvoice=''; include __DIR__.'/includes/room-pending-payment-modal.php'; endif;?>
<?php $restaurantPendingPanelOnIndex=true; include __DIR__.'/includes/restaurant-pending-payment-panel.php'; unset($restaurantPendingPanelOnIndex);?>
<main>
<section class="hero" id="home">
  <div class="hero-bg<?=$heroHasCustomMedia ? ' hero-bg-custom' : ''?><?=$heroHasThemeSpecificMedia ? '' : ' hero-bg-theme-shared'?>">
    <?php if($heroHasThemeSpecificMedia): ?>
      <?php foreach(['light'=>$heroLightImage,'dark'=>$heroDarkImage] as $heroTheme=>$heroMedia): ?>
        <?php if(preg_match('~\.mp4(?:[?#].*)?$~i',(string)$heroMedia)===1): ?>
          <video class="hero-bg-video hero-bg-theme-media" data-hero-theme="<?=e($heroTheme)?>" src="<?=e($heroMedia)?>" muted loop playsinline preload="none" aria-hidden="true" onerror="this.closest('.hero-bg').classList.remove('hero-bg-custom');this.remove();"></video>
        <?php else: ?>
          <img class="hero-bg-theme-media" data-hero-theme="<?=e($heroTheme)?>" src="<?=e($heroMedia)?>" alt="">
        <?php endif; ?>
      <?php endforeach; ?>
    <?php elseif($heroHasCustomMedia): ?>
      <?php if($heroMediaIsMp4): ?>
        <video class="hero-bg-video" src="<?=e($heroLightImage)?>" autoplay muted loop playsinline preload="auto" aria-hidden="true" onerror="this.closest('.hero-bg').classList.remove('hero-bg-custom');this.remove();"></video>
      <?php else: ?>
        <img src="<?=e($heroLightImage)?>" alt="">
      <?php endif; ?>
    <?php endif; ?>
  </div><div class="hero-shade"></div>
  <div class="hero-content wrap">
    <?php if ($heroTitleImage !== ''): ?>
      <h1 class="hero-title-image" translate="no"><img src="<?=e($heroTitleImage)?>" alt="<?=e($heroTitleImageAlt)?>"></h1>
    <?php else: ?>
      <h1 class="hero-title-elegant" translate="no"><span data-i18n="hero_title_one">Close to</span><br><em data-i18n="hero_title_two">everything.</em></h1>
    <?php endif; ?>
  </div>
</section>

<section class="booking-section wrap" id="booking">
  <form class="booking-panel glass-light" id="bookingForm" data-guest-authenticated="<?=$guestAccount!==null?'true':'false'?>" data-guest-booking-mode="<?=$guestAccount!==null?'account':'choice'?>" data-csrf="<?=e(csrf())?>">
    <div class="booking-field booking-picker-field booking-date-field" id="bookingDateField">
      <span data-i18n="booking_select_dates">Pilih tanggal</span>
      <button class="booking-picker-toggle" type="button" id="bookingDateToggle" aria-expanded="false" aria-controls="bookingDatePopover">
        <span id="bookingDateSummary" data-i18n="booking_date_summary_empty">Pilih check-in dan check-out</span><span class="booking-guest-chevron" aria-hidden="true">⌄</span>
      </button>
      <div class="booking-picker-popover booking-date-popover" id="bookingDatePopover" hidden>
        <div class="booking-calendar" role="group" aria-label="Pilih rentang tanggal" data-i18n-aria="booking_calendar_label">
          <div class="booking-calendar-navigation">
            <button class="booking-calendar-nav-button" type="button" id="bookingCalendarPrevious" aria-label="Bulan sebelumnya" data-i18n-aria="booking_calendar_previous">‹</button>
            <div class="booking-calendar-months" id="bookingCalendarMonths">
              <section class="booking-calendar-month" aria-labelledby="bookingCalendarTitle0">
                <h3 id="bookingCalendarTitle0" aria-live="polite"></h3>
                <div class="booking-calendar-weekdays" id="bookingCalendarWeekdays0" aria-hidden="true"></div>
                <div class="booking-calendar-days" id="bookingCalendarDays0"></div>
              </section>
              <section class="booking-calendar-month" aria-labelledby="bookingCalendarTitle1">
                <h3 id="bookingCalendarTitle1" aria-live="polite"></h3>
                <div class="booking-calendar-weekdays" id="bookingCalendarWeekdays1" aria-hidden="true"></div>
                <div class="booking-calendar-days" id="bookingCalendarDays1"></div>
              </section>
            </div>
            <button class="booking-calendar-nav-button" type="button" id="bookingCalendarNext" aria-label="Bulan berikutnya" data-i18n-aria="booking_calendar_next">›</button>
          </div>
        </div>
        <p class="booking-picker-error" id="bookingDateError" role="alert" hidden></p>
        <button class="button booking-picker-save" type="button" id="bookingDateSave" data-i18n="booking_save_selection">Simpan</button>
      </div>
      <input type="hidden" id="bookingCheckinPicker" value="">
      <input type="hidden" id="bookingCheckoutPicker" value="">
      <input type="hidden" name="checkin" id="bookingCheckinValue" value="">
      <input type="hidden" name="checkout" id="bookingCheckoutValue" value="">
    </div>
    <div class="booking-field booking-picker-field booking-rooms-field" id="bookingRoomsField">
      <span id="bookingRoomsLabel" data-i18n="form_rooms">Jumlah kamar</span>
      <button class="booking-picker-toggle" type="button" id="bookingRoomsToggle" aria-labelledby="bookingRoomsLabel bookingRoomsSummary" aria-expanded="false" aria-controls="bookingRoomsPopover">
        <span id="bookingRoomsSummary">1 kamar</span><span class="booking-guest-chevron" aria-hidden="true">⌄</span>
      </button>
      <div class="booking-picker-popover booking-rooms-popover" id="bookingRoomsPopover" hidden>
        <div class="booking-room-stepper" aria-label="Pilih jumlah kamar" data-i18n-aria="booking_room_stepper_label">
          <button type="button" data-room-adjust="-1" aria-label="Kurangi jumlah kamar" data-i18n-aria="booking_decrease_rooms">−</button>
          <input type="number" id="bookingRoomsPicker" min="1" max="102" step="1" value="1" inputmode="numeric" aria-label="Jumlah kamar" data-i18n-aria="form_rooms">
          <button type="button" data-room-adjust="1" aria-label="Tambah jumlah kamar" data-i18n-aria="booking_increase_rooms">+</button>
        </div>
        <p class="booking-picker-error" id="bookingRoomsError" role="alert" hidden></p>
        <button class="button booking-picker-save" type="button" id="bookingRoomsSave" data-i18n="booking_save_selection">Simpan</button>
      </div>
      <input type="hidden" name="rooms" id="bookingRoomsValue" value="1">
    </div>
    <div class="booking-field booking-picker-field booking-guest-field" id="bookingGuestField">
      <span id="bookingGuestsLabel" data-i18n="form_guests">Jumlah tamu</span>
      <div class="booking-guest-dropdown" id="bookingGuestPicker">
        <button class="booking-picker-toggle booking-guest-toggle" type="button" id="bookingGuestSummary" aria-labelledby="bookingGuestsLabel bookingGuestSummaryText" aria-expanded="false" aria-controls="bookingGuestPopover">
          <span id="bookingGuestSummaryText"><span class="booking-guest-summary-part"><span data-i18n="booking_adults">Dewasa</span>: <strong id="bookingAdultsSummary">2</strong></span><span aria-hidden="true">·</span><span class="booking-guest-summary-part"><span data-i18n="booking_children">Anak</span>: <strong id="bookingChildrenSummary">0</strong></span></span><span class="booking-guest-chevron" aria-hidden="true">⌄</span>
        </button>
        <div class="booking-picker-popover booking-guest-popover" id="bookingGuestPopover" hidden>
          <div class="booking-guest-counter">
            <div><strong data-i18n="booking_adults">Dewasa</strong><small data-i18n="booking_adults_max">Maks. 5 dewasa</small></div>
            <div class="booking-guest-stepper">
              <button type="button" data-guest-adjust="adults" data-step="-1" aria-label="Kurangi dewasa" data-i18n-aria="booking_decrease_adults">−</button>
              <output id="bookingAdultsCount" aria-live="polite">2</output>
              <button type="button" data-guest-adjust="adults" data-step="1" aria-label="Tambah dewasa" data-i18n-aria="booking_increase_adults">+</button>
            </div>
          </div>
          <div class="booking-guest-counter">
            <div><strong data-i18n="booking_children">Anak</strong><small data-i18n="booking_children_max">Maks. 5 anak</small></div>
            <div class="booking-guest-stepper">
              <button type="button" data-guest-adjust="children" data-step="-1" aria-label="Kurangi anak" data-i18n-aria="booking_decrease_children">−</button>
              <output id="bookingChildrenCount" aria-live="polite">0</output>
              <button type="button" data-guest-adjust="children" data-step="1" aria-label="Tambah anak" data-i18n-aria="booking_increase_children">+</button>
            </div>
          </div>
          <button class="button booking-picker-save" type="button" id="bookingGuestsSave" data-i18n="booking_save_selection">Simpan</button>
        </div>
      </div>
      <input type="hidden" name="adults" value="2">
      <input type="hidden" name="children" value="0">
      <input type="hidden" name="guests" value="2">
    </div>
    <button class="button booking-sticky-compact" type="button" aria-label="Buka formulir reservasi" data-i18n-aria="booking_open_form"><span data-i18n="book_stay">Pesan kamar</span><span aria-hidden="true">↗</span></button>
    <button class="button booking-submit" type="submit" data-i18n="booking_submit">Cek Ketersediaan</button>
  </form>
  <div class="booking-sticky-spacer" aria-hidden="true" hidden></div>
  <div class="booking-integration-result" id="bookingIntegrationResult" hidden>
    <div class="booking-results-toolbar">
      <div class="booking-results-heading">
        <span class="booking-results-eyebrow" data-i18n="booking_results_eyebrow">HASIL KETERSEDIAAN</span>
        <div class="booking-results-title-row">
          <h2 data-i18n="booking_results_title">Pilih kamar yang tersedia</h2>
          <span class="booking-results-count" id="bookingResultsCount" hidden></span>
        </div>
        <p data-i18n="booking_results_description">Bandingkan harga Room Only dan With Breakfast sebelum memilih.</p>
      </div>
      <div class="booking-results-controls">
        <div class="booking-results-layout" role="group" aria-label="Tampilan hasil kamar" data-i18n-aria="booking_results_layout">
          <button type="button" data-booking-layout="vertical" class="is-active" aria-label="Tampilan daftar" aria-pressed="true" data-i18n-aria="booking_layout_vertical_aria" title="Daftar">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="6" r="1"></circle><circle cx="5" cy="12" r="1"></circle><circle cx="5" cy="18" r="1"></circle><path d="M9 6h11M9 12h11M9 18h11"></path></svg>
          </button>
          <button type="button" data-booking-layout="horizontal" aria-label="Tampilan grid" aria-pressed="false" data-i18n-aria="booking_layout_horizontal_aria" title="Grid">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="4" y="4" width="7" height="7" rx="1"></rect><rect x="13" y="4" width="7" height="7" rx="1"></rect><rect x="4" y="13" width="7" height="7" rx="1"></rect><rect x="13" y="13" width="7" height="7" rx="1"></rect></svg>
          </button>
        </div>
        <select class="booking-results-sort" id="bookingRoomSort" aria-label="Urutkan kamar" data-i18n-aria="booking_results_sort">
          <option value="recommended" data-i18n="booking_sort_recommended">Urutkan: Rekomendasi</option>
          <option value="price-low" data-i18n="booking_sort_price_low">Harga terendah</option>
          <option value="price-high" data-i18n="booking_sort_price_high">Harga tertinggi</option>
        </select>
      </div>
    </div>
    <p id="bookingAvailabilityStatus" role="status" aria-live="polite" tabindex="-1"></p>
    <div class="booking-room-results" id="bookingRoomResults" role="list" aria-label="Tipe kamar tersedia" data-i18n-aria="booking_room_results" data-room-gallery="<?=e(json_encode($roomGalleryImages,JSON_UNESCAPED_SLASHES))?>" data-room-fallback="<?=e($promoFallbackImages[0])?>" hidden></div>
    <dialog class="booking-selection-details booking-checkout-dialog" id="bookingSelectionDetails" aria-labelledby="bookingCheckoutDialogTitle" translate="no" hidden>
      <header class="booking-checkout-dialog-header">
        <h2 id="bookingCheckoutDialogTitle" data-i18n="booking_checkout_dialog_title">Ringkasan & konfirmasi reservasi</h2>
        <button class="booking-checkout-dialog-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close" data-booking-checkout-close>×</button>
      </header>
      <ol class="booking-checkout-progress" id="bookingCheckoutProgress" aria-label="Tahapan reservasi" data-i18n-aria="checkout_progress">
        <li class="is-complete" data-checkout-step="1"><span class="booking-checkout-step-number" aria-hidden="true">1</span><span data-i18n="checkout_progress_room">Pilih kamar</span></li>
        <li class="is-current" aria-current="step" data-checkout-step="2"><span class="booking-checkout-step-number" aria-hidden="true">2</span><span data-i18n="checkout_progress_guest">Data tamu</span></li>
        <li data-checkout-step="3"><span class="booking-checkout-step-number" aria-hidden="true">3</span><span data-i18n="checkout_progress_confirm">Konfirmasi</span></li>
      </ol>
      <div class="booking-checkout-grid" id="bookingCheckoutGrid" data-checkout-stage="2">
        <div class="booking-checkout-main">
          <section class="booking-checkout-guest" id="bookingCheckoutGuestSection" aria-labelledby="bookingCheckoutGuestTitle">
            <div class="booking-checkout-section-heading">
              <h3 id="bookingCheckoutGuestTitle" data-i18n="checkout_guest_title">Informasi tamu</h3>
              <span class="booking-checkout-badge" id="bookingCheckoutGuestBadge" data-i18n="<?=$guestAccount!==null?'checkout_account_badge':'checkout_guest_booking_badge'?>"><?=$guestAccount!==null?'Akun tamu':'Reservasi tanpa akun'?></span>
            </div>
            <div class="booking-checkout-guest-fields">
              <label class="booking-checkout-field"><span data-i18n="checkout_guest_name">Nama lengkap</span><input id="bookingCheckoutGuestName" type="text" maxlength="160" autocomplete="name" readonly value="<?=e((string)($guestAccount['full_name'] ?? ''))?>" placeholder="<?=$guestAccount!==null?'Masuk untuk memuat data akun':'Isi nama lengkap'?>" data-i18n-placeholder="<?=$guestAccount!==null?'checkout_guest_signin_placeholder':'checkout_guest_name_placeholder'?>" class="<?=!empty($guestAccount['full_name'])?'is-valid':'is-missing'?>"></label>
              <label class="booking-checkout-field"><span data-i18n="checkout_guest_email">Email</span><input id="bookingCheckoutGuestEmail" type="email" maxlength="254" autocomplete="email" readonly value="<?=e((string)($guestAccount['email'] ?? ''))?>" placeholder="<?=$guestAccount!==null?'Masuk untuk memuat data akun':'Email untuk bukti reservasi'?>" data-i18n-placeholder="<?=$guestAccount!==null?'checkout_guest_signin_placeholder':'checkout_guest_email_placeholder'?>" class="<?=!empty($guestAccount['email'])?'is-valid':'is-missing'?>"></label>
              <label class="booking-checkout-field"><span data-i18n="checkout_guest_phone">Nomor telepon</span><input id="bookingCheckoutGuestPhone" type="tel" maxlength="40" autocomplete="tel" readonly value="<?=e((string)($guestAccount['phone'] ?? ''))?>" placeholder="<?=$guestAccount!==null?'Masuk untuk memuat data akun':'Nomor telepon aktif'?>" data-i18n-placeholder="<?=$guestAccount!==null?'checkout_guest_signin_placeholder':'checkout_guest_phone_placeholder'?>" class="<?=!empty($guestAccount['phone'])?'is-valid':'is-missing'?>"></label>
            </div>
            <?php if($guestAccount!==null):?>
              <a class="booking-checkout-profile-link" href="guest-profile.php" data-profile-drawer-trigger aria-controls="guestProfileDrawer" data-i18n="checkout_edit_profile">Ubah informasi akun</a>
            <?php else:?>
              <p class="booking-checkout-signin-note" id="bookingCheckoutSigninNote"><span data-i18n="checkout_guest_signin_note">Masuk ke akun tamu untuk mendapatkan akses voucher dan diskon khusus.</span> <a href="guest-login.php" data-i18n="checkout_signin">Masuk</a></p>
            <?php endif;?>
          </section>
          <section class="booking-guest-details" id="bookingGuestDetails" aria-labelledby="bookingGuestDetailsTitle" hidden>
            <h3 id="bookingGuestDetailsTitle" data-i18n="booking_guest_details_title">Permintaan tamu</h3>
            <label for="bookingSpecialRequests" data-i18n="booking_special_requests_label">Permintaan Khusus (opsional)</label>
            <textarea id="bookingSpecialRequests" name="special_requests" maxlength="500" rows="3" placeholder="Contoh: kamar berdekatan atau kebutuhan khusus lainnya" data-i18n-placeholder="booking_special_requests_placeholder"></textarea>
            <small class="booking-special-requests-count" id="bookingSpecialRequestsCount" aria-live="polite">0/500</small>
          </section>
          <section class="booking-pickup-addon" id="bookingPickupAddon" aria-labelledby="bookingPickupAddonTitle" hidden>
            <div class="booking-pickup-addon-heading">
              <div>
                <span class="booking-results-eyebrow" data-i18n="booking_pickup_addon_eyebrow">OPSIONAL</span>
                <h3 id="bookingPickupAddonTitle" data-i18n="booking_transport_addon_heading">Add-on penjemputan (Surabaya)</h3>
                <p data-i18n="booking_transport_addon_description">Penjemputan satu arah ke hotel di area Surabaya.</p>
              </div>
            </div>
            <label class="booking-pickup-addon-choice">
              <input id="bookingPickupAddonToggle" type="checkbox">
              <span data-i18n="booking_transport_addon">Penjemputan satu arah ke hotel</span>
            </label>
            <button class="booking-pickup-addon-edit" id="bookingPickupAddonEdit" type="button" hidden data-i18n="booking_pickup_edit_details">Atur detail penjemputan</button>
            <p class="booking-pickup-addon-status" id="bookingPickupAddonStatus" role="status" aria-live="polite" hidden></p>
          </section>
          <section class="booking-pickup-addon booking-special-greetings" id="bookingSpecialGreetings" aria-labelledby="bookingSpecialGreetingsTitle" hidden>
            <div class="booking-pickup-addon-heading">
              <div>
                <span class="booking-results-eyebrow" data-i18n="booking_pickup_addon_eyebrow">OPSIONAL</span>
                <h3 id="bookingSpecialGreetingsTitle" data-i18n="booking_special_greetings_heading">Special Greetings</h3>
                <p data-i18n="booking_special_greetings_description">Pilih satu atau beberapa kejutan untuk kamar. Harga dihitung per kamar untuk masa menginap, bukan per malam.</p>
              </div>
            </div>
            <button class="booking-pickup-addon-edit booking-special-greetings-toggle" id="bookingSpecialGreetingsToggle" type="button" aria-expanded="false" aria-controls="bookingSpecialGreetingsChoices">
              <span data-i18n="booking_special_greetings_choose">Lihat pilihan greetings</span><span aria-hidden="true">⌄</span>
            </button>
            <div class="booking-special-greetings-choices" id="bookingSpecialGreetingsChoices" hidden></div>
          </section>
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
              <strong class="booking-claimed-vouchers-heading" data-i18n="booking_vouchers_available">Voucher yang sudah diklaim · klik untuk gunakan</strong>
              <p class="booking-claimed-vouchers-status" id="bookingClaimedVoucherStatus" role="status" aria-live="polite" hidden></p>
              <div class="landing-voucher-carousel booking-claimed-voucher-carousel">
                <button class="voucher-carousel-previous" type="button" aria-label="Voucher sebelumnya" data-i18n-aria="voucher_carousel_previous" aria-controls="bookingClaimedVoucherTrack" data-carousel-previous hidden>‹</button>
                <div class="landing-voucher-track booking-claimed-voucher-track" id="bookingClaimedVoucherTrack" tabindex="0" aria-label="Voucher aktif di akun Anda" data-i18n-aria="booking_vouchers_available"></div>
                <button class="voucher-carousel-next" type="button" aria-label="Voucher berikutnya" data-i18n-aria="voucher_carousel_next" aria-controls="bookingClaimedVoucherTrack" data-carousel-next hidden>›</button>
              </div>
            </div>
            <p class="booking-claimed-vouchers-signin" id="bookingClaimedVoucherSignin"<?=$guestAccount===null?'':' hidden'?>>
              <span data-i18n="booking_vouchers_signin">Masuk untuk melihat voucher yang sudah diklaim.</span>
              <a href="guest-login.php"<?=$guestAccount===null?$guestAuthTriggerAttributes:''?> data-i18n="booking_vouchers_signin_link">Masuk</a>
            </p>
            <small id="bookingPromoStatus" role="status" aria-live="polite"></small>
            <small class="booking-promo-addon-notice" id="bookingPromoAddonNotice" role="status" aria-live="polite" data-i18n="booking_promo_addon_notice" hidden>Promo hanya berlaku untuk harga kamar. Biaya penjemputan satu arah tidak mendapat diskon.</small>
          </div>
          <section class="booking-confirmation-details" id="bookingConfirmationPanel" data-confirmation-only aria-labelledby="bookingConfirmationTitle" hidden>
            <h3 id="bookingConfirmationTitle" data-i18n="checkout_confirmation_title">Konfirmasi reservasi</h3>
            <dl id="bookingConfirmationDetails"></dl>
          </section>
        </div>
        <aside class="booking-quote" id="bookingQuote" aria-labelledby="bookingSummaryTitle" hidden>
          <div class="booking-checkout-section-heading"><h3 id="bookingSummaryTitle" data-i18n="checkout_summary_title">Ringkasan kamar</h3></div>
          <img class="booking-summary-image" id="bookingSummaryImage" src="" alt="" loading="lazy">
          <h4 id="bookingSummaryRoomName"></h4>
          <div class="booking-summary-dates">
            <div><span data-i18n="checkout_checkin">Check-in</span><strong id="bookingSummaryCheckin">—</strong></div>
            <div><span data-i18n="checkout_checkout">Check-out</span><strong id="bookingSummaryCheckout">—</strong></div>
          </div>
          <small class="booking-summary-meta" id="bookingQuoteDetails"></small>
          <ul class="booking-quote-breakdown" id="bookingQuoteBreakdown"></ul>
          <div class="booking-summary-total">
            <span data-i18n="booking_quote_label">Total pembayaran</span>
            <del class="booking-quote-original-amount" id="bookingQuoteOriginalAmount" hidden></del>
            <strong id="bookingQuoteAmount"></strong>
          </div>
          <div class="booking-payment-confirmation" data-confirmation-only>
            <p class="booking-confirmation-countdown" id="bookingConfirmationCountdown" role="timer" aria-live="off"></p>
            <p class="booking-confirmation-hold-status" id="bookingConfirmationHoldStatus" role="status" aria-live="polite" hidden></p>
            <p class="booking-checkout-security" id="bookingCheckoutSecurity" data-i18n="<?=$bookingPaymentMode==='simulation'?'checkout_security_simulation':'checkout_security_doku'?>"><?=$bookingPaymentMode==='simulation'?'Mode simulasi lokal: tidak ada pembayaran nyata.':'Secure payment with DOKU. Anda akan melanjutkan ke halaman pembayaran resmi DOKU.'?></p>
            <div class="booking-payment-agreement-wrap">
              <label class="booking-payment-agreement">
                <input id="bookingPaymentAgreement" type="checkbox">
                <span data-i18n="checkout_payment_agreement">Saya menyatakan berusia di atas 18 tahun dan menyetujui Syarat &amp; Ketentuan Pemesanan Kamar.</span>
              </label>
              <button class="booking-agreement-open" type="button" data-booking-agreement-open data-i18n="checkout_payment_agreement_read">Baca Syarat &amp; Ketentuan</button>
            </div>
          </div>
          <button class="button booking-confirmation-continue" id="bookingContinueToConfirmation" type="button" data-i18n="checkout_continue">Lanjut ke konfirmasi</button>
          <button class="button button-dark booking-payment-submit" id="bookingPaymentSubmit" data-confirmation-only type="button" disabled hidden aria-describedby="bookingCheckoutStatus">
            <span class="booking-payment-submit-label" data-i18n="booking_pay">Pay to book</span>
            <span class="booking-payment-spinner" aria-hidden="true" hidden></span>
            <span class="booking-payment-submit-arrow" aria-hidden="true">→</span>
          </button>
          <p class="booking-checkout-status" id="bookingCheckoutStatus" role="status" aria-live="polite" hidden></p>
        </aside>
      </div>
    </dialog>
  </div>
  <div class="booking-pickup-dropdown" id="bookingPickupDetails" role="region" aria-labelledby="bookingPickupDetailsTitle" hidden>
    <form class="booking-pickup-form" id="bookingPickupForm">
      <h2 id="bookingPickupDetailsTitle" data-i18n="booking_pickup_dialog_title">Detail penjemputan ke hotel</h2>
      <p class="booking-pickup-note" data-i18n="booking_pickup_dialog_note">Layanan hanya penjemputan ke hotel di wilayah Surabaya. Pengantaran kembali tidak termasuk. Tanggal penjemputan mengikuti tanggal check-in.</p>
      <fieldset class="booking-pickup-vehicle-picker">
        <legend data-i18n="booking_pickup_vehicle_label">Pilih kendaraan</legend>
        <div class="booking-pickup-vehicle-options">
          <label class="booking-pickup-vehicle-option">
            <input type="radio" name="transport_vehicle" value="avanza" required>
            <span class="booking-pickup-vehicle-copy">
              <span class="booking-pickup-vehicle-title">
                <svg class="booking-pickup-vehicle-logo" viewBox="0 0 64 40" aria-hidden="true" focusable="false"><path d="M8 25h4l4-11c1-3 3-4 6-4h18c3 0 5 1 7 4l5 8h4c2 0 3 2 3 4v5h-5a7 7 0 0 0-14 0H25a7 7 0 0 0-14 0H7v-8c0-1 0-2 1-3Zm11-1h30l-4-7c-1-2-2-2-4-2H23c-2 0-3 1-4 3l-2 6Z"/><circle cx="18" cy="31" r="4"/><circle cx="47" cy="31" r="4"/></svg>
                <strong>Avanza</strong>
              </span>
              <small data-i18n="booking_pickup_avanza_capacities">4 orang + koper / 6 orang tanpa koper</small>
              <em>Rp <span id="bookingPickupAvanzaPrice">200.000</span> <small data-i18n="booking_pickup_per_booking">per booking satu arah</small></em>
            </span>
          </label>
          <label class="booking-pickup-vehicle-option">
            <input type="radio" name="transport_vehicle" value="hiace" required>
            <span class="booking-pickup-vehicle-copy">
              <span class="booking-pickup-vehicle-title">
                <svg class="booking-pickup-vehicle-logo" viewBox="0 0 64 40" aria-hidden="true" focusable="false"><path d="M7 8h37c3 0 5 2 6 5l4 10h4c2 0 3 2 3 4v5h-5a7 7 0 0 0-14 0H24a7 7 0 0 0-14 0H6V10c0-1 0-2 1-2Zm4 4v10h37l-3-8c0-1-1-2-3-2H11Z"/><circle cx="17" cy="32" r="4"/><circle cx="49" cy="32" r="4"/></svg>
                <strong>Hiace</strong>
              </span>
              <small data-i18n="booking_pickup_hiace_capacities">13 orang + koper / 16 orang tanpa koper</small>
              <em>Rp <span id="bookingPickupHiacePrice">500.000</span> <small data-i18n="booking_pickup_per_booking">per booking satu arah</small></em>
            </span>
          </label>
        </div>
      </fieldset>
      <small id="bookingPickupVehicleStatus" class="booking-pickup-vehicle-status" role="status" aria-live="polite"></small>
      <label for="bookingPickupName" data-i18n="booking_pickup_name">Nama</label>
      <input id="bookingPickupName" name="transport_pickup_name" type="text" maxlength="160" autocomplete="name" required>
      <label for="bookingPickupWhatsapp" data-i18n="booking_pickup_whatsapp">Nomor WhatsApp</label>
      <div class="booking-pickup-whatsapp-field">
        <select id="bookingPickupWhatsappCountryCode" name="transport_pickup_country_code" aria-label="Kode negara" data-i18n-aria="booking_pickup_country_code" autocomplete="tel-country-code" required>
          <option value="+62">Indonesia (+62)</option>
          <option value="+60">Malaysia (+60)</option>
          <option value="+65">Singapore (+65)</option>
          <option value="+66">Thailand (+66)</option>
          <option value="+63">Philippines (+63)</option>
          <option value="+84">Vietnam (+84)</option>
          <option value="+673">Brunei (+673)</option>
          <option value="+855">Cambodia (+855)</option>
          <option value="+856">Laos (+856)</option>
          <option value="+95">Myanmar (+95)</option>
          <option value="+86">China (+86)</option>
          <option value="+852">Hong Kong (+852)</option>
          <option value="+886">Taiwan (+886)</option>
          <option value="+81">Japan (+81)</option>
          <option value="+82">South Korea (+82)</option>
          <option value="+91">India (+91)</option>
          <option value="+61">Australia (+61)</option>
          <option value="+64">New Zealand (+64)</option>
          <option value="+1">United States / Canada (+1)</option>
          <option value="+44">United Kingdom (+44)</option>
          <option value="+971">United Arab Emirates (+971)</option>
          <option value="+966">Saudi Arabia (+966)</option>
          <option value="+49">Germany (+49)</option>
          <option value="+33">France (+33)</option>
          <option value="+31">Netherlands (+31)</option>
          <option value="+39">Italy (+39)</option>
          <option value="+34">Spain (+34)</option>
          <option value="+41">Switzerland (+41)</option>
          <option value="+27">South Africa (+27)</option>
          <option value="+7">Russia / Kazakhstan (+7)</option>
        </select>
        <input id="bookingPickupWhatsapp" name="transport_pickup_whatsapp" type="tel" inputmode="tel" maxlength="24" autocomplete="tel-national" placeholder="81234567890" data-i18n-placeholder="booking_pickup_whatsapp_placeholder" required>
      </div>
      <small class="booking-pickup-whatsapp-help" data-i18n="booking_pickup_whatsapp_help">Masukkan nomor tanpa kode negara, contoh: 81234567890.</small>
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
  </div>
</section>

<?php if($claimableVoucherCount>0):?>
<section class="landing-vouchers-section" aria-labelledby="landingVouchersTitle">
  <div class="wrap">
    <div class="landing-voucher-carousel">
      <div class="landing-vouchers-heading">
        <div>
          <h2 id="landingVouchersTitle" data-i18n="voucher_carousel_title">Voucher spesial untuk reservasi</h2>
          <p data-i18n="voucher_carousel_description">Klaim voucher di sini, lalu gunakan saat reservasi. Voucher tersimpan di akun Anda.</p>
        </div>
      </div>
      <div class="landing-voucher-content">
        <div class="landing-vouchers-controls">
          <button class="voucher-carousel-previous" type="button" aria-label="Lihat voucher sebelumnya" data-i18n-aria="voucher_carousel_previous" aria-controls="landingVoucherTrack" data-carousel-previous disabled>‹</button>
          <button class="voucher-carousel-next" type="button" aria-label="Lihat voucher berikutnya" data-i18n-aria="voucher_carousel_next" aria-controls="landingVoucherTrack" data-carousel-next disabled>›</button>
        </div>
        <div class="landing-voucher-track" id="landingVoucherTrack" tabindex="0" aria-label="Voucher yang dapat diklaim" data-i18n-aria="voucher_carousel_label">
          <?php foreach($landingVouchers as $voucher):
            $voucherDiscount=$voucher['discount_type']==='percent'
              ?(int)$voucher['discount_value'].'%'
              :'Rp '.number_format((int)$voucher['discount_value'],0,',','.');
            $voucherClaimed=$guestAccount!==null&&$voucher['claim_id']!==null;
          ?>
          <article class="landing-voucher-card<?=$voucherClaimed?' is-claimed':''?><?=$voucher['audience']==='new_users'?' landing-voucher-card-new-user':''?>">
            <?php if($voucher['audience']==='new_users'): ?>
              <span class="landing-voucher-category" data-i18n="voucher_new_user_badge">Khusus pengguna baru</span>
            <?php endif; ?>
            <div class="landing-voucher-card-main">
              <span class="landing-voucher-icon<?=$voucher['discount_type']==='percent'?'':' landing-voucher-icon-fixed'?>" aria-hidden="true"><?=$voucher['discount_type']==='percent'?'%':'Rp'?></span>
              <div>
                <h3><span data-i18n="voucher_card_discount">Diskon</span> <?=$voucherDiscount?></h3>
                <p class="landing-voucher-purpose" data-i18n="voucher_card_booking">untuk reservasi kamar</p>
              </div>
            </div>
            <p class="landing-voucher-card-terms">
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
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if($promoBanners!==[]): ?>
<section class="landing-promo-banner-section<?=$claimableVoucherCount===0?' landing-promo-banner-section--after-empty-vouchers':''?>" aria-label="Banner promo" data-i18n-aria="promo_banner_carousel">
  <div class="wrap">
    <div class="landing-promo-banner-carousel">
      <div class="landing-promo-banner-track" id="landingPromoBannerTrack" tabindex="0">
        <?php foreach($promoBanners as $promoBanner): ?>
          <div class="landing-promo-banner-slide" data-promo-banner-slide>
            <?php if(preg_match('~\.mp4(?:[?#].*)?$~i',(string)$promoBanner['image'])):?>
              <video class="landing-promo-banner-image" src="<?=e($promoBanner['image'])?>" autoplay muted loop playsinline preload="metadata" aria-hidden="true" onerror="this.closest('.landing-promo-banner-slide').hidden=true;"></video>
            <?php else:?>
              <img class="landing-promo-banner-image" src="<?=e($promoBanner['image'])?>" alt="" loading="lazy" decoding="async" onerror="this.closest('.landing-promo-banner-slide').hidden=true;">
            <?php endif;?>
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
  <div class="section-heading"><div><span class="eyebrow dark" data-i18n="rooms_eyebrow">PILIHAN KAMAR</span><h2><span data-i18n="rooms_title_one">Pilih</span><em data-i18n="rooms_title_two"> tipe kamar.</em></h2></div></div>
  <div class="promo-grid">
    <?php foreach($promos as $i=>$p):
      $fallback=$promoFallbackImages[$i%count($promoFallbackImages)];
      $fallbackAlt=$promoFallbackImages[($i+1)%count($promoFallbackImages)];
      $image=$p['image']?:$fallback;
      $roomTag=localized_content($p,'tag',$lang);
      $roomTitle=localized_content($p,'title',$lang);
      $roomDescription=localized_content($p,'description',$lang);
      $roomImages=array_values(array_unique(array_merge([$image],$roomImagesById[(int)$p['id']]??[],$roomGalleryImages)));
      $roomAmenities=json_decode((string)($p['amenities_json']??'[]'),true);
      if(!is_array($roomAmenities))$roomAmenities=[];
      $roomAmenities=array_values(array_filter($roomAmenities,static fn($amenity):bool=>is_string($amenity)));
    ?>
      <button type="button" class="promo-card room-card <?=$i===0?'promo-main':''?>" data-room-open data-room-tag="<?=e($roomTag)?>" data-room-title="<?=e($roomTitle)?>" data-room-description="<?=e($roomDescription)?>" data-room-price="<?=e((string)($p['price_per_night']??0))?>" data-room-max-adults="<?=e((string)($p['max_adults']??6))?>" data-room-amenities="<?=e(json_encode($roomAmenities,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE))?>" data-room-image="<?=e($image)?>" data-room-images="<?=e(json_encode($roomImages,JSON_UNESCAPED_SLASHES))?>" data-room-fallback="<?=e($fallbackAlt)?>" data-i18n-aria="room_open" aria-label="<?=e($roomTitle)?>">
        <img src="<?=e($image)?>" alt="" onerror="if(!this.dataset.fallback){this.dataset.fallback='1';this.src='<?=e($fallbackAlt)?>';}else{this.onerror=null;this.style.display='none';}">
        <span class="promo-overlay"><span class="tag"><?=e($roomTag)?></span><span class="room-card-title"><?=e($roomTitle)?></span><span class="room-card-description"><?=e($roomDescription)?></span><span class="round-arrow" aria-hidden="true">↗</span></span>
      </button>
    <?php endforeach;?>
  </div>
</section>

<section class="service-section wrap" id="services"><div class="section-heading"><div><span class="eyebrow dark" data-i18n="services_eyebrow">LAYANAN HOTEL</span><h2><span data-i18n="services_title_one">LAYANAN</span><em data-i18n="services_title_two"> KAMI</em></h2></div></div>
 <div class="service-grid">
  <article class="service-card dining" id="dining">
   <div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><path d="M5 38h38"/><g class="cloche-food"><path d="M16 32c0-3 2-5 5-5 1-3 5-3 6 0 3 0 5 2 5 5"/></g><g class="cloche-lid"><path d="M10 31c0-9 6.3-16 14-16s14 7 14 16H10Z"/><path d="M24 15V9"/><circle cx="24" cy="8" r="2"/></g></svg></div>
   <div>
    <span class="tag dark-tag" data-i18n="dining_tag">RESTAURANT ORDER</span>
    <?php if($restaurantLogo!==''): ?>
     <h3 class="dining-brand-heading"><img class="dining-brand-logo" src="<?=e($restaurantLogo)?>" alt="Logo restoran MAXONE Hotel Dharmahusada"></h3>
    <?php else: ?>
     <h3><span data-i18n="dining_title_one">Menu restoran</span><br><span data-i18n="dining_title_two">hotel</span></h3>
    <?php endif; ?>
    <p data-i18n="dining_description">Pesan makanan dan minuman dari restoran hotel selama menginap.</p>
    <a class="button button-dark" href="restaurant.php"><span data-i18n="dining_button">Order Food & Drink</span><span>↗</span></a>
   </div>
  </article>
  <article class="service-card transport">
    <div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><g class="car-motion-lines"><path d="M2 23h4M0 29h5M2 35h4"/></g><g class="transport-car"><path d="M6 29h36l-3.5-11.2A4 4 0 0 0 34.7 15H13.3a4 4 0 0 0-3.8 2.8L6 29Z"/><path d="M6 29v8a3 3 0 0 0 3 3h2m26 0h2a3 3 0 0 0 3-3v-8M6 34h36M12 21h24"/><g class="transport-wheel transport-wheel-front"><circle cx="16" cy="36" r="3"/><path d="M16 34.5v3M14.5 36h3"/></g><g class="transport-wheel transport-wheel-rear"><circle cx="32" cy="36" r="3"/><path d="M32 34.5v3M30.5 36h3"/></g></g></svg></div>
    <div>
      <span class="tag dark-tag" data-i18n="transport_tag">LAYANAN TRANSPORTASI</span>
      <p data-i18n="transport_description">Perlu antar-jemput bandara atau transportasi di Surabaya? Hubungi kami untuk informasi dan pemesanan.</p>
      <a class="button button-dark" href="https://wa.me/<?=$wa?>?text=<?=rawurlencode($transportWhatsappTemplates[$lang]??$transportWhatsappTemplates['id'])?>" target="_blank" rel="noopener"><span data-i18n="transport_button">Pesan Transportasi</span><span>↗</span></a>
    </div>
  </article>
  <article class="service-card laundry">
    <div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><g class="laundry-machine"><rect x="8" y="5" width="32" height="38" rx="4"/><path d="M8 15h32M14 10h.01M19 10h.01"/><g class="laundry-drum"><circle cx="24" cy="29" r="10"/><path d="M18.5 31c2-4 4-5 5.5-3s3.5 2 5.5-1"/></g><g class="laundry-bubbles"><circle cx="41" cy="23" r="1.5"/><circle cx="44" cy="18" r="1"/><circle cx="43" cy="29" r="1.2"/></g></g></svg></div>
    <div>
      <span class="tag dark-tag" data-i18n="laundry_tag">LAUNDRY SERVICE</span>
      <p data-i18n="laundry_description">Nikmati layanan laundry hotel yang praktis selama menginap.</p>
      <a class="button button-dark" href="https://wa.me/<?=$wa?>?text=<?=rawurlencode($laundryWhatsappTemplates[$lang]??$laundryWhatsappTemplates['id'])?>" target="_blank" rel="noopener"><span data-i18n="laundry_button">Ask about laundry</span><span>↗</span></a>
    </div>
  </article>
  <article class="service-card spa">
    <div class="service-art"><svg class="service-icon" viewBox="0 0 48 48" aria-hidden="true"><path d="M24 38c-8 0-14-5-14-12 6 0 11 2 14 7 3-5 8-7 14-7 0 7-6 12-14 12Z"/><path d="M24 33c-6-5-8-11-3-18 2-3 3-6 3-8 0 2 1 5 3 8 5 7 3 13-3 18Z"/><path d="M16 30c-4-5-5-9-1-13M32 30c4-5 5-9 1-13"/></svg></div>
    <div>
      <span class="tag dark-tag" data-i18n="spa_tag">LAYANAN SPA</span>
      <p data-i18n="spa_description">Tanyakan pilihan treatment, harga, jadwal, dan ketersediaan layanan SPA kami.</p>
      <a class="button button-dark" href="https://wa.me/<?=$wa?>?text=<?=rawurlencode($spaWhatsappTemplates[$lang]??$spaWhatsappTemplates['id'])?>" target="_blank" rel="noopener"><span data-i18n="spa_button">Tanya SPA</span><span>↗</span></a>
    </div>
  </article>
 </div>
</section>

<section class="about-section nearby-section" id="nearby">
  <div class="wrap about-grid">
    <div class="about-copy">
      <span class="eyebrow" data-i18n="nearby_eyebrow">LOKASI DI SEKITAR HOTEL</span>
      <h2><span data-i18n="nearby_title_one">Dekat ke</span> <em data-i18n="nearby_title_two">mana-mana.</em></h2>
      <p data-i18n="nearby_description">Kuliner, universitas, fasilitas olahraga, pusat belanja, rumah sakit, dan destinasi penting mudah dijangkau dari MAXONE Hotel Dharmahusada.</p>
    </div>
    <div class="nearby-selector" role="group" aria-label="Kategori lokasi sekitar" data-i18n-aria="nearby_places_label">
      <?php foreach($nearbyDestinationGroups as $nearbyGroup):?>
      <?php $nearbyPanelId='nearby-panel-'.$nearbyGroup['id'];?>
      <button class="nearby-category-button" type="button" id="nearby-toggle-<?=e($nearbyGroup['id'])?>" data-nearby-toggle data-category="<?=e($nearbyGroup['id'])?>" aria-expanded="false" aria-controls="<?=e($nearbyPanelId)?>">
        <span class="nearby-category-icon" aria-hidden="true"><svg viewBox="0 0 48 48">
          <?php if($nearbyGroup['id']==='walking'):?>
          <circle cx="24" cy="7" r="4.5"/>
          <path d="M22 13c-4 0-6 3-6 7l-2 11c-.3 2 1 3 3 3h8c2 0 3-1 2-3l-2-7c-.8-3 1-5 3-8"/>
          <path class="nearby-walker-arm-back" d="m17 17-5 8-2 6"/>
          <path class="nearby-walker-arm-front" d="m29 17 6 7 7 3"/>
          <path class="nearby-walker-leg-back" d="m18 34-4 7-7 5"/>
          <path class="nearby-walker-leg-front" d="m25 34 7 6 7 5"/>
          <?php elseif($nearbyGroup['id']==='sports'):?>
          <g class="nearby-sport-ball"><circle cx="24" cy="24" r="17"/><path d="m17 10 5 6-2 8 4 4 5-2 4 4-2 8M9 20l8-2 5 5m15-10-6 7 3 6"/></g>
          <?php elseif($nearbyGroup['id']==='universities'):?>
          <path class="nearby-university-roof" d="m5 18 19-10 19 10-19 10L5 18Z"/>
          <path d="M12 22v13m8-9v9m8-9v9m8-13v13M8 39h32"/>
          <?php elseif($nearbyGroup['id']==='malls'):?>
          <g class="nearby-shopping-bag"><path d="M9 17h30l-2 25H11L9 17Z"/><path d="M17 18v-4a7 7 0 0 1 14 0v4"/></g>
          <?php elseif($nearbyGroup['id']==='hospitals'):?>
          <path d="M8 42V8h32v34M18 42V29h12v13M8 23h10m12 0h10"/>
          <path class="nearby-hospital-cross" d="M18 16h12m-6-6v12"/>
          <?php else:?>
          <g class="nearby-train"><path d="M12 38V12a5 5 0 0 1 5-5h14a5 5 0 0 1 5 5v26M12 27h24M16 38l-4 5m20-5 4 5M18 15h.01M30 15h.01"/></g>
          <?php endif;?>
        </svg></span>
        <span class="nearby-category-label" data-i18n="<?=e($nearbyGroup['title_key'])?>"><?=e($nearbyGroup['title'])?></span>
        <span class="nearby-category-chevron" aria-hidden="true">⌄</span>
      </button>
      <?php endforeach;?>
    </div>
    <?php foreach($nearbyDestinationGroups as $nearbyGroup):?>
    <?php $nearbyPanelId='nearby-panel-'.$nearbyGroup['id'];?>
    <section class="nearby-dropdown" id="<?=e($nearbyPanelId)?>" data-nearby-panel hidden role="region" aria-labelledby="nearby-toggle-<?=e($nearbyGroup['id'])?>">
      <h3 class="nearby-dropdown-heading" data-i18n="<?=e($nearbyGroup['title_key'])?>"><?=e($nearbyGroup['title'])?></h3>
      <ul class="nearby-list" data-category="<?=e($nearbyGroup['id'])?>">
        <?php foreach($nearbyGroup['places'] as $nearbyPlace):
          $nearbyPlaceLabel=is_array($nearbyPlace)?$nearbyPlace['label']:$nearbyPlace;
          if(is_array($nearbyPlace)){
            $directionsUrl='https://www.google.com/maps/search/?api=1&query='.rawurlencode($nearbyPlace['search']);
          }else{
            $directionsUrl='https://www.google.com/maps/dir/?api=1&origin='.rawurlencode($directionsOrigin).'&destination='.rawurlencode($nearbyPlace.', Surabaya');
            if($nearbyGroup['id']==='walking')$directionsUrl.='&travelmode=walking';
          }
        ?>
        <li><a href="<?=e($directionsUrl)?>" target="_blank" rel="noopener noreferrer"><span<?php if(is_array($nearbyPlace)):?> data-i18n="<?=e($nearbyPlace['label_key'])?>"<?php endif;?>><?=e($nearbyPlaceLabel)?></span><span aria-hidden="true">↗</span></a></li>
        <?php endforeach;?>
      </ul>
    </section>
    <?php endforeach;?>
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
      <strong class="gallery-group-title" data-i18n="<?=$definition['title_key']?>"><?=e($galleryGroupNames[$group][$lang]??$galleryGroupNames[$group]['id'])?></strong>
      <span class="gallery-group-description" data-i18n="<?=$definition['description_key']?>"></span>
      <span class="gallery-group-cta"><span data-i18n="gallery_group_cta">Lihat foto</span><span aria-hidden="true">↗</span></span>
     </span>
    </button>
    <div class="gallery-photo-panel" id="<?=e($panelId)?>" role="region" aria-labelledby="galleryPanelTitle-<?=e($group)?>" aria-live="polite" hidden>
     <div class="gallery-photo-panel-heading">
      <div class="gallery-panel-heading-copy">
       <h3 class="gallery-panel-title" id="galleryPanelTitle-<?=e($group)?>" data-i18n="<?=$definition['title_key']?>"><?=e($galleryGroupNames[$group][$lang]??$galleryGroupNames[$group]['id'])?></h3>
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
        $categoryName=$galleryCategoryNames[$category][$lang]??$galleryCategoryNames[$category]['id'];
        $galleryTitle=localized_content($galleryItem,'title',$lang);
        if($galleryTitle==='')$galleryTitle=$categoryName;
      ?>
       <article class="gallery-item gallery-photo-card">
        <button class="gallery-photo-image" type="button" data-gallery-photo-preview data-i18n-aria="gallery_photo_expand" aria-haspopup="dialog">
         <img src="<?=e($galleryItem['image'])?>" alt="<?=e($galleryTitle)?>" loading="lazy">
        </button>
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

<section class="about-section hotel-about-section" id="about">
  <div class="wrap about-grid hotel-about-grid<?= $heroDesignerCreditEnabled ? '' : ' hotel-about-grid--without-credit' ?>">
    <?php if ($heroDesignerCreditEnabled): ?>
      <aside class="hero-designer-credit about-architect-credit glass-card" translate="no" aria-label="Hotel designed by Sonny Susanto">
        <span class="hero-designer-credit-label">Hotel Designed by:</span>
        <strong>SONNY SUSANTO</strong>
        <span class="hero-designer-credit-masterpiece">— ARCHITECT’S MASTERPIECE</span>
      </aside>
    <?php endif; ?>
    <div class="about-image">
      <img src="<?=e($hotel['about_image'])?>" alt="<?=e($hotel['name'])?>" loading="lazy" decoding="async">
    </div>
    <div class="about-copy">
      <h2 data-i18n="about_hotel_title">MAXONE HOTEL DHARMAHUSADA</h2>
      <p data-i18n="about_hotel_description">Sebagai hotel bintang 3 dengan 102 kamar, MAXONE Hotel Dharmahusada menghadirkan desain bernilai dengan suasana yang hangat. Berlokasi strategis di Jl. Dharmahusada, hotel ini menjadi pilihan populer wisatawan di Surabaya. Tersedia tiga tipe kamar: Happiness, Max Warmth, dan Love.</p>
    </div>
  </div>
</section>

<section class="review-section" id="reviews"><div class="wrap review-grid"><div><span class="eyebrow" data-i18n="reviews_eyebrow">ULASAN TAMU</span><h2><span data-i18n="reviews_title_one">Baca ulasan</span><span data-i18n="reviews_title_two"> dari</span><em data-i18n="reviews_title_three"> tamu di Google Maps.</em></h2><p data-i18n="reviews_description">Lihat ulasan tamu MAXONE Hotel Dharmahusada di Google Maps.</p><a class="button" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>"><span data-i18n="reviews_button">Baca Ulasan Google</span><span>↗</span></a></div><div class="review-glass glass-card"><div class="google-g">G</div><div class="rating">★★★★★</div><h3 data-i18n="reviews_card_title">Ulasan tamu</h3><p data-i18n="reviews_card_text">Masukan dari tamu membantu kami meningkatkan layanan hotel.</p><a href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>" target="_blank" rel="noopener" class="glass-link"><span data-i18n="reviews_map_link">Lihat di Google Maps</span><b>↗</b></a></div></div></section>

<section class="map-section wrap" id="contact"><div class="map-copy"><span class="eyebrow dark" data-i18n="contact_eyebrow">FIND YOUR WAY HERE</span><h2><span data-i18n="contact_title_one">Meet us in</span> <em data-i18n="contact_title_two">Surabaya.</em></h2><p><?=e($hotel['address'])?></p><a class="text-link" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?=urlencode($hotel['maps_query'])?>"><span data-i18n="contact_directions">Get directions</span><span>↗</span></a><div class="contact-lines"><a href="https://wa.me/<?=$wa?>"><span data-i18n="contact_whatsapp">WhatsApp Reservation</span> ↗</a><a href="tel:<?=$tel?>"><span data-i18n="contact_call">Call hotel</span> ↗</a><a href="mailto:<?=e($hotel['email'])?>"><span data-i18n="contact_email">Email us</span> ↗</a></div></div><div class="map-frame"><iframe title="Lokasi MAXONE Hotel Dharmahusada" data-i18n-title="map_title" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=<?=urlencode($hotel['maps_query'])?>&output=embed"></iframe><div class="map-label glass-card"><b><?=e($hotel['name'])?></b><span><?=e($hotel['city'])?></span></div></div></section>
</main>
<footer><div class="wrap footer-top"><div class="footer-brand-group"><a class="brand footer-brand" href="#home"><?php if($hotel['logo']):?><img class="brand-logo" src="<?=e($hotel['logo'])?>" alt="<?=e($hotel['name'])?>"><?php else:?><span><b>MAXONE</b><small>DHARMAHUSADA</small></span><?php endif;?></a><img class="footer-partner-logo" src="assets/images/artotel-wanderlust-logo.png" alt="ARTOTEL Wanderlust" loading="lazy" decoding="async"></div><div class="footer-credit" translate="no"><img class="footer-developer-photo" src="assets/images/developer-profile.jpg" alt="Adi Setiawan" loading="lazy" decoding="async"><div class="footer-credit-copy"><p class="footer-credit-label">Design &amp; Development by :</p><p class="footer-credit-title">ADI SETIAWAN</p><p class="footer-credit-coffee">with a cup of coffee <svg class="footer-coffee-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path class="footer-coffee-steam footer-coffee-steam-one" d="M8 6c1-.8 1-1.7 0-2.5"/><path class="footer-coffee-steam footer-coffee-steam-two" d="M12 6c1-.8 1-1.7 0-2.5"/><path class="footer-coffee-cup" d="M5.5 9h11v6.2a4.3 4.3 0 0 1-4.3 4.3H9.8a4.3 4.3 0 0 1-4.3-4.3V9Zm11 2h1.2a2.3 2.3 0 0 1 0 4.6h-1.4"/><path class="footer-coffee-cup" d="M4.5 21h15"/></svg></p></div></div><a class="button" href="#booking"><span data-i18n="footer_book">Book your stay</span><span>↗</span></a></div><div class="wrap footer-bottom"><span>© <?=date('Y')?> <?=e($hotel['name'])?>. <span data-i18n="footer_rights">All rights reserved.</span></span><span data-i18n="footer_location">Official Website · Surabaya, Indonesia</span></div></footer>

<?php include __DIR__.'/includes/room-booking-agreement-modal.php';?>
<dialog class="modal guest-auth-modal" id="guestAuthModal" aria-hidden="true" aria-modal="true" aria-label="Akun tamu" data-i18n-aria="guest_auth_dialog" translate="no"><section class="modal-box guest-auth-dialog"><div class="guest-auth-toolbar"><button class="modal-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close">×</button></div><div class="guest-auth-content" id="guestAuthContent" aria-live="polite"><p class="guest-account-intro" role="status" data-i18n="guest_auth_loading">Memuat formulir akun...</p></div></section></dialog>
<div class="modal booking-guest-choice-modal" id="bookingGuestChoiceModal" aria-hidden="true">
  <section class="modal-box booking-guest-choice-dialog" role="dialog" aria-modal="true" aria-labelledby="bookingGuestChoiceTitle" aria-describedby="bookingGuestChoiceDescription">
    <button class="modal-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close">×</button>
    <div class="booking-guest-choice-topline">
      <span class="eyebrow dark" data-i18n="booking_guest_choice_eyebrow">RESERVASI & PROMO</span>
      <span class="booking-guest-choice-badge"><span aria-hidden="true">✦</span> <span data-i18n="booking_guest_choice_badge">PILIHAN RESERVASI</span></span>
    </div>
    <div class="booking-guest-choice-icon" aria-hidden="true">
      <svg viewBox="0 0 64 64" focusable="false">
        <circle class="booking-choice-icon-halo" cx="30" cy="31" r="24"/>
        <path class="booking-choice-ticket" d="M17 23.5h30v6a4.5 4.5 0 0 0 0 9v6H17v-6a4.5 4.5 0 0 0 0-9z"/>
        <path class="booking-choice-ticket-line" d="M37 25.5v3m0 4v3m0 4v3"/>
        <path class="booking-choice-percent" d="m25 38 10-12"/>
        <circle class="booking-choice-percent-dot" cx="27" cy="29" r="1.5"/>
        <circle class="booking-choice-percent-dot" cx="33" cy="35" r="1.5"/>
        <path class="booking-choice-spark" d="m49 14 1.5 3.5L54 19l-3.5 1.5L49 24l-1.5-3.5L44 19l3.5-1.5zM14 43l1 2.5 2.5 1-2.5 1L14 50l-1-2.5-2.5-1 2.5-1z"/>
      </svg>
    </div>
    <h2 id="bookingGuestChoiceTitle" data-i18n="booking_guest_choice_title">Tetap bisa reservasi tanpa login</h2>
    <p id="bookingGuestChoiceDescription" data-i18n="booking_guest_choice_description">Lanjut tanpa login dengan mengisi formulir transaksi. Masuk atau daftar untuk mengklaim voucher dan menikmati promo khusus akun.</p>
    <div class="booking-guest-choice-actions">
      <button class="booking-guest-choice-login" type="button" data-booking-choice-login>
        <span class="booking-guest-choice-login-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><path d="M13.5 4H19a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-5.5M10 16l4-4-4-4m4 4H4"/></svg>
        </span>
        <span class="booking-guest-choice-action-copy"><strong data-i18n="booking_guest_choice_login">Masuk untuk Klaim Diskon & Voucher</strong><small data-i18n="booking_guest_choice_login_hint">Nikmati potongan harga member & promo khusus</small></span>
      </button>
      <button class="booking-guest-choice-continue" type="button" data-booking-continue-anonymous>
        <strong data-i18n="booking_guest_choice_continue">Lanjut tanpa login</strong>
        <small data-i18n="booking_guest_choice_continue_hint">Langsung isi data pemesanan</small>
      </button>
    </div>
    <div class="booking-guest-choice-footer">
      <p><span data-i18n="booking_guest_choice_existing">Sudah punya akun?</span> <button type="button" data-booking-choice-login data-i18n="booking_guest_choice_signin">Masuk</button><span aria-hidden="true"> · </span><span data-i18n="booking_guest_choice_new">Belum punya?</span> <button type="button" data-booking-choice-register data-i18n="booking_guest_choice_register">Daftar</button> <span data-i18n="booking_guest_choice_minutes">dalam 1 menit</span></p>
      <p data-i18n="booking_guest_choice_tagline">Cepat, aman, dan tanpa biaya tambahan.</p>
    </div>
  </section>
</div>
<div class="modal voucher-claim-modal" id="voucherClaimModal" aria-hidden="true">
  <section class="modal-box voucher-claim-dialog" role="dialog" aria-modal="true" aria-labelledby="voucherClaimTitle" aria-describedby="voucherClaimMessage">
    <button class="modal-close" type="button" aria-label="Tutup" data-i18n-aria="modal_close">×</button>
    <span class="voucher-claim-icon" id="voucherClaimIcon" aria-hidden="true">✓</span>
    <span class="eyebrow dark" data-i18n="voucher_claim_eyebrow">VOUCHER</span>
    <h2 id="voucherClaimTitle" data-i18n="voucher_claim_success_title">Voucher berhasil diklaim!</h2>
    <p id="voucherClaimMessage" role="status" aria-live="polite"></p>
    <a class="button" id="voucherClaimBookLink" href="#booking" data-i18n="voucher_claim_book" hidden>Ayo pesan kamar</a>
  </section>
</div>
<div class="modal" id="transportModal" aria-hidden="true"><div class="modal-box glass-light"><button class="modal-close" aria-label="Close" data-i18n-aria="modal_close">×</button><span class="eyebrow dark" data-i18n="transport_modal_eyebrow">TRANSPORT REQUEST</span><h2 data-i18n="transport_modal_title">Where to next?</h2><form id="transportForm"><label><span data-i18n="form_name">Nama</span><input name="name" required placeholder="Nama Anda" data-i18n-placeholder="placeholder_name"></label><label class="datetime-picker-field"><span data-i18n="form_datetime">Tanggal & waktu</span><input type="datetime-local" name="datetime" required></label><label><span data-i18n="form_route">Pick-up & tujuan</span><input name="route" required placeholder="Contoh: Hotel ke Bandara Juanda" data-i18n-placeholder="placeholder_route"></label><label><span data-i18n="form_pax">Jumlah penumpang</span><select name="pax"><option data-i18n="pax_one">1 orang</option><option data-i18n="pax_two">2 orang</option><option data-i18n="pax_three">3 orang</option><option data-i18n="pax_four">4 orang</option><option data-i18n="pax_five">5+ orang</option></select></label><label><span data-i18n="form_notes">Catatan</span><textarea name="notes" placeholder="Flight number / kebutuhan khusus" data-i18n-placeholder="placeholder_transport_notes"></textarea></label><button class="button button-dark" type="submit"><span data-i18n="transport_submit">Send transport request</span> ↗</button></form></div></div>
<div class="modal room-modal" id="roomModal" aria-hidden="true"><div class="room-modal-box glass-card" role="dialog" aria-modal="true" aria-labelledby="roomModalTitle" aria-describedby="roomModalDescription"><button class="modal-close room-modal-close" type="button" aria-label="Tutup detail kamar" data-i18n-aria="room_close">×</button><div class="room-modal-visual"><div class="room-modal-carousel" id="roomModalCarousel" aria-label="Foto kamar" data-i18n-aria="room_photos_label"><div class="room-modal-track" id="roomModalTrack"></div></div><span class="room-modal-image-shade"></span><div class="room-modal-photo-controls"><button class="room-photo-control" id="roomPhotoPrevious" type="button" aria-label="Foto kamar sebelumnya" data-i18n-aria="room_photo_previous">←</button><span class="room-photo-count" id="roomModalPhotoCount" aria-live="polite"></span><button class="room-photo-control" id="roomPhotoNext" type="button" aria-label="Foto kamar berikutnya" data-i18n-aria="room_photo_next">→</button></div></div><div class="room-modal-content"><span class="room-modal-eyebrow" data-i18n="room_modal_eyebrow">DETAIL TIPE KAMAR</span><span class="room-modal-tag" id="roomModalTag"></span><h2 id="roomModalTitle"></h2><p class="room-modal-rate" id="roomModalRate" aria-live="polite"></p><span class="room-modal-facilities-label" data-i18n="booking_room_facilities">Fasilitas & informasi kamar</span><p id="roomModalDescription"></p><ul class="room-modal-amenities" id="roomModalAmenities"></ul><a class="button room-booking-link" id="roomBookingLink" href="#booking"><span data-i18n="room_booking">Tanya ketersediaan</span><span>↗</span></a><span class="room-modal-note" data-i18n="room_modal_note">Reservasi langsung melalui tim MAXONE.</span></div></div></div>
<?php if($guestAccount):?>
<div class="profile-drawer-backdrop" id="guestProfileDrawer" aria-hidden="true" hidden>
  <section class="profile-drawer" role="dialog" aria-modal="true" aria-label="<?=e(guest_auth_translate('title_profile'))?>" tabindex="-1">
    <header class="profile-drawer-header">
      <button class="profile-drawer-back" id="guestProfileDrawerBack" type="button"><span aria-hidden="true">←</span> Kembali ke website</button>
      <button class="profile-drawer-close" id="guestProfileDrawerClose" type="button" aria-label="Tutup profil">×</button>
    </header>
    <iframe class="profile-drawer-frame" id="guestProfileDrawerFrame" title="Profil tamu"></iframe>
  </section>
</div>
<?php endif;?>
<script src="assets/js/notifications.js?v=<?=filemtime(__DIR__.'/assets/js/notifications.js')?>" defer></script>
<?php if($guestAccount):?><script src="assets/js/profile-drawer.js?v=<?=filemtime(__DIR__.'/assets/js/profile-drawer.js')?>" defer></script><?php endif;?>
<?php if($guestAccount):?><script src="assets/js/room-pending-payment.js?v=<?=filemtime(__DIR__.'/assets/js/room-pending-payment.js')?>" defer></script><?php endif;?>
<script src="assets/js/restaurant-pending-payment.js?v=<?=filemtime(__DIR__.'/assets/js/restaurant-pending-payment.js')?>" defer></script>
<script src="assets/js/booking-agreement.js?v=<?=filemtime(__DIR__.'/assets/js/booking-agreement.js')?>" defer></script>
<?php if($guestAccount===null):?>
<div id="google_translate_element" class="google-translate-widget" aria-hidden="true"></div>
<script src="assets/js/google-translate-widget.js?v=<?=filemtime(__DIR__.'/assets/js/google-translate-widget.js')?>"></script>
<?php endif;?>
<script>window.HOTEL_WA = <?=json_encode($wa)?>;window.SITE_LANG=<?=json_encode($lang)?>;</script><script src="assets/js/password-toggle.js?v=<?=filemtime(__DIR__.'/assets/js/password-toggle.js')?>" defer></script><script src="assets/js/email-otp-resend.js?v=<?=filemtime(__DIR__.'/assets/js/email-otp-resend.js')?>"></script><script src="assets/app.js?v=<?=filemtime(__DIR__.'/assets/app.js')?>"></script>
</body></html>
