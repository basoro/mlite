<?php

namespace Systems\Lib;

/**
 * Tema layout panel admin (sidebar/topbar), terpisah dari skin Bootstrap
 * `settings.theme_admin` dan dari tema publik `settings.theme`.
 *
 * Sumber pilihan, berurutan:
 *   1. cookie `mlite_admin_theme` (pilihan pribadi per browser/user dari
 *      Profil -> Pengaturan Aplikasi);
 *   2. setting `settings.admin_theme_layout` (dipilih dari Pengaturan ->
 *      Tampilan Admin);
 *   3. `ADMIN_THEME_DIR` di .env (cara lama, tetap didukung);
 *   4. tema bawaan `admin`.
 *
 * Tema berbayar menandai dirinya lewat `requires` pada manifest.json.
 * Bila entitlement tidak ada, resolusi jatuh ke tema bawaan supaya panel
 * admin tidak pernah gagal tampil.
 */
class AdminTheme
{
    const DEFAULT_DIR = 'admin';

    /** Nama cookie preferensi tema per pengguna. */
    const COOKIE = 'mlite_admin_theme';

    /** Alasan resolusi terakhir: '', 'missing', atau 'license'. */
    private static $reason = '';



    /**
     * Direktori tema yang benar-benar boleh dipakai.
     */
    public static function dir()
    {
        self::$reason = '';

        $requested = self::requested();
        $dir = self::sanitize($requested);

        if ($dir === '' || !is_dir(THEMES . '/' . $dir)) {
            self::$reason = 'missing';

            return self::DEFAULT_DIR;
        }

        $requires = self::requires($dir);

        if ($requires !== '' && !self::licensed($requires)) {
            self::$reason = 'license';

            return self::DEFAULT_DIR;
        }

        return $dir;
    }

    /**
     * Alasan tema yang diminta tidak dipakai (untuk halaman pengaturan).
     */
    public static function reason()
    {
        self::dir();

        return self::$reason;
    }

    /**
     * Tema yang dipilih pengguna lewat cookie browser, atau string kosong.
     */
    public static function cookieRequested()
    {
        if (!isset($_COOKIE[self::COOKIE]) || !is_string($_COOKIE[self::COOKIE])) {
            return '';
        }

        return self::sanitize($_COOKIE[self::COOKIE]);
    }

    /**
     * Tema yang diminta, sebelum pemeriksaan lisensi.
     */
    public static function requested()
    {
        $cookie = self::cookieRequested();

        if ($cookie !== '') {
            return $cookie;
        }

        $stored = '';
        $core = self::core();

        if ($core && isset($core->settings) && is_object($core->settings)) {
            $stored = trim((string) $core->settings->get('settings.admin_theme_layout'));
        }

        if ($stored !== '') {
            return $stored;
        }

        // ADMIN_THEME_DIR dipertahankan sebagai nilai permintaan dari .env.
        $env = defined('ADMIN_THEME_DIR') ? trim((string) ADMIN_THEME_DIR) : '';

        return $env !== '' ? $env : self::DEFAULT_DIR;
    }

    /**
     * Apakah direktori termasuk tema layout admin (bukan tema publik).
     */
    public static function isAdminTheme($dir)
    {
        $dir = self::sanitize($dir);

        if ($dir === '') {
            return false;
        }

        if ($dir === self::DEFAULT_DIR) {
            return true;
        }

        $manifest = self::manifest($dir);

        return isset($manifest['type']) && $manifest['type'] === 'admin_theme';
    }

    /**
     * Slug entitlement tema (kosong bila gratis).
     */
    public static function requires($dir)
    {
        $manifest = self::manifest($dir);
        $requires = isset($manifest['requires']) ? $manifest['requires'] : '';

        if (is_array($requires)) {
            $requires = reset($requires);
        }

        $requires = trim((string) $requires);

        return preg_match('/^[a-z0-9_]{2,50}$/', $requires) ? $requires : '';
    }

    /**
     * Semua layout admin yang terpasang, termasuk yang belum berlisensi.
     *
     * @return array<int, array>
     */
    public static function available()
    {
        $layouts = [self::DEFAULT_DIR];

        foreach ((array) glob(THEMES . '/*', GLOB_ONLYDIR) as $path) {
            $dir = basename($path);

            if ($dir === self::DEFAULT_DIR || self::isAdminTheme($dir)) {
                $layouts[] = $dir;
            }
        }

        $layouts = array_values(array_unique($layouts));
        $result = [];

        foreach ($layouts as $dir) {
            $manifest = self::manifest($dir);
            $requires = self::requires($dir);
            $name = isset($manifest['name']) && trim((string) $manifest['name']) !== ''
                ? (string) $manifest['name']
                : $dir;

            // Pratinjau memakai tangkapan layar dashboard bila tersedia;
            // logo hanya dipakai sebagai cadangan terakhir.
            $thumb = isset($manifest['thumb']) && trim((string) $manifest['thumb']) !== ''
                ? (string) $manifest['thumb']
                : '';

            if ($thumb === '' || !is_file(THEMES . '/' . $dir . '/' . $thumb)) {
                $thumb = is_file(THEMES . '/' . $dir . '/preview.png') ? 'preview.png' : 'img/logo.png';
            }

            $result[] = [
                'dir' => $dir,
                'name' => $name,
                'view_overrides' => self::viewOverrides($dir),
                'version' => isset($manifest['version']) ? (string) $manifest['version'] : '1.0.0',
                'description' => isset($manifest['description']) ? (string) $manifest['description'] : '',
                'thumb' => $thumb,
                'author' => isset($manifest['author']) ? (string) $manifest['author'] : '',
                'requires' => $requires,
                'free' => $requires === '',
                'pricing' => self::pricing($dir),
                'installed' => is_dir(THEMES . '/' . $dir)
            ];
        }

        usort($result, function ($a, $b) {
            if ($a['free'] !== $b['free']) {
                return $a['free'] ? -1 : 1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $result;
    }

    /**
     * Tampilan plugin yang dibawa tema (override view).
     *
     * Path-nya mengikuti yang dibaca Templates::draw():
     *   <tema>/plugins/<modul>/view/<berkas>
     *   <tema>/<modul>/<berkas>   (cara lama)
     *
     * @return array<int, string> path relatif terhadap folder tema
     */
    public static function viewOverrides($dir)
    {
        $dir = self::sanitize($dir);

        if ($dir === '' || !is_dir(THEMES . '/' . $dir)) {
            return [];
        }

        $base = THEMES . '/' . $dir;
        $found = [];

        // Struktur plugin: plugins/<modul>/view/<berkas>.
        $root = $base . '/plugins';

        if (is_dir($root)) {
            foreach (self::filesIn($root) as $relative) {
                if (preg_match('#^[A-Za-z0-9_-]+/view/#', $relative)) {
                    $found['plugins/' . $relative] = true;
                }
            }
        }

        // Cara lama tanpa segmen "view", hanya untuk modul yang terpasang.
        foreach ((array) glob($base . '/*', GLOB_ONLYDIR) as $path) {
            $module = basename($path);

            if ($module === 'plugins' || !is_dir(MODULES . '/' . $module)) {
                continue;
            }

            foreach (self::filesIn($path) as $relative) {
                $found[$module . '/' . $relative] = true;
            }
        }

        $result = array_keys($found);
        sort($result);

        return $result;
    }

    /**
     * Path berkas relatif di dalam satu folder.
     *
     * @return array<int, string>
     */
    private static function filesIn($dir)
    {
        $base = rtrim(str_replace('\\', '/', $dir), '/');
        $result = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $result[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($base) + 1);
        }

        return $result;
    }

    /**
     * Harga tema dari manifest bila ada. Katalog server lisensi tetap menjadi
     * sumber utama di panel; nilai ini dipakai saat katalog belum tersedia.
     */
    public static function pricing($dir)
    {
        $manifest = self::manifest($dir);

        return isset($manifest['pricing']) && is_array($manifest['pricing']) ? $manifest['pricing'] : [];
    }

    /**
     * Isi manifest.json tema, atau array kosong.
     */
    public static function manifest($dir)
    {
        $dir = self::sanitize($dir);

        if ($dir === '') {
            return [];
        }

        $file = THEMES . '/' . $dir . '/manifest.json';

        if (!is_file($file)) {
            return [];
        }

        $manifest = json_decode((string) @file_get_contents($file), true);

        return is_array($manifest) ? $manifest : [];
    }

    /**
     * Status ringkas untuk halaman pengaturan.
     */
    public static function status()
    {
        $dir = self::dir();

        return [
            'dir' => $dir,
            'requested' => self::requested(),
            'locked' => self::$reason === 'license',
            'reason' => self::$reason
        ];
    }

    private static function licensed($module)
    {
        return License::can($module);
    }

    private static function sanitize($dir)
    {
        $dir = basename(trim((string) $dir));

        if ($dir === '' || $dir === '.' || $dir === '..' || !preg_match('/^[A-Za-z0-9_-]+$/', $dir)) {
            return '';
        }

        return $dir;
    }

    private static function core()
    {
        return isset($GLOBALS['core']) && is_object($GLOBALS['core']) ? $GLOBALS['core'] : null;
    }
}
