<?php

namespace Systems\Lib;

/**
 * Verifikasi dan pemasangan paket modul berbayar.
 *
 * Dipakai panel admin (Pengaturan -> Toko) dan dapat dipakai alat
 * CLI. Seluruh pemeriksaan dilakukan sebelum satu berkas pun ditulis:
 *
 *   1. sha256 ZIP
 *   2. sha256 manifest + tanda tangan manifest.sig
 *   3. slug/versi pada manifest
 *   4. daftar berkas: path aman, tidak ada entri di luar manifest, bukan symlink
 *   5. sha256 setiap berkas
 */
class ModulePackage
{
    const FORMAT = 'mlite-module/1';
    const MAX_TOTAL_BYTES = 52428800; // 50 MB
    const MAX_RATIO = 20;

    /**
     * @param string $zipPath      berkas ZIP yang sudah diunduh
     * @param array  $expected     ['slug','version','zip_sha256','manifest_sha256']
     * @param string $publicKey    kunci publik biner Ed25519
     *
     * @return array ['manifest' => array, 'files' => [path => isi berkas]]
     * @throws \RuntimeException
     */
    public static function verify($zipPath, array $expected, $publicKey)
    {
        if (!is_file($zipPath)) {
            throw new \RuntimeException('Berkas ZIP tidak ditemukan.');
        }

        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Ekstensi zip PHP tidak tersedia.');
        }

        $slug = isset($expected['slug']) ? (string) $expected['slug'] : '';
        $version = isset($expected['version']) ? (string) $expected['version'] : '';

        if ($slug === '' || $version === '') {
            throw new \RuntimeException('Slug/versi paket tidak lengkap.');
        }

        $zipSha = hash_file('sha256', $zipPath);
        $expectedZip = isset($expected['zip_sha256']) ? (string) $expected['zip_sha256'] : '';

        if ($expectedZip !== '' && !hash_equals($expectedZip, $zipSha)) {
            throw new \RuntimeException('sha256 ZIP tidak cocok dengan katalog.');
        }

        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('ZIP tidak dapat dibuka.');
        }

        try {
            $manifestBytes = $zip->getFromName('manifest.json');
            $manifestSigRaw = trim((string) $zip->getFromName('manifest.sig'));

            if ($manifestBytes === false || $manifestSigRaw === '') {
                throw new \RuntimeException('ZIP tidak memuat manifest.json / manifest.sig.');
            }

            $expectedManifest = isset($expected['manifest_sha256']) ? (string) $expected['manifest_sha256'] : '';

            if ($expectedManifest !== '' && !hash_equals($expectedManifest, hash('sha256', $manifestBytes))) {
                throw new \RuntimeException('sha256 manifest tidak cocok dengan respons aktivasi.');
            }

            $signature = base64_decode($manifestSigRaw, true);

            if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
                || !sodium_crypto_sign_verify_detached($signature, $manifestBytes, $publicKey)) {
                throw new \RuntimeException('Tanda tangan manifest tidak sah.');
            }

            $manifest = json_decode($manifestBytes, true);

            if (!is_array($manifest) || !isset($manifest['format'], $manifest['slug'], $manifest['version'], $manifest['files'])
                || (string) $manifest['format'] !== self::FORMAT) {
                throw new \RuntimeException('Format manifest tidak dikenali.');
            }

            if ((string) $manifest['slug'] !== $slug || (string) $manifest['version'] !== $version) {
                throw new \RuntimeException('Manifest bukan untuk ' . $slug . ' ' . $version . '.');
            }

            $files = [];
            $expectedFiles = [];
            // Paket tema memasang dirinya di themes/<slug>/; modul di
            // plugins/<slug>/.
            $root = self::payloadRoot($manifest);
            $prefix = $root . '/' . $slug . '/';

            foreach ((array) $manifest['files'] as $entry) {
                $path = isset($entry['path']) ? (string) $entry['path'] : '';
                $sha = isset($entry['sha256']) ? (string) $entry['sha256'] : '';

                if (strpos($path, $prefix) !== 0 || strpos($path, '..') !== false) {
                    throw new \RuntimeException('Manifest memuat path tidak aman: ' . $path);
                }

                if (!preg_match('/^[0-9a-f]{64}$/', $sha)) {
                    throw new \RuntimeException('Manifest memuat sha256 tidak valid: ' . $path);
                }

                $expectedFiles[$path] = $sha;
            }

            $totalBytes = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = isset($stat['name']) ? (string) $stat['name'] : '';

                if ($name === '' || substr($name, -1) === '/') {
                    continue;
                }

                if ($name === 'manifest.json' || $name === 'manifest.sig') {
                    continue;
                }

                if (!isset($expectedFiles[$name])) {
                    throw new \RuntimeException('ZIP memuat berkas di luar manifest: ' . $name);
                }

                if (method_exists($zip, 'getExternalAttributesIndex')) {
                    $opsys = 0;
                    $attributes = 0;
                    $flags = 0;

                    if ($zip->getExternalAttributesIndex($index, $opsys, $attributes, $flags)
                        && $opsys === \ZipArchive::OPSYS_UNIX
                        && (($attributes >> 16) & 0170000) === 0120000) {
                        throw new \RuntimeException('ZIP memuat symlink: ' . $name);
                    }
                }

                $content = $zip->getFromIndex($index);

                if ($content === false || !hash_equals($expectedFiles[$name], hash('sha256', $content))) {
                    throw new \RuntimeException('sha256 berkas tidak cocok: ' . $name);
                }

                $totalBytes += strlen($content);
                $files[$name] = $content;
            }

            foreach ($expectedFiles as $path => $sha) {
                if (!isset($files[$path])) {
                    throw new \RuntimeException('Berkas pada manifest tidak ada di ZIP: ' . $path);
                }
            }

            if ($totalBytes > self::MAX_TOTAL_BYTES) {
                throw new \RuntimeException('Isi ZIP melebihi batas 50 MB.');
            }

            $zipSize = filesize($zipPath);

            if ($totalBytes > 0 && $zipSize > 0 && ($totalBytes / $zipSize) > self::MAX_RATIO) {
                throw new \RuntimeException('Rasio kompresi ZIP mencurigakan.');
            }

            return ['manifest' => $manifest, 'files' => $files, 'root' => $root];
        } finally {
            $zip->close();
        }
    }

    /**
     * Root pemasangan yang diizinkan untuk sebuah manifest.
     */
    public static function payloadRoot(array $manifest)
    {
        $type = isset($manifest['type']) ? (string) $manifest['type'] : 'plugin';

        return in_array($type, ['theme', 'admin_theme'], true) ? 'themes' : 'plugins';
    }

    /**
     * Tulis berkas hasil verifikasi ke <base>/<slug>, dengan cadangan versi
     * lama bila ada.
     *
     * @param array  $files  [path => isi] dari verify()
     * @param string $slug
     * @param string $baseDir direktori plugins/ atau themes/ tujuan
     * @param string $root    'plugins' atau 'themes', sesuai prefix berkas
     *
     * @return array ['target' => string, 'backup' => string|null]
     * @throws \RuntimeException
     */
    public static function install(array $files, $slug, $baseDir, $root = 'plugins')
    {
        if (!preg_match('/^[a-z0-9_]{2,50}$/', (string) $slug)) {
            throw new \RuntimeException('Slug modul tidak valid.');
        }

        if (!in_array($root, ['plugins', 'themes'], true)) {
            throw new \RuntimeException('Jenis paket tidak dikenali.');
        }

        $pluginsDir = rtrim($baseDir, '/');

        if (!is_dir($pluginsDir) && !mkdir($pluginsDir, 0755, true) && !is_dir($pluginsDir)) {
            throw new \RuntimeException('Direktori tujuan tidak dapat dibuat.');
        }

        $staging = sys_get_temp_dir() . '/mlite-install-' . $slug . '-' . bin2hex(random_bytes(4));
        $prefix = $root . '/' . $slug . '/';
        $target = $pluginsDir . '/' . $slug;
        $backup = null;

        try {
            if (!mkdir($staging, 0700, true) && !is_dir($staging)) {
                throw new \RuntimeException('Tidak dapat membuat direktori staging.');
            }

            foreach ($files as $path => $content) {
                $relative = substr($path, strlen($prefix));

                if ($relative === '' || strpos($relative, '..') !== false) {
                    throw new \RuntimeException('Path berkas tidak aman: ' . $path);
                }

                $destination = $staging . '/' . $relative;
                $dir = dirname($destination);

                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new \RuntimeException('Tidak dapat membuat direktori ' . $dir);
                }

                if (file_put_contents($destination, $content) === false) {
                    throw new \RuntimeException('Gagal menulis ' . $relative);
                }

                chmod($destination, 0644);
            }

            if (is_dir($target)) {
                $backupDir = $pluginsDir . '/.backup';

                if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
                    throw new \RuntimeException('Tidak dapat membuat direktori cadangan.');
                }

                $backup = $backupDir . '/' . $slug . '-' . date('Ymd-His');

                if (!rename($target, $backup)) {
                    $backup = null;
                    throw new \RuntimeException('Gagal mencadangkan versi lama.');
                }
            }

            if (!rename($staging, $target)) {
                if ($backup !== null) {
                    @rename($backup, $target);
                }

                throw new \RuntimeException('Gagal memindahkan paket ke ' . $target);
            }

            return ['target' => $target, 'backup' => $backup];
        } catch (\Throwable $e) {
            self::removeDir($staging);

            if ($e instanceof \RuntimeException) {
                throw $e;
            }

            throw new \RuntimeException($e->getMessage());
        }
    }

    public static function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
