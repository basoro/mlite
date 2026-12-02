<?php
/**
 * Bangun systems/data/mlite.sdb dari mlite_db.sql.
 *
 * Usage: php tools/build-sqlite.php [mlite_db.sql] [systems/data/mlite.sdb]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('BASE_DIR', dirname(__DIR__));

require_once BASE_DIR . '/systems/lib/SqliteImporter.php';

$sqlFile = $argv[1] ?? BASE_DIR . '/mlite_db.sql';
$dbFile  = $argv[2] ?? BASE_DIR . '/systems/data/mlite.sdb';

if (!is_file($sqlFile)) {
    fwrite(STDERR, "Berkas SQL tidak ditemukan: {$sqlFile}\n");
    exit(1);
}

try {
    $importer = new Systems\Lib\SqliteImporter();
    $result = $importer->import($sqlFile, $dbFile);
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal membuat SQLite: ' . $e->getMessage() . "\n");
    exit(1);
}

printf(
    "SQLite dibuat: %s (%d tabel, %d INSERT, %d gagal, %s)\n",
    $dbFile,
    $result['tables'],
    $result['rows'],
    $result['failed'],
    number_format(filesize($dbFile)) . ' byte'
);

foreach (array_slice($importer->errors, 0, 10) as $error) {
    fwrite(STDERR, "  ! {$error}\n");
}

if ($result['tables'] < 1) {
    fwrite(STDERR, "Tidak ada tabel yang terbentuk.\n");
    exit(1);
}

exit(0);
