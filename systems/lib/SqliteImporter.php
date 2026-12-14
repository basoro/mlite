<?php

namespace Systems\Lib;

use PDO;
use PDOException;

/**
 * Mengubah dump MySQL `mlite_db.sql` menjadi basis data SQLite.
 *
 * Dipakai oleh install.php (instalasi web) dan tools/build-sqlite.php
 * (pembuatan paket portable), supaya keduanya menghasilkan skema yang sama.
 */
class SqliteImporter
{
    /** @var string[] Pesan kegagalan statement terakhir, untuk diagnosis build. */
    public array $errors = [];

    /**
     * @return array{tables:int,rows:int,failed:int}
     */
    public function import(string $sqlFile, string $dbFile): array
    {
        if (!is_file($sqlFile)) {
            throw new \RuntimeException("Berkas SQL tidak ditemukan: {$sqlFile}");
        }

        $outputDir = dirname($dbFile);
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }
        @chmod($outputDir, 0777);

        if (is_file($dbFile)) {
            unlink($dbFile);
        }

        $this->errors = [];

        $pdo = new PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        @chmod($dbFile, 0666);

        $this->tryExec($pdo, 'PRAGMA synchronous = OFF');
        $this->tryExec($pdo, 'PRAGMA journal_mode = MEMORY');
        $this->tryExec($pdo, 'PRAGMA strict = OFF');

        $sqlContent = (string) file_get_contents($sqlFile);

        $sqlContent = preg_replace('/^--.*$/m', '', $sqlContent);
        $sqlContent = preg_replace('/^\/\*.*\*\/$/m', '', $sqlContent);
        $sqlContent = preg_replace('/^SET .*$/m', '', $sqlContent);

        $statements = preg_split('/;\s*\n/', $sqlContent) ?: [];

        $tables = 0;
        $rows = 0;
        $failed = 0;

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }

            if (stripos($statement, 'CREATE TABLE') === 0) {
                if ($this->processCreateTable($pdo, $statement)) {
                    $tables++;
                } else {
                    $failed++;
                }
            } elseif (stripos($statement, 'INSERT INTO') === 0) {
                if ($this->processInsert($pdo, $statement)) {
                    $rows++;
                } else {
                    $failed++;
                }
            }
        }

        return ['tables' => $tables, 'rows' => $rows, 'failed' => $failed];
    }

    private function tryExec(PDO $pdo, string $sql): void
    {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // PRAGMA opsional; abaikan bila tidak dikenal versi SQLite ini.
        }
    }

    private function processCreateTable(PDO $pdo, string $sql): bool
    {
        if (!preg_match('/CREATE TABLE `?(\w+)`?/i', $sql, $matches)) {
            return false;
        }
        $tableName = $matches[1];

        if (!preg_match('/\((.*)\)[^\)]*$/s', $sql, $matches)) {
            return false;
        }
        $body = $matches[1];

        $pkColumn = null;
        if (preg_match('/PRIMARY KEY\s*\(`?([^`\)]+)`?\)/', $body, $matches)) {
            $pkColumn = $matches[1];
            if (strpos($pkColumn, ',') !== false) {
                $pkColumn = null;
            }
        }

        $lines = explode("\n", $body);
        $columnDefs = [];
        $constraints = [];
        $indexes = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line === ')') {
                continue;
            }
            if (substr($line, -1) === ',') {
                $line = substr($line, 0, -1);
            }

            if (preg_match('/^(?:UNIQUE )?KEY `?(\w+)`?\s*\((.*)\)/i', $line, $m)) {
                $isUnique = (stripos($line, 'UNIQUE') === 0);
                $indexName = $m[1];
                $cols = str_replace('`', '', $m[2]);
                $cols = preg_replace('/\(\d+\)/', '', $cols);
                $indexes[] = 'CREATE ' . ($isUnique ? 'UNIQUE ' : '') . "INDEX IF NOT EXISTS `idx_{$tableName}_{$indexName}` ON `$tableName` ($cols)";
                continue;
            }

            if (stripos($line, 'PRIMARY KEY') === 0) {
                if (!$pkColumn) {
                    $line = preg_replace('/\s+USING\s+\w+/i', '', $line);
                    $constraints[] = $line;
                }
                continue;
            }

            if (stripos($line, 'CONSTRAINT') === 0) {
                $line = preg_replace('/CONSTRAINT `\w+`/', '', $line);
                $line = preg_replace('/ON UPDATE CURRENT_TIMESTAMP\s*(?:\(\s*\))?/i', '', $line);
                $constraints[] = $line;
                continue;
            }

            if (preg_match('/^`?(\w+)`?\s+(.*)$/', $line, $m)) {
                $colName = $m[1];
                $def = $m[2];

                // Urutan pola penting: tipe terpanjang lebih dulu (longtext sebelum
                // text, datetime sebelum date/time) dan memakai batas kata, agar
                // DEFAULT CURRENT_TIMESTAMP tidak ikut terpotong.
                $def = preg_replace('/\b(?:longtext|mediumtext|tinytext|text)\b/i', 'TEXT', $def);
                $def = preg_replace('/\b(?:var)?char\s*\(\s*\d+\s*\)/i', 'TEXT', $def);
                // Nilai enum bisa mengandung tanda kurung, mis. 'Pasien Dewasa (18-65 tahun)'.
                $def = preg_replace_callback('/\b(?:enum|set)\s*\((?:[^()]|\([^()]*\))*\)/i', function () {
                    return 'TEXT';
                }, $def);
                $def = preg_replace('/\b(?:datetime|timestamp)\b/i', 'TEXT', $def);
                $def = preg_replace('/\b(?:date|time)\b/i', 'TEXT', $def);
                $def = preg_replace('/\b(?:tinyint|smallint|mediumint|bigint|int|integer)\b(?:\s*\(\s*\d+\s*\))?/i', 'INTEGER', $def);
                $def = preg_replace('/\b(?:double|float|decimal|numeric)\b(?:\s*\([^)]*\))?/i', 'REAL', $def);
                $def = preg_replace('/\b(?:longblob|mediumblob|tinyblob|blob)\b/i', 'BLOB', $def);
                $def = preg_replace('/\b(?:bool|boolean)\b/i', 'INTEGER', $def);

                if (stripos($def, 'AUTO_INCREMENT') !== false) {
                    $def = str_ireplace('AUTO_INCREMENT', '', $def);
                    if ($colName === $pkColumn) {
                        $def = preg_replace('/(int|integer)\s+(not\s+null)?/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $def);
                    }
                }

                $def = str_ireplace('UNSIGNED', '', $def);
                $def = str_ireplace('ZEROFILL', '', $def);
                $def = preg_replace('/ON\s+UPDATE\s+CURRENT_TIMESTAMP\s*(?:\(\s*\))?/i', '', $def);
                // MySQL 8 menulis DEFAULT current_timestamp(); SQLite hanya menerima
                // kata kunci tanpa tanda kurung.
                $def = preg_replace('/\b(?:current_timestamp|now)\s*\(\s*\)/i', 'CURRENT_TIMESTAMP', $def);
                $def = str_ireplace('CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP', $def);

                if ($colName === $pkColumn && stripos($def, 'PRIMARY KEY') === false) {
                    $def .= ' PRIMARY KEY';
                }

                $columnDefs[] = "`$colName` $def";
            }
        }

        $createSql = "CREATE TABLE `$tableName` (\n" . implode(",\n", array_merge($columnDefs, $constraints)) . "\n)";

        try {
            $pdo->exec($createSql);
        } catch (PDOException $e) {
            $this->errors[] = 'CREATE ' . $tableName . ': ' . $e->getMessage();
            return false;
        }

        foreach ($indexes as $idxSql) {
            try {
                $pdo->exec($idxSql);
            } catch (PDOException $e) {
                // Indeks opsional; tabel tetap dipakai walau indeks gagal.
            }
        }

        return true;
    }

    private function processInsert(PDO $pdo, string $sql): bool
    {
        // Dump lama memakai string berkutip ganda (gaya MySQL), sedangkan
        // sebagian dump baru sudah memakai kutip tunggal yang valid di SQLite.
        // Kutip tunggal hanya digandakan bila statement memang memakai kutip
        // ganda, agar nilai seperti '1101' tidak berubah menjadi ''1101''.
        if (strpos($sql, '"') !== false) {
            $sql = str_replace('\\"', '##DQ##', $sql);
            $sql = str_replace("'", "''", $sql);
            $sql = str_replace('"', "'", $sql);
            $sql = str_replace('##DQ##', '"', $sql);
        }
        $sql = str_replace('\\\\', '\\', $sql);

        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            $this->errors[] = 'INSERT: ' . $e->getMessage() . ' [' . substr($sql, 0, 100) . ']';
            return false;
        }

        return true;
    }
}
