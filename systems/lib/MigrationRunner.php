<?php

namespace Systems\Lib;

/**
 * Penerap file migrasi modul (gaya MySQL) pada MySQL maupun SQLite.
 *
 * File migrasi modul dibuat dengan dialek MySQL (ENUM, ENGINE, KEY, ADD COLUMN
 * IF NOT EXISTS, FROM DUAL). Kelas ini menerjemahkannya saat driver SQLite
 * dipakai sehingga aktivasi modul dan proses upgrade bekerja di kedua driver.
 * Seluruh langkah idempoten: CREATE TABLE IF NOT EXISTS, kolom dicek sebelum
 * ALTER, indeks dan data yang sudah ada dilewati.
 */
class MigrationRunner
{
/**
 * Cek keberadaan kolom pada tabel (dipakai migrasi modul agar ALTER idempoten).
 */
public static function column_exists($pdo, $table, $column, $isSqlite)
{
    try {
        if ($isSqlite) {
            foreach ($pdo->query("PRAGMA table_info(`$table`)")->fetchAll(\PDO::FETCH_ASSOC) as $col) {
                if (isset($col['name']) && strcasecmp($col['name'], $column) === 0) {
                    return true;
                }
            }
        } else {
            foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC) as $col) {
                $name = $col['Field'] ?? ($col['field'] ?? '');
                if (strcasecmp($name, $column) === 0) {
                    return true;
                }
            }
        }
    } catch (\Throwable $e) {
        // Tabel belum ada / tidak terbaca: biarkan ALTER gagal dan diabaikan.
        return true;
    }

    return false;
}

/**
 * Daftar nama kolom tabel pada driver yang sedang dipakai.
 * SQLite memakai PRAGMA table_info, MySQL memakai SHOW COLUMNS.
 */
public static function columns($pdo, $table)
{
    try {
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $rows = $pdo->query("PRAGMA table_info(`$table`)")->fetchAll(\PDO::FETCH_ASSOC);

            return array_map(function ($col) {
                return $col['name'];
            }, $rows);
        }

        return $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(\PDO::FETCH_COLUMN);
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Daftar nama tabel pada driver yang sedang dipakai.
 */
public static function tables($pdo)
{
    try {
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        }

        return $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Cek keberadaan tabel pada driver yang sedang dipakai.
 */
public static function table_exists($pdo, $table)
{
    try {
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
            $stmt->execute([$table]);

            return (bool) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Ganti tipe enum(...)/set(...) menjadi TEXT. Tanda kurung di dalam nilai enum
 * (mis. 'Pasien Dewasa (18-65 tahun)') membuat regex biasa salah potong.
 */
public static function replace_enum_type($def)
{
    foreach (['enum', 'set'] as $type) {
        if (!preg_match('/\b' . $type . '\s*\(/i', $def, $m, PREG_OFFSET_CAPTURE)) {
            continue;
        }
        $start = $m[0][1];
        $open = strpos($def, '(', $start);
        if ($open === false) {
            continue;
        }
        $depth = 0;
        $end = null;
        $length = strlen($def);
        for ($i = $open; $i < $length; $i++) {
            $char = $def[$i];
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    $end = $i;
                    break;
                }
            }
        }
        if ($end === null) {
            continue;
        }
        $def = substr($def, 0, $start) . 'TEXT' . substr($def, $end + 1);
    }

    return $def;
}

/**
 * Konversi definisi kolom MySQL menjadi definisi kolom SQLite.
 */
public static function sqlite_column($def)
{
    $def = preg_replace('/\s+CHARACTER\s+SET\s+\w+/i', '', $def);
    $def = preg_replace('/\s+COLLATE\s+\w+/i', '', $def);
    $def = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP(\(\))?/i', '', $def);
    $def = self::replace_enum_type($def);
    $def = preg_replace('/\b(?:long|medium|tiny)?text\b/i', 'TEXT', $def);
    $def = preg_replace('/\b(?:var)?char\s*\(\s*\d+\s*\)/i', 'TEXT', $def);
    $def = preg_replace('/\b(?:datetime|timestamp)\b/i', 'TEXT', $def);
    $def = preg_replace('/\b(?:date|time)\b/i', 'TEXT', $def);
    $def = preg_replace('/\b(?:tinyint|smallint|mediumint|bigint|int|integer)\b(?:\s*\(\s*\d+\s*\))?/i', 'INTEGER', $def);
    $def = preg_replace('/\b(?:double|float|decimal|numeric)\b(?:\s*\([^)]*\))?/i', 'REAL', $def);
    $def = preg_replace('/\b(?:long|medium|tiny)?blob\b/i', 'BLOB', $def);
    $def = str_ireplace(['UNSIGNED', 'ZEROFILL', 'AUTO_INCREMENT'], '', $def);
    $def = preg_replace('/\b(?:CURRENT_TIMESTAMP|NOW|LOCALTIME|LOCALTIMESTAMP)\s*\(\s*\)/i', 'CURRENT_TIMESTAMP', $def);
    $def = preg_replace('/\s+/', ' ', $def);

    return trim($def);
}

/**
 * Jalankan satu statement CREATE TABLE dari file migrasi modul.
 */
public static function create_table($pdo, $statement, $isSqlite)
{
    if (!$isSqlite) {
        try {
            $pdo->exec($statement);
        } catch (\Throwable $e) {
            if (stripos($e->getMessage(), 'Row size too large') === false) {
                throw $e;
            }
            // Formulir RME punya ratusan kolom TEXT; MySQL 5.7 menolak ukuran
            // baris maksimum saat innodb_strict_mode aktif, padahal database
            // pengembangan dibuat dengan mode longgar. Ulangi sekali dengan
            // mode longgar lalu kembalikan nilai sesi semula.
            $strictAwal = null;
            try {
                $strictAwal = $pdo->query('SELECT @@SESSION.innodb_strict_mode')->fetchColumn();
                $pdo->exec('SET SESSION innodb_strict_mode = 0');
                $pdo->exec($statement);
            } finally {
                if ($strictAwal !== null && $strictAwal !== false) {
                    try {
                        $pdo->exec('SET SESSION innodb_strict_mode = ' . (int) $strictAwal);
                    } catch (\Throwable $e2) {
                    }
                }
            }
        }
        return;
    }

    if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?/i', $statement, $tableMatch)) {
        return;
    }
    $table = $tableMatch[1];

    if (!preg_match('/\((.*)\)[^()]*$/s', $statement, $bodyMatch)) {
        return;
    }
    $body = $bodyMatch[1];

    $pkColumn = null;
    if (preg_match('/PRIMARY\s+KEY\s*\(\s*`?(\w+)`?\s*\)/i', $body, $pkMatch)) {
        $pkColumn = $pkMatch[1];
    }

    $columns = [];
    $constraints = [];
    $indexes = [];

    foreach (explode("\n", $body) as $line) {
        $line = trim($line);
        if ($line === '' || $line === ')') {
            continue;
        }
        if (substr($line, -1) === ',') {
            $line = rtrim(substr($line, 0, -1));
        }

        if (preg_match('/^((?:UNIQUE\s+)?KEY)\s+`?(\w+)`?\s*\((.*)\)/i', $line, $keyMatch)) {
            $isUnique = stripos($line, 'UNIQUE') === 0;
            $cols = str_replace('`', '', preg_replace('/\(\s*\d+\s*\)/', '', $keyMatch[3]));
            $cols = preg_replace('/\s+/', ' ', trim($cols));
            $indexes[] = 'CREATE ' . ($isUnique ? 'UNIQUE ' : '') . 'INDEX IF NOT EXISTS `idx_' . $table . '_' . $keyMatch[2] . '` ON `' . $table . '` (' . $cols . ')';
            continue;
        }

        if (stripos($line, 'PRIMARY KEY') === 0) {
            if ($pkColumn === null) {
                $constraints[] = preg_replace('/\s+USING\s+\w+/i', '', $line);
            }
            continue;
        }

        if (preg_match('/^(CONSTRAINT|FOREIGN\s+KEY|INDEX|FULLTEXT|CHECK)\b/i', $line)) {
            continue;
        }

        if (!preg_match('/^`?(\w+)`?\s+(.*)$/s', $line, $colMatch)) {
            continue;
        }

        $colName = $colMatch[1];
        $colDef = trim($colMatch[2]);

        if (stripos($colDef, 'AUTO_INCREMENT') !== false && ($pkColumn === null || strcasecmp($pkColumn, $colName) === 0)) {
            $columns[] = '`' . $colName . '` INTEGER PRIMARY KEY AUTOINCREMENT';
            continue;
        }

        $colDef = self::sqlite_column($colDef);

        if ($pkColumn !== null && strcasecmp($pkColumn, $colName) === 0 && stripos($colDef, 'PRIMARY KEY') === false) {
            $colDef .= ' PRIMARY KEY';
        }

        $columns[] = '`' . $colName . '` ' . $colDef;
    }

    $createSql = 'CREATE TABLE IF NOT EXISTS `' . $table . "` (\n  " . implode(",\n  ", array_merge($columns, $constraints)) . "\n)";
    $pdo->exec($createSql);

    foreach ($indexes as $indexSql) {
        try {
            $pdo->exec($indexSql);
        } catch (\Throwable $e) {
            // Indeks sudah ada.
        }
    }
}

/**
 * Terapkan ALTER TABLE ... ADD COLUMN dari file migrasi modul. Kolom yang sudah
 * ada dilewati sehingga aman diulang, dan sintaks IF NOT EXISTS (khusus MariaDB)
 * tidak diperlukan.
 */
public static function alter_table($pdo, $statement, $isSqlite)
{
    if (!preg_match('/ALTER\s+TABLE\s+`?(\w+)`?\s*(.*)$/is', $statement, $tableMatch)) {
        return;
    }
    $table = $tableMatch[1];
    $body = trim($tableMatch[2]);

    foreach (preg_split('/,\s*(?=ADD\s+COLUMN)/i', $body) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        if (!preg_match('/^ADD\s+COLUMN\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s+(.*)$/is', $part, $colMatch)) {
            continue;
        }

        $colName = $colMatch[1];
        $colDef = trim(rtrim(trim($colMatch[2]), ','));
        $colDef = preg_replace('/\s+AFTER\s+`?\w+`?/i', '', $colDef);

        if (self::column_exists($pdo, $table, $colName, $isSqlite)) {
            continue;
        }

        $sqlDef = $isSqlite ? self::sqlite_column($colDef) : $colDef;
        $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $colName . '` ' . $sqlDef);
    }
}

/**
 * Jalankan file migrasi modul (gaya MySQL) pada MySQL maupun SQLite.
 * Semua langkah idempoten; galat karena objek sudah ada diabaikan.
 */
public static function run($pdo, $file, $isSqlite = null)
{
        if ($isSqlite === null) {
            $isSqlite = defined('DBDRIVER') && DBDRIVER == 'sqlite';
        }

    $sql = (string) file_get_contents($file);
    $sql = str_replace(["\r\n", "\r"], "\n", $sql);
    $sql = preg_replace('/^[ \t]*--.*$/m', '', $sql);
    $sql = preg_replace('/^[ \t]*\/\*.*\*\/[ \t]*$/m', '', $sql);

    foreach (preg_split('/;\s*\n/', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '' || preg_match('/^SET\b/i', $statement)) {
            continue;
        }

        try {
            if (preg_match('/^CREATE\s+TABLE/i', $statement)) {
                self::create_table($pdo, $statement, $isSqlite);
            } elseif (preg_match('/^ALTER\s+TABLE/i', $statement)) {
                self::alter_table($pdo, $statement, $isSqlite);
            } elseif (preg_match('/^CREATE\s+(?:OR\s+REPLACE\s+)?VIEW/i', $statement)) {
                if ($isSqlite) {
                    preg_match('/VIEW\s+`?(\w+)`?/i', $statement, $viewMatch);
                    if (!empty($viewMatch[1])) {
                        $pdo->exec('DROP VIEW IF EXISTS `' . $viewMatch[1] . '`');
                    }
                    $statement = preg_replace('/CREATE\s+OR\s+REPLACE\s+VIEW/i', 'CREATE VIEW', $statement, 1);
                }
                $pdo->exec($statement);
            } else {
                if ($isSqlite) {
                    $statement = preg_replace('/\s+FROM\s+DUAL/i', '', $statement);
                }
                $pdo->exec($statement);
            }
        } catch (\Throwable $e) {
            // CREATE OR REPLACE VIEW di SQLite lama, tabel/kunci yang sudah ada, dsb.
        }
    }
}
}
