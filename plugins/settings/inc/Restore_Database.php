<?php 
namespace Plugins\Settings\Inc;

/**
 * Define database parameters here
 */
define("BACKUP_DIR", BASE_DIR . '/backups'); // Comment this line to use same script's directory ('.')
define("CHARSET", 'utf8');
define("DISABLE_FOREIGN_KEY_CHECKS", true); // Set to true if you are having foreign key constraint fails

/**
 * The Restore_Database class
 */
class Restore_Database {
    /**
     * Host where the database is located
     */
    var $host;

    /**
     * Username used to connect to database
     */
    var $username;

    /**
     * Password used to connect to database
     */
    var $passwd;

    /**
     * Database to backup
     */
    var $dbName;

    /**
     * Database charset
     */
    var $charset;

    /**
     * Database connection
     */
    var $conn;

    /**
     * Disable foreign key checks
     */
    var $disableForeignKeyChecks;

    /**
     * Backup directory path
     */
    var $backupDir;

    /**
     * Backup file name
     */
    var $backupFile;

    /**
     * Constructor initializes database
     */
    function __construct($host, $username, $passwd, $dbName, $charset = 'utf8') {
        $this->host                    = $host;
        $this->username                = $username;
        $this->passwd                  = $passwd;
        $this->dbName                  = $dbName;
        $this->charset                 = $charset;
        $this->disableForeignKeyChecks = defined('DISABLE_FOREIGN_KEY_CHECKS') ? DISABLE_FOREIGN_KEY_CHECKS : true;
        $this->conn                    = $this->initializeDatabase();
        $this->backupDir               = defined('BACKUP_DIR') ? BACKUP_DIR : '.';
        $this->backupFile              = defined('BACKUP_FILE') ? BACKUP_FILE : null;
    }

    /**
     * Destructor re-enables foreign key checks
     */
    function __destructor() {
        /**
         * Re-enable foreign key checks 
         */
        if ($this->disableForeignKeyChecks === true) {
            mysqli_query($this->conn, 'SET foreign_key_checks = 1');
        }
    }

    protected function initializeDatabase() {
        if (DBDRIVER == 'sqlite') {
            return new \PDO("sqlite:" . $this->dbName);
        }

        try {
            $conn = mysqli_connect($this->host, $this->username, $this->passwd, $this->dbName);
            if (mysqli_connect_errno()) {
                throw new \Exception('ERROR connecting database: ' . mysqli_connect_error());
                die();
            }
            if (!mysqli_set_charset($conn, $this->charset)) {
                mysqli_query($conn, 'SET NAMES '.$this->charset);
            }

            /**
             * Disable foreign key checks 
             */
            if ($this->disableForeignKeyChecks === true) {
                mysqli_query($conn, 'SET foreign_key_checks = 0');
            }

        } catch (\Exception $e) {
            print_r($e->getMessage());
            die();
        }

        return $conn;
    }

    /**
     * Backup the whole database or just some tables
     * Use '*' for whole database or 'table1 table2 table3...'
     * @param string $tables
     */
    public function restoreDb() {
        if (DBDRIVER == 'sqlite') {
            return $this->restoreDbSqlite();
        }

        try {
            $sql = '';
            $multiLineComment = false;

            $backupDir = $this->backupDir;
            $backupFile = $this->backupFile;

            /**
             * Gunzip file if gzipped
             */
            $backupFileIsGzipped = substr($backupFile, -3, 3) == '.gz' ? true : false;
            if ($backupFileIsGzipped) {
                if (!$backupFile = $this->gunzipBackupFile()) {
                    throw new \Exception("ERROR: couldn't gunzip backup file " . $backupDir . '/' . $backupFile);
                }
            }

            /**
            * Read backup file line by line
            */
            $handle = fopen($backupDir . '/' . $backupFile, "r");
            if ($handle) {
                $result = mysqli_query($this->conn, 'DROP DATABASE '.$this->dbName);
                while (($line = fgets($handle)) !== false) {
                    $line = ltrim(rtrim($line));
                    if (strlen($line) > 1) { // avoid blank lines
                        $lineIsComment = false;
                        if (preg_match('/^\/\*/', $line)) {
                            $multiLineComment = true;
                            $lineIsComment = true;
                        }
                        if ($multiLineComment or preg_match('/^\/\//', $line)) {
                            $lineIsComment = true;
                        }
                        if (!$lineIsComment) {
                            $sql .= $line;
                            if (preg_match('/;$/', $line)) {
                                // execute query
                                if(mysqli_query($this->conn, $sql)) {
                                    if (preg_match('/^CREATE TABLE `([^`]+)`/i', $sql, $tableName)) {
                                        $this->obfPrint("Table succesfully created: `" . $tableName[1] . "`");
                                    }
                                    $sql = '';
                                } else {
                                    throw new \Exception("ERROR: SQL execution error: " . mysqli_error($this->conn));
                                }
                            }
                        } else if (preg_match('/\*\/$/', $line)) {
                            $multiLineComment = false;
                        }
                    }
                }
                fclose($handle);
            } else {
                throw new \Exception("ERROR: couldn't open backup file " . $backupDir . '/' . $backupFile);
            } 
        } catch (\Exception $e) {
            print_r($e->getMessage());
            return false;
        }

        if ($backupFileIsGzipped) {
            unlink($backupDir . '/' . $backupFile);
        }

        return true;
    }

    protected function restoreDbSqlite() {
        $backupFileIsGzipped = false;
        try {
            // Force close existing connection to release locks
            $this->conn = null;

            $backupDir = $this->backupDir;
            $backupFile = $this->backupFile;

            // Gunzip file if gzipped
            $backupFileIsGzipped = substr($backupFile, -3, 3) == '.gz' ? true : false;
            if ($backupFileIsGzipped) {
                if (!$backupFile = $this->gunzipBackupFile()) {
                    throw new \Exception("ERROR: couldn't gunzip backup file " . $backupDir . '/' . $backupFile);
                }
            }

            $sourceSql = $backupDir . '/' . $backupFile;
            if (!is_readable($sourceSql)) {
                throw new \Exception("ERROR: couldn't open backup file " . $sourceSql);
            }

            $pdo = new \PDO("sqlite:" . $this->dbName);
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->exec("PRAGMA busy_timeout = 15000");
            $pdo->exec("PRAGMA foreign_keys = OFF");

            // Drop all tables first for a clean restore
            $tablesQuery = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            $tables = $tablesQuery->fetchAll(\PDO::FETCH_COLUMN);

            $pdo->beginTransaction();
            foreach ($tables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `" . str_replace('`', '``', $table) . "`");
            }
            $pdo->commit();

            // Execute the dump statement by statement
            $handle = fopen($sourceSql, "r");
            if (!$handle) {
                throw new \Exception("ERROR: couldn't open backup file " . $sourceSql);
            }

            $sql = '';
            $multiLineComment = false;

            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $lineIsComment = false;
                if (preg_match('/^\/\*/', $line)) {
                    $multiLineComment = true;
                    $lineIsComment = true;
                }
                if ($multiLineComment or preg_match('/^\/\//', $line) or preg_match('/^--/', $line)) {
                    $lineIsComment = true;
                }
                if ($lineIsComment) {
                    if ($multiLineComment && preg_match('/\*\/$/', $line)) {
                        $multiLineComment = false;
                    }
                    continue;
                }

                $sql .= $line . "\n";
                if (preg_match('/;\s*$/', $line)) {
                    $statement = trim($sql);
                    $sql = '';
                    if ($statement === '' || strtoupper($statement) === 'COMMIT;') {
                        // The dump wraps its own transaction; ignore COMMIT from dump
                        // because statements run in autocommit mode here.
                        if (strtoupper($statement) === 'COMMIT;' && $pdo->inTransaction()) {
                            $pdo->commit();
                        }
                        continue;
                    }
                    try {
                        if (strtoupper($statement) === 'BEGIN TRANSACTION;' || strtoupper($statement) === 'BEGIN;') {
                            if (!$pdo->inTransaction()) {
                                $pdo->beginTransaction();
                            }
                        } else {
                            $pdo->exec($statement);
                        }
                        if (preg_match('/^CREATE TABLE `?([^`\s(]+)`?/i', $statement, $tableName)) {
                            $this->obfPrint("Table successfully restored: `" . $tableName[1] . "`");
                        }
                    } catch (\PDOException $e) {
                        throw new \Exception("ERROR: SQL execution error: " . $e->getMessage());
                    }
                }
            }
            fclose($handle);

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            $pdo = null;

        } catch (\Exception $e) {
            if (!empty($handle) && is_resource($handle)) {
                fclose($handle);
            }
            print_r($e->getMessage());
            if ($backupFileIsGzipped && !empty($backupFile) && file_exists($this->backupDir . '/' . $backupFile)) {
                @unlink($this->backupDir . '/' . $backupFile);
            }
            return false;
        }

        // Cleanup temp gunzipped file
        if ($backupFileIsGzipped && !empty($backupFile) && file_exists($this->backupDir . '/' . $backupFile)) {
            @unlink($this->backupDir . '/' . $backupFile);
        }

        return true;
    }

    /*
     * Gunzip backup file
     *
     * @return string New filename (without .gz appended and without backup directory) if success, or false if operation fails
     */
    protected function gunzipBackupFile() {
        // Raising this value may increase performance
        $bufferSize = 4096; // read 4kb at a time
        $error = false;

        $source = $this->backupDir . '/' . $this->backupFile;
        $dest = $this->backupDir . '/' . date("Ymd_His", time()) . '_' . substr($this->backupFile, 0, -3);

        $this->obfPrint('Gunzipping backup file ' . $source . '... ', 1, 1);

        // Remove $dest file if exists
        if (file_exists($dest)) {
            if (!unlink($dest)) {
                return false;
            }
        }
        
        // Open gzipped and destination files in binary mode
        if (!$srcFile = gzopen($this->backupDir . '/' . $this->backupFile, 'rb')) {
            return false;
        }
        if (!$dstFile = fopen($dest, 'wb')) {
            return false;
        }

        while (!gzeof($srcFile)) {
            // Read buffer-size bytes
            // Both fwrite and gzread are binary-safe
            if(!fwrite($dstFile, gzread($srcFile, $bufferSize))) {
                return false;
            }
        }

        fclose($dstFile);
        gzclose($srcFile);

        // Return backup filename excluding backup directory
        return str_replace($this->backupDir . '/', '', $dest);
    }

    /**
     * Prints message forcing output buffer flush
     *
     */
    public function obfPrint ($msg = '', $lineBreaksBefore = 0, $lineBreaksAfter = 1) {
        if (!$msg) {
            return false;
        }

        $msg = date("Y-m-d H:i:s") . ' - ' . $msg;
        $output = '';

        if (php_sapi_name() != "cli") {
            $lineBreak = "<br />";
        } else {
            $lineBreak = "\n";
        }

        if ($lineBreaksBefore > 0) {
            for ($i = 1; $i <= $lineBreaksBefore; $i++) {
                $output .= $lineBreak;
            }                
        }

        $output .= $msg;

        if ($lineBreaksAfter > 0) {
            for ($i = 1; $i <= $lineBreaksAfter; $i++) {
                $output .= $lineBreak;
            }                
        }

        if (php_sapi_name() == "cli") {
            $output .= "\n";
        }

        echo $output;

        if (php_sapi_name() != "cli") {
            ob_flush();
        }

        flush();
    }
}
