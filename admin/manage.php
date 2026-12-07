<?php
require '../config.php';admin_only();
function admin_image_src($path){return preg_match('~^https?://~i',(string)$path)?$path:'../'.ltrim((string)$path,'/');}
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
$baseFields=['promos'=>['tag','title','description','image','price_per_night','inventory_count','is_available','dedge_room_code','dedge_rate_plan_code','sort_order'],'facilities'=>['icon','title','description','label','sort_order'],'gallery'=>['category','title','image','sort_order'],'restaurant_menu_items'=>['category','name','description','image','price','is_available','sort_order'],'promo_codes'=>['code','promo_type','audience','applies_to','discount_type','discount_value','maximum_discount_amount','valid_from','valid_until','minimum_transaction_amount','total_quota','per_account_limit','is_active'],'promo_banners'=>['image','is_active','sort_order']];
$translationFields=['promos'=>['tag_en','tag_zh','title_en','title_zh','description_en','description_zh'],'facilities'=>['title_en','title_zh','description_en','description_zh','label_en','label_zh'],'gallery'=>['title_en','title_zh'],'restaurant_menu_items'=>[],'promo_codes'=>[],'promo_banners'=>[]];
$type=$_GET['type']??'promos';if(!isset($baseFields[$type]))$type='promos';$fields=array_merge($baseFields[$type],$translationFields[$type]);if($type==='promos')$fields[]='amenities_json';$listFields=$baseFields[$type];$msg='';
$typeLabels=['promos'=>'Tipe Kamar','facilities'=>'Fasilitas','gallery'=>'Galeri','restaurant_menu_items'=>'Menu Restoran','promo_codes'=>'Voucher & Kode Promo','promo_banners'=>'Banner Promo'];
$galleryCategories=['room'=>'Kamar','restaurant'=>'Restoran','event'=>'Event','guest_service'=>'Layanan Tamu'];
$restaurantCategories=['food'=>'Makanan','beverage'=>'Minuman'];
$fieldLabels=$type==='promos'?['tag'=>'Kategori kamar','title'=>'Nama tipe kamar','description'=>'Deskripsi kamar','amenities_json'=>'Fasilitas kamar','image'=>'Foto kamar','price_per_night'=>'Harga per malam (Rupiah)','inventory_count'=>'Jumlah kamar (unit)','is_available'=>'Aktif untuk reservasi','dedge_room_code'=>'Kode kamar D-EDGE','dedge_rate_plan_code'=>'Kode rate plan D-EDGE','sort_order'=>'Urutan tampil']:[];
$languageLabels=['en'=>'English','zh'=>'中文'];
if($type==='facilities')$fieldLabels=['icon'=>'Ikon','title'=>'Nama fasilitas','description'=>'Deskripsi','label'=>'Label','sort_order'=>'Urutan tampil'];
if($type==='gallery')$fieldLabels=['category'=>'Kategori foto','title'=>'Judul','image'=>'Foto','sort_order'=>'Urutan tampil'];
if($type==='restaurant_menu_items')$fieldLabels=['category'=>'Kategori menu','name'=>'Nama menu','description'=>'Deskripsi menu','image'=>'Foto menu','price'=>'Harga (Rupiah)','is_available'=>'Tersedia untuk dipesan','sort_order'=>'Urutan tampil'];
if($type==='promo_codes')$fieldLabels=['code'=>'Kode voucher','promo_type'=>'Jenis voucher','audience'=>'Target pengguna','applies_to'=>'Berlaku untuk','discount_type'=>'Jenis diskon','discount_value'=>'Nilai diskon','maximum_discount_amount'=>'Batas maksimal diskon (Rp)','valid_from'=>'Mulai berlaku','valid_until'=>'Berlaku sampai (inklusif)','minimum_transaction_amount'=>'Minimum total sebelum diskon (Rp)','total_quota'=>'Kuota klaim / penggunaan','per_account_limit'=>'Batas per akun','is_active'=>'Status voucher'];
if($type==='promo_banners')$fieldLabels=['image'=>'Gambar banner','is_active'=>'Status banner','sort_order'=>'Urutan tampil'];
$formValues=[];
$roomRateValues=['breakfast_rate'=>80000,'transport_rate'=>100000,'extra_bed_rate'=>0];
if($type==='promos'){
  $roomRatesQuery=$pdo->query('SELECT breakfast_rate,transport_rate,extra_bed_rate FROM settings WHERE id=1');
  $storedRoomRates=$roomRatesQuery->fetch();
  if(is_array($storedRoomRates)){
    $roomRateValues['breakfast_rate']=(int)$storedRoomRates['breakfast_rate'];
    $roomRateValues['transport_rate']=(int)$storedRoomRates['transport_rate'];
    $roomRateValues['extra_bed_rate']=(int)$storedRoomRates['extra_bed_rate'];
  }
}
function upload_image($old=''){
  if(empty($_FILES['image_file']['name']))return $old;
  $file=$_FILES['image_file'];
  if($file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Upload gagal.');
  if($file['size']>5*1024*1024)throw new RuntimeException('Maksimal 5MB.');
  $info=getimagesize($file['tmp_name']);
  if(!$info)throw new RuntimeException('File harus gambar.');
  $extensions=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'];
  if(!isset($extensions[$info[2]]))throw new RuntimeException('Format JPG, PNG, atau WEBP.');
  $directory=realpath(__DIR__.'/../uploads');
  if($directory===false||!is_writable($directory))throw new RuntimeException('Folder uploads tidak tersedia untuk menyimpan gambar.');
  $name=bin2hex(random_bytes(16)).'.'.$extensions[$info[2]];
  if(!move_uploaded_file($file['tmp_name'],$directory.DIRECTORY_SEPARATOR.$name))throw new RuntimeException('Tidak dapat menyimpan gambar.');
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
  if(!preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$~D',(string)$path))return;
  $directory=realpath(__DIR__.'/../uploads');
  $file=realpath(__DIR__.'/../'.$path);
  if($directory===false||$file===false||dirname($file)!==$directory)return;
  if(!unlink($file))throw new RuntimeException('File gambar lama tidak dapat dihapus.');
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
    if($action==='delete'){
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
        if(!$id&&(!isset($_FILES['image_file'])||$_FILES['image_file']['error']===UPLOAD_ERR_NO_FILE)){
          throw new RuntimeException('Foto menu wajib diunggah.');
        }
        if(isset($_FILES['image_file'])&&$_FILES['image_file']['error']!==UPLOAD_ERR_NO_FILE
          &&($_POST['image_cropped']??'')!=='1'){
          throw new RuntimeException('Crop foto menu menjadi 1:1 sebelum menyimpan.');
        }
      }
      if($type==='restaurant_menu_items'){
        $price=filter_var($_POST['price']??null,FILTER_VALIDATE_INT);
        $available=filter_var($_POST['is_available']??null,FILTER_VALIDATE_INT);
        if($price===false||$price<1||$price>2147483647||!in_array($available,[0,1],true)){
          throw new RuntimeException('Harga atau ketersediaan menu tidak valid.');
        }
        $vals['price']=$price;
        $vals['is_available']=$available;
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
        $audience=$promoType==='voucher_claim'?trim((string)($_POST['audience']??'')):'all_users';
        $appliesTo=trim((string)($_POST['applies_to']??''));
        $discountType=trim((string)($_POST['discount_type']??''));
        $discountValue=filter_var($_POST['discount_value']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999999999]]);
        $maximumDiscountInput=trim((string)($_POST['maximum_discount_amount']??''));
        $maximumDiscount=$maximumDiscountInput===''?null:filter_var($maximumDiscountInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999999999]]);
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
          ||!in_array($audience,['all_users','new_users'],true)
          ||!in_array($appliesTo,['room','restaurant'],true)
          ||!in_array($discountType,['fixed','percent'],true)
          ||$discountValue===false
          ||($discountType==='percent'&&$discountValue>100)
          ||($maximumDiscountInput!==''&&$maximumDiscount===false)
          ||($discountType==='fixed'&&$maximumDiscount!==null)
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
        $vals['maximum_discount_amount']=$maximumDiscount;
        $vals['valid_from']=$validFromInput!==''?$validFromInput:null;
        $vals['valid_until']=$validUntilInput!==''?$validUntilInput:null;
        $vals['minimum_transaction_amount']=$minimumAmount;
        $vals['total_quota']=$totalQuota;
        $vals['per_account_limit']=$perAccountLimit;
        $vals['is_active']=$isActive;
      }
      if($type==='promos'){
        $price=filter_var($_POST['price_per_night']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $inventory=filter_var($_POST['inventory_count']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
        $available=filter_var($_POST['is_available']??null,FILTER_VALIDATE_INT);
        $breakfastRate=filter_var($_POST['room_breakfast_rate']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $transportRate=filter_var($_POST['room_transport_rate']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $extraBedRate=filter_var($_POST['room_extra_bed_rate']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999999999999]]);
        $roomCode=trim((string)($_POST['dedge_room_code']??''));
        $ratePlanCode=trim((string)($_POST['dedge_rate_plan_code']??''));
        if($price===false||$inventory===false||!in_array($available,[0,1],true)
          ||$breakfastRate===false||$transportRate===false||$extraBedRate===false
          ||mb_strlen($roomCode)>64||mb_strlen($ratePlanCode)>64){
          throw new RuntimeException('Harga, jumlah kamar, status, atau kode D-EDGE tidak valid.');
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
        $vals['price_per_night']=$price;
        $vals['inventory_count']=$inventory;
        $vals['is_available']=$available;
        $vals['amenities_json']=json_encode($roomAmenities,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $vals['dedge_room_code']=$roomCode!==''?$roomCode:null;
        $vals['dedge_rate_plan_code']=$ratePlanCode!==''?$ratePlanCode:null;
        $roomRateValues['breakfast_rate']=$breakfastRate;
        $roomRateValues['transport_rate']=$transportRate;
        $roomRateValues['extra_bed_rate']=$extraBedRate;
      }
      if(in_array('image',$fields)){
        $oldImagePath=(string)($_POST['old_image']??'');
        $vals['image']=upload_image($oldImagePath);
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
        $pdo->prepare('UPDATE settings SET breakfast_rate=?,transport_rate=?,extra_bed_rate=? WHERE id=1')
          ->execute([$roomRateValues['breakfast_rate'],$roomRateValues['transport_rate'],$roomRateValues['extra_bed_rate']]);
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
        $msg=$e->getMessage().' Gambar baru juga tidak dapat dibersihkan: '.$cleanupError->getMessage();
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
$rows=$pdo->query("SELECT * FROM `$type` ORDER BY ".($type==='promo_codes'?'id DESC':'sort_order,id'))->fetchAll();
if($type==='promo_codes'){
  foreach($rows as &$promoRow){
    $promoRow['audience']=$promoRow['promo_type']==='voucher_claim'
      ?($promoRow['audience']==='new_users'?'User baru (30 hari)':'Semua pengguna')
      :'—';
    $promoRow['applies_to']=$promoRow['applies_to']==='restaurant'?'Restoran':'Kamar';
    $promoRow['promo_type']=$promoRow['promo_type']==='voucher_claim'?'Voucher Klaim':'Redeem Code';
    $promoRow['discount_type']=$promoRow['discount_type']==='percent'?'Persentase':'Nominal tetap';
    $promoRow['discount_value']=$promoRow['discount_type']==='Persentase'
      ?(int)$promoRow['discount_value'].'%'
      :'Rp '.number_format((int)$promoRow['discount_value'],0,',','.');
    $promoRow['maximum_discount_amount']=$promoRow['maximum_discount_amount']===null?'—':'Rp '.number_format((int)$promoRow['maximum_discount_amount'],0,',','.');
    $promoRow['valid_from']=$promoRow['valid_from']?:'Tanpa batas';
    $promoRow['valid_until']=$promoRow['valid_until']?:'Tanpa batas';
    $promoRow['minimum_transaction_amount']='Rp '.number_format((int)$promoRow['minimum_transaction_amount'],0,',','.');
    $promoRow['total_quota']=$promoRow['total_quota']===null?'Tanpa batas':(string)$promoRow['total_quota'];
    $promoRow['per_account_limit']=$promoRow['per_account_limit']===null?'Tanpa batas':(string)$promoRow['per_account_limit'];
    $promoRow['is_active']=(int)$promoRow['is_active']===1?'Aktif':'Nonaktif';
  }
  unset($promoRow);
}
?>
<?php
$adminPageTitle = $typeLabels[$type];
$adminUseCropper = true;
include __DIR__ . '/layout-header.php';
?>
<section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">KONTEN WEBSITE</span><h1>Kelola <?=h($typeLabels[$type])?></h1><p><?=count($rows)?> item tersimpan. Perubahan akan tampil pada website.</p></div><a class="btn btn-primary" href="#contentForm"><i class="fas fa-plus mr-2"></i><?=$edit?'Edit item':'Tambah item'?></a></div></section><section class="content">
<?php if($msg):?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass==='danger'?'alert':'status'?>" aria-live="<?=$msgClass==='danger'?'assertive':'polite'?>"><?=h($msg)?></div><?php endif;?>
<div class="card card-primary admin-form-card" id="contentForm"><div class="card-header"><h3 class="card-title"><?=$edit?'Edit':'Tambah'?> <?=h(strtolower($typeLabels[$type]))?></h3></div><form method="post" enctype="multipart/form-data"><div class="card-body"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="id" value="<?=h($edit['id']??'')?>"><input type="hidden" name="action" value="save">
<?php
$selectedDiscountType=$formValues['discount_type']??$edit['discount_type']??'fixed';
$selectedPromoType=$formValues['promo_type']??$edit['promo_type']??'promo_code';
?>
<?php foreach($fields as $f):
  $locale=null;
  $baseField=$f;
  if(preg_match('/_(en|zh)$/',$f,$match)){$locale=$match[1];$baseField=substr($f,0,-3);}
  $label=($locale?$languageLabels[$locale].' — ':'').($fieldLabels[$baseField]??ucwords(str_replace('_',' ',$baseField)));
  $inputId=$baseField==='image'?'imageFile':$f;
  $wideField=in_array($baseField,['description','amenities_json','image'],true);
  $promoCapField=$type==='promo_codes'&&$baseField==='maximum_discount_amount';
  $promoAudienceField=$type==='promo_codes'&&$baseField==='audience';
  $promoScopeField=$type==='promo_codes'&&$baseField==='applies_to';
?>
<div class="form-group <?=$wideField?'admin-form-wide':''?>" <?=$promoCapField?'data-promo-discount-cap':''?> <?=$promoCapField&&$selectedDiscountType!=='percent'?'hidden':''?> <?=$promoAudienceField?'data-promo-audience':''?> <?=$promoAudienceField&&$selectedPromoType!=='voucher_claim'?'hidden':''?> <?=$promoScopeField?'data-promo-scope':''?>>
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
    <input type="file" class="form-control-file" id="imageFile" name="image_file" accept="image/jpeg,image/png,image/webp" <?=in_array($type,['promo_banners','restaurant_menu_items'],true)&&!$edit?'required':''?>>
    <div class="mt-2"><img id="cropPreview" style="max-width:100%;display:none"></div>
    <button type="button" class="btn btn-secondary btn-sm mt-2" id="cropBtn" style="display:none">Crop gambar</button>
    <small id="cropStatus" class="form-text text-muted"></small>
    <?php if($type==='promo_banners'):?><small class="form-text text-muted">JPG/PNG/WEBP maksimal 5 MB. Gambar diunggah utuh tanpa crop; transparansi PNG mengikuti tema terang/gelap.</small><?php elseif($type==='restaurant_menu_items'):?><small class="form-text text-muted">Foto makanan/minuman JPG, PNG, atau WEBP maksimal 5 MB; wajib dipotong persegi 1:1.</small><?php endif;?>
    <?php if(!empty($edit[$f])):?>
      <p class="mt-2">Gambar saat ini: <?=h($edit[$f])?></p>
      <img class="current-image-preview" src="<?=h(admin_image_src($edit[$f]))?>" alt="Gambar saat ini">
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
    <small class="form-text text-muted">Voucher tampil pada layanan yang dipilih, yaitu reservasi kamar atau restoran. Redeem Code dibagikan kepada tamu untuk dimasukkan saat pemesanan.</small>
  <?php elseif($baseField==='audience'&&$type==='promo_codes'):
    $selectedAudience=$formValues[$f]??$edit[$f]??'all_users';
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required <?=$selectedPromoType==='voucher_claim'?'':'disabled'?>>
      <option value="new_users" <?=$selectedAudience==='new_users'?'selected':''?>>User baru saja — akun dibuat dalam 30 hari terakhir</option>
      <option value="all_users" <?=$selectedAudience==='all_users'?'selected':''?>>Semua user — termasuk akun lama</option>
    </select>
    <small class="form-text text-muted">Pilih kelompok akun yang dapat melihat dan mengklaim voucher ini.</small>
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
  ?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>" required>
      <option value="fixed" <?=$selectedType==='fixed'?'selected':''?>>Potongan nominal (Rupiah)</option>
      <option value="percent" <?=$selectedType==='percent'?'selected':''?>>Potongan persentase (%)</option>
    </select>
    <small class="form-text text-muted">Pilih nominal Rupiah atau persentase. Diskon diterapkan pada subtotal layanan yang dipilih.</small>
  <?php elseif($baseField==='maximum_discount_amount'&&$type==='promo_codes'):?>
    <input class="form-control" id="<?=h($f)?>" name="<?=$f?>" type="number" min="1" max="999999999999" step="1" value="<?=h($formValues[$f]??$edit[$f]??'')?>" <?=$selectedDiscountType==='percent'?'':'disabled'?>>
    <small class="form-text text-muted">Batas Rupiah opsional untuk diskon persentase. Kosongkan agar tidak ada batas maksimal.</small>
  <?php elseif($baseField==='is_available'||($baseField==='is_active'&&in_array($type,['promo_codes','promo_banners'],true))):?>
    <select class="form-control" id="<?=h($f)?>" name="<?=$f?>">
      <option value="1" <?=((string)($formValues[$f]??$edit[$f]??'1'))==='1'?'selected':''?>><?=in_array($type,['promo_codes','promo_banners'],true)?'Aktif':'Ya'?></option>
      <option value="0" <?=((string)($formValues[$f]??$edit[$f]??'1'))==='0'?'selected':''?>><?=in_array($type,['promo_codes','promo_banners'],true)?'Nonaktif':'Tidak'?></option>
    </select>
  <?php else:
    $requiredAttribute=in_array($baseField,['title','name','code'],true)&&!$locale?'required':'';
    $numberAttributes=$baseField==='price'?'type="number" min="1" step="1" required':(in_array($baseField,['price_per_night','inventory_count'],true)?'type="number" min="0" step="1" required':($baseField==='discount_value'?'type="number" min="1" max="999999999999" step="1" required':($baseField==='minimum_transaction_amount'?'type="number" min="0" max="999999999999" step="1" required':($baseField==='total_quota'?'type="number" min="1" max="4294967295" step="1"':($baseField==='per_account_limit'?'type="number" min="1" max="65535" step="1"':($baseField==='sort_order'?'type="number" min="0" max="1000000"':($baseField==='code'?'type="text" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,31}" required':($requiredAttribute?'type="text" required':''))))))));
    if($type==='promo_codes'&&$baseField==='discount_value'&&$selectedDiscountType==='percent')$numberAttributes='type="number" min="1" max="100" step="1" required';
  ?>
    <input class="form-control" id="<?=h($f)?>" name="<?=$f?>" value="<?=h($formValues[$f]??$edit[$f]??($type==='promo_codes'&&$baseField==='minimum_transaction_amount'?'0':''))?>" <?=$numberAttributes?> <?=$baseField==='discount_value'&&$type==='promo_codes'?'data-promo-discount-value':''?>>
    <?php if($baseField==='discount_value'&&$type==='promo_codes'):?><small class="form-text text-muted" id="discountValueHelp">Masukkan <?=$selectedDiscountType==='percent'?'persentase antara 1–100':'nominal diskon dalam Rupiah'?>.</small><?php endif;?>
    <?php if($baseField==='minimum_transaction_amount'&&$type==='promo_codes'):?><small class="form-text text-muted">Berdasarkan subtotal layanan yang dipilih sebelum diskon; 0 berarti tanpa minimum.</small><?php endif;?>
    <?php if(in_array($baseField,['total_quota','per_account_limit'],true)&&$type==='promo_codes'):?><small class="form-text text-muted">Kosongkan agar tidak dibatasi.</small><?php endif;?>
  <?php endif;?>
</div>
<?php endforeach;?>
<?php if($type==='promos'):?>
<fieldset class="admin-room-rate-settings">
  <legend>Tarif layanan reservasi</legend>
  <p class="text-muted">Tarif sarapan, penjemputan ke hotel, dan extra bed berlaku bersama untuk semua tipe kamar.</p>
  <div class="row">
    <div class="col-md-6 form-group">
      <label for="roomBreakfastRate">Harga sarapan (Rp / tamu / malam)</label>
      <input class="form-control" id="roomBreakfastRate" name="room_breakfast_rate" type="number" min="0" max="999999999999" step="1" value="<?=h($formValues['room_breakfast_rate']??$roomRateValues['breakfast_rate'])?>" required>
    </div>
    <div class="col-md-6 form-group">
      <label for="roomTransportRate">Penjemputan ke hotel (Rp / booking satu arah)</label>
      <input class="form-control" id="roomTransportRate" name="room_transport_rate" type="number" min="0" max="999999999999" step="1" value="<?=h($formValues['room_transport_rate']??$roomRateValues['transport_rate'])?>" required>
    </div>
    <div class="col-md-6 form-group">
      <label for="roomExtraBedRate">Extra bed (Rp / kamar / malam)</label>
      <input class="form-control" id="roomExtraBedRate" name="room_extra_bed_rate" type="number" min="0" max="999999999999" step="1" value="<?=h($formValues['room_extra_bed_rate']??$roomRateValues['extra_bed_rate'])?>" required>
    </div>
  </div>
</fieldset>
<?php endif;?>
</div><div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-check mr-2"></i>Simpan perubahan</button><?php if($edit):?><a class="btn btn-light" href="manage.php?type=<?=h($type)?>">Batal</a><?php endif;?></div></form></div>
<div class="card admin-table-card"><div class="card-header admin-table-heading"><div><h3 class="card-title">Data tersimpan</h3><span class="admin-table-count" id="searchResultCount" aria-live="polite"><?=count($rows)?> item</span></div><label class="admin-search"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">Cari data</span><input type="search" id="tableSearch" placeholder="Cari data..." autocomplete="off"></label></div><div class="card-body table-responsive"><table class="table table-hover admin-content-table"><thead><tr><th scope="col">Aksi</th><th scope="col">ID / No. menu</th><?php foreach($listFields as $f):?><th scope="col"><?=h($fieldLabels[$f]??ucwords(str_replace('_',' ',$f)))?></th><?php endforeach;?></tr></thead><tbody id="contentRows"><?php foreach($rows as $r):?><tr data-content-row><td class="admin-row-actions"><a class="btn btn-light btn-sm" href="manage.php?type=<?=h($type)?>&edit=<?=(int)$r['id']?>"><i class="fas fa-pen mr-1"></i>Edit</a><form class="d-inline" method="post" onsubmit="return confirm('Hapus data ini? Tindakan ini tidak dapat dibatalkan.')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline-danger btn-sm" type="submit"><i class="fas fa-trash-alt mr-1"></i>Hapus</button></form></td><td class="admin-id-cell">#<?=$r['id']?></td><?php foreach($listFields as $f):?><td><?php if($f==='image'&&$r[$f]):?><img class="admin-thumbnail" src="<?=h(admin_image_src($r[$f]))?>" alt="<?=h($r['name']??$r['title']??'Gambar')?>"><?php elseif($f==='category'&&$type==='gallery'):?><span class="admin-category-pill"><?=h($galleryCategories[$r[$f]]??$r[$f])?></span><?php elseif($f==='category'&&$type==='restaurant_menu_items'):?><span class="admin-category-pill"><?=h($restaurantCategories[$r[$f]]??$r[$f])?></span><?php elseif(in_array($f,['price','price_per_night'],true)):?>Rp <?=number_format((int)$r[$f],0,',','.')?><?php elseif($f==='inventory_count'):?><?=(int)$r[$f]?> unit<?php elseif($f==='is_available'):?><span class="admin-availability <?=$r[$f]?'is-available':'is-unavailable'?>"><?=$r[$f]?'Tersedia':'Disembunyikan'?></span><?php elseif($f==='is_active'&&$type==='promo_banners'):?><span class="admin-availability <?=$r[$f]?'is-available':'is-unavailable'?>"><?=$r[$f]?'Aktif':'Nonaktif'?></span><?php else:?><?=h($r[$f])?><?php endif;?></td><?php endforeach;?></tr><?php endforeach;?><tr id="noSearchResults" hidden><td colspan="<?=count($listFields)+2?>" class="admin-empty-row">Tidak ada data yang cocok dengan pencarian.</td></tr><?php if(!$rows):?><tr><td colspan="<?=count($listFields)+2?>" class="admin-empty-row">Belum ada data. Gunakan formulir di atas untuk menambahkan item.</td></tr><?php endif;?></tbody></table></div></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script><script>
let cropper,previewUrl;
const inp=document.getElementById('imageFile'),img=document.getElementById('cropPreview'),btn=document.getElementById('cropBtn'),status=document.getElementById('cropStatus');
const keepPromoBannerImage=<?=$type==='promo_banners'?'true':'false'?>;
const squareMenuPhoto=<?=$type==='restaurant_menu_items'?'true':'false'?>;
const imageCropped=document.getElementById('imageCropped');
inp?.addEventListener('change',()=>{
  if(cropper){cropper.destroy();cropper=null;}
  if(previewUrl)URL.revokeObjectURL(previewUrl);
  if(imageCropped)imageCropped.value='0';
  if(!inp.files[0]){img.style.display='none';btn.style.display='none';status.textContent='';return;}
  previewUrl=URL.createObjectURL(inp.files[0]);
  img.src=previewUrl;img.style.display='block';btn.style.display=keepPromoBannerImage?'none':'inline-block';status.textContent='';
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
const tableSearch=document.getElementById('tableSearch');
const contentRows=Array.from(document.querySelectorAll('[data-content-row]'));
const searchResultCount=document.getElementById('searchResultCount');
const noSearchResults=document.getElementById('noSearchResults');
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
  if(searchResultCount)searchResultCount.textContent=query?`${visibleCount} dari ${contentRows.length} item`:`${contentRows.length} item`;
});
const promoDiscountType=document.getElementById('discount_type');
const promoDiscountValue=document.getElementById('discount_value');
const promoDiscountLabel=document.querySelector('label[for="discount_value"]');
const promoDiscountHelp=document.getElementById('discountValueHelp');
const promoDiscountCap=document.querySelector('[data-promo-discount-cap]');
const promoDiscountCapInput=document.getElementById('maximum_discount_amount');
const promoSourceType=document.getElementById('promo_type');
const promoAudienceGroup=document.querySelector('[data-promo-audience]');
const promoAudienceInput=document.getElementById('audience');
const syncPromoDiscountFields=()=>{
  if(!promoDiscountType)return;
  const isPercent=promoDiscountType.value==='percent';
  if(promoDiscountCap)promoDiscountCap.hidden=!isPercent;
  if(promoDiscountCapInput)promoDiscountCapInput.disabled=!isPercent;
  if(promoDiscountValue)promoDiscountValue.max=isPercent?'100':'999999999999';
  if(promoDiscountLabel)promoDiscountLabel.textContent=isPercent?'Nilai diskon (%)':'Nilai diskon (Rupiah)';
  if(promoDiscountHelp)promoDiscountHelp.textContent=isPercent
    ?'Masukkan persentase diskon antara 1–100.'
    :'Masukkan nominal diskon dalam Rupiah.';
};
const syncPromoAudienceField=()=>{
  if(!promoSourceType)return;
  const isClaimVoucher=promoSourceType.value==='voucher_claim';
  if(promoAudienceGroup)promoAudienceGroup.hidden=!isClaimVoucher;
  if(promoAudienceInput)promoAudienceInput.disabled=!isClaimVoucher;
};
promoDiscountType?.addEventListener('change',syncPromoDiscountFields);
promoSourceType?.addEventListener('change',syncPromoAudienceField);
syncPromoDiscountFields();
syncPromoAudienceField();
</script>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>