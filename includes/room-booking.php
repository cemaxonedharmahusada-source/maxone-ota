<?php
declare(strict_types=1);

class RoomPromoUnavailableException extends RuntimeException
{
    public string $reason;

    public function __construct(string $message, string $reason = 'invalid_promo_code')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

function maxone_room_booking_guest_is_new(PDO $pdo, int $guestAccountId): bool
{
    if ($guestAccountId < 1) {
        return false;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $createdWithinWindow = 'created_at >= CURRENT_TIMESTAMP - INTERVAL 30 DAY AND created_at <= CURRENT_TIMESTAMP';
    } elseif ($driver === 'sqlite') {
        $createdWithinWindow = "created_at >= datetime('now', '-30 days') AND created_at <= datetime('now')";
    } else {
        throw new RuntimeException('Unsupported database driver for guest voucher eligibility.');
    }

    $query = $pdo->prepare(
        'SELECT id FROM guest_accounts WHERE id=? AND ' . $createdWithinWindow . ' LIMIT 1'
    );
    $query->execute([$guestAccountId]);
    return $query->fetchColumn() !== false;
}

function maxone_room_booking_claim_voucher(PDO $pdo, string $code, int $guestAccountId): string
{
    $code = strtoupper(trim($code));
    if ($guestAccountId < 1 || !preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $code)) {
        throw new RoomPromoUnavailableException('Voucher tidak valid.');
    }

    $pdo->beginTransaction();
    try {
        $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $promoQuery = $pdo->prepare(
            'SELECT id, code, promo_type, audience, is_active, valid_from, valid_until, total_quota
             FROM promo_codes WHERE code=?' . $lockSuffix
        );
        $promoQuery->execute([$code]);
        $promo = $promoQuery->fetch();
        if (!is_array($promo) || (int)$promo['is_active'] !== 1 || $promo['promo_type'] !== 'voucher_claim') {
            throw new RoomPromoUnavailableException('Voucher klaim tidak ditemukan atau tidak aktif.');
        }
        if ($promo['audience'] === 'new_users' && !maxone_room_booking_guest_is_new($pdo, $guestAccountId)) {
            throw new RoomPromoUnavailableException(
                'Voucher ini hanya tersedia untuk akun yang dibuat dalam 30 hari terakhir.',
                'new_user_only'
            );
        }

        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
        $todayString = $today->format('Y-m-d');
        if ($promo['valid_from'] !== null && $todayString < (string)$promo['valid_from']) {
            throw new RoomPromoUnavailableException('Masa berlaku voucher belum dimulai.', 'promo_not_started');
        }
        if ($promo['valid_until'] !== null && $todayString > (string)$promo['valid_until']) {
            throw new RoomPromoUnavailableException('Masa berlaku voucher telah berakhir.', 'promo_expired');
        }

        $existingClaim = $pdo->prepare('SELECT id FROM promo_claims WHERE promo_code_id=? AND guest_account_id=?');
        $existingClaim->execute([(int)$promo['id'], $guestAccountId]);
        if ($existingClaim->fetchColumn() !== false) {
            throw new RoomPromoUnavailableException('Voucher ini sudah diklaim oleh akun Anda.', 'voucher_already_claimed');
        }

        if ($promo['total_quota'] !== null) {
            $claimCount = $pdo->prepare('SELECT COUNT(*) FROM promo_claims WHERE promo_code_id=?');
            $claimCount->execute([(int)$promo['id']]);
            if ((int)$claimCount->fetchColumn() >= (int)$promo['total_quota']) {
                throw new RoomPromoUnavailableException('Kuota klaim voucher telah habis.', 'promo_total_quota_exceeded');
            }
        }

        $insert = $pdo->prepare('INSERT INTO promo_claims (promo_code_id,guest_account_id) VALUES (?,?)');
        $insert->execute([(int)$promo['id'], $guestAccountId]);
        $pdo->commit();
        return (string)$promo['code'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function maxone_room_transport_pickup_coordinates_from_pin(string $mapsPin): ?array
{
    $url = parse_url($mapsPin);
    if (
        !is_array($url)
        || strtolower((string)($url['scheme'] ?? '')) !== 'https'
        || strtolower((string)($url['host'] ?? '')) !== 'maps.google.com'
    ) {
        return null;
    }

    $query = [];
    parse_str((string)($url['query'] ?? ''), $query);
    $coordinateValue = $query['q'] ?? null;
    if (!is_string($coordinateValue)
        || !preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/D', $coordinateValue, $matches)
    ) {
        return null;
    }

    $latitude = (float)$matches[1];
    $longitude = (float)$matches[2];
    if (
        abs($latitude) > 90
        || abs($longitude) > 180
        || $latitude < -7.40
        || $latitude > -7.15
        || $longitude < 112.60
        || $longitude > 112.85
    ) {
        return null;
    }

    return ['lat' => $latitude, 'lng' => $longitude];
}

function maxone_room_booking_parse_request(array $request): array
{
    $checkin = $request['checkin'] ?? null;
    $checkout = $request['checkout'] ?? null;
    $guests = filter_var($request['guests'] ?? null, FILTER_VALIDATE_INT);
    $rooms = filter_var($request['rooms'] ?? 1, FILTER_VALIDATE_INT);
    $roomTypeValue = $request['room_type'] ?? null;
    $roomType = $roomTypeValue === null || $roomTypeValue === ''
        ? null
        : filter_var($roomTypeValue, FILTER_VALIDATE_INT);
    $includeBreakfast = $request['include_breakfast'] ?? false;
    $transportAddon = $request['transport_addon'] ?? false;
    $extraBed = $request['extra_bed'] ?? false;
    $transportPickupNameValue = $request['transport_pickup_name'] ?? '';
    $transportCapacityValue = $request['transport_capacity'] ?? null;
    $transportPickupAddressValue = $request['transport_pickup_address'] ?? '';
    $transportTimePeriodValue = $request['transport_time_period'] ?? '';
    $transportPickupTimeValue = $request['transport_pickup_time'] ?? '';
    $transportMapsPinValue = $request['transport_maps_pin'] ?? '';
    $transportAreaConfirmed = $request['transport_area_confirmed'] ?? false;
    $transportPickupName = is_string($transportPickupNameValue) ? trim($transportPickupNameValue) : null;
    $transportCapacity = filter_var($transportCapacityValue, FILTER_VALIDATE_INT);
    $transportPickupAddress = is_string($transportPickupAddressValue) ? trim($transportPickupAddressValue) : null;
    $transportTimePeriod = is_string($transportTimePeriodValue) ? trim($transportTimePeriodValue) : null;
    $transportPickupTime = is_string($transportPickupTimeValue) ? trim($transportPickupTimeValue) : null;
    $transportMapsPin = is_string($transportMapsPinValue) ? trim($transportMapsPinValue) : null;
    $transportPickupTimeValid = $transportPickupTime !== null
        && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $transportPickupTime) === 1;
    $transportPickupHour = $transportPickupTimeValid ? (int)substr($transportPickupTime, 0, 2) : null;
    $transportTimePeriodValid = $transportPickupHour !== null && (
        ($transportTimePeriod === 'day' && $transportPickupHour >= 6 && $transportPickupHour < 18)
        || ($transportTimePeriod === 'night' && ($transportPickupHour < 6 || $transportPickupHour >= 18))
    );
    $transportCapacityValid = $transportCapacity !== false
        && in_array($transportCapacity, [6, 16], true)
        && $guests !== false
        && $transportCapacity >= $guests;
    $transportMapsPinValid = $transportMapsPin !== null
        && strlen($transportMapsPin) <= 1000
        && filter_var($transportMapsPin, FILTER_VALIDATE_URL) !== false
        && maxone_room_transport_pickup_coordinates_from_pin($transportMapsPin) !== null;
    $transportPickupValid = !$transportAddon || (
        $transportPickupName !== null
        && $transportPickupName !== ''
        && mb_strlen($transportPickupName) <= 160
        && !preg_match('/[\x00-\x1F\x7F]/', $transportPickupName)
        && $transportCapacityValid
        && $transportPickupAddress !== null
        && $transportPickupAddress !== ''
        && mb_strlen($transportPickupAddress) <= 500
        && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $transportPickupAddress)
        && $transportPickupTimeValid
        && $transportTimePeriodValid
        && $transportMapsPinValid
        && $transportAreaConfirmed === true
    );
    $promoCodeValue = $request['promo_code'] ?? '';
    $promoCode = is_string($promoCodeValue) ? strtoupper(trim($promoCodeValue)) : null;
    $roomPreference = $request['room_preference'] ?? 'non_smoking';
    $bedPreferenceValue = $request['bed_preference'] ?? null;
    $bedPreference = is_string($bedPreferenceValue) ? trim($bedPreferenceValue) : null;
    $specialRequestsValue = $request['special_requests'] ?? '';
    $specialRequests = is_string($specialRequestsValue) ? trim($specialRequestsValue) : null;
    $timezone = new DateTimeZone('Asia/Jakarta');
    $checkinDate = is_string($checkin) ? DateTimeImmutable::createFromFormat('!Y-m-d', $checkin, $timezone) : false;
    $checkoutDate = is_string($checkout) ? DateTimeImmutable::createFromFormat('!Y-m-d', $checkout, $timezone) : false;
    $today = new DateTimeImmutable('today', $timezone);

    if (
        !$checkinDate || $checkinDate->format('Y-m-d') !== $checkin ||
        !$checkoutDate || $checkoutDate->format('Y-m-d') !== $checkout ||
        $checkinDate < $today || $checkoutDate <= $checkinDate ||
        $checkoutDate->diff($checkinDate)->days > 365 ||
        $guests === false || $guests < 1 || $guests > 20 ||
        $rooms === false || $rooms < 1 || $rooms > 10 ||
        !is_bool($includeBreakfast) || !is_bool($transportAddon) || !is_bool($extraBed) ||
        !is_bool($transportAreaConfirmed) || !$transportPickupValid ||
        !in_array($roomPreference, ['non_smoking', 'smoking'], true) ||
        ($bedPreference !== null && !in_array($bedPreference, ['single', 'twin', 'double', 'king'], true)) ||
        $specialRequests === null || mb_strlen($specialRequests) > 500 ||
        preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $specialRequests) ||
        $promoCode === null || ($promoCode !== '' && !preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $promoCode)) ||
        ($roomType !== null && ($roomType === false || $roomType < 1))
    ) {
        throw new InvalidArgumentException('Tanggal, jumlah tamu, atau tipe kamar tidak valid.');
    }

    return [
        'checkin' => $checkinDate,
        'checkout' => $checkoutDate,
        'guests' => $guests,
        'rooms' => $rooms,
        'room_type' => $roomType,
        'include_breakfast' => $includeBreakfast,
        'transport_addon' => $transportAddon,
        'extra_bed' => $extraBed,
        'transport_pickup_name' => $transportAddon ? $transportPickupName : null,
        'transport_capacity' => $transportAddon ? $transportCapacity : null,
        'transport_pickup_address' => $transportAddon ? $transportPickupAddress : null,
        'transport_time_period' => $transportAddon ? $transportTimePeriod : null,
        'transport_pickup_time' => $transportAddon ? $transportPickupTime . ':00' : null,
        'transport_maps_pin' => $transportAddon ? $transportMapsPin : null,
        'room_preference' => $roomPreference,
        'bed_preference' => $bedPreference,
        'special_requests' => $specialRequests,
        'promo_code' => $promoCode,
        'nights' => (int)$checkoutDate->diff($checkinDate)->days,
    ];
}

function maxone_room_transport_has_pickup_details(array $booking): bool
{
    foreach (['transport_pickup_name', 'transport_pickup_address', 'transport_pickup_time', 'transport_maps_pin'] as $field) {
        if (!is_string($booking[$field] ?? null) || trim($booking[$field]) === '') {
            return false;
        }
    }
    return true;
}

function maxone_room_bed_preference_label(?string $preference): string
{
    switch ($preference) {
        case 'single':
            return 'Single bed';
        case 'twin':
            return 'Twin bed';
        case 'double':
            return 'Double bed';
        case 'king':
            return 'King bed';
        default:
            return 'Belum dipilih';
    }
}

function maxone_room_transport_whatsapp_url(array $booking, array $hotelIdentity): ?string
{
    if (!maxone_room_transport_has_pickup_details($booking)) {
        return null;
    }

    $phone = preg_replace('/\D+/', '', (string)($hotelIdentity['phone'] ?? ''));
    if (is_string($phone) && strpos($phone, '0') === 0) {
        $phone = '62' . substr($phone, 1);
    } elseif (is_string($phone) && strpos($phone, '8') === 0) {
        $phone = '62' . $phone;
    }
    if (!is_string($phone) || !preg_match('/^[1-9][0-9]{7,14}$/D', $phone)) {
        return null;
    }

    $coordinates = maxone_room_transport_pickup_coordinates_from_pin((string)($booking['transport_maps_pin'] ?? ''));
    $coordinateText = $coordinates !== null
        ? number_format($coordinates['lat'], 6, '.', '') . ', ' . number_format($coordinates['lng'], 6, '.', '')
        : 'lihat tautan Google Maps';
    $message = implode("\n", [
        'PERMINTAAN PENJEMPUTAN KE HOTEL MAXONE',
        'Invoice: ' . (string)($booking['invoice_number'] ?? ''),
        'Nama pemesan: ' . (string)($booking['full_name'] ?? ''),
        'Telepon pemesan: ' . (string)($booking['phone'] ?? ''),
        'Nama: ' . (string)($booking['transport_pickup_name'] ?? ''),
        'Kapasitas mobil: ' . ((int)($booking['transport_capacity'] ?? 0) > 0
            ? 'Maks. ' . (int)$booking['transport_capacity'] . ' orang'
            : 'Belum dicantumkan'),
        'Pilihan bed: ' . maxone_room_bed_preference_label(
            isset($booking['bed_preference']) ? (string)$booking['bed_preference'] : null
        ),
        'Extra bed: ' . ((int)($booking['extra_bed'] ?? 0) === 1 ? 'Ya' : 'Tidak'),
        'Preferensi kamar: ' . ((string)($booking['room_preference'] ?? '') === 'smoking' ? 'Smoking' : 'Non-Smoking'),
        'Tanggal penjemputan: ' . (string)($booking['checkin'] ?? ''),
        'Jam penjemputan: ' . substr((string)($booking['transport_pickup_time'] ?? ''), 0, 5),
        'Alamat penjemputan: ' . (string)($booking['transport_pickup_address'] ?? ''),
        'Koordinat penjemputan: ' . $coordinateText,
        'Link Google Maps penjemputan: ' . (string)($booking['transport_maps_pin'] ?? ''),
        'Tujuan: ' . (string)($hotelIdentity['hotel_name'] ?? 'MAXONE Hotel Dharmahusada')
            . ' — ' . (string)($hotelIdentity['address'] ?? ''),
        'Layanan hanya penjemputan satu arah ke hotel di area Surabaya; tidak termasuk pengantaran.',
    ]);

    return 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
}

function maxone_room_booking_apply_promo(PDO $pdo, string $promoCode, array $quote, ?int $guestAccountId = null): array
{
    $promoCode = strtoupper(trim($promoCode));
    if ($promoCode === '') {
        return array_merge($quote, [
            'promo_code' => '',
            'promo_type' => null,
            'promo_maximum_discount_amount' => null,
            'promo_discount_amount' => 0,
            'promo_discount_type' => null,
            'promo_discount_value' => 0,
        ]);
    }

    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $promoCode)) {
        throw new RoomPromoUnavailableException('Kode promo tidak valid.');
    }

    $query = $pdo->prepare(
        'SELECT id, code, promo_type, audience, applies_to, discount_type, discount_value, maximum_discount_amount, valid_from, valid_until,
                minimum_transaction_amount, total_quota, per_account_limit
         FROM promo_codes WHERE code=? AND applies_to=\'room\' AND is_active=1'
        . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $query->execute([$promoCode]);
    $promo = $query->fetch();
    if (!is_array($promo)) {
        throw new RoomPromoUnavailableException('Kode promo tidak ditemukan atau tidak aktif.');
    }

    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    $todayString = $today->format('Y-m-d');
    if ($promo['valid_from'] !== null && $todayString < (string)$promo['valid_from']) {
        throw new RoomPromoUnavailableException('Masa berlaku promo belum dimulai.', 'promo_not_started');
    }
    if ($promo['valid_until'] !== null && $todayString > (string)$promo['valid_until']) {
        throw new RoomPromoUnavailableException('Masa berlaku promo telah berakhir.', 'promo_expired');
    }

    $minimumTransactionAmount = (int)$promo['minimum_transaction_amount'];
    if ($minimumTransactionAmount > (int)$quote['total_amount']) {
        throw new RoomPromoUnavailableException('Total booking belum memenuhi minimum transaksi promo.', 'promo_minimum_not_met');
    }

    $totalQuota = $promo['total_quota'] === null ? null : (int)$promo['total_quota'];
    $perAccountLimit = $promo['per_account_limit'] === null ? null : (int)$promo['per_account_limit'];
    if (($totalQuota !== null && $totalQuota < 1) || ($perAccountLimit !== null && $perAccountLimit < 1)) {
        throw new RoomPromoUnavailableException('Kuota promo tidak valid.');
    }
    if ($perAccountLimit !== null && ($guestAccountId === null || $guestAccountId < 1)) {
        throw new RoomPromoUnavailableException('Masuk ke akun tamu untuk menggunakan promo ini.', 'account_required');
    }

    if ($promo['promo_type'] === 'voucher_claim') {
        if ($guestAccountId === null || $guestAccountId < 1) {
            throw new RoomPromoUnavailableException('Masuk ke akun tamu untuk menggunakan voucher klaim ini.', 'account_required');
        }
        $claimQuery = $pdo->prepare(
            'SELECT redeemed_booking_id FROM promo_claims WHERE promo_code_id=? AND guest_account_id=?'
            . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
        );
        $claimQuery->execute([(int)$promo['id'], $guestAccountId]);
        $claim = $claimQuery->fetch();
        if (!is_array($claim)) {
            if ($promo['audience'] === 'new_users' && !maxone_room_booking_guest_is_new($pdo, $guestAccountId)) {
                throw new RoomPromoUnavailableException(
                    'Voucher ini hanya tersedia untuk akun yang dibuat dalam 30 hari terakhir.',
                    'new_user_only'
                );
            }
            throw new RoomPromoUnavailableException('Klaim voucher ini dari profil tamu sebelum digunakan.', 'voucher_not_claimed');
        }
        if ($claim['redeemed_booking_id'] !== null) {
            $redeemedQuery = $pdo->prepare(
                'SELECT payment_status, booking_status, payment_expires_at
                 FROM room_bookings WHERE id=?'
                . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
            );
            $redeemedQuery->execute([(int)$claim['redeemed_booking_id']]);
            $redeemedBooking = $redeemedQuery->fetch();
            if (is_array($redeemedBooking)) {
                $isPaid = $redeemedBooking['payment_status'] === 'paid' && $redeemedBooking['booking_status'] === 'confirmed';
                $isPending = $redeemedBooking['payment_status'] === 'pending'
                    && $redeemedBooking['booking_status'] === 'pending'
                    && strtotime((string)$redeemedBooking['payment_expires_at'] . ' UTC') > time();
                if ($isPaid || $isPending) {
                    throw new RoomPromoUnavailableException('Voucher klaim ini sudah digunakan atau sedang dipesan.', 'voucher_already_redeemed');
                }
            }
        }
    } elseif ($promo['promo_type'] !== 'promo_code') {
        throw new RoomPromoUnavailableException('Jenis promo tidak valid.');
    }

    if ($totalQuota !== null || $perAccountLimit !== null) {
        $usageQuery = $pdo->prepare(
            "SELECT id, guest_account_id FROM room_bookings
             WHERE promo_code_snapshot=?
               AND (
                 (payment_status='paid' AND booking_status='confirmed')
                 OR (payment_status='pending' AND booking_status='pending' AND payment_expires_at>UTC_TIMESTAMP())
               )"
            . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
        );
        $usageQuery->execute([(string)$promo['code']]);
        $totalUses = 0;
        $accountUses = 0;
        while ($usage = $usageQuery->fetch(PDO::FETCH_ASSOC)) {
            $totalUses++;
            if ($guestAccountId !== null && (int)$usage['guest_account_id'] === $guestAccountId) {
                $accountUses++;
            }
        }
        if ($promo['promo_type'] === 'promo_code' && $totalQuota !== null && $totalUses >= $totalQuota) {
            throw new RoomPromoUnavailableException('Kuota total promo telah habis.', 'promo_total_quota_exceeded');
        }
        if ($perAccountLimit !== null && $accountUses >= $perAccountLimit) {
            throw new RoomPromoUnavailableException('Batas pemakaian promo untuk akun ini telah tercapai.', 'promo_account_limit_reached');
        }
    }

    $discountType = (string)$promo['discount_type'];
    $discountValue = (int)$promo['discount_value'];
    $roomAmount = (int)$quote['room_amount'];
    if ($discountType === 'percent' && $discountValue >= 1 && $discountValue <= 100) {
        $discountAmount = intdiv($roomAmount * $discountValue, 100);
        if ($promo['maximum_discount_amount'] !== null) {
            $discountAmount = min($discountAmount, (int)$promo['maximum_discount_amount']);
        }
    } elseif ($discountType === 'fixed' && $discountValue > 0) {
        $discountAmount = min($roomAmount, $discountValue);
    } else {
        throw new RoomPromoUnavailableException('Pengaturan diskon promo tidak valid.');
    }

    $totalAmount = (int)$quote['total_amount'] - $discountAmount;
    if ($discountAmount < 1 || $totalAmount < 1) {
        throw new RoomPromoUnavailableException('Kode promo tidak dapat digunakan untuk total reservasi ini.');
    }

    return array_merge($quote, [
        'promo_code' => (string)$promo['code'],
        'promo_type' => (string)$promo['promo_type'],
        'promo_maximum_discount_amount' => $promo['maximum_discount_amount'] === null
            ? null
            : (int)$promo['maximum_discount_amount'],
        'promo_discount_amount' => $discountAmount,
        'promo_discount_type' => $discountType,
        'promo_discount_value' => $discountValue,
        'total_amount' => $totalAmount,
    ]);
}

function maxone_room_booking_decode_amenities(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }

    try {
        $amenities = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException('Fasilitas kamar tersimpan tidak valid.', 0, $e);
    }
    if (!is_array($amenities) || array_values($amenities) !== $amenities) {
        throw new RuntimeException('Fasilitas kamar harus tersimpan sebagai daftar.');
    }
    foreach ($amenities as $amenity) {
        if (!is_string($amenity) || !preg_match('/^[a-z0-9_]{1,48}$/D', $amenity)) {
            throw new RuntimeException('Ada fasilitas kamar tersimpan dengan format tidak valid.');
        }
    }

    return array_values(array_unique($amenities));
}

function maxone_room_booking_quote(
    PDO $pdo,
    int $roomTypeId,
    DateTimeImmutable $checkin,
    DateTimeImmutable $checkout,
    bool $lockRoom = false,
    int $roomCount = 1,
    int $guestCount = 1,
    bool $includeBreakfast = false,
    bool $transportAddon = false,
    bool $extraBed = false
): array {
    if ($roomCount < 1 || $roomCount > 10 || $guestCount < 1 || $guestCount > 20) {
        throw new InvalidArgumentException('Jumlah kamar atau tamu tidak valid.');
    }

    $roomQuery = $pdo->prepare(
        'SELECT id, tag, tag_en, tag_zh, title, title_en, title_zh,
                description, description_en, description_zh, image,
                amenities_json, price_per_night, inventory_count, is_available
         FROM promos WHERE id=?'
        . ($lockRoom ? ' FOR UPDATE' : '')
    );
    $roomQuery->execute([$roomTypeId]);
    $room = $roomQuery->fetch();
    if (!is_array($room)) {
        throw new DomainException('Tipe kamar tidak ditemukan.');
    }
    if ((int)$room['is_available'] !== 1) {
        throw new DomainException('Tipe kamar sedang tidak menerima reservasi.');
    }
    $roomAmenities=maxone_room_booking_decode_amenities(
        isset($room['amenities_json'])?(string)$room['amenities_json']:null
    );
    $roomImagesQuery=$pdo->prepare('SELECT image FROM room_images WHERE room_type_id=? ORDER BY sort_order,id');
    $roomImagesQuery->execute([$roomTypeId]);
    $roomImages=array_values(array_filter(
        $roomImagesQuery->fetchAll(PDO::FETCH_COLUMN),
        static fn($image):bool=>is_string($image)&&$image!==''
    ));

    $pricePerNight = (int)$room['price_per_night'];
    $nights = (int)$checkout->diff($checkin)->days;
    if ($nights < 1 || $nights > 365) {
        throw new DomainException('Total harga kamar melebihi batas pembayaran.');
    }
    $priceMultiplier = $nights * $roomCount;
    if ($pricePerNight < 1 || $priceMultiplier < 1 || $pricePerNight > intdiv(999999999999, $priceMultiplier)) {
        throw new DomainException('Harga kamar belum diatur.');
    }
    $settingsQuery = $pdo->query('SELECT breakfast_rate, transport_rate, extra_bed_rate FROM settings WHERE id=1');
    $settings = $settingsQuery->fetch();
    $breakfastRate = is_array($settings) ? (int)$settings['breakfast_rate'] : 80000;
    $transportRate = is_array($settings) ? (int)$settings['transport_rate'] : 100000;
    $extraBedRate = is_array($settings) ? (int)$settings['extra_bed_rate'] : 0;
    $roomAmount = $pricePerNight * $priceMultiplier;
    $breakfastMultiplier = $nights * $guestCount;
    if ($includeBreakfast && $breakfastRate > intdiv(999999999999, $breakfastMultiplier)) {
        throw new DomainException('Total harga sarapan melebihi batas pembayaran.');
    }
    $breakfastAmount = $includeBreakfast ? $breakfastRate * $breakfastMultiplier : 0;
    $transportAmount = $transportAddon ? $transportRate : 0;
    $extraBedMultiplier = $nights * $roomCount;
    if ($extraBed && $extraBedRate > intdiv(999999999999, $extraBedMultiplier)) {
        throw new DomainException('Total harga extra bed melebihi batas pembayaran.');
    }
    $extraBedAmount = $extraBed ? $extraBedRate * $extraBedMultiplier : 0;
    if ($roomAmount > 999999999999 - $breakfastAmount
        || $roomAmount + $breakfastAmount > 999999999999 - $transportAmount
        || $roomAmount + $breakfastAmount + $transportAmount > 999999999999 - $extraBedAmount) {
        throw new DomainException('Total harga kamar melebihi batas pembayaran.');
    }

    $occupiedQuery = $pdo->prepare(
        "SELECT COALESCE(SUM(room_count), 0) FROM room_bookings
         WHERE room_type_id=? AND checkin<=? AND checkout>?
           AND (
             booking_status='confirmed'
             OR (booking_status='pending' AND payment_status='pending' AND payment_expires_at>UTC_TIMESTAMP())
           )"
    );
    $availableRooms = (int)$room['inventory_count'];
    for ($night = $checkin; $night < $checkout; $night = $night->modify('+1 day')) {
        $date = $night->format('Y-m-d');
        $occupiedQuery->execute([$roomTypeId, $date, $date]);
        $occupiedRooms = (int)$occupiedQuery->fetchColumn();
        $availableRooms = min($availableRooms, max(0, (int)$room['inventory_count'] - $occupiedRooms));
    }

    return [
        'room_id' => (int)$room['id'],
        'room_name' => (string)$room['title'],
        'room_name_en' => (string)($room['title_en'] ?: $room['title']),
        'room_name_zh' => (string)($room['title_zh'] ?: $room['title']),
        'room_tag' => (string)$room['tag'],
        'room_tag_en' => (string)($room['tag_en'] ?: $room['tag']),
        'room_tag_zh' => (string)($room['tag_zh'] ?: $room['tag']),
        'room_description' => (string)$room['description'],
        'room_description_en' => (string)($room['description_en'] ?: $room['description']),
        'room_description_zh' => (string)($room['description_zh'] ?: $room['description']),
        'room_image' => (string)($room['image'] ?? ''),
        'room_amenities' => $roomAmenities,
        'room_images' => $roomImages,
        'room_count' => $roomCount,
        'guest_count' => $guestCount,
        'price_per_night' => $pricePerNight,
        'room_amount' => $roomAmount,
        'include_breakfast' => $includeBreakfast,
        'breakfast_rate' => $breakfastRate,
        'breakfast_amount' => $breakfastAmount,
        'transport_addon' => $transportAddon,
        'transport_rate' => $transportRate,
        'transport_amount' => $transportAmount,
        'extra_bed' => $extraBed,
        'extra_bed_rate' => $extraBedRate,
        'extra_bed_amount' => $extraBedAmount,
        'nights' => $nights,
        'total_amount' => $roomAmount + $breakfastAmount + $transportAmount + $extraBedAmount,
        'available_rooms' => $availableRooms,
    ];
}
