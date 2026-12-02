<?php
/**
 * Uji logika pembaruan tanpa panel admin.
 *
 * Usage: php tools/test-updater.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('BASE_DIR', dirname(__DIR__));

require_once BASE_DIR . '/systems/lib/Updater.php';

use Systems\Lib\Updater;

$failures = 0;
$checks = 0;

function check(string $label, bool $ok): void
{
    global $failures, $checks;
    $checks++;
    if ($ok) {
        echo "  OK   {$label}\n";
        return;
    }
    $failures++;
    echo "  GAGAL {$label}\n";
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

function makeZip(string $file, array $entries): void
{
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Tidak bisa membuat zip uji: ' . $file);
    }
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
}

$work = sys_get_temp_dir() . '/mlite-updater-' . bin2hex(random_bytes(4));
$base = $work . '/app';
$pkg  = $work . '/pkg';

mkdir($pkg, 0777, true);

// Instalasi contoh: berkas yang harus dipertahankan.
$protected = [
    '.env' => 'DBDRIVER=sqlite',
    'config.php' => 'KONFIG_LAMA',
    'manifest.json' => '{"name":"lama"}',
    'systems/data/mlite.sdb' => 'DB_LAMA',
    'php/php.ini' => 'PHP_LAMA',
    'start.bat' => 'BAT_LAMA',
    'vendor/autoload.php' => 'VENDOR_LAMA',
    'plugins/lisensi/Site.php' => 'PLUGIN_PRODUKSI',
];
foreach ($protected as $relative => $content) {
    $path = $base . '/' . $relative;
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    file_put_contents($path, $content);
}
if (!is_dir($base . '/systems')) {
    mkdir($base . '/systems', 0777, true);
}
file_put_contents($base . '/systems/Main.php', 'MAIN_LAMA');

// Paket pembaruan.
makeZip($pkg . '/mlite-9.9.9.zip', [
    'mlite-9.9.9/systems/Main.php' => 'MAIN_BARU',
    'mlite-9.9.9/systems/data/mlite.sdb' => 'DB_PAKET',
    'mlite-9.9.9/plugins/baru/Info.php' => 'PLUGIN_BARU',
    'mlite-9.9.9/assets/app.css' => 'CSS_BARU',
    'mlite-9.9.9/themes/mlite/index.html' => 'TEMA_BARU',
    'mlite-9.9.9/index.php' => 'INDEX_BARU',
    'mlite-9.9.9/tools.php' => 'TOOLS_BARU',
    'mlite-9.9.9/.htaccess' => 'HTACCESS_BARU',
    'mlite-9.9.9/config.php' => 'KONFIG_PAKET',
    'mlite-9.9.9/vendor/autoload.php' => 'VENDOR_PAKET',
    'mlite-9.9.9/php/php.ini' => 'PHP_PAKET',
    'mlite-9.9.9/start.bat' => 'BAT_PAKET',
]);

echo "== Validasi zip ==\n";
$safe = new ZipArchive();
$safe->open($pkg . '/mlite-9.9.9.zip');
check('paket normal dianggap aman', Updater::zipIsSafe($safe));
$safe->close();

makeZip($pkg . '/jahat.zip', [
    '../evil.php' => '<?php echo 1;',
    'mlite-9.9.9/index.php' => 'X',
]);
$evil = new ZipArchive();
$evil->open($pkg . '/jahat.zip');
check('path ../ ditolak', !Updater::zipIsSafe($evil));
$evil->close();

makeZip($pkg . '/absolut.zip', [
    '/etc/passwd' => 'X',
]);
$abs = new ZipArchive();
$abs->open($pkg . '/absolut.zip');
check('path absolut ditolak', !Updater::zipIsSafe($abs));
$abs->close();

echo "== Ekstrak ==\n";
$extractDir = $work . '/extract';
check('ekstrak paket normal berhasil', Updater::extract($pkg . '/mlite-9.9.9.zip', $extractDir));
check('ekstrak paket jahat ditolak', !Updater::extract($pkg . '/jahat.zip', $work . '/extract-jahat'));
check('tidak ada berkas keluar dari tujuan', !is_file($work . '/evil.php'));

echo "== Deteksi root ==\n";
$foundRoot = Updater::findRoot($extractDir);
check(
    'root berprefiks mlite-<tag> terdeteksi',
    $foundRoot !== null && basename(str_replace('\\', '/', $foundRoot)) === 'mlite-9.9.9'
);

echo "== Penyalinan ==\n";
$root = Updater::findRoot($extractDir);
$copied = Updater::apply($root, $base);

check('sistem diperbarui', file_get_contents($base . '/systems/Main.php') === 'MAIN_BARU');
check('index.php diperbarui', file_get_contents($base . '/index.php') === 'INDEX_BARU');
check('tools.php diperbarui', file_get_contents($base . '/tools.php') === 'TOOLS_BARU');
check('plugin baru tersalin', is_file($base . '/plugins/baru/Info.php'));
check('aset tersalin', is_file($base . '/assets/app.css'));
check('tema tersalin', is_file($base . '/themes/mlite/index.html'));
check('daftar salin berisi berkas', in_array('index.php', $copied, true));

echo "== Berkas yang dilindungi ==\n";
foreach ($protected as $relative => $content) {
    check("{$relative} tidak berubah", file_get_contents($base . '/' . $relative) === $content);
}
check('systems/data/mlite.sdb tidak ditimpa paket', file_get_contents($base . '/systems/data/mlite.sdb') === 'DB_LAMA');

rrmdir($work);

echo "\n{$checks} pemeriksaan, {$failures} gagal\n";
exit($failures === 0 ? 0 : 1);
