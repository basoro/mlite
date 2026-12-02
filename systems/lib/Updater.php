<?php

namespace Systems\Lib;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Logika paket pembaruan yang dipakai plugins/settings/Admin.php.
 *
 * Dipisahkan dari controller agar bisa diuji tanpa panel admin:
 * validasi isi zip, deteksi folder root, dan penyalinan yang tidak menyentuh
 * berkas konfigurasi/data pengguna.
 */
class Updater
{
    /** Direktori yang boleh ditimpa saat pembaruan. */
    public const COPY_DIRS = ['systems', 'plugins', 'assets', 'themes'];

    /** Berkas root yang ikut diperbarui (bila ada di paket). */
    public const COPY_FILES = [
        'index.php',
        'tools.php',
        'workerman.php',
        '.htaccess',
        'robot.txt',
        'service-worker.js',
        'favicon.png',
    ];

    /**
     * Tolak entri yang bisa menulis di luar direktori tujuan atau berupa symlink.
     */
    public static function zipIsSafe(ZipArchive $zip): bool
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || $name === '' || strpos($name, "\0") !== false) {
                return false;
            }

            $normalized = str_replace('\\', '/', $name);
            if ($normalized === '' || $normalized[0] === '/') {
                return false;
            }
            if (preg_match('#^[A-Za-z]:#', $normalized)) {
                return false;
            }
            foreach (explode('/', $normalized) as $part) {
                if ($part === '..') {
                    return false;
                }
            }

            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)) {
                $mode = ($attributes >> 16) & 0xF000;
                if ($mode === 0xA000) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Ekstrak paket ke direktori kosong setelah validasi.
     */
    public static function extract(string $zipFile, string $destDir): bool
    {
        if (!is_file($zipFile) || filesize($zipFile) < 1) {
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            return false;
        }

        if (!self::zipIsSafe($zip)) {
            $zip->close();
            return false;
        }

        if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
            $zip->close();
            return false;
        }

        $ok = $zip->extractTo($destDir);
        $zip->close();

        return (bool) $ok;
    }

    /**
     * Temukan folder aplikasi di hasil ekstrak (mlite-<tag>/ atau langsung).
     */
    public static function findRoot(string $dir): ?string
    {
        $dir = rtrim(str_replace('\\', '/', $dir), '/');

        if (is_file($dir . '/systems/Main.php')) {
            return $dir;
        }

        $candidates = glob($dir . '/mlite-*', GLOB_ONLYDIR) ?: [];
        rsort($candidates);

        foreach ($candidates as $candidate) {
            if (is_file($candidate . '/systems/Main.php') || is_dir($candidate . '/systems')) {
                return str_replace('\\', '/', $candidate);
            }
        }

        return null;
    }

    /**
     * Salin berkas aplikasi dari paket ke instalasi, tanpa menyentuh data pengguna.
     *
     * @return string[] Daftar path relatif yang disalin.
     */
    public static function apply(string $root, string $base): array
    {
        $copied = [];

        foreach (self::COPY_DIRS as $dir) {
            $source = $root . '/' . $dir;
            if (!is_dir($source)) {
                continue;
            }

            // systems/data berisi database pengguna; jangan pernah ditimpa.
            $skipTop = ($dir === 'systems') ? ['data'] : [];
            foreach (self::listFiles($source, $skipTop) as $relative) {
                self::copyFile($source . '/' . $relative, $base . '/' . $dir . '/' . $relative);
                $copied[] = $dir . '/' . $relative;
            }
        }

        foreach (self::COPY_FILES as $file) {
            $source = $root . '/' . $file;
            if (!is_file($source)) {
                continue;
            }
            self::copyFile($source, $base . '/' . $file);
            $copied[] = $file;
        }

        return $copied;
    }

    /**
     * @param string[] $skipTop
     * @return string[]
     */
    private static function listFiles(string $dir, array $skipTop = []): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($dir) + 1));
            if ($relative === '') {
                continue;
            }

            $top = explode('/', $relative)[0];
            if (in_array($top, $skipTop, true)) {
                continue;
            }

            if ($item->isLink() || $item->isDir()) {
                continue;
            }

            $files[] = $relative;
        }

        return $files;
    }

    private static function copyFile(string $source, string $dest): void
    {
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        copy($source, $dest);
    }
}
