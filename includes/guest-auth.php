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
        'title_login' => ['Masuk', 'Sign in', '登录'],
        'title_password_reset' => ['Atur ulang kata sandi', 'Reset password', '重置密码'],
        'title_register' => ['Daftar', 'Create account', '注册'],
        'title_profile' => ['Profil tamu', 'Guest profile', '宾客资料'],
        'title_phone_verification' => ['Verifikasi akun', 'Account verification', '账户验证'],
        'kicker' => ['Akun tamu MAXONE', 'MAXONE guest account', 'MAXONE 宾客账户'],
        'theme' => ['Tema', 'Theme', '主题'],
        'back_site' => ['Kembali ke website', 'Back to website', '返回酒店网站'],
        'login_heading' => ['Masuk', 'Sign in', '登录'],
        'login_intro' => ['Masuk ke akun Anda untuk melanjutkan reservasi.', 'Sign in to your account to continue your reservation.', '登录账户以继续预订。'],
        'email' => ['Email', 'Email', '电子邮箱'],
        'password' => ['Kata sandi', 'Password', '密码'],
        'show_password' => ['Tampilkan', 'Show', '显示'],
        'hide_password' => ['Sembunyikan', 'Hide', '隐藏'],
        'login_submit' => ['Masuk ke akun', 'Sign in', '登录账户'],
        'forgot_password' => ['Lupa kata sandi?', 'Forgot password?', '忘记密码？'],
        'password_reset_heading' => ['Atur ulang kata sandi', 'Reset your password', '重置密码'],
        'password_reset_intro' => ['Masukkan email akun Anda untuk menerima kode OTP.', 'Enter your account email to receive an OTP.', '请输入账户邮箱以接收验证码。'],
        'password_reset_code_intro' => ['Jika OTP telah dikirim ke email Anda, masukkan kode 6 digit di bawah. Kode berlaku selama 90 detik.', 'If an OTP was sent to your email, enter the 6-digit code below. It is valid for 90 seconds.', '如果验证码已发送到您的邮箱，请在下方输入 6 位验证码。验证码有效期为 90 秒。'],
        'password_reset_new_password_intro' => ['OTP terverifikasi. Silakan buat kata sandi baru untuk akun Anda.', 'OTP verified. Please create a new password for your account.', '验证码已通过，请为您的账户设置新密码。'],
        'password_reset_invalid_email' => ['Format email tidak valid. Periksa kembali alamat email Anda.', 'The email format is invalid. Check the email address and try again.', '邮箱格式无效，请检查后重试。'],
        'password_reset_email_not_registered' => ['Periksa kembali email Anda. Email ini belum terdaftar.', 'Check the email address. This email is not registered.', '请检查邮箱地址，此邮箱尚未注册。'],
        'password_reset_email_not_verified' => ['Email ini belum diverifikasi. Verifikasi email terlebih dahulu sebelum mengatur ulang kata sandi.', 'This email has not been verified. Verify it before resetting your password.', '此邮箱尚未验证，请先完成邮箱验证再重置密码。'],
        'password_reset_back' => ['Kembali', 'Back', '返回'],
        'password_reset_request' => ['Kirim OTP', 'Send OTP', '发送验证码'],
        'password_reset_notice' => ['Jika email cocok dengan akun terverifikasi, OTP akan dikirim bila tidak sedang cooldown. Periksa kotak masuk atau folder spam, lalu coba lagi setelah hitung mundur selesai.', 'If the email matches a verified account, an OTP will be sent when it is not in cooldown. Check your inbox or spam folder, then try again after the countdown.', '如果邮箱对应已验证账户且不在冷却期内，我们会发送验证码。请检查收件箱或垃圾邮件文件夹，并在倒计时结束后重试。'],
        'password_reset_send_failed' => ['OTP belum dapat dikirim. Periksa konfigurasi email atau coba kirim ulang setelah hitung mundur selesai.', 'The OTP could not be sent. Check the email configuration or try resending after the countdown.', '验证码无法发送，请检查邮件配置或在倒计时结束后重试。'],
        'password_reset_setup_required' => ['Fitur lupa kata sandi belum siap. Administrator perlu menerapkan migrasi database guest email action OTP.', 'Password reset is not configured yet. An administrator must apply the guest email action OTP database migration.', '密码重置尚未配置。管理员需要应用 guest email action OTP 数据库迁移。'],
        'password_reset_code' => ['Kode OTP 6 digit', '6-digit OTP', '6 位验证码'],
        'password_reset_verify_otp' => ['Verifikasi OTP', 'Verify OTP', '验证验证码'],
        'password_reset_otp_verified' => ['OTP terverifikasi. Silakan buat kata sandi baru.', 'OTP verified. Please set a new password.', '验证码已验证，请设置新密码。'],
        'password_reset_submit' => ['Simpan kata sandi baru', 'Save new password', '保存新密码'],
        'password_reset_success' => ['Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.', 'Your password has been changed. Sign in with your new password.', '密码已更改，请使用新密码登录。'],
        'password_reset_invalid' => ['Kode OTP tidak cocok, kedaluwarsa, atau batas percobaan tercapai. Minta OTP baru bila perlu.', 'The OTP is incorrect, expired, or has reached its attempt limit. Request a new OTP if needed.', '验证码不正确、已过期或已达到尝试上限。如有需要，请重新申请验证码。'],
        'password_reset_resend' => ['Kirim ulang OTP', 'Resend OTP', '重新发送验证码'],
        'password_reset_resend_limited' => ['Pengiriman OTP sedang dibatasi. Silakan coba lagi dalam {time}.', 'OTP requests are temporarily limited. Try again in {time}.', '验证码发送暂时受限，请在 {time} 后重试。'],
        'change_password' => ['Ubah kata sandi', 'Change password', '更改密码'],
        'password_change_confirm' => ['Yakin ingin memperbarui kata sandi? Kami akan mengirim OTP ke email akun Anda.', 'Are you sure you want to update your password? We will send an OTP to your account email.', '确定要更新密码吗？我们将向您的账户邮箱发送验证码。'],
        'password_change_send_otp' => ['Ya, kirim kode OTP', 'Yes, send OTP', '是，发送验证码'],
        'password_change_otp_sent' => ['OTP untuk mengubah kata sandi telah dikirim ke email akun Anda.', 'The password-change OTP was sent to your account email.', '更改密码的验证码已发送至您的账户邮箱。'],
        'password_change_otp_sent_to' => ['Kode OTP dikirim ke email akun:', 'An OTP was sent to account email:', '验证码已发送至账户邮箱：'],
        'password_change_sending_otp' => ['Mengirim OTP ke email akun Anda…', 'Sending an OTP to your account email…', '正在向您的账户邮箱发送验证码…'],
        'password_change_verifying_otp' => ['Memverifikasi OTP…', 'Verifying OTP…', '正在验证验证码…'],
        'password_change_saving' => ['Menyimpan kata sandi baru…', 'Saving your new password…', '正在保存新密码…'],
        'password_change_request_error' => ['Permintaan belum berhasil. Periksa koneksi lalu coba lagi.', 'The request could not be completed. Check your connection and try again.', '请求未能完成，请检查网络后重试。'],
        'password_change_verify_otp' => ['Verifikasi kode OTP', 'Verify OTP', '验证验证码'],
        'password_change_otp_verified' => ['OTP terverifikasi. Silakan buat kata sandi baru.', 'OTP verified. Please set a new password.', '验证码已验证，请设置新密码。'],
        'profile_email_otp_intro' => ['Untuk mengubah email, masukkan kode OTP yang dikirim ke email lama Anda. Kode berlaku selama 3 menit.', 'To change your email, enter the OTP sent to your old email address. It expires in 3 minutes.', '如需更改邮箱，请输入发送到旧邮箱的验证码，有效期为 3 分钟。'],
        'profile_email_otp_sent' => ['OTP untuk perubahan email dikirim ke email lama Anda.', 'An email-change OTP was sent to your old email address.', '更改邮箱的验证码已发送到您的旧邮箱。'],
        'profile_email_otp_verified' => ['OTP terverifikasi. Simpan profil untuk melanjutkan perubahan email.', 'OTP verified. Save your profile to continue changing your email.', '验证码已通过。请保存资料以继续更改邮箱。'],
        'profile_email_otp_invalid' => ['Kode OTP tidak cocok. Periksa kembali dan coba lagi.', 'The OTP is incorrect. Check it and try again.', '验证码不正确，请检查后重试。'],
        'profile_email_otp_expired' => ['Kode OTP kedaluwarsa atau belum diminta. Kirim kode baru untuk melanjutkan.', 'The OTP expired or has not been requested. Send a new code to continue.', '验证码已过期或尚未申请，请重新发送。'],
        'profile_email_otp_attempt_limit' => ['Batas percobaan tercapai. Kirim kode baru untuk mencoba kembali.', 'The attempt limit was reached. Send a new code to try again.', '尝试次数已达上限，请重新发送验证码后再试。'],
        'profile_email_otp_send_failed' => ['OTP belum dapat dikirim ke email lama. Periksa konfigurasi email atau coba lagi nanti.', 'The OTP could not be sent to your old email address. Check the email configuration or try again later.', '无法向旧邮箱发送验证码，请检查邮件配置或稍后重试。'],
        'profile_email_otp_resend' => ['Kirim ulang OTP perubahan email', 'Resend email-change OTP', '重新发送更改邮箱验证码'],
        'register_question' => ['Belum punya akun?', 'New to MAXONE?', '还没有账户？'],
        'register_link' => ['Daftar di sini', 'Create an account', '创建账户'],
        'register_heading' => ['Buat akun', 'Create an account', '创建账户'],
        'register_intro' => ['Buat akun untuk mengelola reservasi dan menikmati promo.', 'Create an account to manage reservations and enjoy offers.', '创建账户以管理预订并享受优惠。'],
        'verification_heading' => ['Verifikasi email', 'Verify your email', '验证电子邮箱'],
        'verification_intro' => ['Masukkan kode OTP 6 digit yang dikirim ke email Anda. Kode berlaku selama 3 menit.', 'Enter the 6-digit OTP sent to your email. It expires in 3 minutes.', '请输入发送到邮箱的 6 位验证码，有效期为 3 分钟。'],
        'verification_legacy_intro' => ['Anda membuka tautan verifikasi email yang masih berlaku. Konfirmasikan untuk mengaktifkan akun.', 'You opened a valid legacy email verification link. Confirm it to activate your account.', '您打开了仍有效的旧版邮箱验证链接，请确认以激活账户。'],
        'verification_confirm' => ['Verifikasi email', 'Verify email', '验证邮箱'],
        'verification_code' => ['Kode OTP 6 digit', '6-digit OTP', '6 位验证码'],
        'verification_code_invalid' => ['Kode OTP tidak cocok. Periksa kembali dan coba lagi.', 'The OTP is incorrect. Check it and try again.', '验证码不正确，请检查后重试。'],
        'verification_code_expired' => ['Kode OTP kedaluwarsa atau belum diminta. Kirim kode baru untuk melanjutkan.', 'The OTP expired or has not been requested. Send a new code to continue.', '验证码已过期或尚未申请，请重新发送。'],
        'verification_attempt_limit' => ['Batas percobaan tercapai. Kirim kode baru untuk mencoba kembali.', 'The attempt limit was reached. Send a new code to try again.', '尝试次数已达上限，请重新发送验证码后再试。'],
        'verification_otp_sent' => ['Kode OTP telah dikirim ke email Anda.', 'An OTP has been sent to your email.', '验证码已发送到您的邮箱。'],
        'verification_resend_wait' => ['Kirim ulang kode dalam {time}', 'Resend code in {time}', '{time} 后重新发送'],
        'verification_resend_limited' => ['Batas pengiriman kode tercapai. Silakan tunggu hingga hitung mundur selesai.', 'The code sending limit was reached. Wait until the countdown ends.', '验证码发送次数已达上限，请等待倒计时结束。'],
        'verification_enter_code' => ['Masukkan kode dari email Anda.', 'Enter the code from your email.', '请输入邮件中的验证码。'],
        'verification_success' => ['Email berhasil diverifikasi. Silakan masuk ke akun Anda.', 'Your email has been verified. Please sign in.', '电子邮箱验证成功，请登录。'],
        'verification_invalid' => ['Tautan verifikasi lama tidak valid atau sudah kedaluwarsa. Minta kode baru untuk melanjutkan.', 'This legacy verification link is invalid or has expired. Request a new code to continue.', '旧验证链接无效或已过期，请申请新验证码。'],
        'verification_required' => ['Verifikasi email Anda sebelum masuk.', 'Verify your email before signing in.', '请先验证电子邮箱再登录。'],
        'phone_verification_heading' => ['Verifikasi akun', 'Account verification', '账户验证'],
        'phone_verification_intro' => ['Masukkan kode 6 digit yang dikirim ke WhatsApp Anda. Kode berlaku selama 10 menit.', 'Enter the 6-digit code sent to your WhatsApp. It expires in 10 minutes.', '请输入发送到 WhatsApp 的 6 位验证码，有效期为 10 分钟。'],
        'phone_verification_required' => ['Verifikasi nomor WhatsApp Anda sebelum masuk.', 'Verify your WhatsApp number before signing in.', '请先验证 WhatsApp 号码再登录。'],
        'phone_verification_consent' => ['Dengan mengklik tombol ini, Anda setuju menerima kode verifikasi akun melalui WhatsApp.', 'By clicking this button, you agree to receive account verification codes via WhatsApp.', '点击此按钮即表示您同意通过 WhatsApp 接收账户验证码。'],
        'phone_verification_send' => ['Kirim OTP', 'Send OTP', '发送验证码'],
        'phone_verification_code' => ['Kode verifikasi 6 digit', '6-digit verification code', '6 位验证码'],
        'phone_verification_verify' => ['Verifikasi nomor', 'Verify number', '验证号码'],
        'phone_verification_resend' => ['Kirim ulang', 'Resend', '重新发送'],
        'phone_verification_sent' => ['Kode verifikasi dikirim ke WhatsApp Anda.', 'A verification code was sent to your WhatsApp.', '验证码已发送到您的 WhatsApp。'],
        'phone_verification_send_failed' => ['Kode WhatsApp belum dapat dikirim. Periksa nomor atau coba lagi nanti.', 'The WhatsApp code could not be sent. Check the number or try again later.', '无法发送 WhatsApp 验证码，请检查号码或稍后重试。'],
        'phone_verification_cooldown' => ['Tunggu sebentar atau batas pengiriman kode harian telah tercapai. Coba kembali nanti.', 'Please wait, or try again later if the daily code limit was reached.', '请稍后再试；如果已达到每日验证码发送上限，请明天再试。'],
        'phone_verification_invalid' => ['Kode tidak cocok. Periksa kembali dan coba lagi.', 'The code is incorrect. Check it and try again.', '验证码不正确，请检查后重试。'],
        'phone_verification_expired' => ['Kode kedaluwarsa atau belum diminta. Kirim kode baru untuk melanjutkan.', 'The code expired or has not been requested. Send a new code to continue.', '验证码已过期或尚未申请，请重新发送。'],
        'phone_verification_attempt_limit' => ['Batas percobaan tercapai. Kirim kode baru untuk mencoba kembali.', 'The attempt limit was reached. Send a new code to try again.', '尝试次数已达上限，请重新发送验证码后再试。'],
        'phone_verification_success' => ['Nomor WhatsApp berhasil diverifikasi.', 'Your WhatsApp number has been verified.', 'WhatsApp 号码验证成功。'],
        'phone_verification_email_pending' => ['Nomor WhatsApp terverifikasi. Verifikasi email Anda sebelum masuk.', 'Your WhatsApp number is verified. Verify your email before signing in.', 'WhatsApp 号码已验证，请先验证电子邮箱再登录。'],
        'phone_verification_email_required' => ['Verifikasi email terlebih dahulu sebelum meminta kode WhatsApp.', 'Verify your email before requesting a WhatsApp code.', '请先验证电子邮箱，再申请 WhatsApp 验证码。'],
        'phone_verification_already_done' => ['Nomor WhatsApp Anda sudah terverifikasi. Silakan masuk.', 'Your WhatsApp number is already verified. Please sign in.', 'WhatsApp 号码已验证，请登录。'],
        'phone_verification_login_link' => ['Lanjut ke halaman masuk', 'Continue to sign in', '前往登录页面'],
        'verification_status_verified' => ['Terverifikasi', 'Verified', '已验证'],
        'verification_status_unverified' => ['Belum terverifikasi', 'Not verified', '未验证'],
        'profile_email_verification' => ['Status email', 'Email status', '邮箱状态'],
        'profile_phone_verification' => ['Nomor telepon', 'Phone number', '电话号码'],
        'verification_sent' => ['Akun dibuat. Periksa email Anda untuk kode OTP konfirmasi.', 'Account created. Check your email for the confirmation OTP.', '账户已创建，请查收确认验证码。'],
        'verification_send_failed' => ['Akun tersimpan, tetapi kode OTP belum dapat dikirim. Coba kirim ulang atau periksa konfigurasi email.', 'Your account was saved, but the OTP could not be sent. Try resending it or check the email configuration.', '账户已保存，但验证码无法发送，请重试或检查邮件配置。'],
        'verification_email_changed' => ['Email berubah. Kode OTP telah dikirim ke alamat email baru. Verifikasi sebelum masuk kembali.', 'Your email has changed. An OTP was sent to the new address. Verify it before signing in again.', '邮箱已更改，验证码已发送到新邮箱。请验证后重新登录。'],
        'verification_resend_intro' => ['Masukkan email yang digunakan saat mendaftar. Jika akun belum diverifikasi, kami akan mengirim kode OTP baru.', 'Enter the email used to register. If the account is unverified, we will send a new OTP.', '请输入注册时使用的电子邮箱。若账户尚未验证，我们会发送新验证码。'],
        'verification_resend_notice' => ['Jika email cocok dengan akun yang belum diverifikasi, kode OTP akan dikirim. Periksa juga folder spam.', 'If the email matches an unverified account, an OTP will be sent. Check your spam folder too.', '如果该邮箱对应尚未验证的账户，我们会发送验证码。也请检查垃圾邮件文件夹。'],
        'verification_resend_failed' => ['Kode OTP belum dapat dikirim. Periksa konfigurasi email atau coba lagi nanti.', 'The OTP could not be sent. Check the email configuration or try again later.', '验证码无法发送，请检查邮件配置或稍后重试。'],
        'verification_resend' => ['Kirim ulang kode verifikasi', 'Resend verification code', '重新发送验证码'],
        'full_name' => ['Nama lengkap', 'Full name', '姓名'],
        'phone' => ['Nomor telepon', 'Phone number', '电话号码'],
        'phone_country_code' => ['Kode negara', 'Country code', '国家/地区代码'],
        'phone_placeholder' => ['812-3456-7890', '812-3456-7890', '812-3456-7890'],
        'address' => ['Alamat', 'Address', '地址'],
        'optional' => ['opsional', 'optional', '选填'],
        'password_rule' => ['Kata sandi (8–72 karakter)', 'Password (8–72 characters)', '密码（8–72 个字符）'],
        'password_repeat' => ['Ulangi kata sandi', 'Confirm password', '确认密码'],
        'register_submit' => ['Daftar', 'Register', '注册'],
        'existing_question' => ['Sudah punya akun?', 'Already have an account?', '已有账户？'],
        'login_link' => ['Masuk', 'Sign in', '登录'],
        'profile_heading' => ['Profil Anda', 'Your profile', '个人资料'],
        'profile_tab' => ['Profil Tamu', 'Guest Profile', '宾客资料'],
        'profile_photo' => ['Foto profil', 'Profile photo', '头像'],
        'change_profile_photo' => ['Ubah Foto', 'Change photo', '更换照片'],
        'profile_photo_help' => ['Format JPG, PNG, atau WEBP; maksimal 5 MB.', 'JPG, PNG, or WEBP; maximum 5 MB.', '支持 JPG、PNG 或 WEBP，最大 5 MB。'],
        'remove_profile_photo' => ['Hapus foto profil', 'Remove profile photo', '删除头像'],
        'crop_profile_photo' => ['Atur potongan foto profil', 'Crop profile photo', '裁剪头像'],
        'crop_cancel' => ['Batal', 'Cancel', '取消'],
        'crop_apply' => ['Gunakan foto', 'Use photo', '使用照片'],
        'booking_tab' => ['Booking', 'Booking', '预订'],
        'vouchers_tab' => ['Voucher Saya', 'My Voucher', '我的优惠券'],
        'room_payment_resume_kicker' => ['PEMBAYARAN BELUM SELESAI', 'PAYMENT NOT COMPLETED', '付款尚未完成'],
        'room_payment_resume_title' => ['Pesanan kamar belum dibayar', 'Room booking has not been paid', '客房订单尚未付款'],
        'room_payment_resume_status' => ['Belum dibayar', 'Unpaid', '未付款'],
        'room_payment_resume_description' => ['Pesanan kamar belum dibayar. Selesaikan pembayaran agar pesanan tidak dibatalkan.', 'Your room booking has not been paid. Complete payment to keep it from being cancelled.', '客房订单尚未付款。请完成付款，以免订单被取消。'],
        'room_payment_resume_room' => ['Tipe kamar', 'Room type', '客房类型'],
        'room_payment_resume_invoice' => ['Nomor booking', 'Booking number', '预订编号'],
        'room_payment_resume_countdown' => ['Selesaikan pembayaran dalam {time}.', 'Complete payment within {time}.', '请在 {time} 内完成付款。'],
        'room_payment_resume_agreement' => ['Saya memahami pembayaran dilanjutkan melalui halaman DOKU.', 'I understand that payment will continue on the DOKU page.', '我了解付款将在 DOKU 页面继续。'],
        'room_payment_resume_read_agreement' => ['Baca Syarat & Ketentuan', 'Read Terms and Conditions', '阅读条款与条件'],
        'room_payment_resume_expired' => ['Waktu pembayaran telah berakhir.', 'The payment time has expired.', '付款时间已结束。'],
        'room_payment_resume_pay' => ['Bayar sekarang', 'Pay now', '立即付款'],
        'room_payment_resume_close' => ['Tutup notifikasi pembayaran', 'Close payment notice', '关闭付款通知'],
        'room_payment_resume_cancel' => ['Batalkan booking', 'Cancel booking', '取消预订'],
        'room_payment_resume_checking' => ['Memeriksa status pembayaran...', 'Checking payment status...', '正在检查付款状态...'],
        'room_payment_resume_canceling' => ['Membatalkan booking...', 'Cancelling booking...', '正在取消预订...'],
        'room_payment_resume_cancelled' => ['Pesanan berhasil dibatalkan.', 'The order was cancelled.', '订单已取消。'],
        'room_payment_resume_error' => ['Tindakan belum dapat diproses. Muat ulang halaman atau periksa status booking Anda.', 'This action could not be completed. Reload the page or check your booking status.', '无法完成此操作。请刷新页面或查看预订状态。'],
        'room_payment_resume_paid' => ['Pembayaran sudah tercatat. Booking tidak perlu dibayar lagi.', 'Payment has been recorded. Do not pay for this booking again.', '付款已记录，请勿重复付款。'],
        'room_payment_resume_expired_notice' => ['Waktu pembayaran berakhir. Periksa Profil Anda > Booking untuk status terbaru.', 'The payment time expired. Check Your Profile > Booking for the latest status.', '付款时间已结束。请在“个人资料 > 预订”查看最新状态。'],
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
        'error_registration_email_duplicate' => ['Email tersebut sudah terdaftar, silakan login.', 'This email is already registered. Please sign in.', '该电子邮箱已注册，请登录。'],
        'error_password' => ['Kata sandi harus terdiri dari 8 sampai 72 karakter.', 'Password must be 8 to 72 characters long.', '密码长度必须为 8 至 72 个字符。'],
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
        'SELECT id, full_name, email, phone, address, avatar_path,
                email_verified_at
         FROM guest_accounts WHERE id = ? LIMIT 1'
    );
    $statement->execute([$guestId]);
    $user = $statement->fetch();
    if (!is_array($user) || $user['email_verified_at'] === null) {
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

    $localNumber = trim($localNumber);
    if ($localNumber === '' || preg_match('/^[0-9 ()-]+$/D', $localNumber) !== 1) {
        return null;
    }
    $localDigits = preg_replace('/\D/', '', $localNumber);
    if (!is_string($localDigits) || $localDigits === '') {
        return null;
    }
    $localDigits = ltrim($localDigits, '0');
    $internationalDigits = substr($dialCode, 1) . $localDigits;
    if (preg_match('/^[1-9][0-9]{7,14}$/D', $internationalDigits) !== 1) {
        return null;
    }

    return $dialCode . ' ' . $localDigits;
}

function guest_auth_verification_base_url(): string
{
    $baseUrl = trim((string)(getenv('MAXONE_PUBLIC_URL') ?: ''));
    $parts = $baseUrl !== '' ? parse_url($baseUrl) : false;
    if (!is_array($parts)) {
        throw new RuntimeException('MAXONE_PUBLIC_URL must be configured for guest email verification.');
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    if (!in_array($scheme, ['https', 'http'], true)
        || $host === ''
        || ($scheme !== 'https' && !$isLocalHost)
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])
        || preg_match('/[\r\n\x00-\x20]/', $baseUrl) === 1) {
        throw new RuntimeException('MAXONE_PUBLIC_URL must be an HTTPS website URL.');
    }

    return rtrim($baseUrl, '/');
}

function guest_auth_email_verification_url(string $token): string
{
    if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
        throw new InvalidArgumentException('Email verification token is invalid.');
    }
    return guest_auth_verification_base_url() . '/verify-email.php?token=' . rawurlencode($token);
}

function guest_auth_create_email_verification(PDO $pdo, int $guestId): ?string
{
    $accountQuery = $pdo->prepare(
        'SELECT email_verified_at, email_verification_sent_at FROM guest_accounts WHERE id = ? LIMIT 1'
    );
    $accountQuery->execute([$guestId]);
    $account = $accountQuery->fetch();
    if (!is_array($account) || $account['email_verified_at'] !== null) {
        return null;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $lastSentAt = $account['email_verification_sent_at'] ?? null;
    $cutoff = $now->modify('-15 minutes');
    if (is_string($lastSentAt) && $lastSentAt !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $lastSentAt, new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Stored email verification send time is invalid.');
        }
        if ($lastSent > $cutoff) {
            return null;
        }
    }

    $token = bin2hex(random_bytes(32));
    $nowValue = $now->format('Y-m-d H:i:s');
    $statement = $pdo->prepare(
        'UPDATE guest_accounts
         SET email_verification_token_hash = ?, email_verification_expires_at = ?, email_verification_sent_at = ?
         WHERE id = ? AND email_verified_at IS NULL
           AND (email_verification_sent_at IS NULL OR email_verification_sent_at <= ?)'
    );
    $statement->execute([
        hash('sha256', $token),
        $now->modify('+24 hours')->format('Y-m-d H:i:s'),
        $nowValue,
        $guestId,
        $cutoff->format('Y-m-d H:i:s'),
    ]);

    return $statement->rowCount() === 1 ? $token : null;
}

function guest_auth_email_verification_is_valid(PDO $pdo, string $token): bool
{
    if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
        return false;
    }
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $statement = $pdo->prepare(
        'SELECT id FROM guest_accounts
         WHERE email_verification_token_hash = ? AND email_verified_at IS NULL
           AND email_verification_expires_at > ? LIMIT 1'
    );
    $statement->execute([hash('sha256', $token), $now]);
    return $statement->fetchColumn() !== false;
}

function guest_auth_consume_email_verification(PDO $pdo, string $token): bool
{
    if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
        return false;
    }
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $statement = $pdo->prepare(
        'UPDATE guest_accounts
         SET email_verified_at = ?, email_verification_token_hash = NULL,
             email_verification_expires_at = NULL, email_verification_sent_at = NULL,
             email_verification_code_hash = NULL, email_verification_code_expires_at = NULL,
             email_verification_attempts = 0, email_verification_code_sent_at = NULL,
             email_verification_send_count = 0, email_verification_send_window_started_at = NULL
         WHERE email_verification_token_hash = ? AND email_verified_at IS NULL
           AND email_verification_expires_at > ?'
    );
    $statement->execute([$now, hash('sha256', $token), $now]);
    return $statement->rowCount() === 1;
}

function guest_auth_create_email_otp(PDO $pdo, int $guestId): ?string
{
    $accountQuery = $pdo->prepare(
        'SELECT email_verified_at, email_verification_code_sent_at,
                email_verification_send_count, email_verification_send_window_started_at
         FROM guest_accounts WHERE id=? LIMIT 1'
    );
    $accountQuery->execute([$guestId]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!is_array($account) || $account['email_verified_at'] !== null) {
        return null;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $cutoff = $now->modify('-180 seconds');
    $windowStart = $account['email_verification_send_window_started_at'] ?? null;
    $sendCount = (int)($account['email_verification_send_count'] ?? 0);
    if (is_string($windowStart) && $windowStart !== '') {
        $windowDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $windowStart, new DateTimeZone('UTC'));
        if ($windowDate === false) {
            throw new RuntimeException('Waktu batas kirim kode verifikasi email tersimpan tidak valid.');
        }
        if ($windowDate > $now->modify('-24 hours') && $sendCount >= 5) {
            return null;
        }
    }

    $lastSentAt = $account['email_verification_code_sent_at'] ?? null;
    if (is_string($lastSentAt) && $lastSentAt !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $lastSentAt, new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Waktu kirim kode verifikasi email tersimpan tidak valid.');
        }
        if ($lastSent > $cutoff) {
            return null;
        }
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $nowValue = $now->format('Y-m-d H:i:s');
    $statement = $pdo->prepare(
        'UPDATE guest_accounts
         SET email_verification_code_hash=?, email_verification_code_expires_at=?,
             email_verification_code_sent_at=?, email_verification_attempts=0,
             email_verification_send_count=CASE WHEN email_verification_send_window_started_at IS NULL
                 OR email_verification_send_window_started_at<=? THEN 1 ELSE email_verification_send_count+1 END,
             email_verification_send_window_started_at=CASE WHEN email_verification_send_window_started_at IS NULL
                 OR email_verification_send_window_started_at<=? THEN ? ELSE email_verification_send_window_started_at END,
             email_verification_token_hash=NULL, email_verification_expires_at=NULL,
             email_verification_sent_at=NULL
         WHERE id=? AND email_verified_at IS NULL
           AND (email_verification_send_window_started_at IS NULL
                OR email_verification_send_window_started_at<=? OR email_verification_send_count<5)
           AND (email_verification_code_sent_at IS NULL OR email_verification_code_sent_at<=?)'
    );
    $statement->execute([
        $codeHash,
        $now->modify('+3 minutes')->format('Y-m-d H:i:s'),
        $nowValue,
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $nowValue,
        $guestId,
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $cutoff->format('Y-m-d H:i:s'),
    ]);

    return $statement->rowCount() === 1 ? $code : null;
}

function guest_auth_email_otp_resend_wait(PDO $pdo, int $guestId): int
{
    $statement = $pdo->prepare(
        'SELECT email_verification_code_sent_at, email_verification_send_count,
                email_verification_send_window_started_at
         FROM guest_accounts WHERE id=? LIMIT 1'
    );
    $statement->execute([$guestId]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($account)) {
        return 0;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $waitSeconds = 0;
    $lastSentAt = $account['email_verification_code_sent_at'] ?? null;
    if (is_string($lastSentAt) && $lastSentAt !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $lastSentAt, new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Waktu kirim kode verifikasi email tersimpan tidak valid.');
        }
        $waitSeconds = max($waitSeconds, 180 - ($now->getTimestamp() - $lastSent->getTimestamp()));
    }

    $windowStart = $account['email_verification_send_window_started_at'] ?? null;
    if ((int)$account['email_verification_send_count'] >= 5
        && is_string($windowStart)
        && $windowStart !== '') {
        $windowDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $windowStart, new DateTimeZone('UTC'));
        if ($windowDate === false) {
            throw new RuntimeException('Waktu batas kirim kode verifikasi email tersimpan tidak valid.');
        }
        $dailyWindowSeconds = 86400 - ($now->getTimestamp() - $windowDate->getTimestamp());
        $waitSeconds = max($waitSeconds, $dailyWindowSeconds);
    }

    return max(0, $waitSeconds);
}

function guest_auth_email_action_purpose(string $purpose): string
{
    if (!in_array($purpose, ['password_reset', 'profile_email_change'], true)) {
        throw new InvalidArgumentException('Email OTP purpose is not supported.');
    }
    return $purpose;
}

function guest_auth_email_action_otp_lifetime_seconds(string $purpose): int
{
    return guest_auth_email_action_purpose($purpose) === 'password_reset' ? 90 : 180;
}

function guest_auth_create_email_action_otp(PDO $pdo, int $guestId, string $purpose): ?string
{
    $purpose = guest_auth_email_action_purpose($purpose);
    $lifetimeSeconds = guest_auth_email_action_otp_lifetime_seconds($purpose);
    $accountQuery = $pdo->prepare(
        'SELECT email_verified_at FROM guest_accounts WHERE id=? LIMIT 1'
    );
    $accountQuery->execute([$guestId]);
    $verifiedAt = $accountQuery->fetchColumn();
    if ($verifiedAt === false || $verifiedAt === null) {
        return null;
    }

    $otpQuery = $pdo->prepare(
        'SELECT sent_at, send_count, send_window_started_at
         FROM guest_email_action_otps WHERE guest_account_id=? AND purpose=? LIMIT 1'
    );
    $otpQuery->execute([$guestId, $purpose]);
    $otp = $otpQuery->fetch(PDO::FETCH_ASSOC);
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $cutoff = $now->modify('-' . $lifetimeSeconds . ' seconds');
    $windowStart = is_array($otp) ? ($otp['send_window_started_at'] ?? null) : null;
    $sendCount = is_array($otp) ? (int)$otp['send_count'] : 0;
    if (is_string($windowStart) && $windowStart !== '') {
        $windowDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $windowStart, new DateTimeZone('UTC'));
        if ($windowDate === false) {
            throw new RuntimeException('Waktu batas pengiriman OTP tersimpan tidak valid.');
        }
        if ($windowDate > $now->modify('-24 hours') && $sendCount >= 5) {
            return null;
        }
    }

    if (is_array($otp) && is_string($otp['sent_at'] ?? null) && $otp['sent_at'] !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $otp['sent_at'], new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Waktu pengiriman OTP tersimpan tidak valid.');
        }
        if ($lastSent > $cutoff) {
            return null;
        }
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $nowValue = $now->format('Y-m-d H:i:s');
    if (is_array($otp)) {
        $updateQuery = $pdo->prepare(
            'UPDATE guest_email_action_otps
             SET code_hash=?, expires_at=?, sent_at=?, attempts=0,
                 send_count=CASE WHEN send_window_started_at IS NULL OR send_window_started_at<=? THEN 1 ELSE send_count+1 END,
                 send_window_started_at=CASE WHEN send_window_started_at IS NULL OR send_window_started_at<=? THEN ? ELSE send_window_started_at END
             WHERE guest_account_id=? AND purpose=?
               AND (send_window_started_at IS NULL OR send_window_started_at<=? OR send_count<5)
               AND (sent_at IS NULL OR sent_at<=?)'
        );
        $updateQuery->execute([
            $codeHash,
            $now->modify('+' . $lifetimeSeconds . ' seconds')->format('Y-m-d H:i:s'),
            $nowValue,
            $now->modify('-24 hours')->format('Y-m-d H:i:s'),
            $now->modify('-24 hours')->format('Y-m-d H:i:s'),
            $nowValue,
            $guestId,
            $purpose,
            $now->modify('-24 hours')->format('Y-m-d H:i:s'),
            $cutoff->format('Y-m-d H:i:s'),
        ]);
        return $updateQuery->rowCount() === 1 ? $code : null;
    }

    $insertQuery = $pdo->prepare(
        'INSERT INTO guest_email_action_otps
            (guest_account_id, purpose, code_hash, expires_at, sent_at, attempts, send_count, send_window_started_at)
         VALUES (?, ?, ?, ?, ?, 0, 1, ?)'
    );
    try {
        $insertQuery->execute([
            $guestId,
            $purpose,
            $codeHash,
            $now->modify('+' . $lifetimeSeconds . ' seconds')->format('Y-m-d H:i:s'),
            $nowValue,
            $nowValue,
        ]);
    } catch (PDOException $exception) {
        if (($exception->errorInfo[0] ?? '') === '23000') {
            return null;
        }
        throw $exception;
    }
    return $code;
}

function guest_auth_clear_failed_email_action_otp(PDO $pdo, int $guestId, string $purpose, string $code): bool
{
    $purpose = guest_auth_email_action_purpose($purpose);
    if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        throw new InvalidArgumentException('Email action OTP must contain six digits.');
    }

    $query = $pdo->prepare(
        'SELECT code_hash FROM guest_email_action_otps WHERE guest_account_id=? AND purpose=? LIMIT 1'
    );
    $query->execute([$guestId, $purpose]);
    $codeHash = $query->fetchColumn();
    if (!is_string($codeHash) || !password_verify($code, $codeHash)) {
        return false;
    }

    $update = $pdo->prepare(
        'UPDATE guest_email_action_otps
         SET code_hash=NULL, expires_at=NULL, sent_at=NULL, attempts=0
         WHERE guest_account_id=? AND purpose=? AND code_hash=?'
    );
    $update->execute([$guestId, $purpose, $codeHash]);
    return $update->rowCount() === 1;
}

function guest_auth_email_action_otp_resend_wait(PDO $pdo, int $guestId, string $purpose): int
{
    $purpose = guest_auth_email_action_purpose($purpose);
    $cooldownSeconds = guest_auth_email_action_otp_lifetime_seconds($purpose);
    $statement = $pdo->prepare(
        'SELECT sent_at, send_count, send_window_started_at
         FROM guest_email_action_otps WHERE guest_account_id=? AND purpose=? LIMIT 1'
    );
    $statement->execute([$guestId, $purpose]);
    $otp = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($otp)) {
        return 0;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $waitSeconds = 0;
    if (is_string($otp['sent_at'] ?? null) && $otp['sent_at'] !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $otp['sent_at'], new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Waktu pengiriman OTP tersimpan tidak valid.');
        }
        $waitSeconds = max($waitSeconds, $cooldownSeconds - ($now->getTimestamp() - $lastSent->getTimestamp()));
    }
    if ((int)$otp['send_count'] >= 5
        && is_string($otp['send_window_started_at'] ?? null)
        && $otp['send_window_started_at'] !== '') {
        $windowStart = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $otp['send_window_started_at'],
            new DateTimeZone('UTC')
        );
        if ($windowStart === false) {
            throw new RuntimeException('Waktu batas pengiriman OTP tersimpan tidak valid.');
        }
        $waitSeconds = max($waitSeconds, 86400 - ($now->getTimestamp() - $windowStart->getTimestamp()));
    }
    return max(0, $waitSeconds);
}

function guest_auth_verify_email_action_otp(PDO $pdo, int $guestId, string $purpose, string $code): string
{
    $purpose = guest_auth_email_action_purpose($purpose);
    $lifetimeSeconds = guest_auth_email_action_otp_lifetime_seconds($purpose);
    if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        return 'invalid';
    }
    $query = $pdo->prepare(
        'SELECT code_hash, expires_at, sent_at, attempts
         FROM guest_email_action_otps WHERE guest_account_id=? AND purpose=? LIMIT 1'
    );
    $query->execute([$guestId, $purpose]);
    $otp = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($otp)
        || !is_string($otp['code_hash'] ?? null)
        || !is_string($otp['expires_at'] ?? null)
        || !is_string($otp['sent_at'] ?? null)) {
        return 'expired';
    }

    $sentAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $otp['sent_at'], new DateTimeZone('UTC'));
    if ($sentAt === false) {
        throw new RuntimeException('Waktu pengiriman OTP tersimpan tidak valid.');
    }
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    if (min($otp['expires_at'], $sentAt->modify('+' . $lifetimeSeconds . ' seconds')->format('Y-m-d H:i:s')) <= $now) {
        $pdo->prepare(
            'UPDATE guest_email_action_otps SET code_hash=NULL, expires_at=NULL, attempts=0
             WHERE guest_account_id=? AND purpose=? AND code_hash=?'
        )->execute([$guestId, $purpose, $otp['code_hash']]);
        return 'expired';
    }
    if ((int)$otp['attempts'] >= 5) {
        return 'attempt_limit';
    }
    if (!password_verify($code, $otp['code_hash'])) {
        $attemptQuery = $pdo->prepare(
            'UPDATE guest_email_action_otps
             SET attempts=attempts+1,
                 code_hash=CASE WHEN attempts+1>=5 THEN NULL ELSE code_hash END,
                 expires_at=CASE WHEN attempts+1>=5 THEN NULL ELSE expires_at END
             WHERE guest_account_id=? AND purpose=? AND code_hash=? AND attempts<5 AND expires_at>?'
        );
        $attemptQuery->execute([$guestId, $purpose, $otp['code_hash'], $now]);
        return $attemptQuery->rowCount() === 1 && (int)$otp['attempts'] + 1 >= 5
            ? 'attempt_limit'
            : 'invalid';
    }

    $consumeQuery = $pdo->prepare(
        'UPDATE guest_email_action_otps
         SET code_hash=NULL, expires_at=NULL,
             sent_at=CASE WHEN purpose=? THEN NULL ELSE sent_at END,
             attempts=0
         WHERE guest_account_id=? AND purpose=? AND code_hash=? AND attempts<5 AND expires_at>?'
    );
    $consumeQuery->execute(['password_reset', $guestId, $purpose, $otp['code_hash'], $now]);
    return $consumeQuery->rowCount() === 1 ? 'verified' : 'expired';
}

function guest_auth_update_password(PDO $pdo, int $guestId, string $newPassword): bool
{
    if (guest_auth_text_length($newPassword) < 8 || strlen($newPassword) > 72) {
        return false;
    }

    $updateQuery = $pdo->prepare(
        'UPDATE guest_accounts SET password_hash=?
         WHERE id=? AND email_verified_at IS NOT NULL'
    );
    $updateQuery->execute([password_hash($newPassword, PASSWORD_DEFAULT), $guestId]);
    return $updateQuery->rowCount() === 1;
}

function guest_auth_complete_password_reset(PDO $pdo, int $guestId, string $code, string $newPassword): string
{
    if (guest_auth_text_length($newPassword) < 8 || strlen($newPassword) > 72) {
        return 'invalid_password';
    }

    $pdo->beginTransaction();
    try {
        $result = guest_auth_verify_email_action_otp($pdo, $guestId, 'password_reset', $code);
        if ($result === 'verified') {
            if (!guest_auth_update_password($pdo, $guestId, $newPassword)) {
                $result = 'expired';
            }
        }
        $pdo->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function guest_auth_verify_email_otp(PDO $pdo, string $email, string $code): string
{
    $email = strtolower(trim($email));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || strlen($email) > 254
        || preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        return 'invalid';
    }

    $accountQuery = $pdo->prepare(
        'SELECT id, email_verified_at, email_verification_code_hash,
                email_verification_code_expires_at, email_verification_code_sent_at,
                email_verification_attempts
         FROM guest_accounts WHERE email=? LIMIT 1'
    );
    $accountQuery->execute([$email]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!is_array($account)) {
        return 'invalid';
    }
    if ($account['email_verified_at'] !== null) {
        return 'already_verified';
    }
    $codeHash = $account['email_verification_code_hash'] ?? null;
    $expiresAt = $account['email_verification_code_expires_at'] ?? null;
    $sentAt = $account['email_verification_code_sent_at'] ?? null;
    if (!is_string($codeHash) || !is_string($expiresAt) || !is_string($sentAt)) {
        return 'expired';
    }
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $sentDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $sentAt, new DateTimeZone('UTC'));
    if ($sentDate === false) {
        throw new RuntimeException('Waktu kirim kode verifikasi email tersimpan tidak valid.');
    }
    $maximumExpiry = $sentDate->modify('+3 minutes')->format('Y-m-d H:i:s');
    if (min($expiresAt, $maximumExpiry) <= $now) {
        $pdo->prepare(
            'UPDATE guest_accounts SET email_verification_code_hash=NULL,
                email_verification_code_expires_at=NULL, email_verification_attempts=0
             WHERE id=? AND email_verification_code_hash=? AND email_verified_at IS NULL'
        )->execute([(int)$account['id'], $codeHash]);
        return 'expired';
    }

    $attempts = (int)$account['email_verification_attempts'];
    if ($attempts >= 5) {
        return 'attempt_limit';
    }
    if (!password_verify($code, $codeHash)) {
        $incrementQuery = $pdo->prepare(
            'UPDATE guest_accounts
             SET email_verification_attempts=email_verification_attempts+1,
                 email_verification_code_hash=CASE WHEN email_verification_attempts+1>=5 THEN NULL ELSE email_verification_code_hash END,
                 email_verification_code_expires_at=CASE WHEN email_verification_attempts+1>=5 THEN NULL ELSE email_verification_code_expires_at END
             WHERE id=? AND email_verified_at IS NULL AND email_verification_code_expires_at>?
               AND email_verification_code_hash=? AND email_verification_attempts<5'
        );
        $incrementQuery->execute([(int)$account['id'], $now, $codeHash]);
        return $incrementQuery->rowCount() === 1 && $attempts + 1 >= 5
            ? 'attempt_limit'
            : 'invalid';
    }

    $consumeQuery = $pdo->prepare(
        'UPDATE guest_accounts
         SET email_verified_at=?, email_verification_token_hash=NULL,
             email_verification_expires_at=NULL, email_verification_sent_at=NULL,
             email_verification_code_hash=NULL, email_verification_code_expires_at=NULL,
             email_verification_attempts=0, email_verification_code_sent_at=NULL,
             email_verification_send_count=0, email_verification_send_window_started_at=NULL
         WHERE id=? AND email_verified_at IS NULL AND email_verification_code_expires_at>?
           AND email_verification_code_hash=?'
    );
    $consumeQuery->execute([$now, (int)$account['id'], $now, $codeHash]);
    if ($consumeQuery->rowCount() === 1) {
        return 'verified';
    }

    $statusQuery = $pdo->prepare('SELECT email_verified_at FROM guest_accounts WHERE id=?');
    $statusQuery->execute([(int)$account['id']]);
    $verifiedAt = $statusQuery->fetchColumn();
    return $verifiedAt !== false && $verifiedAt !== null ? 'already_verified' : 'expired';
}

function guest_auth_email_otp_content(string $code, string $purpose = 'email_verification'): array
{
    if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        throw new InvalidArgumentException('Email verification code must contain six digits.');
    }
    if (!in_array($purpose, ['email_verification', 'password_reset', 'profile_email_change'], true)) {
        throw new InvalidArgumentException('Email OTP purpose is not supported.');
    }
    $expiryText = $purpose === 'password_reset'
        ? ['Kode ini berlaku selama 90 detik sejak dikirim.', 'This code is valid for 90 seconds after it is sent.', '验证码自发送起 90 秒内有效。']
        : ['Kode ini berlaku selama 3 menit sejak dikirim.', 'This code is valid for 3 minutes after it is sent.', '验证码自发送起 3 分钟内有效。'];
    $messages = [
        'id' => [
            'subject' => 'Kode OTP akun MAXONE',
            'preheader' => 'Kode sekali pakai untuk akun MAXONE Anda.',
            'eyebrow' => 'KEAMANAN AKUN',
            'title' => 'Kode OTP akun Anda',
            'intro' => 'Gunakan kode berikut untuk melanjutkan proses akun MAXONE Anda.',
            'code_label' => 'KODE OTP',
            'expiry' => $expiryText[0],
            'security' => 'Demi keamanan, jangan bagikan kode ini kepada siapa pun.',
            'ignore' => 'Jika Anda tidak meminta kode ini, abaikan email ini.',
            'footer' => 'Email otomatis dari MAXONE Hotel Dharmahusada. Mohon jangan membalas email ini.',
        ],
        'en' => [
            'subject' => 'Your MAXONE account one-time code',
            'preheader' => 'Your MAXONE account one-time code.',
            'eyebrow' => 'ACCOUNT SECURITY',
            'title' => 'Your account OTP',
            'intro' => 'Use the following code to continue your MAXONE account request.',
            'code_label' => 'ONE-TIME CODE',
            'expiry' => $expiryText[1],
            'security' => 'For your security, do not share this code with anyone.',
            'ignore' => 'If you did not request this code, you can ignore this email.',
            'footer' => 'Automated email from MAXONE Hotel Dharmahusada. Please do not reply.',
        ],
        'zh' => [
            'subject' => 'MAXONE 账户验证码',
            'preheader' => '您的 MAXONE 账户一次性验证码。',
            'eyebrow' => '账户安全',
            'title' => '您的账户验证码',
            'intro' => '请使用以下验证码继续处理您的 MAXONE 账户请求。',
            'code_label' => '一次性验证码',
            'expiry' => $expiryText[2],
            'security' => '为了您的账户安全，请勿与任何人分享此验证码。',
            'ignore' => '如果您没有请求此验证码，请忽略此邮件。',
            'footer' => 'MAXONE Dharmahusada 酒店自动发送的邮件，请勿直接回复。',
        ],
    ];
    $copy = $messages[guest_auth_language()];
    $escape = static fn(string $value): string => htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
    $plain = $copy['intro'] . "\n\n"
        . $copy['code_label'] . ': ' . $code . "\n"
        . $copy['expiry'] . "\n"
        . $copy['security'] . "\n\n"
        . $copy['ignore'] . "\n\n"
        . 'MAXONE Hotel Dharmahusada';
    $html = '<!doctype html><html lang="' . guest_auth_language() . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $escape($copy['title']) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f5f5f5;color:#25282a;font-family:Arial,Helvetica,sans-serif">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">'
        . $escape($copy['preheader']) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f5f5f5">'
        . '<tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;background:#fff">'
        . '<tr><td style="padding:18px 22px;background:#fff">'
        . '<p style="margin:0;color:#25282a;font-size:20px;font-weight:800;letter-spacing:2px">MAXONE</p>'
        . '<p style="margin:5px 0 0;color:#666666;font-size:10px;letter-spacing:1px">HOTEL DHARMAHUSADA</p>'
        . '</td></tr><tr><td style="height:4px;background:#10243d;font-size:0;line-height:0">&nbsp;</td></tr>'
        . '<tr><td style="padding:26px 24px 28px">'
        . '<p style="margin:0 0 7px;color:#10243d;font-size:10px;font-weight:700;letter-spacing:1px">'
        . $escape($copy['eyebrow']) . '</p>'
        . '<h1 style="margin:0 0 13px;color:#25282a;font-size:22px;line-height:1.3">'
        . $escape($copy['title']) . '</h1>'
        . '<p style="margin:0 0 20px;color:#4f5964;font-size:14px;line-height:1.6">'
        . $escape($copy['intro']) . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;border:1px solid #e0e0e0;border-radius:10px;background:#f5f5f5">'
        . '<tr><td align="center" style="padding:18px 12px">'
        . '<p style="margin:0 0 8px;color:#666666;font-size:10px;font-weight:700;letter-spacing:1px">'
        . $escape($copy['code_label']) . '</p>'
        . '<p style="margin:0;color:#10243d;font-size:30px;font-weight:800;letter-spacing:8px">'
        . $escape($code) . '</p></td></tr></table>'
        . '<p style="margin:0 0 8px;color:#4f5964;font-size:12px;line-height:1.55">'
        . $escape($copy['expiry']) . '</p>'
        . '<p style="margin:0 0 8px;color:#4f5964;font-size:12px;line-height:1.55">'
        . $escape($copy['security']) . '</p>'
        . '<p style="margin:0;color:#687174;font-size:12px;line-height:1.55">'
        . $escape($copy['ignore']) . '</p>'
        . '</td></tr><tr><td style="padding:14px 18px;border-top:1px solid #e0e0e0;background:#f5f5f5;color:#6d7476;font-size:11px;line-height:1.5;text-align:center">'
        . $escape($copy['footer']) . '</td></tr></table></td></tr></table></body></html>';

    return [
        'subject' => $copy['subject'],
        'plain' => $plain,
        'html' => $html,
    ];
}

function guest_auth_send_email_otp(PDO $pdo, string $email, string $code, string $purpose = 'email_verification'): void
{
    require_once __DIR__ . '/smtp-mailer.php';
    $content = guest_auth_email_otp_content($code, $purpose);
    maxone_smtp_send($pdo, $email, $content['subject'], $content['plain'], [], $content['html']);
}

function guest_auth_send_email_verification(PDO $pdo, string $email, string $token): void
{
    require_once __DIR__ . '/smtp-mailer.php';
    $languages = [
        'id' => [
            'subject' => 'Verifikasi akun MAXONE',
            'message' => 'Untuk mengaktifkan akun MAXONE Anda, buka tautan berikut dalam 24 jam:',
            'ignore' => 'Jika Anda tidak membuat akun ini, abaikan email ini.',
        ],
        'en' => [
            'subject' => 'Verify your MAXONE account',
            'message' => 'To activate your MAXONE account, open the following link within 24 hours:',
            'ignore' => 'If you did not create this account, you can ignore this email.',
        ],
        'zh' => [
            'subject' => '验证 MAXONE 账户',
            'message' => '请在 24 小时内打开以下链接以激活 MAXONE 账户：',
            'ignore' => '如果您没有创建此账户，请忽略此邮件。',
        ],
    ];
    $copy = $languages[guest_auth_language()];
    $url = guest_auth_email_verification_url($token);
    $message = $copy['message'] . "\n\n" . $url . "\n\n" . $copy['ignore'];
    maxone_smtp_send($pdo, $email, $copy['subject'], $message);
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
