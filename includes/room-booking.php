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

function maxone_room_booking_special_greetings_defaults(): array
{
    return [
        'cake' => [
            'id' => 'cake',
            'name' => 'Cake',
            'description' => 'Kue untuk melengkapi kejutan spesial di kamar.',
            'price' => 0,
            'active' => false,
            'sort_order' => 10,
        ],
        'art_towel' => [
            'id' => 'art_towel',
            'name' => 'Art Towel',
            'description' => 'Dekorasi handuk artistik yang disiapkan di kamar.',
            'price' => 0,
            'active' => false,
            'sort_order' => 20,
        ],
        'mirror_message' => [
            'id' => 'mirror_message',
            'name' => 'Tulisan di Kaca',
            'description' => 'Ucapan khusus yang ditulis pada kaca kamar.',
            'price' => 0,
            'active' => false,
            'sort_order' => 30,
        ],
    ];
}

function maxone_room_booking_special_greetings_limit(): int
{
    return 50;
}

function maxone_room_booking_special_greetings_catalog(?string $storedOptions): array
{
    $options = $storedOptions === null || $storedOptions === ''
        ? maxone_room_booking_special_greetings_defaults()
        : json_decode($storedOptions, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($options) || count($options) > maxone_room_booking_special_greetings_limit()) {
        throw new RuntimeException('Konfigurasi Special Greetings tidak valid.');
    }

    $catalog = [];
    foreach ($options as $id => $option) {
        if (!is_string($id)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $id) !== 1
            || !is_array($option)
            || (isset($option['id']) && (!is_string($option['id']) || $option['id'] !== $id))
            || !is_string($option['name'] ?? null)
            || !is_string($option['description'] ?? null)
            || !is_int($option['price'] ?? null)
            || !is_bool($option['active'] ?? null)
            || (isset($option['sort_order']) && !is_int($option['sort_order']))) {
            throw new RuntimeException('Konfigurasi opsi Special Greetings tidak valid.');
        }
        $name = trim($option['name']);
        $description = trim($option['description']);
        $sortOrder = $option['sort_order'] ?? (maxone_room_booking_special_greetings_defaults()[$id]['sort_order'] ?? 0);
        if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)
            || $description === '' || mb_strlen($description) > 500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $description)
            || $option['price'] < 0 || $option['price'] > 999999999999
            || !is_int($sortOrder) || $sortOrder < 0 || $sortOrder > 9999) {
            throw new RuntimeException('Konfigurasi nama, deskripsi, atau harga Special Greetings tidak valid.');
        }
        $catalog[$id] = [
            'id' => $id,
            'name' => $name,
            'description' => $description,
            'price' => $option['price'],
            'active' => $option['active'],
            'sort_order' => $sortOrder,
        ];
    }

    uasort($catalog, static fn(array $left, array $right): int =>
        ($left['sort_order'] <=> $right['sort_order']) ?: strcmp($left['id'], $right['id'])
    );

    return $catalog;
}

function maxone_room_booking_special_greetings_options(?string $storedOptions): array
{
    return array_values(array_filter(
        maxone_room_booking_special_greetings_catalog($storedOptions),
        static fn(array $option): bool => $option['active']
    ));
}

function maxone_room_booking_parse_special_greetings_notes($notes, array $selectedIds): array
{
    if (!is_array($notes) || count($notes) > maxone_room_booking_special_greetings_limit()) {
        throw new InvalidArgumentException('Catatan Special Greetings tidak valid.');
    }

    $normalizedNotes = [];
    foreach ($notes as $id => $noteValue) {
        if (!is_string($id)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $id) !== 1
            || !in_array($id, $selectedIds, true)
            || !is_string($noteValue)) {
            throw new InvalidArgumentException('Catatan Special Greetings tidak valid.');
        }
        $note = preg_replace('/\s*\n\s*/', ' ', str_replace(["\r\n", "\r"], "\n", trim($noteValue)));
        if (!is_string($note)) {
            throw new InvalidArgumentException('Catatan Special Greetings tidak valid.');
        }
        if (mb_strlen($note) > 250 || preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $note) === 1) {
            throw new InvalidArgumentException('Catatan Special Greetings terlalu panjang atau berisi karakter tidak valid.');
        }
        if ($note !== '') {
            $normalizedNotes[$id] = $note;
        }
    }

    return $normalizedNotes;
}

function maxone_room_booking_decode_special_greetings_snapshot(?string $snapshot): array
{
    if ($snapshot === null || $snapshot === '') {
        return [];
    }
    $decoded = json_decode($snapshot, false, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded) || count($decoded) > maxone_room_booking_special_greetings_limit()) {
        throw new RuntimeException('Snapshot Special Greetings reservasi tidak valid.');
    }
    $items = [];
    $seenIds = [];
    foreach ($decoded as $option) {
        if (!$option instanceof stdClass) {
            throw new RuntimeException('Snapshot Special Greetings reservasi tidak valid.');
        }
        $item = (array)$option;
        if (!is_string($item['id'] ?? null)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $item['id']) !== 1
            || isset($seenIds[$item['id']])
            || !is_string($item['name'] ?? null)
            || trim($item['name']) === ''
            || !is_string($item['description'] ?? null)
            || !is_int($item['price'] ?? null)
            || !is_int($item['quantity'] ?? null)
            || !is_int($item['amount'] ?? null)
            || (isset($item['note']) && !is_string($item['note']))
            || $item['price'] < 0
            || $item['price'] > 999999999999
            || $item['quantity'] < 1
            || $item['quantity'] > 102
            || $item['amount'] !== $item['price'] * $item['quantity']) {
            throw new RuntimeException('Snapshot Special Greetings reservasi tidak valid.');
        }
        $note = preg_replace(
            '/\s*\n\s*/',
            ' ',
            str_replace(["\r\n", "\r"], "\n", trim((string)($item['note'] ?? '')))
        );
        if (!is_string($note)) {
            throw new RuntimeException('Snapshot Special Greetings reservasi tidak valid.');
        }
        if (mb_strlen($note) > 250 || preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $note) === 1) {
            throw new RuntimeException('Snapshot Special Greetings reservasi tidak valid.');
        }
        $item['note'] = $note;
        $seenIds[$item['id']] = true;
        $items[] = $item;
    }

    return $items;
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

function maxone_guest_voucher_is_assigned(PDO $pdo, int $promoCodeId, int $guestAccountId): bool
{
    $query = $pdo->prepare(
        'SELECT id FROM promo_voucher_assignments WHERE promo_code_id=? AND guest_account_id=? LIMIT 1'
    );
    $query->execute([$promoCodeId, $guestAccountId]);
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
        if ($promo['audience'] === 'assigned_users') {
            throw new RoomPromoUnavailableException(
                'Voucher khusus hanya diberikan melalui akun tamu yang dipilih.',
                'voucher_assigned_only'
            );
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

function maxone_room_transport_pickup_whatsapp_number(string $countryCode, string $nationalNumber): ?string
{
    $countryCodes = [
        '+1', '+7', '+27', '+31', '+33', '+34', '+39', '+41', '+44', '+49',
        '+60', '+61', '+62', '+63', '+64', '+65', '+66', '+81', '+82', '+84',
        '+86', '+91', '+95', '+673', '+852', '+855', '+856', '+886', '+966', '+971',
    ];
    if (!in_array($countryCode, $countryCodes, true)
        || strlen($nationalNumber) > 24
        || preg_match('/^[0-9 .()-]{5,24}$/D', $nationalNumber) !== 1) {
        return null;
    }

    $nationalDigits = preg_replace('/\D+/', '', $nationalNumber);
    if (!is_string($nationalDigits)) {
        return null;
    }
    $nationalDigits = ltrim($nationalDigits, '0');
    $internationalDigits = substr($countryCode, 1) . $nationalDigits;
    if (preg_match('/^[1-9][0-9]{7,14}$/D', $internationalDigits) !== 1) {
        return null;
    }

    return '+' . $internationalDigits;
}

function maxone_room_booking_parse_request(array $request): array
{
    $checkin = $request['checkin'] ?? null;
    $checkout = $request['checkout'] ?? null;
    $guests = filter_var($request['guests'] ?? null, FILTER_VALIDATE_INT);
    $adults = filter_var($request['adults'] ?? $request['guests'] ?? null, FILTER_VALIDATE_INT);
    $children = filter_var($request['children'] ?? 0, FILTER_VALIDATE_INT);
    $rooms = filter_var($request['rooms'] ?? 1, FILTER_VALIDATE_INT);
    $roomTypeValue = $request['room_type'] ?? null;
    $roomType = $roomTypeValue === null || $roomTypeValue === ''
        ? null
        : filter_var($roomTypeValue, FILTER_VALIDATE_INT);
    $includeBreakfast = $request['include_breakfast'] ?? false;
    $transportAddon = $request['transport_addon'] ?? false;
    $extraBed = $request['extra_bed'] ?? false;
    $specialGreetingsValue = $request['special_greetings'] ?? [];
    $specialGreetingIds = [];
    if (!is_array($specialGreetingsValue)
        || count($specialGreetingsValue) > maxone_room_booking_special_greetings_limit()
        || array_values($specialGreetingsValue) !== $specialGreetingsValue) {
        throw new InvalidArgumentException('Pilihan Special Greetings tidak valid.');
    }
    foreach ($specialGreetingsValue as $specialGreetingId) {
        if (!is_string($specialGreetingId)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $specialGreetingId) !== 1
            || in_array($specialGreetingId, $specialGreetingIds, true)) {
            throw new InvalidArgumentException('Pilihan Special Greetings tidak valid.');
        }
        $specialGreetingIds[] = $specialGreetingId;
    }
    $specialGreetingNotes = maxone_room_booking_parse_special_greetings_notes(
        $request['special_greetings_notes'] ?? [],
        $specialGreetingIds
    );
    $transportPickupNameValue = $request['transport_pickup_name'] ?? '';
    $transportPickupCountryCodeValue = $request['transport_pickup_country_code'] ?? '';
    $transportPickupWhatsappValue = $request['transport_pickup_whatsapp'] ?? '';
    $transportVehicleValue = $request['transport_vehicle'] ?? '';
    $transportCapacityValue = $request['transport_capacity'] ?? null;
    $transportPickupAddressValue = $request['transport_pickup_address'] ?? '';
    $transportTimePeriodValue = $request['transport_time_period'] ?? '';
    $transportPickupTimeValue = $request['transport_pickup_time'] ?? '';
    $transportMapsPinValue = $request['transport_maps_pin'] ?? '';
    $transportAreaConfirmed = $request['transport_area_confirmed'] ?? false;
    $transportPickupName = is_string($transportPickupNameValue) ? trim($transportPickupNameValue) : null;
    $transportPickupCountryCode = is_string($transportPickupCountryCodeValue) ? trim($transportPickupCountryCodeValue) : null;
    $transportPickupWhatsappValue = is_string($transportPickupWhatsappValue) ? trim($transportPickupWhatsappValue) : null;
    $transportPickupWhatsapp = $transportPickupCountryCode !== null && $transportPickupWhatsappValue !== null
        ? maxone_room_transport_pickup_whatsapp_number($transportPickupCountryCode, $transportPickupWhatsappValue)
        : null;
    $transportVehicle = is_string($transportVehicleValue) ? trim($transportVehicleValue) : null;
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
    $transportVehicleCapacities = [
        'avanza' => [4, 6],
        'hiace' => [13, 16],
    ];
    $transportVehicleMaximumCapacity = ['avanza' => 6, 'hiace' => 16];
    $transportCapacityOmitted = $transportCapacityValue === null || $transportCapacityValue === '';
    $transportCapacityValid = $transportVehicle !== null
        && isset($transportVehicleCapacities[$transportVehicle], $transportVehicleMaximumCapacity[$transportVehicle])
        && $guests !== false
        && (
            ($transportCapacityOmitted && $guests <= $transportVehicleMaximumCapacity[$transportVehicle])
            || ($transportCapacity !== false
                && in_array($transportCapacity, $transportVehicleCapacities[$transportVehicle], true)
                && $transportCapacity >= $guests)
        );
    $transportMapsPinValid = $transportMapsPin !== null
        && strlen($transportMapsPin) <= 1000
        && filter_var($transportMapsPin, FILTER_VALIDATE_URL) !== false
        && maxone_room_transport_pickup_coordinates_from_pin($transportMapsPin) !== null;
    $transportPickupValid = !$transportAddon || (
        $transportPickupName !== null
        && $transportPickupName !== ''
        && mb_strlen($transportPickupName) <= 160
        && !preg_match('/[\x00-\x1F\x7F]/', $transportPickupName)
        && $transportPickupWhatsapp !== null
        && $transportVehicle !== null
        && isset($transportVehicleCapacities[$transportVehicle])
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
        $guests === false || $guests < 1 || $guests > 11 ||
        $adults === false || $adults < 1 || $adults > 6 ||
        $children === false || $children < 0 || $children > 5 ||
        $guests !== $adults + $children ||
        $rooms === false || $rooms < 1 || $rooms > 102 ||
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
        'adults' => $adults,
        'children' => $children,
        'rooms' => $rooms,
        'room_type' => $roomType,
        'include_breakfast' => $includeBreakfast,
        'transport_addon' => $transportAddon,
        'transport_vehicle' => $transportAddon ? $transportVehicle : null,
        'extra_bed' => $extraBed,
        'special_greetings' => $specialGreetingIds,
        'special_greetings_notes' => $specialGreetingNotes,
        'transport_pickup_name' => $transportAddon ? $transportPickupName : null,
        'transport_pickup_whatsapp' => $transportAddon ? $transportPickupWhatsapp : null,
        'transport_capacity' => $transportAddon && $transportCapacity !== false ? $transportCapacity : null,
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

function maxone_room_booking_reschedule_dates(
    string $checkinValue,
    string $checkoutValue,
    ?DateTimeImmutable $today = null
): array {
    $timezone = new DateTimeZone('Asia/Jakarta');
    $checkin = DateTimeImmutable::createFromFormat('!Y-m-d', $checkinValue, $timezone);
    $checkout = DateTimeImmutable::createFromFormat('!Y-m-d', $checkoutValue, $timezone);
    if (!$checkin || $checkin->format('Y-m-d') !== $checkinValue
        || !$checkout || $checkout->format('Y-m-d') !== $checkoutValue) {
        throw new InvalidArgumentException('Format tanggal reschedule tidak valid.');
    }

    $today = $today === null
        ? new DateTimeImmutable('today', $timezone)
        : $today->setTimezone($timezone)->setTime(0, 0);
    if ($checkin < $today || $checkout <= $checkin) {
        throw new InvalidArgumentException('Tanggal check-in baru tidak boleh sebelum hari ini dan check-out harus sesudah check-in.');
    }
    if ($checkout->diff($checkin)->days > 365) {
        throw new InvalidArgumentException('Durasi reschedule tidak boleh lebih dari 365 malam.');
    }

    return ['checkin' => $checkin, 'checkout' => $checkout];
}

function maxone_room_booking_decode_nightly_rates(?string $nightlyRatesJson): array
{
    if ($nightlyRatesJson === null || $nightlyRatesJson === '') {
        return [];
    }

    $nightlyRates = json_decode($nightlyRatesJson, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($nightlyRates)) {
        throw new UnexpectedValueException('Snapshot harga harian reservasi tidak valid.');
    }
    foreach ($nightlyRates as $stayDate => $price) {
        if (!is_string($stayDate)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $stayDate) !== 1
            || !is_int($price)
            || $price < 0) {
            throw new UnexpectedValueException('Snapshot harga harian reservasi tidak valid.');
        }
    }

    return $nightlyRates;
}

function maxone_room_booking_nightly_breakdown(
    string $checkinValue,
    string $checkoutValue,
    int $roomCount,
    int $pricePerNight,
    array $nightlyRates = []
): array {
    $timezone = new DateTimeZone('Asia/Jakarta');
    $checkin = DateTimeImmutable::createFromFormat('!Y-m-d', $checkinValue, $timezone);
    $checkout = DateTimeImmutable::createFromFormat('!Y-m-d', $checkoutValue, $timezone);
    if (!$checkin || $checkin->format('Y-m-d') !== $checkinValue
        || !$checkout || $checkout->format('Y-m-d') !== $checkoutValue
        || $checkout <= $checkin
        || $checkout->diff($checkin)->days > 365
        || $roomCount < 1 || $roomCount > 102
        || $pricePerNight < 0) {
        throw new InvalidArgumentException('Rincian harga kamar per malam tidak valid.');
    }

    $rows = [];
    $nights = (int)$checkout->diff($checkin)->days;
    for ($index = 0; $index < $nights; $index++) {
        $night = $checkin->modify('+' . $index . ' days');
        $stayDate = $night->format('Y-m-d');
        $nightPrice = $nightlyRates[$stayDate] ?? $pricePerNight;
        if (!is_int($nightPrice) || $nightPrice < 0
            || $nightPrice > intdiv(999999999999, $roomCount)) {
            throw new InvalidArgumentException('Total rincian harga kamar melebihi batas pembayaran.');
        }
        $rows[] = [
            'date' => $night->format('d/m/Y'),
            'room_count' => $roomCount,
            'price_per_room' => $nightPrice,
            'subtotal' => $nightPrice * $roomCount,
        ];
    }

    return $rows;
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
    $messageLines = [
        'PERMINTAAN PENJEMPUTAN KE HOTEL MAXONE',
        'Invoice: ' . (string)($booking['invoice_number'] ?? ''),
        'Nama pemesan: ' . (string)($booking['full_name'] ?? ''),
        'Telepon pemesan: ' . (string)($booking['phone'] ?? ''),
        'Nama: ' . (string)($booking['transport_pickup_name'] ?? ''),
        'Kendaraan: ' . (string)($booking['transport_vehicle'] ?? 'Belum dicantumkan'),
        'Paket kamar: ' . ((int)($booking['include_breakfast'] ?? 0) === 1 ? 'With Breakfast' : 'Room Only'),
    ];
    $pickupWhatsapp = $booking['transport_pickup_whatsapp'] ?? null;
    if (is_string($pickupWhatsapp) && preg_match('/^\+[1-9][0-9]{7,14}$/D', $pickupWhatsapp) === 1) {
        $messageLines[] = 'WhatsApp penjemputan: ' . $pickupWhatsapp;
    }
    $transportCapacity = (int)($booking['transport_capacity'] ?? 0);
    if ($transportCapacity > 0) {
        $messageLines[] = 'Kapasitas mobil: Maks. ' . $transportCapacity . ' orang'
            . (in_array($transportCapacity, [4, 13], true) ? ' dengan koper' : ' tanpa koper');
    }
    $messageLines = array_merge($messageLines, [
        'Tanggal penjemputan: ' . (string)($booking['checkin'] ?? ''),
        'Jam penjemputan: ' . substr((string)($booking['transport_pickup_time'] ?? ''), 0, 5),
        'Alamat penjemputan: ' . (string)($booking['transport_pickup_address'] ?? ''),
        'Koordinat penjemputan: ' . $coordinateText,
        'Link Google Maps penjemputan: ' . (string)($booking['transport_maps_pin'] ?? ''),
        'Tujuan: ' . (string)($hotelIdentity['hotel_name'] ?? 'MAXONE Hotel Dharmahusada')
            . ' — ' . (string)($hotelIdentity['address'] ?? ''),
        'Layanan hanya penjemputan satu arah ke hotel di area Surabaya; tidak termasuk pengantaran.',
    ]);
    $message = implode("\n", $messageLines);

    return 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
}

function maxone_room_booking_apply_promo(PDO $pdo, string $promoCode, array $quote, ?int $guestAccountId = null): array
{
    $promoCode = strtoupper(trim($promoCode));
    if ($promoCode === '') {
        return array_merge($quote, [
            'promo_code' => '',
            'promo_type' => null,
            'promo_discount_amount' => 0,
            'promo_discount_type' => null,
            'promo_discount_value' => 0,
        ]);
    }

    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $promoCode)) {
        throw new RoomPromoUnavailableException('Kode promo tidak valid.');
    }

    $query = $pdo->prepare(
        'SELECT id, code, promo_type, audience, applies_to, discount_type, discount_value, valid_from, valid_until,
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
        if ($promo['audience'] === 'assigned_users'
            && !maxone_guest_voucher_is_assigned($pdo, (int)$promo['id'], $guestAccountId)) {
            throw new RoomPromoUnavailableException(
                'Voucher ini tidak diberikan kepada akun Anda.',
                'voucher_not_assigned'
            );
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
                'SELECT payment_status, booking_status, payment_expires_at,
                        (payment_expires_at > UTC_TIMESTAMP()) AS hold_active
                 FROM room_bookings WHERE id=?'
                . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
            );
            $redeemedQuery->execute([(int)$claim['redeemed_booking_id']]);
            $redeemedBooking = $redeemedQuery->fetch();
            if (is_array($redeemedBooking)) {
                $isPaid = $redeemedBooking['payment_status'] === 'paid' && $redeemedBooking['booking_status'] === 'confirmed';
                $isPending = in_array($redeemedBooking['payment_status'], ['pending', 'unknown'], true)
                    && $redeemedBooking['booking_status'] === 'pending'
                    && (int)$redeemedBooking['hold_active'] === 1;
                if ($isPaid || $isPending) {
                    throw new RoomPromoUnavailableException('Voucher klaim ini sudah digunakan atau sedang dipesan.', 'voucher_already_redeemed');
                }
            }
        }
    } elseif ($promo['promo_type'] === 'promo_code') {
        if ($promo['audience'] === 'assigned_users') {
            if ($guestAccountId === null || $guestAccountId < 1) {
                throw new RoomPromoUnavailableException('Masuk ke akun tamu untuk menggunakan kode promo ini.', 'account_required');
            }
            if (!maxone_guest_voucher_is_assigned($pdo, (int)$promo['id'], $guestAccountId)) {
                throw new RoomPromoUnavailableException(
                    'Kode promo ini tidak diberikan kepada akun Anda.',
                    'voucher_not_assigned'
                );
            }
        } elseif ($promo['audience'] === 'new_users') {
            if ($guestAccountId === null || $guestAccountId < 1) {
                throw new RoomPromoUnavailableException('Masuk ke akun tamu untuk menggunakan kode promo ini.', 'account_required');
            }
            if (!maxone_room_booking_guest_is_new($pdo, $guestAccountId)) {
                throw new RoomPromoUnavailableException(
                    'Kode promo ini hanya tersedia untuk akun yang dibuat dalam 30 hari terakhir.',
                    'new_user_only'
                );
            }
        }
    } else {
        throw new RoomPromoUnavailableException('Jenis promo tidak valid.');
    }

    if ($totalQuota !== null || $perAccountLimit !== null) {
        $usageQuery = $pdo->prepare(
            "SELECT id, guest_account_id FROM room_bookings
             WHERE promo_code_snapshot=?
               AND (
                 (payment_status='paid' AND booking_status='confirmed')
                 OR (payment_status IN ('pending','unknown') AND booking_status='pending' AND payment_expires_at>UTC_TIMESTAMP())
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
    bool $extraBed = false,
    string $transportVehicle = 'avanza',
    int $adultCount = 1,
    ?int $excludeBookingId = null,
    array $specialGreetingIds = [],
    array $specialGreetingNotes = []
): array {
    if ($roomCount < 1 || $roomCount > 10 || $guestCount < 1 || $guestCount > 20
        || $adultCount < 1 || $adultCount > $guestCount
        || ($excludeBookingId !== null && $excludeBookingId < 1)) {
        throw new InvalidArgumentException('Jumlah kamar atau tamu tidak valid.');
    }

    $roomQuery = $pdo->prepare(
        'SELECT id, tag, tag_en, tag_zh, title, title_en, title_zh,
                description, description_en, description_zh, image,
                amenities_json, price_per_night, breakfast_rate, breakfast_guests, max_adults,
                inventory_count, is_available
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

    $defaultPricePerNight = (int)$room['price_per_night'];
    $nights = (int)$checkout->diff($checkin)->days;
    if ($nights < 1 || $nights > 365) {
        throw new DomainException('Total harga kamar melebihi batas pembayaran.');
    }
    $priceMultiplier = $nights * $roomCount;
    $overrideSql = 'SELECT stay_date, units_total, price, stop_sell
                    FROM room_inventory_overrides
                    WHERE room_type_id=? AND stay_date>=? AND stay_date<?'
        . ($lockRoom && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '');
    $overrideQuery = $pdo->prepare($overrideSql);
    $overrideQuery->execute([
        $roomTypeId,
        $checkin->format('Y-m-d'),
        $checkout->format('Y-m-d'),
    ]);
    $inventoryOverrides = [];
    foreach ($overrideQuery->fetchAll(PDO::FETCH_ASSOC) as $override) {
        $inventoryOverrides[(string)$override['stay_date']] = $override;
    }

    $nightlyRates = [];
    $effectiveUnitsByDate = [];
    $stopSellByDate = [];
    $roomAmount = 0;
    for ($night = $checkin; $night < $checkout; $night = $night->modify('+1 day')) {
        $date = $night->format('Y-m-d');
        $override = $inventoryOverrides[$date] ?? null;
        $nightlyPrice = is_array($override) && $override['price'] !== null
            ? (int)$override['price']
            : $defaultPricePerNight;
        $effectiveUnitsByDate[$date] = is_array($override) && $override['units_total'] !== null
            ? (int)$override['units_total']
            : (int)$room['inventory_count'];
        $stopSellByDate[$date] = is_array($override) && (int)$override['stop_sell'] === 1;
        if ($nightlyPrice < 1 || $priceMultiplier < 1
            || $nightlyPrice > intdiv(999999999999, $roomCount)) {
            throw new DomainException('Harga kamar belum diatur.');
        }
        $nightlyAmount = $nightlyPrice * $roomCount;
        if ($roomAmount > 999999999999 - $nightlyAmount) {
            throw new DomainException('Total harga kamar melebihi batas pembayaran.');
        }
        $roomAmount += $nightlyAmount;
        $nightlyRates[$date] = $nightlyPrice;
    }
    if ($roomAmount < 1) {
        throw new DomainException('Harga kamar belum diatur.');
    }
    $pricePerNight = intdiv($roomAmount, $priceMultiplier);
    if (!in_array($transportVehicle, ['avanza', 'hiace'], true)) {
        throw new InvalidArgumentException('Pilihan kendaraan penjemputan tidak valid.');
    }
    $settingsQuery = $pdo->query(
        'SELECT transport_rate, transport_hiace_rate, extra_bed_rate, special_greetings_options_json FROM settings WHERE id=1'
    );
    $settings = $settingsQuery->fetch();
    $breakfastRate = (int)$room['breakfast_rate'];
    $breakfastGuestsPerRoom = (int)$room['breakfast_guests'];
    if ($breakfastGuestsPerRoom < 1 || $breakfastGuestsPerRoom > 20) {
        throw new DomainException('Jumlah tamu Breakfast tipe kamar belum diatur dengan benar.');
    }
    $breakfastGuestCount = max($guestCount, $breakfastGuestsPerRoom * $roomCount);
    $maxAdultsPerRoom = (int)$room['max_adults'];
    if ($maxAdultsPerRoom < 1 || $maxAdultsPerRoom > 20) {
        throw new DomainException('Batas tamu dewasa tipe kamar belum diatur dengan benar.');
    }
    $adultCapacity = $maxAdultsPerRoom * $roomCount;
    $adultCapacityOk = $adultCount <= $adultCapacity;
    $transportRates = [
        'avanza' => is_array($settings) ? (int)$settings['transport_rate'] : 200000,
        'hiace' => is_array($settings) ? (int)$settings['transport_hiace_rate'] : 500000,
    ];
    $transportRate = $transportRates[$transportVehicle];
    $extraBedRate = is_array($settings) ? (int)$settings['extra_bed_rate'] : 0;
    $breakfastMultiplier = $nights * $breakfastGuestCount;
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
    $specialGreetingOptions = maxone_room_booking_special_greetings_options(
        is_array($settings) && is_string($settings['special_greetings_options_json'] ?? null)
            ? $settings['special_greetings_options_json']
            : null
    );
    $specialGreetingNotes = maxone_room_booking_parse_special_greetings_notes(
        $specialGreetingNotes,
        $specialGreetingIds
    );
    $specialGreetingOptionsById = [];
    foreach ($specialGreetingOptions as $option) {
        $specialGreetingOptionsById[$option['id']] = $option;
    }
    $selectedSpecialGreetings = [];
    $specialGreetingsAmount = 0;
    foreach ($specialGreetingIds as $specialGreetingId) {
        if (!is_string($specialGreetingId) || !isset($specialGreetingOptionsById[$specialGreetingId])) {
            throw new InvalidArgumentException('Pilihan Special Greetings sudah tidak tersedia.');
        }
        $option = $specialGreetingOptionsById[$specialGreetingId];
        if ($option['price'] > intdiv(999999999999, $roomCount)) {
            throw new DomainException('Total harga Special Greetings melebihi batas pembayaran.');
        }
        $optionAmount = $option['price'] * $roomCount;
        if ($specialGreetingsAmount > 999999999999 - $optionAmount) {
            throw new DomainException('Total harga Special Greetings melebihi batas pembayaran.');
        }
        $specialGreetingsAmount += $optionAmount;
        $selectedSpecialGreetings[] = [
            'id' => $option['id'],
            'name' => $option['name'],
            'description' => $option['description'],
            'price' => $option['price'],
            'quantity' => $roomCount,
            'amount' => $optionAmount,
            'note' => $specialGreetingNotes[$specialGreetingId] ?? '',
        ];
    }
    if ($roomAmount > 999999999999 - $breakfastAmount
        || $roomAmount + $breakfastAmount > 999999999999 - $transportAmount
        || $roomAmount + $breakfastAmount + $transportAmount > 999999999999 - $extraBedAmount
        || $roomAmount + $breakfastAmount + $transportAmount + $extraBedAmount
            > 999999999999 - $specialGreetingsAmount) {
        throw new DomainException('Total harga kamar melebihi batas pembayaran.');
    }
    $totalAmount = $roomAmount + $breakfastAmount + $transportAmount + $extraBedAmount + $specialGreetingsAmount;

    $lockOccupiedBookings = $pdo->inTransaction()
        && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $occupiedSql =
        "SELECT id, room_count FROM room_bookings
         WHERE room_type_id=? AND checkin<=? AND checkout>?
         " . ($excludeBookingId === null ? '' : 'AND id<>? ')
         . "
           AND (
             booking_status='confirmed'
             OR (booking_status='pending' AND payment_status IN ('pending','unknown') AND payment_expires_at>UTC_TIMESTAMP())
             OR (cancellation_status='cancelled' AND payment_status='unknown')
           )"
        . ($lockOccupiedBookings ? ' FOR UPDATE' : '');
    $occupiedQuery = $pdo->prepare($occupiedSql);
    $availableRooms = $effectiveUnitsByDate[$checkin->format('Y-m-d')];
    for ($night = $checkin; $night < $checkout; $night = $night->modify('+1 day')) {
        $date = $night->format('Y-m-d');
        $occupiedParams = [$roomTypeId, $date, $date];
        if ($excludeBookingId !== null) {
            $occupiedParams[] = $excludeBookingId;
        }
        $occupiedQuery->execute($occupiedParams);
        $occupiedRooms = 0;
        while ($occupiedBooking = $occupiedQuery->fetch(PDO::FETCH_ASSOC)) {
            $occupiedRooms += (int)$occupiedBooking['room_count'];
        }
        $nightAvailability = max(0, $effectiveUnitsByDate[$date] - $occupiedRooms);
        if ($stopSellByDate[$date]) {
            $nightAvailability = 0;
        }
        $availableRooms = min($availableRooms, $nightAvailability);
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
        'adult_count' => $adultCount,
        'max_adults' => $maxAdultsPerRoom,
        'adult_capacity' => $adultCapacity,
        'adult_capacity_ok' => $adultCapacityOk,
        'price_per_night' => $pricePerNight,
        'nightly_rates' => $nightlyRates,
        'room_amount' => $roomAmount,
        'include_breakfast' => $includeBreakfast,
        'breakfast_rate' => $breakfastRate,
        'breakfast_guests_per_room' => $breakfastGuestsPerRoom,
        'breakfast_guest_count' => $breakfastGuestCount,
        'breakfast_amount' => $breakfastAmount,
        'transport_addon' => $transportAddon,
        'transport_vehicle' => $transportVehicle,
        'transport_rates' => $transportRates,
        'transport_rate' => $transportRate,
        'transport_amount' => $transportAmount,
        'special_greetings_options' => $specialGreetingOptions,
        'special_greetings' => $selectedSpecialGreetings,
        'special_greetings_amount' => $specialGreetingsAmount,
        'extra_bed' => $extraBed,
        'extra_bed_rate' => $extraBedRate,
        'extra_bed_amount' => $extraBedAmount,
        'nights' => $nights,
        'total_amount' => $totalAmount,
        'available_rooms' => $availableRooms,
    ];
}
