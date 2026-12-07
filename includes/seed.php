<?php
/**
 * MAXONE Private OTA — Data awal (demo).
 *
 * File ini hanya berisi fungsi; dipanggil dari includes/db.php.
 * Semua fungsi menerima $pdo dari pemanggil dan TIDAK memanggil hb_db() /
 * hb_setting() (menghindari rekursi saat inisialisasi pertama).
 *
 * SEMUA nilai di sini adalah CONTOH. Ubah lewat admin.php sebelum go-live
 * (nomor WhatsApp, email, harga, stok, foto, kode mapping D-EDGE, dll).
 */
declare(strict_types=1);

if (!defined('HB_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

/** Tanggal relatif hari ini, mis. hb_seed_date(7) = 7 hari lagi, hb_seed_date(-5) = 5 hari lalu. */
function hb_seed_date(int $offsetDays): string
{
    return date('Y-m-d', strtotime(sprintf('%+d days', $offsetDays)));
}

/** Waktu relatif dalam menit dari sekarang. */
function hb_seed_datetime_min(int $offsetMinutes): string
{
    return date('Y-m-d H:i:s', time() + ($offsetMinutes * 60));
}

function hb_seed_json($value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/**
 * Isi seluruh data awal. Mengembalikan ['admin_password' => string|null]
 * (null bila akun admin sudah ada).
 */
function hb_seed_all(PDO $pdo): array
{
    $now = date('Y-m-d H:i:s');

    hb_seed_property($pdo, $now);
    hb_seed_settings($pdo, $now);
    hb_seed_rooms($pdo, $now);
    hb_seed_inventory($pdo, $now);
    hb_seed_promos($pdo, $now);
    hb_seed_cms($pdo, $now);
    hb_seed_demo_bookings($pdo, $now);
    hb_seed_cm_logs($pdo, $now);
    $password = hb_seed_admin($pdo, $now);

    return ['admin_password' => $password];
}

// ---------------------------------------------------------------------
// Profil properti
// ---------------------------------------------------------------------
function hb_seed_property(PDO $pdo, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO property_profile
            (id, name, tagline_id, tagline_zh, tagline_en, description_id, description_zh, description_en,
             city, address_line, maps_query, phone, whatsapp, email, website, timezone, currency, updated_at)
         VALUES
            (1, :name, :t_id, :t_zh, :t_en, :d_id, :d_zh, :d_en,
             :city, :addr, :maps, :phone, :wa, :email, :web, :tz, :cur, :now)'
    );
    $stmt->execute([
        ':name'  => 'MAXONE Hotel Dharmahusada',
        ':t_id'  => 'Menginap Lebih. Merasakan Lebih.',
        ':t_zh'  => '住得更多，感受更多。',
        ':t_en'  => 'Stay More. Feel More.',
        ':d_id'  => 'MAXONE Hotel Dharmahusada hadir untuk memberikan pengalaman menginap yang nyaman, praktis, dan berkesan di Surabaya.',
        ':d_zh'  => 'MAXONE Hotel Dharmahusada 致力于在泗水为您带来舒适、便捷且难忘的住宿体验。',
        ':d_en'  => 'MAXONE Hotel Dharmahusada offers a comfortable, convenient, and memorable stay in Surabaya.',
        ':city'  => 'Surabaya, Indonesia',
        ':addr'  => 'Jl. Dharmahusada, Surabaya, Jawa Timur, Indonesia',
        ':maps'  => 'MAXONE Hotel Dharmahusada Surabaya',
        ':phone' => '+6281234567890',
        ':wa'    => '+6281234567890',
        ':email' => 'reservation@example.com',
        ':web'   => '',
        ':tz'    => 'Asia/Jakarta',
        ':cur'   => 'IDR',
        ':now'   => $now,
    ]);
}

// ---------------------------------------------------------------------
// Pengaturan (tidak ada rahasia di sini; rahasia ada di config/*.php)
// ---------------------------------------------------------------------
function hb_seed_settings(PDO $pdo, string $now): void
{
    $cancelId = 'Pembatalan gratis hingga 3 hari sebelum check-in. Pembatalan lebih lambat atau tidak datang (no-show) dikenakan biaya menginap malam pertama.';
    $cancelEn = 'Free cancellation up to 3 days before check-in. Later cancellations or no-shows are charged the first night.';
    $cancelZh = '入住前3天可免费取消。逾期取消或未到店将收取首晚房费。';

    // [key, value, group, is_public]
    $rows = [
        // Umum
        ['default_language',        'id',    'general', 1],
        ['currency',                'IDR',   'general', 1],
        ['booking_prefix',          'HTL',   'general', 0],
        ['max_nights',              '30',    'general', 1],
        ['max_units_per_booking',   '5',     'general', 1],
        ['advance_booking_days',    '365',   'general', 1],
        // Menginap
        ['check_in_time',           '14:00', 'stay',    1],
        ['check_out_time',          '12:00', 'stay',    1],
        ['service_percent',         '10',    'stay',    1],
        ['tax_percent',             '10',    'stay',    1],
        ['prices_include_tax',      '0',     'stay',    1],
        ['cancellation_policy_id',  $cancelId, 'stay',  1],
        ['cancellation_policy_en',  $cancelEn, 'stay',  1],
        ['cancellation_policy_zh',  $cancelZh, 'stay',  1],
        // Kontak
        ['whatsapp',                '+6281234567890',        'contact', 1],
        ['phone',                   '+6281234567890',        'contact', 1],
        ['email',                   'reservation@example.com', 'contact', 1],
        // Pembayaran (non-rahasia; mode & kredensial ada di config/payment.php)
        ['payment_expiry_minutes',  '60',    'payment', 1],
        ['pay_at_hotel_enabled',    '1',     'payment', 1],
        ['doku_enabled',            '1',     'payment', 1],
        ['doku_methods',            hb_seed_json(['va', 'qris', 'ewallet', 'checkout']), 'payment', 1],
        ['cc_enabled',              '1',     'payment', 1],
        ['cc_brands',               hb_seed_json(['visa', 'mastercard', 'jcb', 'amex']), 'payment', 1],
        // Channel manager (non-rahasia; kredensial ada di config/channel_manager.php)
        ['dedge_enabled',           '1',     'channel', 0],
        ['dedge_push_on_booking',   '1',     'channel', 0],
        ['dedge_last_sync_at',      '',      'channel', 0],
        // Branding
        ['logo_header_path',        '',      'branding', 1],
        ['logo_footer_path',        '',      'branding', 1],
        ['favicon_path',            '',      'branding', 1],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value, setting_group, is_public, updated_at)
         VALUES (:k, :v, :g, :p, :t)'
    );
    foreach ($rows as $r) {
        $stmt->execute([':k' => $r[0], ':v' => $r[1], ':g' => $r[2], ':p' => $r[3], ':t' => $now]);
    }
}

// ---------------------------------------------------------------------
// Kamar + rate plan + terjemahan
// ---------------------------------------------------------------------
function hb_seed_rooms(PDO $pdo, string $now): void
{
    $img = static function (string $id, int $w = 1200): string {
        return 'https://images.unsplash.com/photo-' . $id . '?auto=format&fit=crop&w=' . $w . '&q=85';
    };
    $roomA = $img('1611892440504-42a792e24d32');
    $roomB = $img('1551882547-ff40c63fe5fa');
    $roomC = $img('1631049307264-da0ec9d70304');
    $roomD = $img('1590490360182-c33d57733427');
    $pool  = $img('1566073771259-6a8506099945');

    $baseAmenities = [
        'id' => ['AC', 'Wi-Fi gratis', 'TV layar datar', 'Kamar mandi pribadi dengan air panas', 'Pembuat kopi & teh', 'Brankas di kamar'],
        'en' => ['Air conditioning', 'Free Wi-Fi', 'Flat-screen TV', 'Private bathroom with hot shower', 'Coffee & tea maker', 'In-room safe'],
        'zh' => ['空调', '免费无线网络', '平板电视', '独立卫浴（热水淋浴）', '咖啡/茶具', '房内保险箱'],
    ];
    $deskAmenity   = ['id' => 'Meja kerja', 'en' => 'Work desk', 'zh' => '办公桌'];
    $fridgeAmenity = ['id' => 'Kulkas mini', 'en' => 'Mini fridge', 'zh' => '迷你冰箱'];
    $spaceAmenity  = ['id' => 'Ruang tambahan yang lega', 'en' => 'Extra living space', 'zh' => '宽敞的额外起居空间'];

    $rooms = [
        [
            'code' => 'SUP', 'slug' => 'superior-room', 'price' => 450000, 'strike' => 550000,
            'adults' => 2, 'children' => 1, 'units' => 12, 'sqm' => 24, 'bed' => 'Queen / Twin',
            'main' => $roomA, 'gallery' => [$roomA, $roomB], 'xb_max' => 1,
            'extra' => [],
            'names' => ['id' => 'Kamar Superior', 'en' => 'Superior Room', 'zh' => '高级客房'],
            'short' => [
                'id' => 'Kamar nyaman dan efisien untuk perjalanan singkat.',
                'en' => 'A comfortable, efficient room for short stays.',
                'zh' => '舒适实用，适合短期入住。',
            ],
            'desc' => [
                'id' => 'Kamar Superior menawarkan ruang istirahat yang tenang dengan semua kebutuhan dasar untuk menginap nyaman di tengah kota.',
                'en' => 'The Superior Room offers a calm place to rest with everything you need for a comfortable city stay.',
                'zh' => '高级客房环境安静，配备舒适城市住宿所需的一切基本设施。',
            ],
        ],
        [
            'code' => 'DLX', 'slug' => 'deluxe-room', 'price' => 575000, 'strike' => 690000,
            'adults' => 2, 'children' => 1, 'units' => 10, 'sqm' => 28, 'bed' => 'King / Twin',
            'main' => $roomB, 'gallery' => [$roomB, $roomC], 'xb_max' => 1,
            'extra' => [$deskAmenity],
            'names' => ['id' => 'Kamar Deluxe', 'en' => 'Deluxe Room', 'zh' => '豪华客房'],
            'short' => [
                'id' => 'Ruang lebih lega dengan meja kerja untuk bisnis maupun liburan.',
                'en' => 'More space plus a work desk, for business or leisure.',
                'zh' => '空间更宽敞，配有办公桌，商务休闲皆宜。',
            ],
            'desc' => [
                'id' => 'Kamar Deluxe memberi ruang lebih luas dan meja kerja, cocok untuk perjalanan bisnis maupun liburan keluarga kecil.',
                'en' => 'The Deluxe Room gives you extra space and a work desk, ideal for business trips or small family getaways.',
                'zh' => '豪华客房空间更大并配有办公桌，适合商务出行或小家庭度假。',
            ],
        ],
        [
            'code' => 'EXE', 'slug' => 'executive-room', 'price' => 750000, 'strike' => 890000,
            'adults' => 2, 'children' => 1, 'units' => 6, 'sqm' => 32, 'bed' => 'King',
            'main' => $roomC, 'gallery' => [$roomC, $roomD], 'xb_max' => 1,
            'extra' => [$deskAmenity, $fridgeAmenity],
            'names' => ['id' => 'Kamar Executive', 'en' => 'Executive Room', 'zh' => '行政客房'],
            'short' => [
                'id' => 'Kamar premium dengan area kerja dan kulkas mini.',
                'en' => 'A premium room with a work area and mini fridge.',
                'zh' => '高级客房，配备工作区和迷你冰箱。',
            ],
            'desc' => [
                'id' => 'Kamar Executive dirancang untuk tamu yang menginginkan kenyamanan ekstra, lengkap dengan area kerja dan kulkas mini.',
                'en' => 'The Executive Room is designed for guests who want extra comfort, with a work area and a mini fridge.',
                'zh' => '行政客房专为追求更高舒适度的宾客打造，配有工作区和迷你冰箱。',
            ],
        ],
        [
            'code' => 'FAM', 'slug' => 'family-suite', 'price' => 1150000, 'strike' => 1350000,
            'adults' => 3, 'children' => 2, 'units' => 3, 'sqm' => 45, 'bed' => 'King + Twin',
            'main' => $roomD, 'gallery' => [$roomD, $roomA, $pool], 'xb_max' => 2,
            'extra' => [$spaceAmenity, $fridgeAmenity],
            'names' => ['id' => 'Suite Keluarga', 'en' => 'Family Suite', 'zh' => '家庭套房'],
            'short' => [
                'id' => 'Suite luas untuk keluarga atau rombongan kecil.',
                'en' => 'A spacious suite for families or small groups.',
                'zh' => '宽敞套房，适合家庭或小团体入住。',
            ],
            'desc' => [
                'id' => 'Suite Keluarga menyediakan ruang luas dengan tempat tidur terpisah sehingga semua anggota keluarga dapat beristirahat dengan nyaman.',
                'en' => 'The Family Suite offers generous space with separate sleeping areas so everyone can rest comfortably.',
                'zh' => '家庭套房空间宽敞，设有独立睡眠区域，让每位家人都能舒适休息。',
            ],
        ],
    ];

    $roomStmt = $pdo->prepare(
        'INSERT INTO rooms
            (code, slug, dedge_room_code, base_price, strike_price, max_adults, max_children, total_units,
             status, size_sqm, bed_type, main_image, gallery_json, sort_order, is_active, created_at, updated_at)
         VALUES
            (:code, :slug, :dedge, :price, :strike, :adults, :children, :units,
             \'available\', :sqm, :bed, :main, :gallery, :sort, 1, :now, :now)'
    );
    $transStmt = $pdo->prepare(
        'INSERT INTO room_translations (room_id, lang, name, short_description, description, amenities_json)
         VALUES (:rid, :lang, :name, :short, :desc, :amen)'
    );
    $planStmt = $pdo->prepare(
        'INSERT INTO rate_plans
            (room_id, code, plan_type, is_addon, price_mode, price_delta, max_qty, includes_breakfast,
             is_refundable, dedge_rate_plan_code, sort_order, is_active, created_at, updated_at)
         VALUES
            (:rid, :code, :type, :addon, :mode, :delta, :maxqty, :bf, 1, :dedge, :sort, 1, :now, :now)'
    );
    $planTransStmt = $pdo->prepare(
        'INSERT INTO rate_plan_translations (rate_plan_id, lang, name, description)
         VALUES (:pid, :lang, :name, :desc)'
    );

    $planNames = [
        'room_only' => [
            'id' => ['Hanya Kamar', 'Tanpa sarapan'],
            'en' => ['Room Only', 'Without breakfast'],
            'zh' => ['仅住宿', '不含早餐'],
        ],
        'breakfast' => [
            'id' => ['Kamar + Sarapan', 'Sarapan harian untuk setiap tamu dewasa'],
            'en' => ['Room + Breakfast', 'Daily breakfast for each adult guest'],
            'zh' => ['客房含早餐', '每位成人每日早餐'],
        ],
        'extra_bed' => [
            'id' => ['Extra Bed', 'Tempat tidur tambahan di kamar (sesuai tipe kamar & ketersediaan)'],
            'en' => ['Extra Bed', 'Additional bed in the room (subject to room type & availability)'],
            'zh' => ['加床', '房内加床（视房型及供应情况而定）'],
        ],
    ];

    $sort = 0;
    foreach ($rooms as $r) {
        $sort++;
        $roomStmt->execute([
            ':code'     => $r['code'],
            ':slug'     => $r['slug'],
            ':dedge'    => 'SIM-' . $r['code'], // placeholder: ganti dengan kode asli dari D-EDGE
            ':price'    => $r['price'],
            ':strike'   => $r['strike'],
            ':adults'   => $r['adults'],
            ':children' => $r['children'],
            ':units'    => $r['units'],
            ':sqm'      => $r['sqm'],
            ':bed'      => $r['bed'],
            ':main'     => $r['main'],
            ':gallery'  => hb_seed_json($r['gallery']),
            ':sort'     => $sort,
            ':now'      => $now,
        ]);
        $roomId = (int) $pdo->lastInsertId();

        foreach (['id', 'zh', 'en'] as $lang) {
            $amenities = $baseAmenities[$lang];
            foreach ($r['extra'] as $extra) {
                $amenities[] = $extra[$lang];
            }
            $transStmt->execute([
                ':rid'   => $roomId,
                ':lang'  => $lang,
                ':name'  => $r['names'][$lang],
                ':short' => $r['short'][$lang],
                ':desc'  => $r['desc'][$lang],
                ':amen'  => hb_seed_json($amenities),
            ]);
        }

        // Rate plan: Room Only, Breakfast (per tamu dewasa / malam), Extra Bed (add-on, per kamar / malam)
        $plans = [
            ['suffix' => 'RO', 'type' => 'room_only', 'addon' => 0, 'mode' => 'per_room_night',   'delta' => 0,      'maxqty' => 1,            'bf' => 0],
            ['suffix' => 'BB', 'type' => 'breakfast', 'addon' => 0, 'mode' => 'per_person_night', 'delta' => 65000,  'maxqty' => 1,            'bf' => 1],
            ['suffix' => 'XB', 'type' => 'extra_bed', 'addon' => 1, 'mode' => 'per_room_night',   'delta' => 175000, 'maxqty' => $r['xb_max'], 'bf' => 0],
        ];
        $planSort = 0;
        foreach ($plans as $p) {
            $planSort++;
            $planStmt->execute([
                ':rid'    => $roomId,
                ':code'   => $r['code'] . '-' . $p['suffix'],
                ':type'   => $p['type'],
                ':addon'  => $p['addon'],
                ':mode'   => $p['mode'],
                ':delta'  => $p['delta'],
                ':maxqty' => $p['maxqty'],
                ':bf'     => $p['bf'],
                ':dedge'  => 'SIM-' . $p['suffix'], // placeholder: ganti dengan kode rate plan asli D-EDGE
                ':sort'   => $planSort,
                ':now'    => $now,
            ]);
            $planId = (int) $pdo->lastInsertId();
            foreach (['id', 'zh', 'en'] as $lang) {
                $planTransStmt->execute([
                    ':pid'  => $planId,
                    ':lang' => $lang,
                    ':name' => $planNames[$p['type']][$lang][0],
                    ':desc' => $planNames[$p['type']][$lang][1],
                ]);
            }
        }
    }
}

// ---------------------------------------------------------------------
// Kalender stok / harga / stop-sell (contoh)
// ---------------------------------------------------------------------
function hb_seed_inventory(PDO $pdo, string $now): void
{
    $ids = [];
    foreach ($pdo->query('SELECT id, code FROM rooms') as $row) {
        $ids[$row['code']] = (int) $row['id'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO room_inventory_overrides (room_id, stay_date, units_total, price, stop_sell, min_stay, note, source, updated_at)
         VALUES (:rid, :d, :units, :price, :stop, :min, :note, \'admin\', :now)'
    );

    $rows = [];
    // Harga seasonal Deluxe selama 3 malam (contoh akhir pekan panjang)
    foreach ([10, 11, 12] as $off) {
        $rows[] = ['DLX', hb_seed_date($off), null, 650000, 0, null, 'Seasonal rate (contoh)'];
    }
    // Sebagian unit Superior dalam perawatan
    $rows[] = ['SUP', hb_seed_date(5), 8, null, 0, null, '4 unit maintenance (contoh)'];
    // Stop-sell Executive satu malam
    $rows[] = ['EXE', hb_seed_date(20), null, null, 1, null, 'Stop-sell (contoh)'];
    // Minimal menginap 2 malam untuk Family Suite
    $rows[] = ['FAM', hb_seed_date(25), null, 1300000, 0, 2, 'Min. 2 malam (contoh)'];

    foreach ($rows as $r) {
        if (!isset($ids[$r[0]])) {
            continue;
        }
        $stmt->execute([
            ':rid'   => $ids[$r[0]],
            ':d'     => $r[1],
            ':units' => $r[2],
            ':price' => $r[3],
            ':stop'  => $r[4],
            ':min'   => $r[5],
            ':note'  => $r[6],
            ':now'   => $now,
        ]);
    }
}

// ---------------------------------------------------------------------
// Kode promo
// ---------------------------------------------------------------------
function hb_seed_promos(PDO $pdo, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO promo_codes
            (code, description_id, description_zh, description_en, discount_type, discount_value, max_discount,
             min_nights, min_amount, valid_from, valid_to, usage_limit, used_count, is_active, created_at, updated_at)
         VALUES
            (:code, :d_id, :d_zh, :d_en, :type, :value, :max, :nights, 0, :from, :to, :limit, :used, 1, :now, :now)'
    );

    $from = hb_seed_date(-30);
    $to   = hb_seed_date(365);

    $promos = [
        [
            'code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'max' => 150000, 'nights' => 1, 'limit' => 500, 'used' => 1,
            'id' => 'Diskon 10% untuk reservasi langsung (maks. Rp150.000).',
            'zh' => '官网直订享9折（最高优惠 Rp150,000）。',
            'en' => '10% off direct bookings (max Rp150,000).',
        ],
        [
            'code' => 'HEMAT100K', 'type' => 'fixed', 'value' => 100000, 'max' => null, 'nights' => 2, 'limit' => 200, 'used' => 0,
            'id' => 'Potongan Rp100.000 untuk menginap minimal 2 malam.',
            'zh' => '入住满2晚立减 Rp100,000。',
            'en' => 'Rp100,000 off stays of 2 nights or more.',
        ],
        [
            'code' => 'STAY3SAVE', 'type' => 'percent', 'value' => 15, 'max' => 300000, 'nights' => 3, 'limit' => null, 'used' => 0,
            'id' => 'Diskon 15% untuk menginap minimal 3 malam (maks. Rp300.000).',
            'zh' => '入住满3晚享85折（最高优惠 Rp300,000）。',
            'en' => '15% off stays of 3 nights or more (max Rp300,000).',
        ],
    ];

    foreach ($promos as $p) {
        $stmt->execute([
            ':code'   => $p['code'],
            ':d_id'   => $p['id'],
            ':d_zh'   => $p['zh'],
            ':d_en'   => $p['en'],
            ':type'   => $p['type'],
            ':value'  => $p['value'],
            ':max'    => $p['max'],
            ':nights' => $p['nights'],
            ':from'   => $from,
            ':to'     => $to,
            ':limit'  => $p['limit'],
            ':used'   => $p['used'],
            ':now'    => $now,
        ]);
    }
}

// ---------------------------------------------------------------------
// CMS landing page
// ---------------------------------------------------------------------
/** Teks tiga bahasa. */
function hb_seed_t(string $id, string $en, string $zh): array
{
    return ['id' => $id, 'en' => $en, 'zh' => $zh];
}

/** Teks yang sama di semua bahasa. */
function hb_seed_same(string $value): array
{
    return ['id' => $value, 'en' => $value, 'zh' => $value];
}

function hb_seed_cms(PDO $pdo, string $now): void
{
    $sectionStmt = $pdo->prepare(
        'INSERT INTO cms_sections (section_key, label, sort_order, is_visible, image_path, content_json, updated_at)
         VALUES (:k, :label, :sort, :vis, :img, :content, :now)'
    );
    $itemStmt = $pdo->prepare(
        'INSERT INTO cms_items (section_id, item_key, sort_order, is_active, image_path, link_url, meta_json, content_json, updated_at)
         VALUES (:sid, :key, :sort, :act, :img, :link, :meta, :content, :now)'
    );

    $sectionSort = 0;
    $addSection = static function (string $key, string $label, int $visible, ?string $image, array $content) use ($pdo, $sectionStmt, $now, &$sectionSort): int {
        $sectionSort++;
        $sectionStmt->execute([
            ':k'       => $key,
            ':label'   => $label,
            ':sort'    => $sectionSort,
            ':vis'     => $visible,
            ':img'     => $image,
            ':content' => hb_seed_json($content),
            ':now'     => $now,
        ]);
        return (int) $pdo->lastInsertId();
    };

    $addItems = static function (int $sectionId, array $items) use ($itemStmt, $now): void {
        $sort = 0;
        foreach ($items as $it) {
            $sort++;
            $itemStmt->execute([
                ':sid'     => $sectionId,
                ':key'     => $it['key'] ?? null,
                ':sort'    => $sort,
                ':act'     => $it['active'] ?? 1,
                ':img'     => $it['image'] ?? null,
                ':link'    => $it['link'] ?? null,
                ':meta'    => hb_seed_json($it['meta'] ?? new stdClass()),
                ':content' => hb_seed_json($it['content']),
                ':now'     => $now,
            ]);
        }
    };

    $T = 'hb_seed_t';
    $S = 'hb_seed_same';
    $unsplash = static function (string $id, int $w): string {
        return 'https://images.unsplash.com/photo-' . $id . '?auto=format&fit=crop&w=' . $w . '&q=85';
    };

    // ---- Brand / logo teks (fallback bila logo gambar belum diupload) ----
    $addSection('brand', 'Logo & Brand', 1, null, [
        'mark' => $S('M'),
        'name' => $S('MAXONE'),
        'sub'  => $S('DHARMAHUSADA'),
    ]);

    // ---- Hero ----
    $addSection('hero', 'Hero (Banner Utama)', 1, 'https://images.unsplash.com/photo-1519046904884-53103b34b206?auto=format&fit=crop&w=2200&q=90', [
        'eyebrow'       => $T('WEBSITE RESMI HOTEL', 'OFFICIAL HOTEL WEBSITE', '酒店官方网站'),
        'title1'        => $T('Pelarian kota Anda.', 'Your city escape.', '您的城市度假之选。'),
        'title2'        => $T('Penuh kenangan.', 'Made memorable.', '留下难忘回忆。'),
        'text'          => $T(
            'Temukan kenyamanan menginap, pengalaman kuliner, dan layanan terbaik di jantung Surabaya.',
            'Discover comfortable stays, great dining, and warm service in the heart of Surabaya.',
            '在泗水市中心，体验舒适住宿、美食与贴心服务。'
        ),
        'cta_primary'   => $T('Jelajahi & Pesan', 'Explore & Book', '探索并预订'),
        'cta_secondary' => $T('Kenali MAXONE', 'Discover MAXONE', '了解 MAXONE'),
        'note_stars'    => $S('★★★★★'),
        'note_text'     => $T(
            'Menginap nyaman · Keramahan hangat · Lokasi strategis',
            'Comfortable stay · Warm hospitality · Great location',
            '舒适住宿 · 热情款待 · 优越位置'
        ),
    ]);

    // ---- Kartu kaca di hero ----
    $addSection('hero_glass', 'Hero — Kartu Kaca "Your Next Stay"', 1, null, [
        'label' => $T('MENGINAP BERIKUTNYA', 'YOUR NEXT STAY', '您的下次入住'),
        'title' => $T("Rasakan seperti\ndi rumah.", "Make yourself\nat home.", "宾至如归。"),
        'text'  => $T(
            'Pesan langsung untuk pengalaman menginap yang lebih praktis.',
            'Book direct for a simpler, better stay.',
            '直接预订，更便捷的入住体验。'
        ),
        'link'  => $T('Cek ketersediaan', 'Check availability', '查询空房'),
    ]);

    // ---- Statistik hero ----
    $id = $addSection('hero_stats', 'Hero — Statistik', 1, null, []);
    $addItems($id, [
        ['key' => 'stat1', 'content' => ['value' => $S('01'), 'label' => $T("Satu destinasi\nbanyak pengalaman", "One destination\nmany experiences", "一处目的地\n多元体验")]],
        ['key' => 'stat2', 'content' => ['value' => $S('24/7'), 'label' => $T("Bantuan tamu\nsaat Anda perlu", "Guest assistance\nwhen you need it", "全天候宾客服务\n随时为您效劳")]],
        ['key' => 'stat3', 'content' => ['value' => $S('Direct'), 'label' => $T("Pesan mudah\nlangsung dengan hotel", "Easy booking\nwith our team", "直接预订\n轻松便捷")]],
    ]);

    // ---- Pengantar form pencarian ----
    $addSection('booking_intro', 'Pencarian — Judul & Catatan', 1, null, [
        'eyebrow' => $T('RENCANAKAN MENGINAP', 'PLAN YOUR STAY', '规划您的行程'),
        'title'   => $T("Kenyamanan\nbertemu kemudahan.", "Where comfort\nmeets convenience.", "舒适与便捷\n在此相遇。"),
        'hint'    => $T(
            'Harga langsung terbaik · Konfirmasi instan · Pembayaran aman.',
            'Best direct rates · Instant confirmation · Secure payment.',
            '官方直订最优价 · 即时确认 · 安全支付。'
        ),
    ]);

    // ---- Promo ----
    $id = $addSection('promo', 'Promo & Penawaran', 1, null, [
        'eyebrow' => $T('PENAWARAN EKSKLUSIF', 'EXCLUSIVE OFFERS', '专享优惠'),
        'title1'  => $T('Menginap nyaman.', 'Good stays.', '舒适入住，'),
        'title2'  => $T('Harga lebih baik.', 'Better deals.', '更优惠价格。'),
        'sub'     => $T(
            'Penawaran spesial untuk membuat setiap kunjungan terasa lebih istimewa.',
            'Special offers that make every visit feel a little more special.',
            '专属优惠，让每次入住更加特别。'
        ),
    ]);
    $addItems($id, [
        [
            'key' => 'promo1', 'image' => $unsplash('1566073771259-6a8506099945', 1200), 'link' => '#booking', 'meta' => ['size' => 'main'],
            'content' => [
                'tag'   => $T('PENAWARAN TERBATAS', 'LIMITED OFFER', '限时优惠'),
                'title' => $T('Menginap & Bersantai', 'Stay & Unwind', '入住放松'),
                'text'  => $T(
                    'Nikmati pengalaman menginap lebih menyenangkan dengan penawaran pilihan.',
                    'Enjoy a more rewarding stay with our selected offers.',
                    '精选优惠，让入住更超值。'
                ),
            ],
        ],
        [
            'key' => 'promo2', 'image' => $unsplash('1551882547-ff40c63fe5fa', 900), 'link' => '#booking', 'meta' => ['size' => 'normal'],
            'content' => [
                'tag'   => $T('PROMO KAMAR', 'ROOM DEAL', '客房特惠'),
                'title' => $T('Liburan di Kamar', 'Room Escape', '客房小憩'),
                'text'  => $T(
                    'Waktunya recharge dan menikmati kenyamanan.',
                    'Time to recharge and enjoy the comfort.',
                    '是时候充电放松，享受舒适。'
                ),
            ],
        ],
        [
            'key' => 'promo3', 'image' => $unsplash('1414235077428-338989a2e8c0', 900), 'link' => '#dining', 'meta' => ['size' => 'normal'],
            'content' => [
                'tag'   => $T('KULINER', 'DINE & DELIGHT', '美食之选'),
                'title' => $T('Pengalaman Kuliner', 'Food Experience', '美食体验'),
                'text'  => $T(
                    'Temukan sajian favorit di restoran kami.',
                    'Discover your favourites at our restaurant.',
                    '在我们的餐厅发现您的心头好。'
                ),
            ],
        ],
    ]);

    // ---- Tentang ----
    $id = $addSection('about', 'Tentang Kami', 1, $unsplash('1611892440504-42a792e24d32', 1000), [
        'eyebrow'       => $T('KENALI KAMI', 'GET TO KNOW US', '认识我们'),
        'title1'        => $T('Lebih dari', 'A little more', '不只是'),
        'title2'        => $T('sekadar tempat menginap.', 'than a place to stay.', '一个住宿的地方。'),
        'text'          => $T(
            'MAXONE Hotel Dharmahusada hadir untuk memberikan pengalaman menginap yang nyaman, praktis, dan berkesan. Baik untuk perjalanan bisnis maupun liburan, tim kami siap menyambut setiap momen Anda.',
            'MAXONE Hotel Dharmahusada is here to make your stay comfortable, convenient, and memorable. Whether you travel for business or leisure, our team is ready to welcome every moment.',
            'MAXONE Hotel Dharmahusada 致力于为您带来舒适、便捷且难忘的住宿体验。无论商务出行还是休闲度假，我们的团队都将热情迎接您的每一刻。'
        ),
        'caption_title' => $S('MAXONE EXPERIENCE'),
        'caption_text'  => $T('Kenyamanan sederhana, layanan penuh perhatian.', 'Simple comfort, thoughtful service.', '简约舒适，用心服务。'),
        'link'          => $T('Hubungi kami', 'Get in touch', '联系我们'),
    ]);
    $addItems($id, [
        ['key' => 'point1', 'content' => ['num' => $S('01'), 'text' => $T('Keramahan yang hangat', 'Welcoming hospitality', '热情好客')]],
        ['key' => 'point2', 'content' => ['num' => $S('02'), 'text' => $T('Akomodasi yang nyaman', 'Comfortable accommodation', '舒适住宿')]],
        ['key' => 'point3', 'content' => ['num' => $S('03'), 'text' => $T('Akses kota yang mudah', 'Convenient city access', '便捷的城市交通')]],
    ]);

    // ---- Fasilitas ----
    $id = $addSection('facilities', 'Fasilitas Hotel', 1, null, [
        'eyebrow' => $T('DIRANCANG UNTUK KENYAMANAN ANDA', 'MADE FOR YOUR COMFORT', '为舒适而设'),
        'title1'  => $T('Semua yang', 'Everything you', '您所需的一切，'),
        'title2'  => $T('Anda butuhkan.', 'need.', '一应俱全。'),
        'sub'     => $T(
            'Fasilitas pilihan untuk mendukung kebutuhan selama Anda menginap.',
            'Selected facilities to support your needs throughout your stay.',
            '精选设施，满足您住宿期间的各项需求。'
        ),
    ]);
    $addItems($id, [
        [
            'key' => 'fac1', 'meta' => ['icon' => '▤'],
            'content' => [
                'title' => $T('Kamar Nyaman', 'Comfortable Rooms', '舒适客房'),
                'text'  => $T('Ruang istirahat nyaman untuk recharge setelah aktivitas.', 'A comfortable place to rest and recharge after your day.', '舒适的休憩空间，让您活力满满。'),
                'tag'   => $S('01 / STAY'),
            ],
        ],
        [
            'key' => 'fac2', 'meta' => ['icon' => '♨'],
            'content' => [
                'title' => $T('Restoran', 'Restaurant', '餐厅'),
                'text'  => $T('Pilihan makanan dan minuman untuk menemani hari Anda.', 'Food and drinks to go with your day.', '美食饮品，相伴您的每一天。'),
                'tag'   => $S('02 / DINE'),
            ],
        ],
        [
            'key' => 'fac3', 'meta' => ['icon' => '⌁'],
            'content' => [
                'title' => $T('Meeting & Acara', 'Meeting & Events', '会议与活动'),
                'text'  => $T('Ruang untuk pertemuan, acara, dan kebutuhan bisnis.', 'Space for meetings, events, and business needs.', '适合会议、活动与商务需求的空间。'),
                'tag'   => $S('03 / CONNECT'),
            ],
        ],
        [
            'key' => 'fac4', 'meta' => ['icon' => '✧'],
            'content' => [
                'title' => $T('Layanan Tamu', 'Guest Services', '宾客服务'),
                'text'  => $T('Bantuan tim hotel untuk membuat kunjungan lebih mudah.', 'Our team is here to make your visit easier.', '酒店团队随时协助，让您的行程更轻松。'),
                'tag'   => $S('04 / SERVICE'),
            ],
        ],
    ]);

    // ---- Galeri ----
    $id = $addSection('gallery', 'Galeri Foto', 1, null, [
        'eyebrow' => $T('SEKILAS DI DALAM', 'A LOOK INSIDE', '一窥内景'),
        'title1'  => $T('Momen di', 'Moments at', '在 MAXONE 的'),
        'title2'  => $T('MAXONE.', 'MAXONE.', '美好时刻。'),
        'sub'     => $T('Jelajahi suasana dan sudut favorit hotel kami.', 'Explore the atmosphere and favourite corners of our hotel.', '探索酒店的氛围与精彩角落。'),
    ]);
    $addItems($id, [
        ['key' => 'gal1', 'image' => $unsplash('1611892440504-42a792e24d32', 900), 'link' => $unsplash('1611892440504-42a792e24d32', 1400), 'meta' => ['size' => 'tall'],
            'content' => ['label' => $T('Kamar & Suite', 'Rooms & Suites', '客房与套房')]],
        ['key' => 'gal2', 'image' => $unsplash('1414235077428-338989a2e8c0', 700), 'link' => $unsplash('1414235077428-338989a2e8c0', 1200), 'meta' => ['size' => 'normal'],
            'content' => ['label' => $T('Kuliner', 'Dining', '餐饮')]],
        ['key' => 'gal3', 'image' => $unsplash('1566073771259-6a8506099945', 700), 'link' => $unsplash('1566073771259-6a8506099945', 1200), 'meta' => ['size' => 'normal'],
            'content' => ['label' => $T('Fasilitas', 'Facilities', '设施')]],
        ['key' => 'gal4', 'image' => $unsplash('1511818966892-d7d671e672a2', 1000), 'link' => $unsplash('1511818966892-d7d671e672a2', 1400), 'meta' => ['size' => 'wide'],
            'content' => ['label' => $T('Kenali hotel', 'Discover the hotel', '探索酒店')]],
    ]);

    // ---- Layanan tambahan ----
    $id = $addSection('services', 'Layanan Tambahan (Transport & Restoran)', 1, null, [
        'eyebrow' => $T('LEBIH DARI SEKADAR KAMAR', 'MORE THAN A ROOM', '不止是客房'),
        'title1'  => $T('Menginap,', 'Your stay,', '您的入住，'),
        'title2'  => $T('cara Anda.', 'your way.', '由您定义。'),
        'sub'     => $T(
            'Layanan tambahan yang bisa dipesan dengan mudah melalui tim hotel.',
            'Extra services you can request easily through our team.',
            '可通过酒店团队轻松预约的增值服务。'
        ),
    ]);
    $addItems($id, [
        [
            'key' => 'transport', 'meta' => ['kind' => 'transport', 'art' => '🚘', 'modal' => 'transportModal'],
            'content' => [
                'tag'    => $T('LAYANAN TRANSPORTASI', 'TRANSPORT SERVICE', '交通服务'),
                'title'  => $T("Bepergian\ndengan mudah.", "Move around\nwith ease.", "出行\n轻松自如。"),
                'text'   => $T(
                    'Butuh airport transfer atau transportasi selama di Surabaya? Kirim permintaan perjalanan Anda.',
                    'Need an airport transfer or transport around Surabaya? Send us your trip request.',
                    '需要机场接送或泗水市内交通？请发送您的出行需求。'
                ),
                'button' => $T('Pesan Transportasi', 'Order Transport', '预约交通'),
            ],
        ],
        [
            'key' => 'dining', 'meta' => ['kind' => 'dining', 'art' => '☕', 'modal' => 'foodModal'],
            'content' => [
                'tag'    => $T('PESANAN RESTORAN', 'RESTAURANT ORDER', '餐厅点餐'),
                'title'  => $T("Sesuatu yang enak\nsedang disiapkan.", "Something good\nis cooking.", "美味\n正在烹制中。"),
                'text'   => $T(
                    'Pesan makanan atau minuman dari restoran hotel untuk dinikmati selama menginap.',
                    'Order food or drinks from the hotel restaurant to enjoy during your stay.',
                    '入住期间可向酒店餐厅点选餐食与饮品。'
                ),
                'button' => $T('Pesan Makanan & Minuman', 'Order Food & Drink', '点餐与饮品'),
            ],
        ],
    ]);

    // ---- Benefit direct booking (ditampilkan di dalam modal pemesanan / hasil pencarian) ----
    $id = $addSection('direct_benefits', 'Benefit Direct Booking', 1, null, [
        'title' => $T('Keuntungan pesan langsung', 'Why book direct', '官网直订的好处'),
    ]);
    $addItems($id, [
        ['key' => 'ben1', 'meta' => ['icon' => '✓'], 'content' => [
            'title' => $T('Tarif resmi langsung', 'Official direct rates', '官方直订价格'),
            'text'  => $T('Pesan langsung ke hotel tanpa perantara.', 'Book directly with the hotel, no intermediary.', '直接向酒店预订，无中间商。'),
        ]],
        ['key' => 'ben2', 'meta' => ['icon' => '▤'], 'content' => [
            'title' => $T('E-voucher instan', 'Instant e-voucher', '即时电子凭证'),
            'text'  => $T('Kode booking dan e-voucher siap cetak langsung diterima.', 'Get your booking code and a printable e-voucher right away.', '立即获得预订码与可打印电子凭证。'),
        ]],
        ['key' => 'ben3', 'meta' => ['icon' => '⌁'], 'content' => [
            'title' => $T('Pembayaran aman', 'Secure payment', '安全支付'),
            'text'  => $T('Bayar dengan DOKU, kartu kredit, atau di hotel.', 'Pay with DOKU, credit card, or at the hotel.', '支持 DOKU、信用卡或到店支付。'),
        ]],
        ['key' => 'ben4', 'meta' => ['icon' => '✧'], 'content' => [
            'title' => $T('Bantuan langsung', 'Direct support', '直接联系酒店'),
            'text'  => $T('Hubungi tim kami lewat WhatsApp untuk permintaan khusus.', 'Reach our team on WhatsApp for any special request.', '如有特殊需求，可通过 WhatsApp 联系我们。'),
        ]],
    ]);

    // ---- Testimoni (CONTOH; disembunyikan karena landing page asli belum punya bagian ini) ----
    $id = $addSection('testimonials', 'Testimoni Tamu (contoh)', 0, null, [
        'eyebrow' => $T('KISAH TAMU', 'GUEST STORIES', '宾客故事'),
        'title'   => $T('Kata tamu kami', 'What our guests say', '宾客评价'),
    ]);
    $addItems($id, [
        ['key' => 'tes1', 'meta' => ['rating' => 5, 'sample' => 1], 'content' => [
            'name' => $S('Sample Guest A'),
            'role' => $T('Perjalanan bisnis', 'Business trip', '商务出行'),
            'text' => $T('Kamar nyaman, staf ramah, proses pemesanan mudah.', 'Comfortable room, friendly staff, easy booking.', '房间舒适，员工友善，预订便捷。'),
        ]],
        ['key' => 'tes2', 'meta' => ['rating' => 5, 'sample' => 1], 'content' => [
            'name' => $S('Sample Guest B'),
            'role' => $T('Liburan keluarga', 'Family holiday', '家庭度假'),
            'text' => $T('Lokasi strategis dan sarapan enak untuk seluruh keluarga.', 'Great location and a tasty breakfast for the whole family.', '位置优越，早餐美味，适合全家。'),
        ]],
        ['key' => 'tes3', 'meta' => ['rating' => 4, 'sample' => 1], 'content' => [
            'name' => $S('Sample Guest C'),
            'role' => $T('Akhir pekan', 'Weekend stay', '周末入住'),
            'text' => $T('Check-in cepat dan kamar bersih.', 'Quick check-in and a clean room.', '入住迅速，房间整洁。'),
        ]],
    ]);

    // ---- FAQ (disembunyikan; placeholder {checkin_time}/{checkout_time} diisi dari pengaturan) ----
    $id = $addSection('faq', 'FAQ Hotel', 0, null, [
        'eyebrow' => $T('PERTANYAAN UMUM', 'FREQUENTLY ASKED', '常见问题'),
        'title'   => $T('Ada pertanyaan?', 'Have questions?', '有疑问？'),
    ]);
    $addItems($id, [
        ['key' => 'faq1', 'content' => [
            'q' => $T('Jam berapa check-in dan check-out?', 'What are the check-in and check-out times?', '入住和退房时间是几点？'),
            'a' => $T(
                'Check-in mulai pukul {checkin_time} dan check-out paling lambat pukul {checkout_time}.',
                'Check-in starts at {checkin_time} and check-out is by {checkout_time}.',
                '入住时间从 {checkin_time} 开始，退房时间为 {checkout_time} 前。'
            ),
        ]],
        ['key' => 'faq2', 'content' => [
            'q' => $T('Metode pembayaran apa yang tersedia?', 'Which payment methods are available?', '支持哪些支付方式？'),
            'a' => $T(
                'DOKU (Virtual Account, QRIS, e-wallet), kartu kredit (Visa, Mastercard, JCB, Amex), atau bayar di hotel.',
                'DOKU (Virtual Account, QRIS, e-wallet), credit card (Visa, Mastercard, JCB, Amex), or pay at the hotel.',
                'DOKU（虚拟账户、QRIS、电子钱包）、信用卡（Visa、Mastercard、JCB、Amex）或到店支付。'
            ),
        ]],
        ['key' => 'faq3', 'content' => [
            'q' => $T('Bagaimana cara melihat reservasi saya?', 'How can I check my booking?', '如何查询我的预订？'),
            'a' => $T(
                'Klik tombol Cek Booking lalu masukkan kode booking dan email atau nomor HP Anda.',
                'Click Check Booking and enter your booking code with your email or phone number.',
                '点击“查询预订”，输入预订码以及邮箱或手机号。'
            ),
        ]],
        ['key' => 'faq4', 'content' => [
            'q' => $T('Bagaimana kebijakan pembatalan?', 'What is the cancellation policy?', '取消政策是什么？'),
            'a' => $T(
                'Kebijakan pembatalan ditampilkan saat pemesanan. Untuk bantuan, hubungi kami lewat WhatsApp.',
                'The cancellation policy is shown during booking. Contact us on WhatsApp for help.',
                '取消政策将在预订时显示。如需协助，请通过 WhatsApp 联系我们。'
            ),
        ]],
        ['key' => 'faq5', 'content' => [
            'q' => $T('Bisakah menambah extra bed?', 'Can I add an extra bed?', '可以加床吗？'),
            'a' => $T(
                'Bisa. Pilih opsi Extra Bed saat memesan (tergantung tipe kamar dan ketersediaan).',
                'Yes. Choose the Extra Bed option when booking (subject to room type and availability).',
                '可以。预订时选择“加床”选项（视房型及供应情况而定）。'
            ),
        ]],
    ]);

    // ---- Banner pengumuman (nonaktif) ----
    $id = $addSection('banner', 'Banner Pengumuman', 0, null, []);
    $addItems($id, [
        ['key' => 'banner1', 'active' => 0, 'link' => '#booking', 'content' => [
            'text' => $T('Promo spesial: gunakan kode WELCOME10 untuk diskon 10%.', 'Special offer: use code WELCOME10 for 10% off.', '特别优惠：使用优惠码 WELCOME10 享9折。'),
        ]],
    ]);

    // ---- Ulasan Google ----
    $addSection('reviews', 'Ulasan Google', 1, null, [
        'eyebrow'     => $T('KISAH TAMU', 'GUEST STORIES', '宾客故事'),
        'title1'      => $T('Kenangan indah', 'Good memories', '美好回忆，'),
        'title2'      => $T('melangkah jauh.', 'travel far.', '传得更远。'),
        'text'        => $T('Lihat ulasan dan pengalaman tamu melalui Google Maps.', 'Read guest reviews and experiences on Google Maps.', '在 Google 地图上查看宾客评价与体验。'),
        'button'      => $T('Baca Ulasan Google', 'Read Google Reviews', '查看谷歌评价'),
        'glass_title' => $T('Ulasan tamu', 'Guest reviews', '宾客评价'),
        'glass_text'  => $T(
            'Pengalaman nyata dari para tamu membantu kami terus memberikan pelayanan yang lebih baik.',
            'Real guest experiences help us keep improving our service.',
            '宾客的真实体验帮助我们不断提升服务。'
        ),
        'glass_link'  => $T('Lihat di Google Maps', 'View on Google Maps', '在谷歌地图查看'),
    ]);

    // ---- Kontak & peta ----
    $addSection('contact', 'Kontak & Lokasi', 1, null, [
        'eyebrow'    => $T('TEMUKAN KAMI', 'FIND YOUR WAY HERE', '前往酒店'),
        'title1'     => $T('Temui kami di', 'Meet us in', '泗水，'),
        'title2'     => $T('Surabaya.', 'Surabaya.', '期待与您相见。'),
        'directions' => $T('Petunjuk arah', 'Get directions', '获取路线'),
        'whatsapp'   => $T('Reservasi via WhatsApp', 'WhatsApp Reservation', 'WhatsApp 预订'),
        'call'       => $T('Telepon hotel', 'Call hotel', '致电酒店'),
        'email'      => $T('Kirim email', 'Email us', '发送邮件'),
    ]);

    // ---- Footer ----
    $addSection('footer', 'Footer', 1, null, [
        'tagline'  => $T(
            "Menginap Lebih. Merasakan Lebih.\nTerima kasih telah menjadikan kami bagian dari perjalanan Anda.",
            "Stay More. Feel More.\nThank you for making us part of your journey.",
            "住得更多，感受更多。\n感谢您让我们成为您旅程的一部分。"
        ),
        'button'   => $T('Pesan sekarang', 'Book your stay', '立即预订'),
        'rights'   => $T('Hak cipta dilindungi.', 'All rights reserved.', '版权所有。'),
        'official' => $T('Website Resmi · Surabaya, Indonesia', 'Official Website · Surabaya, Indonesia', '官方网站 · 印度尼西亚泗水'),
    ]);
}

// ---------------------------------------------------------------------
// Booking demo (agar dashboard admin tidak kosong)
// ---------------------------------------------------------------------
function hb_seed_demo_bookings(PDO $pdo, string $now): void
{
    $year = (int) date('Y');
    $counter = 0;

    $demos = [
        // Menginap hari ini, lunas via DOKU VA
        ['room' => 'DLX', 'plan' => 'DLX-RO', 'addons' => [],          'in' => 0,  'nights' => 2, 'units' => 1, 'adults' => 2, 'children' => 0,
         'name' => 'Budi Santoso (demo)',  'email' => 'budi.demo@example.com',  'phone' => '+628111000001', 'promo' => null,
         'status' => 'confirmed', 'pay_status' => 'paid',         'provider' => 'doku',  'method' => 'va',            'created' => -3],
        // Menunggu pembayaran (kedaluwarsa dalam 50 menit)
        ['room' => 'SUP', 'plan' => 'SUP-BB', 'addons' => [],          'in' => 7,  'nights' => 3, 'units' => 1, 'adults' => 2, 'children' => 0,
         'name' => 'Siti Rahma (demo)',    'email' => 'siti.demo@example.com',  'phone' => '+628111000002', 'promo' => 'WELCOME10',
         'status' => 'pending',   'pay_status' => 'pending',      'provider' => 'doku',  'method' => 'qris',          'created' => 0],
        // Bayar di hotel, keluarga + extra bed
        ['room' => 'FAM', 'plan' => 'FAM-RO', 'addons' => ['FAM-XB'],  'in' => 14, 'nights' => 2, 'units' => 1, 'adults' => 3, 'children' => 1,
         'name' => 'Wei Chen (demo)',      'email' => 'wei.demo@example.com',   'phone' => '+628111000003', 'promo' => null,
         'status' => 'confirmed', 'pay_status' => 'unpaid_hotel', 'provider' => 'hotel', 'method' => 'pay_at_hotel',  'created' => -1],
        // Sudah check-out, lunas via kartu kredit
        ['room' => 'EXE', 'plan' => 'EXE-RO', 'addons' => [],          'in' => -5, 'nights' => 2, 'units' => 1, 'adults' => 1, 'children' => 0,
         'name' => 'John Miller (demo)',   'email' => 'john.demo@example.com',  'phone' => '+628111000004', 'promo' => null,
         'status' => 'checked_out', 'pay_status' => 'paid',       'provider' => 'cc',    'method' => 'card',          'created' => -9],
    ];

    $service = 10; // % — selaras dengan settings.service_percent default
    $tax     = 10; // % — selaras dengan settings.tax_percent default

    $roomStmt  = $pdo->prepare('SELECT id, base_price FROM rooms WHERE code = :c');
    $planStmt  = $pdo->prepare('SELECT id, plan_type, price_mode, price_delta FROM rate_plans WHERE code = :c');
    $bookingStmt = $pdo->prepare(
        'INSERT INTO bookings
            (booking_code, access_token, source, status, room_id, rate_plan_id, addons_json, check_in, check_out, nights, units,
             adults, children, guest_name, guest_email, guest_phone, guest_country, arrival_time, special_requests, lang,
             promo_code, currency, subtotal, addons_total, discount_total, service_total, tax_total, grand_total,
             payment_status, payment_method, payment_expires_at, created_at, updated_at)
         VALUES
            (:code, :token, \'direct\', :status, :rid, :pid, :addons, :cin, :cout, :nights, :units,
             :adults, :children, :name, :email, :phone, \'Indonesia\', :arrival, :req, \'id\',
             :promo, \'IDR\', :subtotal, :addons_total, :discount, :service, :tax, :grand,
             :pay_status, :method, :expires, :created, :created)'
    );
    $itemStmt = $pdo->prepare(
        'INSERT INTO booking_items (booking_id, item_type, stay_date, room_id, description, quantity, unit_amount, amount)
         VALUES (:bid, :type, :d, :rid, :desc, :qty, :unit, :amount)'
    );
    $payStmt = $pdo->prepare(
        'INSERT INTO payments
            (payment_code, booking_id, provider, method, amount, currency, status, provider_txn_id, card_brand, card_last4,
             three_ds_status, response_summary, expires_at, paid_at, created_at, updated_at)
         VALUES
            (:pcode, :bid, :provider, :method, :amount, \'IDR\', :status, :txn, :brand, :last4,
             :tds, :resp, :expires, :paid, :created, :created)'
    );

    $extraAmount = static function (array $plan, int $nights, int $units, int $adults): int {
        $delta = (int) $plan['price_delta'];
        if ($delta <= 0) {
            return 0;
        }
        switch ($plan['price_mode']) {
            case 'per_person_night':
                return $delta * $adults * $nights * $units;
            case 'fixed_per_stay':
                return $delta * $units;
            default:
                return $delta * $nights * $units;
        }
    };

    foreach ($demos as $d) {
        $counter++;
        $roomStmt->execute([':c' => $d['room']]);
        $room = $roomStmt->fetch();
        $planStmt->execute([':c' => $d['plan']]);
        $plan = $planStmt->fetch();
        if (!$room || !$plan) {
            continue;
        }

        $checkIn  = hb_seed_date($d['in']);
        $checkOut = hb_seed_date($d['in'] + $d['nights']);
        $base     = (int) $room['base_price'];

        $roomTotal   = $base * $d['nights'] * $d['units'];
        $planExtra   = $extraAmount($plan, $d['nights'], $d['units'], $d['adults']);
        $addonRows   = [];
        $addonsTotal = 0;
        foreach ($d['addons'] as $addonCode) {
            $planStmt->execute([':c' => $addonCode]);
            $addon = $planStmt->fetch();
            if ($addon) {
                $amount = $extraAmount($addon, $d['nights'], $d['units'], $d['adults']);
                $addonRows[] = ['id' => (int) $addon['id'], 'code' => $addonCode, 'amount' => $amount];
                $addonsTotal += $amount;
            }
        }

        $subtotal = $roomTotal + $planExtra;
        $discount = 0;
        if ($d['promo'] === 'WELCOME10') {
            $discount = min((int) round($subtotal * 0.10), 150000);
        }
        $taxable  = $subtotal + $addonsTotal - $discount;
        $svcTotal = (int) round($taxable * $service / 100);
        $taxTotal = (int) round(($taxable + $svcTotal) * $tax / 100);
        $grand    = $taxable + $svcTotal + $taxTotal;

        $createdAt = date('Y-m-d H:i:s', strtotime(sprintf('%+d days', $d['created'])) - 3600);
        $expires   = $d['pay_status'] === 'pending' ? hb_seed_datetime_min(50) : null;
        $code      = sprintf('HTL-%d%04d', $year, $counter);

        $bookingStmt->execute([
            ':code'         => $code,
            ':token'        => bin2hex(random_bytes(16)),
            ':status'       => $d['status'],
            ':rid'          => (int) $room['id'],
            ':pid'          => (int) $plan['id'],
            ':addons'       => hb_seed_json(array_map(static function (array $a): array {
                return ['rate_plan_id' => $a['id'], 'code' => $a['code'], 'qty' => 1];
            }, $addonRows)),
            ':cin'          => $checkIn,
            ':cout'         => $checkOut,
            ':nights'       => $d['nights'],
            ':units'        => $d['units'],
            ':adults'       => $d['adults'],
            ':children'     => $d['children'],
            ':name'         => $d['name'],
            ':email'        => $d['email'],
            ':phone'        => $d['phone'],
            ':arrival'      => '15:00',
            ':req'          => 'Data demo — boleh dihapus.',
            ':promo'        => $d['promo'],
            ':subtotal'     => $subtotal,
            ':addons_total' => $addonsTotal,
            ':discount'     => $discount,
            ':service'      => $svcTotal,
            ':tax'          => $taxTotal,
            ':grand'        => $grand,
            ':pay_status'   => $d['pay_status'],
            ':method'       => $d['method'],
            ':expires'      => $expires,
            ':created'      => $createdAt,
        ]);
        $bookingId = (int) $pdo->lastInsertId();

        // Rincian: 1 baris per malam (dasar perhitungan stok harian)
        for ($n = 0; $n < $d['nights']; $n++) {
            $itemStmt->execute([
                ':bid'    => $bookingId,
                ':type'   => 'night',
                ':d'      => hb_seed_date($d['in'] + $n),
                ':rid'    => (int) $room['id'],
                ':desc'   => 'Room ' . $d['room'],
                ':qty'    => $d['units'],
                ':unit'   => $base,
                ':amount' => $base * $d['units'],
            ]);
        }
        if ($planExtra > 0) {
            $itemStmt->execute([
                ':bid' => $bookingId, ':type' => 'extra', ':d' => null, ':rid' => (int) $room['id'],
                ':desc' => 'Rate plan ' . $d['plan'], ':qty' => 1, ':unit' => $planExtra, ':amount' => $planExtra,
            ]);
        }
        foreach ($addonRows as $a) {
            $itemStmt->execute([
                ':bid' => $bookingId, ':type' => 'extra', ':d' => null, ':rid' => (int) $room['id'],
                ':desc' => 'Add-on ' . $a['code'], ':qty' => 1, ':unit' => $a['amount'], ':amount' => $a['amount'],
            ]);
        }
        if ($discount > 0) {
            $itemStmt->execute([
                ':bid' => $bookingId, ':type' => 'discount', ':d' => null, ':rid' => null,
                ':desc' => 'Promo ' . $d['promo'], ':qty' => 1, ':unit' => -$discount, ':amount' => -$discount,
            ]);
        }
        $itemStmt->execute([
            ':bid' => $bookingId, ':type' => 'service', ':d' => null, ':rid' => null,
            ':desc' => 'Service charge ' . $service . '%', ':qty' => 1, ':unit' => $svcTotal, ':amount' => $svcTotal,
        ]);
        $itemStmt->execute([
            ':bid' => $bookingId, ':type' => 'tax', ':d' => null, ':rid' => null,
            ':desc' => 'Tax ' . $tax . '%', ':qty' => 1, ':unit' => $taxTotal, ':amount' => $taxTotal,
        ]);

        // Pembayaran
        $isPaid = $d['pay_status'] === 'paid';
        $payStmt->execute([
            ':pcode'   => 'PAY-' . $code,
            ':bid'     => $bookingId,
            ':provider' => $d['provider'],
            ':method'  => $d['method'],
            ':amount'  => $grand,
            ':status'  => $isPaid ? 'paid' : 'pending',
            ':txn'     => $d['provider'] === 'hotel' ? null : 'SIM-' . strtoupper(bin2hex(random_bytes(4))),
            ':brand'   => $d['provider'] === 'cc' ? 'visa' : null,
            ':last4'   => $d['provider'] === 'cc' ? '4242' : null,
            ':tds'     => $d['provider'] === 'cc' ? 'authenticated' : null,
            ':resp'    => 'Data demo (simulasi)',
            ':expires' => $expires,
            ':paid'    => $isPaid ? $createdAt : null,
            ':created' => $createdAt,
        ]);
    }

    // Selaraskan penghitung kode booking dengan data demo
    $pdo->prepare('INSERT OR IGNORE INTO booking_counters (counter_year, last_number) VALUES (:y, 0)')
        ->execute([':y' => $year]);
    $pdo->prepare('UPDATE booking_counters SET last_number = :n WHERE counter_year = :y AND last_number < :n')
        ->execute([':n' => $counter, ':y' => $year]);

    // Pemakaian promo demo
    $pdo->exec("UPDATE promo_codes SET used_count = 1 WHERE code = 'WELCOME10'");
}

// ---------------------------------------------------------------------
// Log sinkronisasi D-EDGE (simulasi)
// ---------------------------------------------------------------------
function hb_seed_cm_logs(PDO $pdo, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO cm_sync_logs (provider, direction, event_type, status, entity_type, entity_id, payload_summary, response_summary, created_at)
         VALUES (\'dedge\', :dir, :event, :status, :etype, :eid, :payload, :resp, :t)'
    );
    $rows = [
        ['outbound', 'ari_push',        'simulated', 'property', '1',        'ARI awal: 4 tipe kamar x 365 hari (stok & tarif)', 'Simulasi: tidak ada koneksi keluar', hb_seed_datetime_min(-180)],
        ['outbound', 'reservation_new', 'simulated', 'booking',  'HTL-' . date('Y') . '0001', 'Reservasi baru (demo)',               'Simulasi: tidak ada koneksi keluar', hb_seed_datetime_min(-120)],
        ['inbound',  'ari_update',      'simulated', 'room',     'DLX',      'Update stok dari D-EDGE (demo)',                    'Simulasi: diterima & dicatat',       hb_seed_datetime_min(-60)],
    ];
    foreach ($rows as $r) {
        $stmt->execute([
            ':dir' => $r[0], ':event' => $r[1], ':status' => $r[2], ':etype' => $r[3], ':eid' => $r[4],
            ':payload' => $r[5], ':resp' => $r[6], ':t' => $r[7],
        ]);
    }
    $pdo->prepare("UPDATE settings SET setting_value = :v WHERE setting_key = 'dedge_last_sync_at'")
        ->execute([':v' => hb_seed_datetime_min(-60)]);
}

// ---------------------------------------------------------------------
// Admin awal
// ---------------------------------------------------------------------
/** Buat akun admin jika belum ada. Mengembalikan password acak (plain) atau null. */
function hb_seed_admin(PDO $pdo, string $now): ?string
{
    $exists = (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($exists > 0) {
        return null;
    }

    $password = substr(strtr(base64_encode(random_bytes(12)), '+/=', 'xyz'), 0, 14);
    $stmt = $pdo->prepare(
        'INSERT INTO admin_users (username, display_name, email, password_hash, must_change_password, is_active, created_at, updated_at)
         VALUES (:u, :n, :e, :h, 1, 1, :t, :t)'
    );
    $stmt->execute([
        ':u' => 'admin',
        ':n' => 'Administrator',
        ':e' => 'reservation@example.com',
        ':h' => password_hash($password, PASSWORD_DEFAULT),
        ':t' => $now,
    ]);
    return $password;
}
