<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/env.php';
maxone_load_env_file(__DIR__ . '/.env');
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
$appEnvironment = strtolower(trim((string)(getenv('APP_ENV') ?: 'development')));
$DB_HOST = trim((string)(getenv('DB_HOST') ?: 'localhost'));
$DB_NAME = trim((string)(getenv('DB_NAME') ?: 'maxone_ota'));
$DB_USER = trim((string)(getenv('DB_USER') ?: 'root'));
$DB_PASS = getenv('DB_PASS');
$DB_PASS = $DB_PASS === false ? '' : $DB_PASS;
if (!in_array($appEnvironment, ['development', 'production'], true)) {
    http_response_code(500);
    die('APP_ENV harus bernilai development atau production.');
}
if ($appEnvironment === 'production' && ($DB_USER === 'root' || $DB_PASS === '')) {
    http_response_code(500);
    die('Database production harus menggunakan akun aplikasi non-root dengan password.');
}
try {$pdo=new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",$DB_USER,$DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
catch(PDOException $e){
    error_log('MAXONE database connection failed ['.$e->getCode().']: '.$e->getMessage());
    http_response_code(500);
    die('Database belum siap. Periksa konfigurasi DB dan pastikan schema sudah diimpor.');
}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf(){if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function check_csrf(){if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(403);exit('Invalid request token');}}
function admin_only()
{
    global $pdo;
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }

    $statement = $pdo->prepare('SELECT is_active FROM admins WHERE id=? LIMIT 1');
    $statement->execute([(int)$_SESSION['admin_id']]);
    if ((int)$statement->fetchColumn() !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }
}
