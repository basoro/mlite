<?php
// mLITE - Kompatibel dengan PHP 7.4 - 8.3+
if (!version_compare(PHP_VERSION, '8.0.0', '>=')) {
    exit("mLITE requires at least <b>PHP 8.0.0</b> (Current: " . PHP_VERSION . ")");
}

function env(string $key, $default = null)
{
    return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
}

// Simple .env loader (PHP 8.3 safe, no putenv)
if (file_exists(BASE_DIR . '/.env')) {
    $lines = file(BASE_DIR . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        // Skip komentar & baris kosong
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        // Hapus tanda kutip jika ada
        $value = trim($value, "\"'");

        if (!isset($_ENV[$name]) && !isset($_SERVER[$name])) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}


// Database Driver: 'mysql' or 'sqlite'
define('DBDRIVER', env('DBDRIVER') ?: '');

if (DBDRIVER == 'sqlite') {
    $db_host = '';
    $db_user = '';
    $db_pass = '';
    // Nama file SQLite bisa diatur lewat SQLITEDATABASE di .env
    // (mis. systems/data/dev_mlite.sdb); default tetap mlite.sdb.
    $db_name = env('SQLITEDATABASE') ?: 'systems/data/mlite.sdb';
    if (!str_starts_with($db_name, '/')) {
        $db_name = BASE_DIR . '/' . $db_name;
    }
    $db_port = '';
} else {
    $db_host = env('MYSQLHOST') ?: 'localhost';
    $db_user = env('MYSQLUSER') ?: 'root';
    $db_pass = env('MYSQLPASSWORD') ?: '';
    $db_name = env('MYSQLDATABASE') ?: 'mlite';
    $db_port = env('MYSQLPORT') ?: '3306';
}

define('DBHOST', $db_host);
define('DBPORT', $db_port);
define('DBUSER', $db_user);
define('DBPASS', $db_pass);
define('DBNAME', $db_name);

// URL Webapps
define('WEBAPPS_URL', env('APPURL') ?: 'http://localhost:8000/uploads'); // Sesuaikan http://mlite.loc dengan domain atau IP Address server
define('WEBAPPS_PATH', BASE_DIR . '/uploads');

// Multi APP
define('MULTI_APP', in_array(strtolower(trim((string) env('MULTIAPP'))), ['1', 'true', 'on', 'yes'], true));
define('MULTI_APP_REDIRECT', env('MULTIAPP_REDIRECT') ?: '');

// Admin cat name
define('ADMIN', 'admin');

// Themes path
define('THEMES', BASE_DIR . '/themes');

// Folder layout admin (bukan skin Bootstrap settings.theme_admin).
// Diatur lewat ADMIN_THEME_DIR di .env; fallback ke "admin" bila kosong
// atau foldernya tidak tersedia agar admin tidak pernah gagal tampil.
$adminThemeDir = basename(trim((string) (env('ADMIN_THEME_DIR') ?: 'admin')));
if ($adminThemeDir === '' || $adminThemeDir === '.' || !is_dir(THEMES . '/' . $adminThemeDir)) {
    $adminThemeDir = 'admin';
}
define('ADMIN_THEME_DIR', $adminThemeDir);

// Modules path
define('MODULES', BASE_DIR . '/plugins');

// Uploads path
define('UPLOADS', BASE_DIR . '/uploads');

// Lock files
define('FILE_LOCK', false);

// Basic modules
define('BASIC_MODULES', json_encode([
    9 => 'settings',
    0 => 'dashboard',
    1 => 'master',
    2 => 'pasien',
    3 => 'rawat_jalan',
    4 => 'kasir_rawat_jalan',
    5 => 'kepegawaian',
    6 => 'farmasi',
    8 => 'users',
    7 => 'modules',
    10 => 'wagateway'
]));

// Developer mode, mendukung `DEV_MODE` dan key lama `DEVMODE` di .env
define('DEV_MODE', filter_var(env('DEV_MODE', env('DEVMODE', true)), FILTER_VALIDATE_BOOLEAN));

define('JWT_SECRET', 'mlite_secret_key_change_me');

// Public key Ed25519 (base64) untuk memverifikasi token lisensi MLITE1.
// Kosongkan bila instalasi masih memakai kode validasi lama.
define('LICENSE_PUBLIC_KEY', env('LICENSE_PUBLIC_KEY') ?: '');

// Hanya untuk server lisensi (plugins/licenserver). Jangan diisi di
// instalasi pelanggan: kunci privat yang bocor bisa menerbitkan lisensi palsu.
define('LICENSE_PRIVATE_KEY', env('LICENSE_PRIVATE_KEY') ?: BASE_DIR . '/tmp/license-keys/private.key');

?>
