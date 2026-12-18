<?php
require '../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
require_once __DIR__ . '/../includes/restaurant-menu.php';
require_once __DIR__ . '/../includes/restaurant-promo.php';
require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';
function admin_image_src($path){return preg_match('~^https?://~i',(string)$path)?$path:'../'.ltrim((string)$path,'/');}
function admin_media_is_mp4($path){return preg_match('~\.mp4(?:[?#].*)?$~i',(string)$path)===1;}
$roomAmenityOptions=[
  'city_view'=>'Pemandangan: Kota',
  'private_bathroom'=>'Kamar mandi pribadi',
  'hairdryer'=>'Pengering rambut',
  'shower'=>'Pancuran',
  'free_wifi'=>'Akses WiFi gratis',
  'blackout_curtains'=>'Tirai kedap cahaya',
  'tea'=>'Teh',
  'tea_coffee_maker'=>'Mesin pembuat teh/kopi',
  'window'=>'Jendela',
  'wardrobe'=>'Lemari pakaian',
  'separate_ac'=>'AC terpisah',
  'flat_screen_tv'=>'TV layar datar',
];
$baseFields=['promos'=>['tag','title','description','image','price_per_night','breakfast_rate','breakfast_guests','max_adults','inventory_count','is_available','dedge_room_code','dedge_rate_plan_code','sort_order'],'gallery'=>['category','title','image','sort_order'],'restaurant_menu_items'=>['category','subgroup_id','name','description','image','is_available','is_special','sort_order'],'promo_codes'=>['code','promo_type','audience','applies_to','discount_type','discount_value','valid_from','valid_until','minimum_transaction_amount','total_quota','per_account_limit','is_active'],'promo_banners'=>['image','is_active','sort_order']];
$translationFields=['promos'=>['tag_en','tag_zh','title_en','title_zh','description_en','description_zh'],'gallery'=>['title_en','title_zh'],'restaurant_menu_items'=>[],'promo_codes'=>[],'promo_banners'=>[]];
$type=$_GET['type']??'promos';if(!is_string($type)||!isset($baseFields[$type]))$type='promos';
$typePermissionCodes=['promos'=>'room_types.manage','gallery'=>'gallery.manage','restaurant_menu_items'=>'restaurant_menu.manage','promo_codes'=>'promo_codes.manage','promo_banners'=>'promo_banners.manage'];
maxone_admin_require_permission($pdo,$typePermissionCodes[$type]);
$fields=array_merge($baseFields[$type],$translationFields[$type]);if($type==='promos')$fields[]='amenities_json';$listFields=$type==='restaurant_menu_items'?['category','subgroup_id','name','description','image','variants_summary','is_available','is_special','sort_order']:$baseFields[$type];$msg='';
$typeLabels=['promos'=>'Tipe Kamar','gallery'=>'Galeri','restaurant_menu_items'=>'Menu Restoran','promo_codes'=>'Voucher & Kode Promo','promo_banners'=>'Banner Promo'];
$galleryCategories=['room'=>'Kamar','restaurant'=>'Restoran','event'=>'Event','guest_service'=>'Layanan Tamu'];
$restaurantCategories=['food'=>'Makanan','beverage'=>'Minuman'];
$fieldLabels=$type==='promos'?['tag'=>'Kategori kamar','title'=>'Nama tipe kamar','description'=>'Deskripsi kamar','amenities_json'=>'Fasilitas kamar','image'=>'Foto kamar','price_per_night'=>'Harga Room Only per malam (Rupiah)','breakfast_rate'=>'Harga Breakfast per tamu per malam (Rupiah)','breakfast_guests'=>'Jumlah tamu Breakfast per kamar','max_adults'=>'Maksimal tamu dewasa per kamar','inventory_count'=>'Jumlah kamar (unit)','is_available'=>'Aktif untuk reservasi','dedge_room_code'=>'Kode kamar D-EDGE','dedge_rate_plan_code'=>'Kode rate plan D-EDGE','sort_order'=>'Urutan tampil']:[];
$languageLabels=['en'=>'English','zh'=>'中文'];
$roomTypeFormDefaults=['breakfast_rate'=>80000,'breakfast_guests'=>2,'max_adults'=>2];
$restaurantSubgroups=[];
$restaurantSubgroupsById=[];
$restaurantFeeSettings=['service_charge_percent'=>10,'tax_percent'=>10];
$restaurantFeeSchemaReady=false;
$restaurantFeeSettingsError=false;
if($type==='restaurant_menu_items'){
  $restaurantFeeSchemaReady=maxone_restaurant_fee_schema_ready($pdo);
  if($restaurantFeeSchemaReady){
    try{$restaurantFeeSettings=maxone_restaurant_fee_percentages($pdo);}catch(RuntimeException $e){
      error_log('Restaurant fee settings need correction: '.$e->getMessage());
      $restaurantFeeSettingsError=true;
    }
  }
  $restaurantSubgroups=$pdo->query('SELECT id,category,name,sort_order FROM restaurant_menu_subgroups ORDER BY category,sort_order,name,id')->fetchAll(PDO::FETCH_ASSOC);
  foreach($restaurantSubgroups as $subgroup)$restaurantSubgroupsById[(int)$subgroup['id']]=$subgroup;
}
if($type==='promos'){
  $roomBreakfastDefaultQuery=$pdo->query('SELECT breakfast_rate FROM settings WHERE id=1');
  $roomBreakfastDefault=$roomBreakfastDefaultQuery->fetchColumn();
  if($roomBreakfastDefault!==false)$roomTypeFormDefaults['breakfast_rate']=(int)$roomBreakfastDefault;
}
if($type==='gallery')$fieldLabels=['category'=>'Kategori foto','title'=>'Judul','image'=>'Foto','sort_order'=>'Urutan tampil'];
if($type==='restaurant_menu_items')$fieldLabels=['category'=>'Kategori menu','subgroup_id'=>'Subgroup menu','name'=>'Nama menu','description'=>'Deskripsi menu','image'=>'Foto menu','variants_summary'=>'Harga & varian','is_available'=>'Tersedia untuk dipesan','is_special'=>'Tampilkan sebagai menu spesial (upsell)','sort_order'=>'Urutan tampil'];
if($type==='promo_codes')$fieldLabels=['code'=>'Kode voucher','promo_type'=>'Jenis voucher','audience'=>'Target pengguna','applies_to'=>'Berlaku untuk','discount_type'=>'Jenis diskon','discount_value'=>'Nilai diskon','valid_from'=>'Mulai berlaku','valid_until'=>'Berlaku sampai (inklusif)','minimum_transaction_amount'=>'Minimum total sebelum diskon (Rp)','total_quota'=>'Kuota klaim / penggunaan','per_account_limit'=>'Batas per akun','is_active'=>'Status voucher'];
if($type==='promo_banners')$fieldLabels=['image'=>'Media banner','is_active'=>'Status banner','sort_order'=>'Urutan tampil'];
$formValues=[];
function upload_image($old='',$allowVideo=false){
  if(empty($_FILES['image_file']['name']))return $old;
  $file=$_FILES['image_file'];
  if($file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Upload gagal.');
  $isMp4=$allowVideo&&strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION))==='mp4';
  $maxFileSize=$isMp4?30*1024*1024:5*1024*1024;
  if((int)$file['size']<1||(int)$file['size']>$maxFileSize)throw new RuntimeException($isMp4?'Video banner maksimal 30 MB.':'Gambar maksimal 5 MB.');
  if($isMp4){
    $fileInfo=new finfo(FILEINFO_MIME_TYPE);
    if($fileInfo->file($file['tmp_name'])!=='video/mp4')throw new RuntimeException('File banner harus berupa video MP4 yang valid.');
    $extension='mp4';
  }else{
    $info=getimagesize($file['tmp_name']);
    if(!$info)throw new RuntimeException($allowVideo?'File banner harus berupa gambar yang valid atau video MP4.':'File harus gambar.');
    $extensions=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
    if(!isset($extensions[$info[2]]))throw new RuntimeException('Format '.($allowVideo?'JPG, PNG, WEBP, atau MP4.':'JPG, PNG, atau WEBP.'));
    $extension=$extensions[$info[2]];
  }
  $directory=realpath(__DIR__.'/../uploads');
  if($directory===false||!is_writable($directory))throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan media.');
  $name=bin2hex(random_bytes(16)).'.'.$extension;
  if(!move_uploaded_file($file['tmp_name'],$directory.DIRECTORY_SEPARATOR.$name))throw new RuntimeException('Tidak dapat menyimpan media.');
  return 'uploads/'.$name;
}
function upload_room_images():array{
  if(!isset($_FILES['room_image_files'])||!is_array($_FILES['room_image_files']['name']??null))return [];
  $files=$_FILES['room_image_files'];
  if(count($files['name'])>10)throw new RuntimeException('Unggah maksimal 10 foto kamar sekaligus.');
  $directory=realpath(__DIR__.'/../uploads');
  if($directory===false||!is_writable($directory))throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan foto kamar.');
  $extensions=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
  $paths=[];
  try{
    foreach($files['name'] as $index=>$originalName){
      $error=(int)($files['error'][$index]??UPLOAD_ERR_NO_FILE);
      if($error===UPLOAD_ERR_NO_FILE)continue;
      if($error!==UPLOAD_ERR_OK)throw new RuntimeException('Salah satu foto kamar gagal diunggah.');
      $temporaryPath=(string)($files['tmp_name'][$index]??'');
      $fileSize=(int)($files['size'][$index]??0);
      if($fileSize<1||$fileSize>5*1024*1024)throw new RuntimeException('Setiap foto kamar harus berukuran maksimal 5MB.');
      $info=getimagesize($temporaryPath);
      if(!$info||!isset($extensions[$info[2]]))throw new RuntimeException('Foto kamar harus berformat JPG, PNG, atau WEBP.');
      $name=bin2hex(random_bytes(16)).'.'.$extensions[$info[2]];
      if(!move_uploaded_file($temporaryPath,$directory.DIRECTORY_SEPARATOR.$name))throw new RuntimeException('Tidak dapat menyimpan salah satu foto kamar.');
      $paths[]='uploads/'.$name;
    }
  }catch(Throwable $e){
    foreach($paths as $path){
      try{delete_uploaded_content_image($path);}catch(Throwable $cleanupError){error_log('Unable to remove a partial room photo upload: '.$cleanupError->getMessage());}
    }
    throw $e;
  }
  return $paths;
}
function delete_uploaded_content_image($path){
  if(!preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp|mp4)$~D',(string)$path))return;
  $directory=realpath(__DIR__.'/../uploads');
  $file=realpath(__DIR__.'/../'.$path);
  if($directory===false||$file===false||dirname($file)!==$directory)return;
  if(!unlink($file))throw new RuntimeException('File media lama tidak dapat dihapus.');
}
$msg='';
$msgClass='info';
if(isset($_SESSION['admin_flash'])&&is_array($_SESSION['admin_flash'])){
  $flash=$_SESSION['admin_flash'];
  unset($_SESSION['admin_flash']);
  $msg=is_string($flash['message']??null)?$flash['message']:'';
  $flashClass=$flash['class']??'info';
  $msgClass=in_array($flashClass,['success','warning','info','danger'],true)?$flashClass:'info';
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $formValues=array_filter($_POST,fn($value)=>is_scalar($value));
  $uploadedImagePath=null;
  $uploadedRoomImagePaths=[];
  $oldImagePath='';
  $imagePathsToDelete=[];
  try{
    $pdo->beginTransaction();
    $action=$_POST['action']??'';
    if($type==='restaurant_menu_items'&&$action==='save_restaurant_fee_settings'){
      if(!$restaurantFeeSchemaReady)throw new RuntimeException('Jalankan migration pengaturan tax dan service terlebih dahulu.');
      $servicePercent=filter_var($_POST['service_charge_percent']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100]]);
      $taxPercent=filter_var($_POST['tax_percent']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100]]);
      if($servicePercent===false||$taxPercent===false){
        throw new RuntimeException('Persentase service dan tax harus berupa angka bulat antara 0 dan 100.');
      }
      $pdo->prepare(
        'UPDATE restaurant_order_fee_settings
         SET service_charge_percent=?,tax_percent=?
         WHERE id=1'
      )->execute([$servicePercent,$taxPercent]);
      $msg='Persentase service dan tax berhasil disimpan.';
    }elseif($type==='restaurant_menu_items'&&$action==='save_subgroup'){
      $subgroupId=filter_var($_POST['subgroup_id']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>4294967295]]);
      $subgroupName=trim((string)($_POST['subgroup_name']??''));
      $subgroupCategory=trim((string)($_POST['subgroup_category']??''));
      $subgroupSortOrder=filter_var($_POST['subgroup_sort_order']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
      if($subgroupId===false||$subgroupName===''||mb_strlen($subgroupName)>100
        ||preg_match('/[\x00-\x1F\x7F]/',$subgroupName)
        ||!in_array($subgroupCategory,['food','beverage'],true)||$subgroupSortOrder===false){
        throw new RuntimeException('Nama, kategori, atau urutan subgroup tidak valid.');
      }
      $duplicateSubgroup=$pdo->prepare('SELECT id FROM restaurant_menu_subgroups WHERE category=? AND name=? AND id<>? LIMIT 1');
      $duplicateSubgroup->execute([$subgroupCategory,$subgroupName,$subgroupId]);
      if($duplicateSubgroup->fetchColumn()!==false)throw new RuntimeException('Nama subgroup sudah digunakan pada kategori tersebut.');
      if($subgroupId>0){
        $existingSubgroup=$pdo->prepare('SELECT id,category FROM restaurant_menu_subgroups WHERE id=?');
        $existingSubgroup->execute([$subgroupId]);
        $existingSubgroupRow=$existingSubgroup->fetch(PDO::FETCH_ASSOC);
        if(!is_array($existingSubgroupRow))throw new RuntimeException('Subgroup tidak ditemukan.');
        if($existingSubgroupRow['category']!==$subgroupCategory){
          $assignedMenuCount=$pdo->prepare('SELECT COUNT(*) FROM restaurant_menu_items WHERE subgroup_id=?');
          $assignedMenuCount->execute([$subgroupId]);
          if((int)$assignedMenuCount->fetchColumn()>0)throw new RuntimeException('Kategori subgroup tidak dapat diubah selama masih digunakan menu.');
        }
        $pdo->prepare('UPDATE restaurant_menu_subgroups SET category=?,name=?,sort_order=? WHERE id=?')
          ->execute([$subgroupCategory,$subgroupName,$subgroupSortOrder,$subgroupId]);
      }else{
        $pdo->prepare('INSERT INTO restaurant_menu_subgroups(category,name,sort_order) VALUES (?,?,?)')
          ->execute([$subgroupCategory,$subgroupName,$subgroupSortOrder]);
      }
      $msg='Subgroup menu berhasil disimpan.';
    }elseif($type==='restaurant_menu_items'&&$action==='delete_subgroup'){
      $subgroupId=filter_var($_POST['subgroup_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
      if($subgroupId===false)throw new RuntimeException('Subgroup yang akan dihapus tidak valid.');
      $assignedMenuCount=$pdo->prepare('SELECT COUNT(*) FROM restaurant_menu_items WHERE subgroup_id=?');
      $assignedMenuCount->execute([$subgroupId]);
      if((int)$assignedMenuCount->fetchColumn()>0)throw new RuntimeException('Subgroup masih digunakan menu. Pindahkan menu ke subgroup lain sebelum menghapusnya.');
      $deleteSubgroup=$pdo->prepare('DELETE FROM restaurant_menu_subgroups WHERE id=?');
      $deleteSubgroup->execute([$subgroupId]);
      if($deleteSubgroup->rowCount()===0)throw new RuntimeException('Subgroup tidak ditemukan atau sudah dihapus.');
      $msg='Subgroup menu berhasil dihapus.';
    }elseif($action==='delete'){
      $id=(int)($_POST['id']??0);
      if($id<1)throw new RuntimeException('Data yang akan dihapus tidak valid.');
      $imagePath='';
      if(in_array('image',$fields,true)){
        $imageQuery=$pdo->prepare("SELECT image FROM `$type` WHERE id=?");
        $imageQuery->execute([$id]);
        $imagePath=(string)$imageQuery->fetchColumn();
      }
      if($type==='promos'){
        $roomImagesQuery=$pdo->prepare('SELECT image FROM room_images WHERE room_type_id=?');
        $roomImagesQuery->execute([$id]);
        $imagePathsToDelete=array_merge($imagePathsToDelete,$roomImagesQuery->fetchAll(PDO::FETCH_COLUMN));
      }
      $q=$pdo->prepare("DELETE FROM `$type` WHERE id=?");
      $q->execute([$id]);
      if($q->rowCount()===0)throw new RuntimeException('Data tidak ditemukan atau sudah dihapus.');
      $msg='Data berhasil dihapus.';
      if($imagePath!=='')$imagePathsToDelete[]=$imagePath;
    }else{
      $id=(int)($_POST['id']??0);
      $vals=[];
      foreach($fields as $f)      $vals[$f]=trim((string)($_POST[$f]??''));
      $nameField=$type==='restaurant_menu_items'?'name':($type==='promo_codes'?'code':'title');
      $maxNameLength=$type==='restaurant_menu_items'?150:($type==='promo_codes'?32:180);
      if($type!=='promo_banners'&&(trim($_POST[$nameField]??'')===''||mb_strlen(trim($_POST[$nameField]))>$maxNameLength)){
        throw new RuntimeException(($type==='promo_codes'?'Kode promo':'Nama').' wajib diisi dan tidak boleh melebihi '.$maxNameLength.' karakter.');
      }
      if(in_array('sort_order',$fields,true)){
        $sortOrderInput=trim($_POST['sort_order']??'');
        $sortOrder=$sortOrderInput===''?0:filter_var($sortOrderInput,FILTER_VALIDATE_INT);
        if($sortOrder===false||$sortOrder<0||$sortOrder>1000000){
          throw new RuntimeException('Urutan tampil harus berupa angka antara 0 dan 1.000.000.');
        }
        $vals['sort_order']=$sortOrder;
      }
      if($type==='gallery'){
        $category=trim((string)($_POST['category']??''));
        if(!array_key_exists($category,$galleryCategories))throw new RuntimeException('Pilih kategori foto yang valid.');
        $vals['category']=$category;
      }
      if($type==='restaurant_menu_items'){
        $category=trim((string)($_POST['category']??''));
        if(!array_key_exists($category,$restaurantCategories))throw new RuntimeException('Pilih kategori menu makanan atau minuman.');
        $vals['category']=$category;
        $subgroupId=filter_var($_POST['subgroup_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        if($subgroupId===false)throw new RuntimeException('Pilih subgroup menu yang sudah dibuat.');
        maxone_restaurant_validate_menu_subgroup($pdo,(int)$subgroupId,$category);
        $vals['subgroup_id']=(int)$subgroupId;
        if(isset($_FILES['image_file'])&&$_FILES['image_file']['error']!==UPLOAD_ERR_NO_FILE
          &&($_POST['image_cropped']??'')!=='1'){
          throw new RuntimeException('Crop foto menu menjadi 1:1 sebelum menyimpan.');
        }
      }
      if($type==='restaurant_menu_items'){
        $variantLabels=$_POST['variant_labels']??null;
        $variantPrices=$_POST['variant_prices']??null;
        if(!is_array($variantLabels)||!is_array($variantPrices))throw new RuntimeException('Tambahkan minimal satu varian harga menu.');
        $menuVariants=maxone_restaurant_normalize_menu_variants($variantLabels,$variantPrices);
        $available=filter_var($_POST['is_available']??null,FILTER_VALIDATE_INT);
        $special=filter_var($_POST['is_special']??null,FILTER_VALIDATE_INT);
        if(!in_array($available,[0,1],true)||!in_array($special,[0,1],true)){
          throw new RuntimeException('Ketersediaan atau status menu spesial tidak valid.');
        }
        $vals['price']=$menuVariants[0]['price'];
        $vals['price_label']=$menuVariants[0]['label'];
        $vals['price_2_label']=$menuVariants[1]['label']??null;
        $vals['price_2']=$menuVariants[1]['price']??null;
        $vals['is_available']=$available;
        $vals['is_special']=$special;
      }
      if($type==='promo_banners'){
        $isActive=filter_var($_POST['is_active']??null,FILTER_VALIDATE_INT);
        if(!in_array($isActive,[0,1],true)){
          throw new RuntimeException('Status banner tidak valid.');
        }
        $vals['is_active']=$isActive;
      }
      if($type==='promo_codes'){
        $code=strtoupper(trim((string)($_POST['code']??'')));
        $promoType=trim((string)($_POST['promo_type']??''));
        $audience=trim((string)($_POST['audience']??''));
        $appliesTo=trim((string)($_POST['applies_to']??''));
        $discountType=trim((string)($_POST['discount_type']??''));
        $discountValue=filter_var($_POST['discount_value']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999999999]]);
        $validFromInput=trim((string)($_POST['valid_from']??''));
        $validUntilInput=trim((string)($_POST['valid_until']??''));
        $validFromDate=$validFromInput===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$validFromInput,new DateTimeZone('Asia/Jakarta'));
        $validUntilDate=$validUntilInput===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$validUntilInput,new DateTimeZone('Asia/Jakarta'));
        $minimumAmountInput=trim((string)($_POST['minimum_transaction_amount']??'0'));
        $minimumAmount=filter_var($minimumAmountInput===''?'0':$minimumAmountInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $totalQuotaInput=trim((string)($_POST['total_quota']??''));
        $totalQuota=$totalQuotaInput===''?null:filter_var($totalQuotaInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        $perAccountLimitInput=trim((string)($_POST['per_account_limit']??''));
        $perAccountLimit=$perAccountLimitInput===''?null:filter_var($perAccountLimitInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        $isActive=filter_var($_POST['is_active']??null,FILTER_VALIDATE_INT);
        if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D',$code)
          ||!in_array($promoType,['promo_code','voucher_claim'],true)
          ||!in_array($audience,['all_users','new_users','assigned_users'],true)
          ||!in_array($appliesTo,['room','restaurant'],true)
          ||!in_array($discountType,['fixed','percent'],true)
          ||$discountValue===false
          ||($discountType==='percent'&&$discountValue>100)
          ||($validFromInput!==''&&(!$validFromDate||$validFromDate->format('Y-m-d')!==$validFromInput))
          ||($validUntilInput!==''&&(!$validUntilDate||$validUntilDate->format('Y-m-d')!==$validUntilInput))
          ||($validFromInput!==''&&$validUntilInput!==''&&$validFromInput>$validUntilInput)
          ||$minimumAmount===false
          ||($totalQuotaInput!==''&&$totalQuota===false)
          ||($perAccountLimitInput!==''&&$perAccountLimit===false)
          ||!in_array($isActive,[0,1],true)){
          throw new RuntimeException('Kode, tipe promo, potongan, masa berlaku, minimum transaksi, atau kuota tidak valid.');
        }
        $duplicate=$pdo->prepare('SELECT id FROM promo_codes WHERE code=? AND id<>? LIMIT 1');
        $duplicate->execute([$code,$id]);
        if($duplicate->fetchColumn()!==false)throw new RuntimeException('Kode promo tersebut sudah digunakan.');
        $vals['code']=$code;
        $vals['promo_type']=$promoType;
        $vals['audience']=$audience;
        $vals['applies_to']=$appliesTo;
        $vals['discount_type']=$discountType;
        $vals['discount_value']=$discountValue;
        $vals['valid_from']=$validFromInput!==''?$validFromInput:null;
        $vals['valid_until']=$validUntilInput!==''?$validUntilInput:null;
        $vals['minimum_transaction_amount']=$minimumAmount;
        $vals['total_quota']=$totalQuota;
        $vals['per_account_limit']=$perAccountLimit;
        $vals['is_active']=$isActive;
      }
      if($type==='promos'){
        $masterPriceDefault=0;
        $masterInventoryDefault=0;
        if($id>0){
          $roomDefaultsQuery=$pdo->prepare('SELECT price_per_night,inventory_count FROM promos WHERE id=?');
          $roomDefaultsQuery->execute([$id]);
          $roomDefaults=$roomDefaultsQuery->fetch(PDO::FETCH_ASSOC);
          if(!is_array($roomDefaults))throw new RuntimeException('Tipe kamar yang akan diperbarui tidak ditemukan.');
          $masterPriceDefault=(int)$roomDefaults['price_per_night'];
          $masterInventoryDefault=(int)$roomDefaults['inventory_count'];
        }
        $breakfastRate=filter_var($_POST['breakfast_rate']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $breakfastGuests=filter_var($_POST['breakfast_guests']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);
        $maxAdults=filter_var($_POST['max_adults']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);
        $available=filter_var($_POST['is_available']??null,FILTER_VALIDATE_INT);
        $roomCode=trim((string)($_POST['dedge_room_code']??''));
        $ratePlanCode=trim((string)($_POST['dedge_rate_plan_code']??''));
        if($breakfastRate===false||$breakfastGuests===false||$maxAdults===false||!in_array($available,[0,1],true)
          ||mb_strlen($roomCode)>64||mb_strlen($ratePlanCode)>64){
          throw new RuntimeException('Harga Breakfast, jumlah tamu sarapan, batas dewasa, status, atau kode D-EDGE tidak valid.');
        }
        $roomAmenitiesInput=$_POST['room_amenities']??[];
        if(($_POST['room_amenities_submitted']??'')!=='1'||!is_array($roomAmenitiesInput)){
          throw new RuntimeException('Pilihan fasilitas kamar tidak valid.');
        }
        $roomAmenities=[];
        foreach($roomAmenitiesInput as $amenity){
          if(!is_string($amenity)||!array_key_exists($amenity,$roomAmenityOptions)){
            throw new RuntimeException('Salah satu fasilitas kamar tidak valid.');
          }
          $roomAmenities[]=$amenity;
        }
        $roomAmenities=array_values(array_unique($roomAmenities));
        $vals['price_per_night']=$masterPriceDefault;
        $vals['breakfast_rate']=$breakfastRate;
        $vals['breakfast_guests']=$breakfastGuests;
        $vals['max_adults']=$maxAdults;
        $vals['inventory_count']=$masterInventoryDefault;
        $vals['is_available']=$available;
        $vals['amenities_json']=json_encode($roomAmenities,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $vals['dedge_room_code']=$roomCode!==''?$roomCode:null;
        $vals['dedge_rate_plan_code']=$ratePlanCode!==''?$ratePlanCode:null;
      }
      if(in_array('image',$fields)){
        $oldImagePath=(string)($_POST['old_image']??'');
        $vals['image']=upload_image($oldImagePath,$type==='promo_banners');
        if($type==='promo_banners'&&$vals['image']===''){
          throw new RuntimeException('Gambar banner wajib diunggah.');
        }
        if($vals['image']!==$oldImagePath)$uploadedImagePath=$vals['image'];
      }
      if($type==='promos')$uploadedRoomImagePaths=upload_room_images();
      if($id){
        $set=implode(',',array_map(fn($f)=>"`$f`=?",array_keys($vals)));
        $pdo->prepare("UPDATE `$type` SET $set WHERE id=?")->execute([...array_values($vals),$id]);
        $roomId=$id;
      }else{
        $cols=implode(',',array_map(fn($f)=>"`$f`",array_keys($vals)));
        $marks=implode(',',array_fill(0,count($vals),'?'));
        $pdo->prepare("INSERT INTO `$type` ($cols) VALUES ($marks)")->execute(array_values($vals));
        $roomId=(int)$pdo->lastInsertId();
      }
      if($type==='restaurant_menu_items'){
        $pdo->prepare('DELETE FROM restaurant_menu_item_variants WHERE menu_item_id=?')->execute([$roomId]);
        $insertMenuVariant=$pdo->prepare('INSERT INTO restaurant_menu_item_variants(menu_item_id,label,price,sort_order) VALUES (?,?,?,?)');
        foreach($menuVariants as $menuVariant){
          $insertMenuVariant->execute([$roomId,$menuVariant['label'],$menuVariant['price'],$menuVariant['sort_order']]);
        }
      }
      if($type==='promos'){
        if($id){
          $removeImageIds=$_POST['remove_room_image_ids']??[];
          if(!is_array($removeImageIds))throw new RuntimeException('Pilihan foto yang dihapus tidak valid.');
          $findRoomImage=$pdo->prepare('SELECT image FROM room_images WHERE id=? AND room_type_id=?');
          $removeRoomImage=$pdo->prepare('DELETE FROM room_images WHERE id=? AND room_type_id=?');
          foreach(array_unique($removeImageIds) as $imageIdValue){
            $imageId=filter_var($imageIdValue,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($imageId===false)throw new RuntimeException('Pilihan foto yang dihapus tidak valid.');
            $findRoomImage->execute([$imageId,$roomId]);
            $roomImagePath=$findRoomImage->fetchColumn();
            if(!is_string($roomImagePath))throw new RuntimeException('Salah satu foto kamar sudah tidak tersedia. Muat ulang formulir.');
            $removeRoomImage->execute([$imageId,$roomId]);
            $imagePathsToDelete[]=$roomImagePath;
          }
        }
        $insertRoomImage=$pdo->prepare('INSERT INTO room_images (room_type_id,image,sort_order) VALUES (?,?,?)');
        $nextImageOrderQuery=$pdo->prepare('SELECT COALESCE(MAX(sort_order),-1)+1 FROM room_images WHERE room_type_id=?');
        $nextImageOrderQuery->execute([$roomId]);
        $nextImageOrder=(int)$nextImageOrderQuery->fetchColumn();
        foreach($uploadedRoomImagePaths as $roomImagePath){
          $insertRoomImage->execute([$roomId,$roomImagePath,$nextImageOrder++]);
        }
      }
      if($uploadedImagePath!==null&&$oldImagePath!=='')$imagePathsToDelete[]=$oldImagePath;
      if($msgClass!=='warning')$msg='Data berhasil disimpan.';
    }
    if($msgClass!=='warning')$msgClass='success';
  }catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    if($uploadedImagePath!==null){
      try{
        delete_uploaded_content_image($uploadedImagePath);
      }catch(Throwable $cleanupError){
        $msg=$e->getMessage().' Media baru juga tidak dapat dibersihkan: '.$cleanupError->getMessage();
        $msgClass='danger';
      }
    }
    foreach($uploadedRoomImagePaths as $roomImagePath){
      try{delete_uploaded_content_image($roomImagePath);}catch(Throwable $cleanupError){
        $msg.=' Foto baru juga tidak dapat dibersihkan: '.$cleanupError->getMessage();
        $msgClass='danger';
      }
    }
    if($msgClass!=='danger')$msg=$e->getMessage();
    $msgClass='danger';
  }
  if(in_array($msgClass,['success','warning'],true)){
    if($pdo->inTransaction())$pdo->commit();
    foreach(array_unique($imagePathsToDelete) as $imagePath){
      try{
        delete_uploaded_content_image((string)$imagePath);
      }catch(Throwable $cleanupError){
        $msg='Data tersimpan, tetapi '.$cleanupError->getMessage();
        $msgClass='warning';
        break;
      }
    }
    $_SESSION['admin_flash']=['message'=>$msg,'class'=>$msgClass];
    header('Location: manage.php?type='.rawurlencode($type));
    exit;
  }
}
$edit=null;if(isset($_GET['edit'])){$q=$pdo->prepare("SELECT * FROM `$type` WHERE id=?");$q->execute([(int)$_GET['edit']]);$edit=$q->fetch();}
$editSubgroup=null;
if($type==='restaurant_menu_items'&&isset($_GET['edit_subgroup'])){
  $editSubgroupQuery=$pdo->prepare('SELECT id,category,name,sort_order FROM restaurant_menu_subgroups WHERE id=?');
  $editSubgroupQuery->execute([(int)$_GET['edit_subgroup']]);
  $editSubgroup=$editSubgroupQuery->fetch(PDO::FETCH_ASSOC)?:null;
}
$editMenuVariants=[];
if($type==='restaurant_menu_items'&&is_array($edit)){
  $editMenuVariantsQuery=$pdo->prepare('SELECT label,price FROM restaurant_menu_item_variants WHERE menu_item_id=? ORDER BY sort_order,id');
  $editMenuVariantsQuery->execute([(int)$edit['id']]);
  $editMenuVariants=$editMenuVariantsQuery->fetchAll(PDO::FETCH_ASSOC);
  if($editMenuVariants===[]){
    $editMenuVariants=[['label'=>(string)$edit['price_label'],'price'=>(string)$edit['price']]];
    if($edit['price_2']!==null&&$edit['price_2_label']!==null){
      $editMenuVariants[]=['label'=>(string)$edit['price_2_label'],'price'=>(string)$edit['price_2']];
    }
  }
}
$menuVariantRows=$editMenuVariants;
if($type==='restaurant_menu_items'&&$_SERVER['REQUEST_METHOD']==='POST'){
  $postedVariantLabels=$_POST['variant_labels']??null;
  $postedVariantPrices=$_POST['variant_prices']??null;
  if(is_array($postedVariantLabels)&&is_array($postedVariantPrices)){
    $menuVariantRows=[];
    foreach($postedVariantLabels as $variantIndex=>$variantLabel){
      $menuVariantRows[]=[
        'label'=>is_scalar($variantLabel)?(string)$variantLabel:'',
        'price'=>is_scalar($postedVariantPrices[$variantIndex]??null)?(string)$postedVariantPrices[$variantIndex]:'',
      ];
    }
  }
}
if($type==='restaurant_menu_items'&&$menuVariantRows===[]){
  $menuVariantRows=[['label'=>'Reguler','price'=>'']];
}
$editRoomImages=[];
if($type==='promos'&&is_array($edit)){
  $roomImagesQuery=$pdo->prepare('SELECT id,image,sort_order FROM room_images WHERE room_type_id=? ORDER BY sort_order,id');
  $roomImagesQuery->execute([(int)$edit['id']]);
  $editRoomImages=$roomImagesQuery->fetchAll();
}
$selectedRoomAmenities=array_keys($roomAmenityOptions);
if($type==='promos'&&$_SERVER['REQUEST_METHOD']==='POST'&&array_key_exists('room_amenities_submitted',$_POST)){
  $postedRoomAmenities=$_POST['room_amenities']??[];
  $selectedRoomAmenities=[];
  if(is_array($postedRoomAmenities)){
    foreach($postedRoomAmenities as $amenity){
      if(is_string($amenity)&&array_key_exists($amenity,$roomAmenityOptions))$selectedRoomAmenities[]=$amenity;
    }
  }
}elseif($type==='promos'&&is_array($edit)){
  try{
    $storedRoomAmenities=json_decode((string)($edit['amenities_json']??'[]'),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($storedRoomAmenities)||array_values($storedRoomAmenities)!==$storedRoomAmenities){
      throw new UnexpectedValueException('Stored room amenities are not a list.');
    }
    foreach($storedRoomAmenities as $amenity){
      if(!is_string($amenity)||!array_key_exists($amenity,$roomAmenityOptions)){
        throw new UnexpectedValueException('Stored room amenities contain an unknown option.');
      }
    }
    $selectedRoomAmenities=array_values(array_unique($storedRoomAmenities));
  }catch(JsonException|UnexpectedValueException $e){
    error_log('Unable to decode room amenities for room '.$edit['id'].': '.$e->getMessage());
    $selectedRoomAmenities=[];
    $msg='Fasilitas kamar tersimpan tidak dapat dibaca. Pilih ulang fasilitas sebelum menyimpan.';
    $msgClass='danger';
  }
}
$rows=$pdo->query("SELECT * FROM `$type` ORDER BY ".($type==='promo_codes'?'id DESC':'sort_order,id'))->fetchAll(PDO::FETCH_ASSOC);
if($type==='restaurant_menu_items'){
  $menuVariantsById=[];
  $menuVariantListQuery=$pdo->query('SELECT menu_item_id,label,price FROM restaurant_menu_item_variants ORDER BY menu_item_id,sort_order,id');
  foreach($menuVariantListQuery->fetchAll(PDO::FETCH_ASSOC) as $menuVariantRow){
    $menuVariantsById[(int)$menuVariantRow['menu_item_id']][]=$menuVariantRow;
  }
  foreach($rows as &$row){
    $subgroup=$restaurantSubgroupsById[(int)$row['subgroup_id']]??null;
    $row['subgroup_id']=is_array($subgroup)?$subgroup['name']:'Subgroup tidak ditemukan';
    $row['variants_summary']=implode(' · ',array_map(
      static fn(array $variant): string => $variant['label'].': Rp '.number_format((int)$variant['price'],0,',','.'),
      $menuVariantsById[(int)$row['id']]??[]
    ));
  }
  unset($row);
}
$promoSummary=['enabled'=>0,'claim'=>0,'redeem'=>0];
$roomSummary=['types'=>count($rows),'available'=>0,'units'=>0];
if($type==='promos'){
  foreach($rows as $roomRow){
    if((int)$roomRow['is_available']===1)$roomSummary['available']++;
    $roomSummary['units']+=(int)$roomRow['inventory_count'];
  }
}
if($type==='promo_codes'){
  foreach($rows as $promoRow){
    if((int)$promoRow['is_active']===1)$promoSummary['enabled']++;
    if($promoRow['promo_type']==='voucher_claim')$promoSummary['claim']++;
    else $promoSummary['redeem']++;
  }
  foreach($rows as &$promoRow){
    $promoRow['audience']=$promoRow['audience']==='new_users'
      ?'User baru (30 hari)'
      :($promoRow['audience']==='assigned_users'?'User tertentu':'Semua pengguna');
    $promoRow['applies_to']=$promoRow['applies_to']==='restaurant'?'Restoran':'Kamar';
    $promoRow['promo_type']=$promoRow['promo_type']==='voucher_claim'?'Voucher Klaim':'Redeem Code';
    $promoRow['discount_type']=$promoRow['discount_type']==='percent'?'Persentase':'Nominal tetap';
    $promoRow['discount_value']=$promoRow['discount_type']==='Persentase'
      ?(int)$promoRow['discount_value'].'%'
      :'Rp '.number_format((int)$promoRow['discount_value'],0,',','.');
    $promoRow['valid_from']=$promoRow['valid_from']?:'Tanpa batas';
    $promoRow['valid_until']=$promoRow['valid_until']?:'Tanpa batas';
    $promoRow['minimum_transaction_amount']='Rp '.number_format((int)$promoRow['minimum_transaction_amount'],0,',','.');
    $promoRow['total_quota']=$promoRow['total_quota']===null?'Tanpa batas':(string)$promoRow['total_quota'];
    $promoRow['per_account_limit']=$promoRow['per_account_limit']===null?'Tanpa batas':(string)$promoRow['per_account_limit'];
    $promoRow['is_active']=(int)$promoRow['is_active']===1?'Aktif':'Nonaktif';
  }
  unset($promoRow);
}
$promoFormOpen=$edit!==null||$formValues!==[];
$roomFormOpen=$edit!==null||$formValues!==[];
$menuFormOpen=$edit!==null||($formValues['action']??'')==='save';
?>
<?php
$adminPageTitle = $typeLabels[$type];
$adminUseCropper = true;
include __DIR__ . '/layout-header.php';
?>
<?php if($type==='promo_codes'):?>
<section class="content-header promo-page-header">
  <div class="admin-page-heading promo-page-heading">
    <div><span class="admin-kicker">PROMOSI &amp; LOYALITAS</span><h1>Voucher &amp; Kode Promo</h1><p>Atur penawaran dan pantau voucher yang tersedia untuk tamu.</p></div>
    <a class="btn btn-primary promo-create-button" href="#contentForm" data-promo-open><i class="fas fa-plus mr-2" aria-hidden="true"></i>Buat voucher</a>
  </div>
  <div class="promo-summary-grid" aria-label="Ringkasan voucher">
    <article class="promo-summary-card"><span>Total promo</span><strong><?=count($rows)?></strong><small>Voucher dan kode tersimpan</small></article>
    <article class="promo-summary-card"><span>Diaktifkan</span><strong><?=$promoSummary['enabled']?></strong><small>Siap digunakan sesuai masa berlaku</small></article>
    <article class="promo-summary-card"><span>Voucher klaim</span><strong><?=$promoSummary['claim']?></strong><small>Tampil untuk diklaim oleh tamu</small></article>
    <article class="promo-summary-card"><span>Redeem code</span><strong><?=$promoSummary['redeem']?></strong><small>Dibagikan untuk dimasukkan saat pesan</small></article>
  </div>
</section>
<section class="content admin-promo-page">
<?php elseif($type==='promos'):?>
<section class="content-header room-page-header">
  <div class="admin-page-heading room-page-heading">
    <div>
      <span class="admin-kicker">INVENTARIS &amp; RESERVASI</span>
      <h1>Tipe kamar</h1>
      <p>Kelola informasi dan foto kamar. Harga harian serta kuota direct booking diatur melalui Allotment &amp; Harga.</p>
    </div>
    <a class="btn btn-primary room-create-button" href="#contentForm" data-room-open>
      <i class="fas fa-plus mr-2" aria-hidden="true"></i>Tambah tipe kamar
    </a>
  </div>
  <div class="room-summary-grid" aria-label="Ringkasan tipe kamar">
    <article class="room-summary-card"><span>Total tipe kamar</span><strong><?=$roomSummary['types']?></strong><small>Jenis kamar terdaftar</small></article>
    <article class="room-summary-card"><span>Aktif untuk reservasi</span><strong><?=$roomSummary['available']?></strong><small>Tipe kamar yang tampil kepada tamu</small></article>
    <article class="room-summary-card"><span>Total kuota default</span><strong><?=number_format($roomSummary['units'])?></strong><small>Nilai fallback tipe kamar, bukan kuota harian</small></article>
  </div>
</section>
<section class="content room-type-page">
<?php else:?>
<section class="content-header">
  <div class="admin-page-heading">
    <div><span class="admin-kicker">KONTEN WEBSITE</span><h1>Kelola <?=h($typeLabels[$type])?></h1><p><?=count($rows)?> item tersimpan. Perubahan akan tampil pada website.</p></div>
    <?php if($type==='restaurant_menu_items'):?>
    <div class="admin-menu-header-actions">
      <button class="btn btn-light admin-menu-fee-toggle" type="button" id="restaurantFeeSettingsToggle" aria-controls="restaurantFeeSettingsCard" aria-expanded="false"><i class="fas fa-sliders-h mr-2" aria-hidden="true"></i>Tax &amp; Service</button>
      <a class="btn btn-primary" href="#contentForm" data-menu-open><i class="fas fa-plus mr-2"></i><?=$edit?'Edit item':'Tambah menu'?></a>
    </div>
    <?php else:?>
    <a class="btn btn-primary" href="#contentForm"><i class="fas fa-plus mr-2"></i><?=$edit?'Edit item':'Tambah item'?></a>
    <?php endif;?>
  </div>
</section>
<section class="content">
<?php endif;?>
<?php if($msg):?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass==='danger'?'alert':'status'?>" aria-live="<?=$msgClass==='danger'?'assertive':'polite'?>"><?=h($msg)?></div><?php endif;?>
<?php if($type==='restaurant_menu_items'):?>
<?php if(!$restaurantFeeSchemaReady):?>
<div class="alert alert-warning" role="status">Jalankan seluruh migration tax dan service restoran sebelum mengaktifkan tarif checkout.</div>
<?php elseif($restaurantFeeSettingsError):?>
<div class="alert alert-warning" role="alert">Persentase tersimpan tidak valid. Masukkan nilai yang benar lalu simpan untuk memperbaikinya.</div>
<?php endif;?>
<section class="card admin-table-card admin-menu-subgroup-card admin-menu-fee-card" id="restaurantFeeSettingsCard" hidden>
  <div class="card-header">
    <div>
      <h3 class="card-title">Tax &amp; service pesanan restoran</h3>
      <span class="text-muted">Persentase dihitung setelah diskon voucher; tax dihitung dari subtotal setelah diskon ditambah service.</span>
    </div>
    <button class="admin-menu-fee-close" type="button" data-fee-settings-close aria-label="Tutup pengaturan Tax dan Service" title="Tutup"><i class="fas fa-times" aria-hidden="true"></i></button>
  </div>
  <div class="card-body">
    <form method="post" class="admin-menu-subgroup-form">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="save_restaurant_fee_settings">
      <div class="form-group">
        <label for="serviceChargePercent">Service (%)</label>
        <input class="form-control" id="serviceChargePercent" name="service_charge_percent" type="number" min="0" max="100" step="1" value="<?=h($formValues['service_charge_percent']??$restaurantFeeSettings['service_charge_percent'])?>" required <?=$restaurantFeeSchemaReady?'':'disabled'?>>
      </div>
      <div class="form-group">
        <label for="restaurantTaxPercent">Tax (%)</label>
        <input class="form-control" id="restaurantTaxPercent" name="tax_percent" type="number" min="0" max="100" step="1" value="<?=h($formValues['tax_percent']??$restaurantFeeSettings['tax_percent'])?>" required <?=$restaurantFeeSchemaReady?'':'disabled'?>>
      </div>
      <div class="admin-menu-subgroup-actions">
        <button class="btn btn-primary" type="submit" <?=$restaurantFeeSchemaReady?'':'disabled'?>>Simpan persentase</button>
      </div>
    </form>
  </div>
</section>
<section class="card admin-table-card admin-menu-subgroup-card" id="subgroupForm">
  <div class="card-header">
    <h3 class="card-title">Subgroup menu restoran</h3>
    <span class="text-muted">Buat kelompok seperti Seikatsu, Coffee, Non Coffee, atau Middle East.</span>
  </div>
  <div class="card-body">
    <form method="post" class="admin-menu-subgroup-form">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="save_subgroup">
      <input type="hidden" name="subgroup_id" value="<?=h($editSubgroup['id']??'0')?>">
      <div class="form-group">
        <label for="subgroupCategory">Kategori</label>
        <?php $selectedSubgroupCategory=$formValues['subgroup_category']??$editSubgroup['category']??'food';?>
        <select class="form-control" id="subgroupCategory" name="subgroup_category" required>
          <option value="food" <?=$selectedSubgroupCategory==='food'?'selected':''?>>Makanan</option>
          <option value="beverage" <?=$selectedSubgroupCategory==='beverage'?'selected':''?>>Minuman</option>
        </select>
      </div>
      <div class="form-group">
        <label for="subgroupName">Nama subgroup</label>
        <input class="form-control" id="subgroupName" name="subgroup_name" maxlength="100" value="<?=h($formValues['subgroup_name']??$editSubgroup['name']??'')?>" placeholder="Contoh: Seikatsu, Coffee, Non Coffee" required>
      </div>
      <div class="form-group">
        <label for="subgroupSortOrder">Urutan tampil</label>
        <input class="form-control" id="subgroupSortOrder" name="subgroup_sort_order" type="number" min="0" max="1000000" value="<?=h($formValues['subgroup_sort_order']??$editSubgroup['sort_order']??'0')?>">
      </div>
      <div class="admin-menu-subgroup-actions">
        <button class="btn btn-primary" type="submit"><?=$editSubgroup?'Simpan perubahan':'Tambah subgroup'?></button>
        <?php if($editSubgroup):?><a class="btn btn-light" href="manage.php?type=restaurant_menu_items#subgroupForm">Batal</a><?php endif;?>
      </div>
    </form>
    <div class="table-responsive mt-3">
      <table class="table table-hover admin-content-table">
        <thead><tr><th>Nama subgroup</th><th>Kategori</th><th>Urutan</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php foreach($restaurantSubgroups as $subgroup):?>
          <tr>
            <td><?=h($subgroup['name'])?></td>
            <td><?=h($restaurantCategories[$subgroup['category']]??$subgroup['category'])?></td>
            <td><?=(int)$subgroup['sort_order']?></td>
            <td class="admin-row-actions">
              <a class="btn btn-light btn-sm" href="manage.php?type=restaurant_menu_items&amp;edit_subgroup=<?=(int)$subgroup['id']?>#subgroupForm">Edit</a>
              <form class="d-inline" method="post" onsubmit="return confirm('Hapus subgroup ini? Subgroup yang masih dipakai menu tidak dapat dihapus.')">
                <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                <input type="hidden" name="action" value="delete_subgroup">
                <input type="hidden" name="subgroup_id" value="<?=(int)$subgroup['id']?>">
                <button class="btn btn-outline-danger btn-sm" type="submit">Hapus</button>
              </form>
            </td>
          </tr>
          <?php endforeach;?>
          <?php if($restaurantSubgroups===[]):?><tr><td colspan="4" class="admin-empty-row">Belum ada subgroup. Buat subgroup sebelum menambahkan menu.</td></tr><?php endif;?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php endif;?>
<?php if($type==='promo_codes'):?>
<details class="promo-form-disclosure" id="contentForm" <?=$promoFormOpen?'open':''?>>
  <summary class="promo-form-summary"><span class="promo-form-summary-icon"><i class="fas <?=$edit?'fa-pen':'fa-ticket-alt'?>" aria-hidden="true"></i></span><span class="promo-form-summary-copy"><strong><?=$edit?'Edit voucher':'Buat voucher baru'?></strong><small><?=$edit?'Perbarui detail dan ketentuan voucher ini.':'Isi detail promo. Voucher baru akan muncul pada daftar setelah disimpan.'?></small></span><span class="promo-form-summary-action" data-open-label="Tutup form" data-closed-label="Buka form"><?=$promoFormOpen?'Tutup form':'Buka form'?></span></summary>
<?php elseif($type==='promos'):?>
<details class="promo-form-disclosure room-form-disclosure" id="contentForm" <?=$roomFormOpen?'open':''?>>
  <summary class="promo-form-summary room-form-summary">
    <span class="promo-form-summary-icon"><i class="fas <?=$edit?'fa-pen':'fa-bed'?>" aria-hidden="true"></i></span>
    <span class="promo-form-summary-copy"><strong><?=$edit?'Edit tipe kamar':'Tambah tipe kamar'?></strong><small><?=$edit?'Perbarui informasi tipe kamar. Atur kuota dan harga harian melalui Allotment & Harga.':'Isi informasi kamar, foto, dan fasilitas. Atur kuota dan harga harian melalui Allotment & Harga.'?></small></span>
    <span class="promo-form-summary-action room-form-summary-action" data-open-label="Tutup formulir" data-closed-label="Buka formulir"><?=$roomFormOpen?'Tutup formulir':'Buka formulir'?></span>
  </summary>
<?php elseif($type==='restaurant_menu_items'):?>
<details class="promo-form-disclosure admin-menu-form-disclosure" id="contentForm" <?=$menuFormOpen?'open':''?>>
  <summary class="promo-form-summary admin-menu-form-summary">
    <span class="promo-form-summary-icon"><i class="fas <?=$edit?'fa-pen':'fa-utensils'?>" aria-hidden="true"></i></span>
    <span class="promo-form-summary-copy"><strong><?=$edit?'Edit menu':'Tambah menu restoran'?></strong><small><?=$edit?'Perbarui detail, subgroup, dan varian harga menu ini.':'Buka formulir hanya saat ingin menambah atau mengubah menu.'?></small></span>
    <span class="promo-form-summary-action admin-menu-form-summary-action" data-open-label="Tutup formulir" data-closed-label="Tambah menu"><?=$menuFormOpen?'Tutup formulir':'Tambah menu'?></span>
  </summary>
<?php endif;?>
<div class="card card-primary admin-form-card <?=$type==='promo_codes'?'promo-form-card':($type==='promos'?'room-form-card':'')?>" <?=$type==='promo_codes'||$type==='promos'||$type==='restaurant_menu_items'?'':'id="contentForm"'?>><div class="card-header"><h3 class="card-title"><?=$edit?'Edit':'Tambah'?> <?=h(strtolower($typeLabels[$type]))?></h3></div><form method="post" enctype="multipart/form-data"><div class="card-body <?=$type==='promo_codes'?'promo-form-grid':($type==='promos'?'room-form-grid':'')?>"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="id" value="<?=h($edit['id']??'')?>"><input type="hidden" name="action" value="save">
<?php if($type==='promos'):?><div class="alert alert-info admin-form-wide" role="note">Harga Room Only dan kuota harian dikelola melalui menu Allotment &amp; Harga. Tipe kamar baru memiliki nilai default 0 hingga harga dan kuota harian diatur. Harga Breakfast tetap diatur di formulir ini.</div><?php endif;?>
<?php
$selectedDiscountType=$formValues['discount_type']??$edit['discount_type']??'fixed';
$selectedPromoType=$formValues['promo_type']??$edit['promo_type']??'promo_code';
?>
<?php foreach($fields as $f):
  $locale=null;
  $baseField=$f;
  if(preg_match('/_(en|zh)$/',$f,$match)){$locale=$match[1];$baseField=substr($f,0,-3);}
  if($type==='promos'&&in_array($baseField,['price_per_night','inventory_count'],true))continue;
  $label=($locale?$languageLabels[$locale].' — ':'').($fieldLabels[$baseField]??ucwords(str_replace('_',' ',$baseField)));
  $inputId=$baseField==='image'
    ?'imageFile'
    :($baseField==='subgroup_id'&&$type==='restaurant_menu_items'?'subgroupId':$f);
  $wideField=in_array($baseField,['description','amenities_json','image'],true)
    ||($type==='restaurant_menu_items'&&in_array($baseField,['name','subgroup_id'],true));
  $promoScopeField=$type==='promo_codes'&&$baseField==='applies_to';
  $defaultValue=$type==='promos'?($roomTypeFormDefaults[$f]??''):($type==='promo_codes'&&$baseField==='minimum_transaction_amount'?'0':'');
?>
<?php if($type==='promo_codes'&&$baseField==='discount_value')continue;?>
<?php if($type==='promo_codes'&&$baseField==='valid_from'):?>
<fieldset class="promo-validity-group">
  <legend>Masa berlaku</legend>
  <div class="promo-validity-fields">
<?php endif;?>
<div class="form-group <?=$wideField?'admin-form-wide':''?> <?=$type==='promo_codes'?'promo-form-field promo-form-field-'.h($baseField):''?>" <?=$promoScopeField?'data-promo-scope':''?>>
  <?php if(!($type==='promos'&&$baseField==='amenities_json')):?><label for="<?=h($inputId)?>"><?=h($label)?></label><?php endif;?>
  <?php if($baseField==='category'&&in_array($type,['gallery','restaurant_menu_items'],true)):
    $selectedCategory=$formValues[$f]??$edit[$f]??'';
    $categoryOptions=$type==='gallery'?$galleryCategories:$restaurantCategories;
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required>
      <option value="" disabled <?=$selectedCategory===''?'selected':''?>>Pilih kategori <?= $type==='gallery'?'foto':'menu' ?></option>
      <?php foreach($categoryOptions as $categoryValue=>$categoryLabel):?>
        <option value="<?=h($categoryValue)?>" <?=$selectedCategory===$categoryValue?'selected':''?>><?=h($categoryLabel)?></option>
      <?php endforeach;?>
    </select>
  <?php elseif($baseField==='subgroup_id'&&$type==='restaurant_menu_items'):
    $selectedMenuSubgroup=$formValues[$f]??$edit[$f]??'';
    $selectedMenuCategory=$formValues['category']??$edit['category']??'';
  ?>
    <select class="form-control" id="subgroupId" name="subgroup_id" required>
      <option value="" disabled <?=$selectedMenuSubgroup===''?'selected':''?>>Pilih subgroup yang sudah dibuat</option>
      <?php foreach($restaurantSubgroups as $subgroup):?>
        <option value="<?=(int)$subgroup['id']?>" data-subgroup-category="<?=h($subgroup['category'])?>"
          <?=$selectedMenuSubgroup===(string)$subgroup['id']||$selectedMenuSubgroup===(int)$subgroup['id']?'selected':''?>
          <?=$selectedMenuCategory!==''&&$selectedMenuCategory!==$subgroup['category']?'disabled':''?>
        ><?=h($subgroup['name'])?> · <?=h($restaurantCategories[$subgroup['category']]??$subgroup['category'])?></option>
      <?php endforeach;?>
    </select>
    <?php if($restaurantSubgroups===[]):?><small class="form-text text-danger">Buat subgroup terlebih dahulu sebelum menambahkan menu.</small><?php endif;?>
  <?php elseif($baseField==='name'&&$type==='restaurant_menu_items'):?>
    <input class="form-control" id="name" name="name" type="text" maxlength="150" value="<?=h($formValues['name']??$edit['name']??'')?>" required>
    <fieldset class="admin-form-wide admin-menu-pricing">
      <legend><i class="fas fa-tags" aria-hidden="true"></i> Harga &amp; varian</legend>
      <p class="admin-menu-pricing-help">Tambahkan satu atau lebih pilihan varian. Setiap varian wajib memiliki nama dan harga.</p>
      <div class="admin-menu-price-options" id="restaurantMenuVariantList">
        <?php foreach($menuVariantRows as $variantIndex=>$variant):?>
        <div class="admin-menu-price-card" data-menu-variant-row>
          <div class="admin-menu-price-card-heading">
            <span>Varian <span data-variant-number><?=(int)$variantIndex+1?></span></span>
            <button class="admin-menu-price-remove" type="button" data-remove-menu-variant aria-label="Hapus varian <?=(int)$variantIndex+1?>" title="Hapus varian"><i class="fas fa-times" aria-hidden="true"></i></button>
          </div>
          <div class="admin-menu-price-fields">
            <div>
              <label for="variantLabel<?=(int)$variantIndex?>">Nama varian</label>
              <input class="form-control" id="variantLabel<?=(int)$variantIndex?>" name="variant_labels[]" type="text" maxlength="50" value="<?=h($variant['label'])?>" placeholder="Reguler" required>
            </div>
            <div>
              <label for="variantPrice<?=(int)$variantIndex?>">Harga (Rupiah)</label>
              <input class="form-control" id="variantPrice<?=(int)$variantIndex?>" name="variant_prices[]" type="number" min="1" max="2147483647" step="1" value="<?=h($variant['price'])?>" placeholder="25000" required>
            </div>
          </div>
        </div>
        <?php endforeach;?>
      </div>
      <template id="restaurantMenuVariantTemplate">
        <div class="admin-menu-price-card" data-menu-variant-row>
          <div class="admin-menu-price-card-heading">
            <span>Varian <span data-variant-number></span></span>
            <button class="admin-menu-price-remove" type="button" data-remove-menu-variant aria-label="Hapus varian" title="Hapus varian"><i class="fas fa-times" aria-hidden="true"></i></button>
          </div>
          <div class="admin-menu-price-fields">
            <div>
              <label data-variant-label-for>Nama varian</label>
              <input class="form-control" name="variant_labels[]" type="text" maxlength="50" placeholder="Jumbo" required>
            </div>
            <div>
              <label data-variant-price-for>Harga (Rupiah)</label>
              <input class="form-control" name="variant_prices[]" type="number" min="1" max="2147483647" step="1" placeholder="35000" required>
            </div>
          </div>
        </div>
      </template>
      <button class="admin-menu-price-add" type="button" id="addMenuVariant"><i class="fas fa-plus" aria-hidden="true"></i> Tambah varian harga</button>
      <small class="admin-menu-pricing-note">Daftar varian dapat ditambah sesuai kebutuhan. Tamu memilih jumlah untuk setiap varian.</small>
    </fieldset>
  <?php elseif($baseField==='description'):?>
    <textarea class="form-control" id="<?=h($f)?>" name="<?=$f?>" rows="3"><?=h($formValues[$f]??$edit[$f]??'')?></textarea>
  <?php elseif($baseField==='amenities_json'&&$type==='promos'):?>
    <fieldset class="admin-room-amenities">
      <legend><?=h($label)?></legend>
      <input type="hidden" name="room_amenities_submitted" value="1">
      <div class="row">
        <?php foreach($roomAmenityOptions as $amenityKey=>$amenityLabel):?>
          <div class="col-sm-6 col-lg-4 mb-2">
            <label class="font-weight-normal d-flex align-items-center mb-0">
              <input class="mr-2" type="checkbox" name="room_amenities[]" value="<?=h($amenityKey)?>" <?=in_array($amenityKey,$selectedRoomAmenities,true)?'checked':''?>>
              <span><?=h($amenityLabel)?></span>
            </label>
          </div>
        <?php endforeach;?>
      </div>
      <small class="form-text text-muted">Pilih fasilitas yang tersedia pada tipe kamar ini. Kosongkan semua pilihan jika tidak ada fasilitas yang ingin ditampilkan.</small>
    </fieldset>
  <?php elseif($baseField==='image'):?>
    <input type="hidden" name="old_image" value="<?=h($edit[$f]??'')?>">
    <?php if($type==='restaurant_menu_items'):?><input type="hidden" name="image_cropped" value="0" id="imageCropped"><?php endif;?>
    <input type="file" class="form-control-file" id="imageFile" name="image_file" accept="<?=$type==='promo_banners'?'image/jpeg,image/png,image/webp,video/mp4,.mp4':'image/jpeg,image/png,image/webp'?>" <?=$type==='promo_banners'&&!$edit?'required':''?>>
    <div class="admin-image-crop-stage mt-2" id="cropStage" hidden><img id="cropPreview" alt="Pratinjau gambar untuk crop" style="display:none"></div>
    <?php if($type==='promo_banners'):?><video id="videoPreview" class="current-image-preview" controls muted playsinline preload="metadata" style="display:none"></video><?php endif;?>
    <button type="button" class="btn btn-secondary btn-sm mt-2" id="cropBtn" style="display:none">Crop gambar</button>
    <small id="cropStatus" class="form-text text-muted"></small>
    <?php if($type==='promo_banners'):?><small class="form-text text-muted">JPG/PNG/WEBP maksimal 5 MB atau MP4 maksimal 30 MB. Gambar diunggah utuh tanpa crop; transparansi PNG mengikuti tema terang/gelap.</small><?php elseif($type==='restaurant_menu_items'):?><small class="form-text text-muted">Foto menu opsional. Jika diunggah, gunakan JPG, PNG, atau WEBP maksimal 5 MB dan crop persegi 1:1.</small><?php endif;?>
    <?php if(!empty($edit[$f])):?>
      <p class="mt-2">Media saat ini: <?=h($edit[$f])?></p>
      <?php if($type==='promo_banners'&&admin_media_is_mp4($edit[$f])):?>
        <video class="current-image-preview" src="<?=h(admin_image_src($edit[$f]))?>" controls muted playsinline preload="metadata"></video>
      <?php else:?>
        <img class="current-image-preview" src="<?=h(admin_image_src($edit[$f]))?>" alt="Gambar saat ini">
      <?php endif;?>
    <?php endif;?>
    <?php if($type==='promos'):?>
      <label for="roomImageFiles" class="mt-3">Tambah foto galeri kamar</label>
      <input type="file" class="form-control-file" id="roomImageFiles" name="room_image_files[]" accept="image/jpeg,image/png,image/webp" multiple>
      <small class="form-text text-muted">Pilih hingga 10 foto sekaligus. JPG, PNG, atau WEBP; maksimal 5MB per foto.</small>
      <div class="room-image-preview-grid mt-2" id="roomImagePreviewGrid" aria-live="polite"></div>
      <?php if($editRoomImages!==[]):?>
        <p class="mt-3 mb-2">Foto galeri tersimpan:</p>
        <div class="room-image-preview-grid">
          <?php foreach($editRoomImages as $roomImage):?>
            <label class="room-image-preview-item">
              <img src="<?=h(admin_image_src($roomImage['image']))?>" alt="Foto kamar tersimpan">
              <span><input type="checkbox" name="remove_room_image_ids[]" value="<?=(int)$roomImage['id']?>"> Hapus foto</span>
            </label>
          <?php endforeach;?>
        </div>
      <?php endif;?>
    <?php endif;?>
  <?php elseif(in_array($baseField,['valid_from','valid_until'],true)&&$type==='promo_codes'):?>
    <input class="form-control" id="<?=h($f)?>" name="<?=$f?>" type="date" value="<?=h($formValues[$f]??$edit[$f]??'')?>">
    <small class="form-text text-muted"><?=$baseField==='valid_until'?'Promo tetap berlaku sampai akhir tanggal ini (WIB).':'Kosongkan jika tidak ada tanggal mulai.'?></small>
  <?php elseif($baseField==='promo_type'&&$type==='promo_codes'):
    $selectedPromoType=$formValues[$f]??$edit[$f]??'promo_code';
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required>
      <option value="promo_code" <?=$selectedPromoType==='promo_code'?'selected':''?>>Redeem Code — tamu memasukkan kode yang dibagikan di media sosial</option>
      <option value="voucher_claim" <?=$selectedPromoType==='voucher_claim'?'selected':''?>>Voucher Klaim — tampil di carousel landing page dan disimpan ke Voucher Saya</option>
    </select>
    <small class="form-text text-muted">Redeem Code dimasukkan tamu saat pemesanan. Voucher Klaim ditampilkan agar tamu dapat mengklaimnya.</small>
  <?php elseif($baseField==='audience'&&$type==='promo_codes'):
    $selectedAudience=$formValues[$f]??$edit[$f]??'all_users';
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required>
      <option value="new_users" <?=$selectedAudience==='new_users'?'selected':''?>>User baru saja — akun dibuat dalam 30 hari terakhir</option>
      <option value="all_users" <?=$selectedAudience==='all_users'?'selected':''?>>Semua user — termasuk akun lama</option>
      <option value="assigned_users" <?=$selectedAudience==='assigned_users'?'selected':''?>>User tertentu — hanya akun yang ditetapkan admin</option>
    </select>
    <small class="form-text text-muted">Target berlaku untuk Voucher Klaim dan Redeem Code. Untuk user tertentu, berikan voucher atau kode kepada akun melalui menu Akun Tamu.</small>
  <?php elseif($baseField==='applies_to'&&$type==='promo_codes'):
    $selectedScope=$formValues[$f]??$edit[$f]??'room';
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required>
      <option value="room" <?=$selectedScope==='room'?'selected':''?>>Reservasi Kamar</option>
      <option value="restaurant" <?=$selectedScope==='restaurant'?'selected':''?>>Pesanan Restoran</option>
    </select>
    <small class="form-text text-muted">Voucher hanya dapat dipakai pada layanan yang dipilih.</small>
  <?php elseif($baseField==='discount_type'&&$type==='promo_codes'):
    $selectedType=$selectedDiscountType;
    $discountValue=$formValues['discount_value']??$edit['discount_value']??'';
    $discountValueMax=$selectedType==='percent'?'100':'999999999999';
  ?>
    <input type="hidden" id="discount_type" name="discount_type" value="<?=h($selectedType)?>">
    <div class="promo-discount-combo">
      <div class="promo-discount-toggle" role="group" aria-label="Pilih jenis diskon">
        <button type="button" data-promo-discount-choice="fixed" aria-label="Potongan nominal dalam Rupiah" aria-pressed="<?=$selectedType==='fixed'?'true':'false'?>"><span aria-hidden="true">Rp</span></button>
        <button type="button" data-promo-discount-choice="percent" aria-label="Potongan persentase" aria-pressed="<?=$selectedType==='percent'?'true':'false'?>"><span aria-hidden="true">%</span></button>
      </div>
      <label class="sr-only" for="discount_value">Nilai diskon</label>
      <input class="form-control" id="discount_value" name="discount_value" type="number" min="1" max="<?=$discountValueMax?>" step="1" value="<?=h($discountValue)?>" required aria-describedby="discountValueHelp">
    </div>
    <small class="form-text text-muted" id="discountValueHelp"><?=$selectedType==='percent'?'Masukkan persentase antara 1–100.':'Masukkan nominal diskon dalam Rupiah.'?></small>
    <small class="form-text text-muted">Diskon diterapkan pada subtotal layanan yang dipilih.</small>
  <?php elseif($baseField==='is_available'||$baseField==='is_special'||($baseField==='is_active'&&in_array($type,['promo_codes','promo_banners'],true))):
    $booleanDefault=$baseField==='is_special'?'0':'1';
    $booleanValue=(string)($formValues[$f]??$edit[$f]??$booleanDefault);
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>">
      <option value="1" <?=$booleanValue==='1'?'selected':''?>><?=$baseField==='is_special'?'Ditonjolkan':(in_array($type,['promo_codes','promo_banners'],true)?'Aktif':'Ya')?></option>
      <option value="0" <?=$booleanValue==='0'?'selected':''?>><?=$baseField==='is_special'?'Tidak':(in_array($type,['promo_codes','promo_banners'],true)?'Nonaktif':'Tidak')?></option>
    </select>
  <?php else:
    $requiredAttribute=in_array($baseField,['title','name','code'],true)&&!$locale?'required':'';
    $numberAttributes='';
    if($baseField==='price')$numberAttributes='type="number" min="1" step="1" required';
    elseif(in_array($baseField,['price_per_night','inventory_count','breakfast_rate'],true))$numberAttributes='type="number" min="0" max="999999999999" step="1" required';
    elseif(in_array($baseField,['breakfast_guests','max_adults'],true))$numberAttributes='type="number" min="1" max="20" step="1" required';
    elseif($baseField==='minimum_transaction_amount')$numberAttributes='type="number" min="0" max="999999999999" step="1" required';
    elseif($baseField==='total_quota')$numberAttributes='type="number" min="1" max="4294967295" step="1"';
    elseif($baseField==='per_account_limit')$numberAttributes='type="number" min="1" max="65535" step="1"';
    elseif($baseField==='sort_order')$numberAttributes='type="number" min="0" max="1000000"';
    elseif($baseField==='code')$numberAttributes='type="text" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,31}" required';
    elseif($requiredAttribute!=='')$numberAttributes='type="text" required';
  ?>
    <input class="form-control" id="<?=h($f)?>" name="<?=$f?>" value="<?=h($formValues[$f]??$edit[$f]??$defaultValue)?>" <?=$numberAttributes?>>
    <?php if($baseField==='minimum_transaction_amount'&&$type==='promo_codes'):?><small class="form-text text-muted">Berdasarkan subtotal layanan yang dipilih sebelum diskon; 0 berarti tanpa minimum.</small><?php endif;?>
    <?php if($type==='promos'&&$baseField==='breakfast_rate'):?><small class="form-text text-muted">Ditambahkan per tamu dan per malam saat paket Breakfast dipilih.</small><?php endif;?>
    <?php if($type==='promos'&&$baseField==='breakfast_guests'):?><small class="form-text text-muted">Jumlah sarapan per kamar per malam untuk tipe kamar ini; tamu tambahan dihitung per orang.</small><?php endif;?>
    <?php if($type==='promos'&&$baseField==='max_adults'):?><small class="form-text text-muted">Berlaku untuk setiap kamar dalam reservasi.</small><?php endif;?>
    <?php if(in_array($baseField,['total_quota','per_account_limit'],true)&&$type==='promo_codes'):?><small class="form-text text-muted">Kosongkan agar tidak dibatasi.</small><?php endif;?>
  <?php endif;?>
</div>
<?php if($type==='promo_codes'&&$baseField==='valid_until'):?>
  </div>
</fieldset>
<?php endif;?>
<?php endforeach;?>
</div><div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-check mr-2"></i>Simpan perubahan</button><?php if($edit):?><a class="btn btn-light" href="manage.php?type=<?=h($type)?>">Batal</a><?php endif;?></div></form></div>
<?php if(in_array($type,['promo_codes','promos','restaurant_menu_items'],true)):?></details><?php endif;?>
<?php if($type==='promo_codes'):?>
<section class="card admin-table-card promo-list-card">
  <div class="card-header admin-table-heading promo-list-heading">
    <div><h2 class="card-title">Daftar promo</h2><p>Kelola kode, manfaat, masa berlaku, dan status penawaran.</p></div>
    <label class="admin-search promo-search"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">Cari kode atau jenis voucher</span><input type="search" id="tableSearch" placeholder="Cari kode atau jenis voucher..." autocomplete="off"></label>
    <span class="admin-table-count" id="searchResultCount" aria-live="polite"><?=count($rows)?> promo</span>
  </div>
  <div class="card-body table-responsive promo-table-wrap"><table class="table table-hover admin-content-table promo-table">
    <thead><tr><th scope="col">Kode promo</th><th scope="col">Jenis</th><th scope="col">Berlaku untuk</th><th scope="col">Potongan</th><th scope="col">Masa berlaku</th><th scope="col">Kuota</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
    <tbody id="contentRows">
      <?php foreach($rows as $r):
        $promoStatus='Aktif';
        $promoStatusClass='is-active';
        $today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if($r['is_active']!=='Aktif'){$promoStatus='Nonaktif';$promoStatusClass='is-inactive';}
        elseif($r['valid_until']!=='Tanpa batas'&&$r['valid_until']<$today){$promoStatus='Kedaluwarsa';$promoStatusClass='is-expired';}
        elseif($r['valid_from']!=='Tanpa batas'&&$r['valid_from']>$today){$promoStatus='Terjadwal';$promoStatusClass='is-scheduled';}
        $promoTypeClass=$r['promo_type']==='Voucher Klaim'?'is-claim':'is-redeem';
      ?>
      <tr data-content-row>
        <td><span class="promo-code-value"><?=h($r['code'])?></span><small class="promo-row-id">ID #<?=(int)$r['id']?></small></td>
        <td><span class="promo-type-pill <?=$promoTypeClass?>"><?=h($r['promo_type'])?></span><small class="promo-cell-note">Target: <?=h($r['audience'])?></small></td>
        <td><?=h($r['applies_to'])?></td>
        <td><strong class="promo-discount-value"><?=h($r['discount_value'])?></strong></td>
        <td><span class="promo-date-range"><?=h($r['valid_from'])?></span><small class="promo-cell-note">sampai <?=h($r['valid_until'])?></small></td>
        <td><span><?=h($r['total_quota'])?></span><small class="promo-cell-note">Per akun: <?=h($r['per_account_limit'])?></small></td>
        <td><span class="promo-status-pill <?=$promoStatusClass?>"><span aria-hidden="true"></span><?=h($promoStatus)?></span></td>
        <td class="promo-row-actions"><div class="promo-action-buttons"><a class="btn btn-light btn-sm" href="manage.php?type=promo_codes&amp;edit=<?=(int)$r['id']?>" aria-label="Edit voucher <?=h($r['code'])?>"><i class="fas fa-pen" aria-hidden="true"></i><span>Edit</span></a><form class="d-inline" method="post" onsubmit="return confirm('Hapus voucher <?=h(addslashes($r['code']))?>? Tindakan ini tidak dapat dibatalkan.')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Hapus voucher <?=h($r['code'])?>"><i class="fas fa-trash-alt" aria-hidden="true"></i><span>Hapus</span></button></form></div></td>
      </tr>
      <?php endforeach;?>
      <tr id="noSearchResults" hidden><td colspan="8" class="admin-empty-row">Tidak ada promo yang cocok. Coba kata kunci lain.</td></tr>
      <?php if(!$rows):?><tr><td colspan="8" class="admin-empty-row promo-empty-state"><span class="promo-empty-icon"><i class="fas fa-ticket-alt" aria-hidden="true"></i></span><strong>Belum ada voucher</strong><span>Buat voucher pertama untuk mulai menawarkan promo kepada tamu.</span><a class="btn btn-primary" href="#contentForm" data-promo-open>Buat voucher</a></td></tr><?php endif;?>
    </tbody>
  </table></div>
</section>
<?php elseif($type==='promos'):?>
<section class="card admin-table-card room-list-card">
  <div class="card-header admin-table-heading room-list-heading">
    <div><h2 class="card-title">Daftar tipe kamar</h2><p>Informasi kamar yang tersimpan dan tampil pada website.</p></div>
    <label class="admin-search room-search"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">Cari tipe kamar</span><input type="search" id="tableSearch" placeholder="Cari tipe kamar..." autocomplete="off"></label>
    <span class="admin-table-count" id="searchResultCount" aria-live="polite"><?=count($rows)?> tipe kamar</span>
  </div>
  <div class="card-body table-responsive room-list-wrap">
    <table class="table table-hover admin-content-table room-type-table">
      <thead><tr><th scope="col">Tipe kamar</th><th scope="col">Default Room Only &amp; kuota</th><th scope="col">Status</th><th scope="col">Deskripsi</th><th scope="col">Integrasi D-EDGE</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
      <tbody id="contentRows">
        <?php foreach($rows as $r):?>
        <tr data-content-row>
          <td>
            <div class="room-type-identity">
              <?php if(!empty($r['image'])):?>
                <img class="room-type-image" src="<?=h(admin_image_src($r['image']))?>" alt="<?=h($r['title'])?>">
              <?php else:?>
                <span class="room-type-image room-type-image-empty" aria-hidden="true"><i class="fas fa-bed"></i></span>
              <?php endif;?>
              <div class="room-type-identity-copy">
                <strong><?=h($r['title'])?></strong>
                <?php if(trim((string)$r['tag'])!==''):?><span class="room-category-pill"><?=h($r['tag'])?></span><?php endif;?>
                <small>ID #<?=(int)$r['id']?> · Urutan <?=(int)$r['sort_order']?></small>
              </div>
            </div>
          </td>
          <td class="room-type-rate">
            <strong>Harga default Rp <?=number_format((int)$r['price_per_night'],0,',','.')?></strong>
            <small>Kuota default <?=number_format((int)$r['inventory_count'])?> unit</small>
            <small>Breakfast Rp <?=number_format((int)$r['breakfast_rate'],0,',','.')?> / tamu / malam</small>
            <small>Sarapan untuk <?=(int)$r['breakfast_guests']?> tamu / kamar</small>
            <small>Maks. <?=(int)$r['max_adults']?> dewasa / kamar</small>
          </td>
          <td>
            <span class="room-type-status <?=$r['is_available']?'is-available':'is-unavailable'?>">
              <span aria-hidden="true"></span><?=$r['is_available']?'Aktif':'Disembunyikan'?>
            </span>
          </td>
          <td class="room-type-description">
            <p><?=trim((string)$r['description'])!==''?h($r['description']):'Belum ada deskripsi.'?></p>
          </td>
          <td class="room-type-integration">
            <small>Kode kamar <strong><?=trim((string)$r['dedge_room_code'])!==''?h($r['dedge_room_code']):'—'?></strong></small>
            <small>Rate plan <strong><?=trim((string)$r['dedge_rate_plan_code'])!==''?h($r['dedge_rate_plan_code']):'—'?></strong></small>
          </td>
          <td class="room-type-actions">
            <div class="room-action-buttons">
              <a class="btn btn-light btn-sm" href="manage.php?type=promos&amp;edit=<?=(int)$r['id']?>" aria-label="Edit tipe kamar <?=h($r['title'])?>"><i class="fas fa-pen" aria-hidden="true"></i><span>Edit</span></a>
              <form method="post" onsubmit="return confirm('Hapus tipe kamar ini? Tindakan ini tidak dapat dibatalkan.')">
                <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                <input type="hidden" name="id" value="<?=(int)$r['id']?>">
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Hapus tipe kamar <?=h($r['title'])?>"><i class="fas fa-trash-alt" aria-hidden="true"></i><span>Hapus</span></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach;?>
        <tr id="noSearchResults" hidden><td colspan="6" class="admin-empty-row">Tidak ada tipe kamar yang cocok. Coba kata kunci lain.</td></tr>
        <?php if(!$rows):?>
          <tr><td colspan="6" class="admin-empty-row room-empty-state"><span class="room-empty-icon"><i class="fas fa-bed" aria-hidden="true"></i></span><strong>Belum ada tipe kamar</strong><span>Tambahkan informasi kamar agar dapat ditampilkan kepada tamu.</span><a class="btn btn-primary" href="#contentForm" data-room-open>Tambah tipe kamar</a></td></tr>
        <?php endif;?>
      </tbody>
    </table>
  </div>
</section>
<?php else:?>
<div class="card admin-table-card">
  <div class="card-header admin-table-heading">
    <div><h3 class="card-title">Data tersimpan</h3><span class="admin-table-count" id="searchResultCount" aria-live="polite"><?=count($rows)?> item</span></div>
    <label class="admin-search"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">Cari data</span><input type="search" id="tableSearch" placeholder="Cari data..." autocomplete="off"></label>
  </div>
  <div class="card-body table-responsive">
    <table class="table table-hover admin-content-table">
      <thead><tr><th scope="col">Aksi</th><th scope="col">ID / No. menu</th><?php foreach($listFields as $f):?><th scope="col"><?=h($fieldLabels[$f]??ucwords(str_replace('_',' ',$f)))?></th><?php endforeach;?></tr></thead>
      <tbody id="contentRows">
        <?php foreach($rows as $r):?>
        <tr data-content-row>
          <td class="admin-row-actions">
            <a class="btn btn-light btn-sm" href="manage.php?type=<?=h($type)?>&amp;edit=<?=(int)$r['id']?>"><i class="fas fa-pen mr-1" aria-hidden="true"></i>Edit</a>
            <form class="d-inline" method="post" onsubmit="return confirm('Hapus data ini? Tindakan ini tidak dapat dibatalkan.')">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="id" value="<?=(int)$r['id']?>">
              <input type="hidden" name="action" value="delete">
              <button class="btn btn-outline-danger btn-sm" type="submit"><i class="fas fa-trash-alt mr-1" aria-hidden="true"></i>Hapus</button>
            </form>
          </td>
          <td class="admin-id-cell">#<?=(int)$r['id']?></td>
          <?php foreach($listFields as $f):?>
          <td>
            <?php if($f==='image'&&$r[$f]):?>
              <?php if($type==='promo_banners'&&admin_media_is_mp4($r[$f])):?>
                <video class="admin-thumbnail" src="<?=h(admin_image_src($r[$f]))?>" muted playsinline preload="metadata"></video>
              <?php else:?>
                <img class="admin-thumbnail" src="<?=h(admin_image_src($r[$f]))?>" alt="<?=h($r['name']??$r['title']??'Gambar')?>">
              <?php endif;?>
            <?php elseif($f==='category'&&$type==='gallery'):?>
              <span class="admin-category-pill"><?=h($galleryCategories[$r[$f]]??$r[$f])?></span>
            <?php elseif($f==='category'&&$type==='restaurant_menu_items'):?>
              <span class="admin-category-pill"><?=h($restaurantCategories[$r[$f]]??$r[$f])?></span>
            <?php elseif($f==='is_available'):?>
              <span class="admin-availability <?=$r[$f]?'is-available':'is-unavailable'?>"><?=$r[$f]?'Tersedia':'Disembunyikan'?></span>
            <?php elseif($f==='is_special'&&$type==='restaurant_menu_items'):?>
              <span class="admin-availability <?=$r[$f]?'is-available':'is-unavailable'?>"><?=$r[$f]?'Menu spesial':'Menu biasa'?></span>
            <?php elseif($f==='is_active'&&$type==='promo_banners'):?>
              <span class="admin-availability <?=$r[$f]?'is-available':'is-unavailable'?>"><?=$r[$f]?'Aktif':'Nonaktif'?></span>
            <?php else:?>
              <?=h($r[$f])?>
            <?php endif;?>
          </td>
          <?php endforeach;?>
        </tr>
        <?php endforeach;?>
        <tr id="noSearchResults" hidden><td colspan="<?=count($listFields)+2?>" class="admin-empty-row">Tidak ada data yang cocok dengan pencarian.</td></tr>
        <?php if(!$rows):?><tr><td colspan="<?=count($listFields)+2?>" class="admin-empty-row">Belum ada data. Gunakan formulir di atas untuk menambahkan item.</td></tr><?php endif;?>
      </tbody>
    </table>
  </div>
</div>
<?php endif;?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script><script>
let cropper,previewUrl;
const inp=document.getElementById('imageFile'),img=document.getElementById('cropPreview'),cropStage=document.getElementById('cropStage'),btn=document.getElementById('cropBtn'),status=document.getElementById('cropStatus');
const keepPromoBannerImage=<?=$type==='promo_banners'?'true':'false'?>;
const squareMenuPhoto=<?=$type==='restaurant_menu_items'?'true':'false'?>;
const menuVariantList=document.getElementById('restaurantMenuVariantList');
const menuVariantTemplate=document.getElementById('restaurantMenuVariantTemplate');
const addMenuVariant=document.getElementById('addMenuVariant');
const menuCategoryField=document.getElementById('category');
const menuSubgroupField=document.getElementById('subgroupId');
const updateMenuVariantRows=()=>{
  if(!menuVariantList)return;
  const rows=[...menuVariantList.querySelectorAll('[data-menu-variant-row]')];
  rows.forEach((row,index)=>{
    const number=row.querySelector('[data-variant-number]');
    const label=row.querySelector('[name="variant_labels[]"]');
    const price=row.querySelector('[name="variant_prices[]"]');
    const labelFor=row.querySelector('[data-variant-label-for]');
    const priceFor=row.querySelector('[data-variant-price-for]');
    const remove=row.querySelector('[data-remove-menu-variant]');
    const labelId=`variantLabel${index}`;
    const priceId=`variantPrice${index}`;
    if(number)number.textContent=String(index+1);
    if(label){label.id=labelId;label.required=true;}
    if(price){price.id=priceId;price.required=true;}
    if(labelFor)labelFor.htmlFor=labelId;
    if(priceFor)priceFor.htmlFor=priceId;
    if(remove){
      remove.disabled=rows.length===1;
      remove.setAttribute('aria-label',`Hapus varian ${index+1}`);
    }
  });
};
const updateMenuSubgroupOptions=()=>{
  if(!menuCategoryField||!menuSubgroupField)return;
  [...menuSubgroupField.options].forEach(option=>{
    if(!option.value)return;
    option.disabled=option.dataset.subgroupCategory!==menuCategoryField.value;
  });
  const selectedOption=menuSubgroupField.selectedOptions[0];
  if(selectedOption?.value&&selectedOption.disabled)menuSubgroupField.value='';
};
addMenuVariant?.addEventListener('click',()=>{
  if(!menuVariantList||!menuVariantTemplate)return;
  menuVariantList.append(menuVariantTemplate.content.cloneNode(true));
  updateMenuVariantRows();
  menuVariantList.querySelector('[data-menu-variant-row]:last-child [name="variant_labels[]"]')?.focus();
});
menuVariantList?.addEventListener('click',event=>{
  const remove=event.target instanceof Element?event.target.closest('[data-remove-menu-variant]'):null;
  if(!remove||menuVariantList.querySelectorAll('[data-menu-variant-row]').length<=1)return;
  remove.closest('[data-menu-variant-row]')?.remove();
  updateMenuVariantRows();
});
menuCategoryField?.addEventListener('change',updateMenuSubgroupOptions);
updateMenuVariantRows();
updateMenuSubgroupOptions();
const imageCropped=document.getElementById('imageCropped');
const videoPreview=document.getElementById('videoPreview');
inp?.addEventListener('change',()=>{
  if(cropper){cropper.destroy();cropper=null;}
  if(videoPreview){videoPreview.pause();videoPreview.removeAttribute('src');videoPreview.load();videoPreview.style.display='none';}
  if(previewUrl)URL.revokeObjectURL(previewUrl);
  if(imageCropped)imageCropped.value='0';
  const file=inp.files[0];
  if(!file){
    img.style.display='none';cropStage.hidden=true;btn.style.display='none';status.textContent='';
    return;
  }
  previewUrl=URL.createObjectURL(file);
  if(keepPromoBannerImage&&(file.type==='video/mp4'||/\.mp4$/i.test(file.name))){
    img.removeAttribute('src');img.style.display='none';cropStage.hidden=true;btn.style.display='none';
    videoPreview.src=previewUrl;videoPreview.style.display='block';
    status.textContent='Pratinjau video MP4. Video diunggah utuh tanpa crop.';
    return;
  }
  if(videoPreview){videoPreview.pause();videoPreview.removeAttribute('src');videoPreview.load();videoPreview.style.display='none';}
  img.src=previewUrl;img.style.display='block';cropStage.hidden=false;btn.style.display=keepPromoBannerImage?'none':'inline-block';status.textContent='';
  if(keepPromoBannerImage){status.textContent='Gambar asli akan diunggah tanpa crop agar semua teks tetap utuh.';return;}
  img.onload=()=>{
    img.onload=null;
    if(typeof Cropper==='undefined'){status.textContent='Cropper tidak dapat dimuat. Gambar asli tetap dapat diunggah.';return;}
    cropper=new Cropper(img,{viewMode:1,autoCropArea:.9,...(squareMenuPhoto?{aspectRatio:1}:{})});
  };
});
btn?.addEventListener('click',()=>{
  if(!cropper){status.textContent='Cropper belum siap atau tidak dapat dimuat.';return;}
  cropper.getCroppedCanvas(squareMenuPhoto?{width:1200,height:1200}:{width:1400}).toBlob(blob=>{
    if(!blob){status.textContent='Gagal membuat hasil crop. Silakan coba lagi.';return;}
    const file=new File([blob],'cropped.jpg',{type:'image/jpeg'}),dt=new DataTransfer();
    dt.items.add(file);inp.files=dt.files;
    if(imageCropped)imageCropped.value='1';
    cropper.destroy();cropper=null;
    if(previewUrl)URL.revokeObjectURL(previewUrl);
    previewUrl=URL.createObjectURL(blob);img.src=previewUrl;
    status.textContent='Crop diterapkan. Klik Simpan untuk mengunggah gambar.';
  },'image/jpeg',.9);
});
window.addEventListener('beforeunload',()=>{
  if(cropper)cropper.destroy();
  if(videoPreview)videoPreview.pause();
  if(previewUrl)URL.revokeObjectURL(previewUrl);
});
const tableSearch=document.getElementById('tableSearch');
const contentRows=Array.from(document.querySelectorAll('[data-content-row]'));
const searchResultCount=document.getElementById('searchResultCount');
const noSearchResults=document.getElementById('noSearchResults');
const contentUnitLabel=<?=json_encode($type==='promos'?'tipe kamar':'item')?>;
const promoFormDisclosure=document.getElementById('contentForm');
const promoFormSummaryAction=document.querySelector('.promo-form-summary-action');
const syncPromoFormSummary=()=>{
  if(promoFormDisclosure instanceof HTMLDetailsElement&&promoFormSummaryAction){
    promoFormSummaryAction.textContent=promoFormDisclosure.open
      ?promoFormSummaryAction.dataset.openLabel
      :promoFormSummaryAction.dataset.closedLabel;
  }
};
document.querySelectorAll('[data-promo-open]').forEach(link=>link.addEventListener('click',()=>{
  if(promoFormDisclosure instanceof HTMLDetailsElement)promoFormDisclosure.open=true;
}));
promoFormDisclosure?.addEventListener('toggle',syncPromoFormSummary);
syncPromoFormSummary();
const menuFormDisclosure=document.getElementById('contentForm');
const menuFormSummaryAction=document.querySelector('.admin-menu-form-summary-action');
const restaurantFeeSettingsToggle=document.getElementById('restaurantFeeSettingsToggle');
const restaurantFeeSettingsCard=document.getElementById('restaurantFeeSettingsCard');
const restaurantFeeSettingsClose=restaurantFeeSettingsCard?.querySelector('[data-fee-settings-close]');
const setRestaurantFeeSettingsOpen=(isOpen)=>{
  if(!restaurantFeeSettingsToggle||!restaurantFeeSettingsCard)return;
  restaurantFeeSettingsCard.hidden=!isOpen;
  restaurantFeeSettingsToggle.hidden=isOpen;
  restaurantFeeSettingsToggle.setAttribute('aria-expanded',String(isOpen));
  if(isOpen){
    const firstInput=restaurantFeeSettingsCard.querySelector('input:not(:disabled)');
    (firstInput||restaurantFeeSettingsClose)?.focus();
  }
};
restaurantFeeSettingsToggle?.addEventListener('click',()=>{
  setRestaurantFeeSettingsOpen(true);
});
restaurantFeeSettingsClose?.addEventListener('click',()=>{
  setRestaurantFeeSettingsOpen(false);
  restaurantFeeSettingsToggle?.focus();
});
const syncMenuFormSummary=()=>{
  if(menuFormDisclosure instanceof HTMLDetailsElement&&menuFormSummaryAction){
    menuFormSummaryAction.textContent=menuFormDisclosure.open
      ?menuFormSummaryAction.dataset.openLabel
      :menuFormSummaryAction.dataset.closedLabel;
  }
};
document.querySelectorAll('[data-menu-open]').forEach(link=>link.addEventListener('click',()=>{
  if(menuFormDisclosure instanceof HTMLDetailsElement){
    menuFormDisclosure.open=true;
    syncMenuFormSummary();
  }
}));
menuFormDisclosure?.addEventListener('toggle',syncMenuFormSummary);
syncMenuFormSummary();
const roomImageFiles=document.getElementById('roomImageFiles');
const roomImagePreviewGrid=document.getElementById('roomImagePreviewGrid');
roomImageFiles?.addEventListener('change',()=>{
  if(!roomImagePreviewGrid)return;
  roomImagePreviewGrid.replaceChildren();
  Array.from(roomImageFiles.files||[]).forEach(file=>{
    const preview=document.createElement('img');
    preview.alt=file.name;
    preview.src=URL.createObjectURL(file);
    preview.onload=()=>URL.revokeObjectURL(preview.src);
    roomImagePreviewGrid.appendChild(preview);
  });
});
tableSearch?.addEventListener('input',()=>{
  const query=tableSearch.value.trim().toLocaleLowerCase();
  let visibleCount=0;
  contentRows.forEach(row=>{
    const matches=row.textContent.toLocaleLowerCase().includes(query);
    row.hidden=!matches;
    if(matches)visibleCount+=1;
  });
  if(noSearchResults)noSearchResults.hidden=contentRows.length===0||visibleCount>0;
  if(searchResultCount)searchResultCount.textContent=query?`${visibleCount} dari ${contentRows.length} ${contentUnitLabel}`:`${contentRows.length} ${contentUnitLabel}`;
});
  const roomFormDisclosure=document.getElementById('contentForm');
  const roomFormSummaryAction=document.querySelector('.room-form-summary-action');
  const syncRoomFormSummary=()=>{
    if(roomFormDisclosure instanceof HTMLDetailsElement&&roomFormSummaryAction){
      roomFormSummaryAction.textContent=roomFormDisclosure.open
        ?roomFormSummaryAction.dataset.openLabel
        :roomFormSummaryAction.dataset.closedLabel;
    }
  };
  document.querySelectorAll('[data-room-open]').forEach(link=>link.addEventListener('click',()=>{
    if(roomFormDisclosure instanceof HTMLDetailsElement){
      roomFormDisclosure.open=true;
      syncRoomFormSummary();
    }
  }));
  roomFormDisclosure?.addEventListener('toggle',syncRoomFormSummary);
  syncRoomFormSummary();
const promoDiscountType=document.getElementById('discount_type');
const promoDiscountValue=document.getElementById('discount_value');
const promoDiscountLabel=document.querySelector('label[for="discount_value"]');
const promoDiscountHelp=document.getElementById('discountValueHelp');
const promoDiscountChoices=Array.from(document.querySelectorAll('[data-promo-discount-choice]'));
const syncPromoDiscountFields=()=>{
  if(!promoDiscountType)return;
  const isPercent=promoDiscountType.value==='percent';
  if(promoDiscountValue)promoDiscountValue.max=isPercent?'100':'999999999999';
  if(promoDiscountLabel)promoDiscountLabel.textContent=isPercent?'Nilai diskon (%)':'Nilai diskon (Rupiah)';
  if(promoDiscountValue)promoDiscountValue.setAttribute('aria-label',isPercent?'Nilai diskon persentase':'Nilai diskon dalam Rupiah');
  if(promoDiscountHelp)promoDiscountHelp.textContent=isPercent
    ?'Masukkan persentase diskon antara 1–100.'
    :'Masukkan nominal diskon dalam Rupiah.';
  promoDiscountChoices.forEach(choice=>{
    choice.setAttribute('aria-pressed',choice.dataset.promoDiscountChoice===promoDiscountType.value?'true':'false');
  });
};
promoDiscountChoices.forEach(choice=>choice.addEventListener('click',()=>{
  if(!promoDiscountType)return;
  promoDiscountType.value=choice.dataset.promoDiscountChoice;
  syncPromoDiscountFields();
}));
syncPromoDiscountFields();
</script>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>