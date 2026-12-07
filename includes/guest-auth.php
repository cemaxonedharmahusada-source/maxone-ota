<?php
declare(strict_types=1);

function guest_auth_language(): string
{
    $language = $_SESSION['site_lang'] ?? 'id';
    return is_string($language) && in_array($language, ['id', 'en', 'zh'], true) ? $language : 'id';
}

function guest_auth_translate(string $key): string
{
    static $messages = [
        'title_login' => ['Masuk ke akun tamu', 'Guest sign in', '宾客登录'],
        'title_register' => ['Daftar akun tamu', 'Create guest account', '注册宾客账户'],
        'title_profile' => ['Profil tamu', 'Guest profile', '宾客资料'],
        'kicker' => ['Akun tamu MAXONE', 'MAXONE guest account', 'MAXONE 宾客账户'],
        'theme' => ['Tema', 'Theme', '主题'],
        'back_site' => ['Kembali ke website', 'Back to website', '返回酒店网站'],
        'login_heading' => ['Masuk', 'Sign in', '登录'],
        'login_intro' => ['Masuk untuk mengelola profil tamu Anda. Anda tetap dapat mengunjungi situs tanpa akun.', 'Sign in to manage your guest profile. You can browse the website without an account.', '登录以管理宾客资料。无需账户也可浏览网站。'],
        'email' => ['Email', 'Email', '电子邮箱'],
        'password' => ['Kata sandi', 'Password', '密码'],
        'show_password' => ['Tampilkan', 'Show', '显示'],
        'hide_password' => ['Sembunyikan', 'Hide', '隐藏'],
        'login_submit' => ['Masuk ke akun', 'Sign in', '登录账户'],
        'register_question' => ['Belum punya akun?', 'New to MAXONE?', '还没有账户？'],
        'register_link' => ['Daftar di sini', 'Create an account', '创建账户'],
        'register_heading' => ['Buat akun', 'Create an account', '创建账户'],
        'register_intro' => ['Akun bersifat opsional. Anda tetap dapat menjelajahi situs tanpa mendaftar.', 'Accounts are optional. You can browse the website without registering.', '账户为可选。无需注册即可浏览网站。'],
        'full_name' => ['Nama lengkap', 'Full name', '姓名'],
        'phone' => ['Nomor telepon', 'Phone number', '电话号码'],
        'phone_country_code' => ['Kode negara', 'Country code', '国家/地区代码'],
        'phone_placeholder' => ['812-3456-7890', '812-3456-7890', '812-3456-7890'],
        'address' => ['Alamat', 'Address', '地址'],
        'optional' => ['opsional', 'optional', '选填'],
        'password_rule' => ['Kata sandi (12–72 karakter)', 'Password (12–72 characters)', '密码（12–72 个字符）'],
        'password_repeat' => ['Ulangi kata sandi', 'Confirm password', '确认密码'],
        'register_submit' => ['Buat akun', 'Create account', '创建账户'],
        'existing_question' => ['Sudah punya akun?', 'Already have an account?', '已有账户？'],
        'login_link' => ['Masuk', 'Sign in', '登录'],
        'profile_heading' => ['Profil Anda', 'Your profile', '个人资料'],
        'profile_tab' => ['Profil Tamu', 'Guest Profile', '宾客资料'],
        'profile_photo' => ['Foto profil', 'Profile photo', '头像'],
        'profile_photo_help' => ['Format JPG, PNG, atau WEBP; maksimal 5 MB.', 'JPG, PNG, or WEBP; maximum 5 MB.', '支持 JPG、PNG 或 WEBP，最大 5 MB。'],
        'remove_profile_photo' => ['Hapus foto profil', 'Remove profile photo', '删除头像'],
        'crop_profile_photo' => ['Atur potongan foto profil', 'Crop profile photo', '裁剪头像'],
        'crop_cancel' => ['Batal', 'Cancel', '取消'],
        'crop_apply' => ['Gunakan foto', 'Use photo', '使用照片'],
        'current_password' => ['Kata sandi saat ini', 'Current password', '当前密码'],
        'new_password' => ['Kata sandi baru', 'New password', '新密码'],
        'password_change_help' => ['Isi kata sandi saat ini untuk mengubah email atau kata sandi.', 'Enter your current password to change your email or password.', '更改电子邮箱或密码时，请输入当前密码。'],
        'booking_tab' => ['Booking', 'Booking', '预订'],
        'vouchers_tab' => ['Voucher Saya', 'My Voucher', '我的优惠券'],
        'edit_profile' => ['Edit profil', 'Edit profile', '编辑资料'],
        'cancel_edit' => ['Batal', 'Cancel', '取消'],
        'save_profile' => ['Simpan profil', 'Save profile', '保存资料'],
        'history_heading' => ['Riwayat reservasi', 'Booking history', '预订记录'],
        'history_waiting' => ['Riwayat reservasi kamar akan tersedia setelah pemesanan kamar online diaktifkan. Untuk saat ini, silakan hubungi hotel untuk memastikan ketersediaan.', 'Room booking history will be available when online room booking is enabled. Please contact the hotel to check availability for now.', '在线客房预订启用后，这里将显示预订记录。目前请联系酒店确认房态。'],
        'back_booking' => ['Kembali ke pemesanan', 'Back to booking', '返回预订'],
        'logout' => ['Keluar dari akun', 'Sign out', '退出账户'],
        'profile_updated' => ['Profil berhasil diperbarui.', 'Profile updated.', '资料已更新。'],
        'login_success' => ['Berhasil masuk ke akun.', 'You are now signed in.', '登录成功。'],
        'register_success' => ['Akun berhasil dibuat. Selamat datang!', 'Your account has been created. Welcome!', '账户创建成功，欢迎！'],
        'logout_success' => ['Anda berhasil keluar dari akun.', 'You have signed out.', '您已退出账户。'],
        'avatar_upload_error' => ['Foto profil gagal diunggah. Silakan coba kembali.', 'Profile photo upload failed. Please try again.', '头像上传失败，请重试。'],
        'avatar_size_error' => ['Ukuran foto profil maksimal 5 MB.', 'Profile photo must be 5 MB or smaller.', '头像大小不能超过 5 MB。'],
        'avatar_invalid_error' => ['Foto profil harus berupa gambar JPG, PNG, atau WEBP yang valid.', 'Profile photo must be a valid JPG, PNG, or WEBP image.', '头像必须是有效的 JPG、PNG 或 WEBP 图片。'],
        'avatar_storage_error' => ['Foto profil tidak dapat disimpan. Periksa folder uploads.', 'Profile photo could not be saved. Check the uploads folder.', '无法保存头像，请检查 uploads 文件夹。'],
        'avatar_crop_required' => ['Pilih dan terapkan potongan foto 1:1 sebelum menyimpan.', 'Crop the photo to 1:1 before saving.', '保存前请先将照片裁剪为 1:1。'],
        'avatar_crop_library_error' => ['Fitur crop foto tidak dapat dimuat. Muat ulang halaman lalu coba kembali.', 'Photo cropping could not load. Reload the page and try again.', '照片裁剪功能无法加载，请刷新页面后重试。'],
        'avatar_crop_ready' => ['Foto sudah dipotong 1:1 dan siap disimpan.', 'Photo cropped to 1:1 and ready to save.', '照片已裁剪为 1:1，可以保存。'],
        'invalid_request' => ['Permintaan tidak valid.', 'Invalid request.', '请求无效。'],
        'csrf_invalid' => ['Permintaan tidak valid. Muat ulang halaman lalu coba lagi.', 'Invalid request. Reload the page and try again.', '请求无效，请刷新页面后重试。'],
        'method_not_allowed' => ['Metode permintaan tidak diizinkan.', 'Request method not allowed.', '不允许的请求方式。'],
        'login_error' => ['Email atau kata sandi tidak cocok.', 'The email or password is incorrect.', '邮箱或密码不正确。'],
        'login_limited' => ['Email atau kata sandi tidak cocok. Coba lagi beberapa saat.', 'The email or password is incorrect. Try again later.', '邮箱或密码不正确，请稍后再试。'],
        'error_name' => ['Nama wajib diisi dan maksimal 160 karakter.', 'Name is required and must be 160 characters or fewer.', '姓名为必填项，且不能超过 160 个字符。'],
        'error_phone' => ['Masukkan nomor telepon yang valid.', 'Enter a valid phone number.', '请输入有效的电话号码。'],
        'error_address' => ['Alamat maksimal 255 karakter.', 'Address must be 255 characters or fewer.', '地址不能超过 255 个字符。'],
        'error_email' => ['Masukkan alamat email yang valid.', 'Enter a valid email address.', '请输入有效的电子邮箱地址。'],
        'error_email_duplicate' => ['Email tersebut sudah digunakan akun lain.', 'That email is already used by another account.', '该电子邮箱已被其他账户使用。'],
        'error_current_password_required' => ['Masukkan kata sandi saat ini untuk mengubah email atau kata sandi.', 'Enter your current password to change your email or password.', '更改电子邮箱或密码时，请输入当前密码。'],
        'error_current_password' => ['Kata sandi saat ini tidak cocok.', 'The current password is incorrect.', '当前密码不正确。'],
        'error_password' => ['Kata sandi harus terdiri dari 12 sampai 72 karakter.', 'Password must be 12 to 72 characters long.', '密码长度必须为 12 至 72 个字符。'],
        'error_password_confirm' => ['Konfirmasi kata sandi tidak sama.', 'The passwords do not match.', '两次输入的密码不一致。'],
        'error_register_duplicate' => ['Pendaftaran tidak berhasil. Coba masuk atau gunakan email lain.', 'Registration failed. Try signing in or use another email.', '注册失败，请尝试登录或使用其他邮箱。'],
    ];
    $languageIndex = ['id' => 0, 'en' => 1, 'zh' => 2][guest_auth_language()];
    return $messages[$key][$languageIndex] ?? $messages[$key][0] ?? $key;
}

function guest_auth_check_csrf(): void
{
    $sessionToken = $_SESSION['csrf'] ?? null;
    $requestToken = $_POST['csrf'] ?? null;
    if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
        http_response_code(403);
        exit(guest_auth_translate('csrf_invalid'));
    }
}

function guest_auth_post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function guest_auth_current_user(PDO $pdo): ?array
{
    $guestId = filter_var($_SESSION['guest_id'] ?? null, FILTER_VALIDATE_INT);
    if ($guestId === false || $guestId === null || $guestId < 1) {
        unset($_SESSION['guest_id']);
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT id, full_name, email, phone, address, avatar_path FROM guest_accounts WHERE id = ? LIMIT 1'
    );
    $statement->execute([$guestId]);
    $user = $statement->fetch();
    if (!is_array($user)) {
        unset($_SESSION['guest_id']);
        return null;
    }

    return $user;
}

function guest_auth_avatar_src($avatarPath): ?string
{
    return is_string($avatarPath)
        && preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $avatarPath)
        ? $avatarPath
        : null;
}

function guest_auth_require_user(PDO $pdo): array
{
    $user = guest_auth_current_user($pdo);
    if ($user === null) {
        header('Location: guest-login.php');
        exit;
    }
    return $user;
}

function guest_auth_validate_profile(string $name, string $phone, string $address): ?string
{
    if ($name === '' || guest_auth_text_length($name) > 160 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
        return guest_auth_translate('error_name');
    }
    if (strlen($phone) > 40 || !preg_match('/^\+?[0-9][0-9 ()-]{5,38}[0-9]$/', $phone)) {
        return guest_auth_translate('error_phone');
    }
    if (guest_auth_text_length($address) > 255) {
        return guest_auth_translate('error_address');
    }
    return null;
}

function guest_auth_phone_countries(): array
{
    return [
        '+62' => 'Indonesia',
        '+1' => 'United States / Canada',
        '+60' => 'Malaysia',
        '+65' => 'Singapore',
        '+86' => 'China',
        '+61' => 'Australia',
        '+81' => 'Japan',
        '+82' => 'South Korea',
        '+66' => 'Thailand',
        '+63' => 'Philippines',
        '+84' => 'Vietnam',
        '+91' => 'India',
        '+44' => 'United Kingdom',
        '+64' => 'New Zealand',
        '+971' => 'United Arab Emirates',
        '+966' => 'Saudi Arabia',
        '+49' => 'Germany',
        '+33' => 'France',
        '+31' => 'Netherlands',
        '+39' => 'Italy',
        '+34' => 'Spain',
        '+55' => 'Brazil',
        '+852' => 'Hong Kong',
        '+886' => 'Taiwan',
        '+853' => 'Macau',
        '+95' => 'Myanmar',
        '+855' => 'Cambodia',
        '+856' => 'Laos',
        '+977' => 'Nepal',
        '+673' => 'Brunei',
        '+880' => 'Bangladesh',
        '+92' => 'Pakistan',
        '+94' => 'Sri Lanka',
        '+90' => 'Turkey',
        '+27' => 'South Africa',
        '+7' => 'Russia / Kazakhstan',
        '+52' => 'Mexico',
        '+351' => 'Portugal',
        '+353' => 'Ireland',
        '+46' => 'Sweden',
        '+47' => 'Norway',
        '+45' => 'Denmark',
        '+48' => 'Poland',
        '+41' => 'Switzerland',
        '+234' => 'Nigeria',
        '+254' => 'Kenya',
        '+20' => 'Egypt',
    ];
}

function guest_auth_phone_parts(string $phone): array
{
    $phone = trim($phone);
    foreach (guest_auth_phone_countries() as $dialCode => $countryName) {
        if (substr($phone, 0, strlen($dialCode)) === $dialCode) {
            return [
                'country_code' => $dialCode,
                'local_number' => ltrim(substr($phone, strlen($dialCode)), " \t-"),
            ];
        }
    }

    $localNumber = preg_match('/^0[0-9]/', $phone) ? substr($phone, 1) : $phone;
    return ['country_code' => '+62', 'local_number' => $localNumber];
}

function guest_auth_compose_phone(string $dialCode, string $localNumber): ?string
{
    if (!array_key_exists($dialCode, guest_auth_phone_countries())) {
        return null;
    }

    return $dialCode . ' ' . trim($localNumber);
}

function guest_auth_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function guest_auth_attempt_key(string $email): string
{
    $ipAddress = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);
    return hash('sha256', strtolower($email) . "\0" . ($ipAddress ?: 'unknown'));
}

function guest_auth_is_rate_limited(PDO $pdo, string $attemptKey): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - 900);
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM guest_login_attempts WHERE attempt_key = ? AND attempted_at >= ?'
    );
    $statement->execute([$attemptKey, $cutoff]);
    return (int) $statement->fetchColumn() >= 8;
}

function guest_auth_record_failed_login(PDO $pdo, string $attemptKey): void
{
    $pdo->prepare('INSERT INTO guest_login_attempts (attempt_key, attempted_at) VALUES (?, ?)')
        ->execute([$attemptKey, date('Y-m-d H:i:s')]);
    $pdo->prepare('DELETE FROM guest_login_attempts WHERE attempted_at < ?')
        ->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

function guest_auth_clear_failed_logins(PDO $pdo, string $attemptKey): void
{
    $pdo->prepare('DELETE FROM guest_login_attempts WHERE attempt_key = ?')->execute([$attemptKey]);
}

function guest_auth_no_store(): void
{
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
}
