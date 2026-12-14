<?php

namespace Systems\Lib;


/**
 * Lisensi mLITE.
 *
 * Dua bentuk kode validasi yang didukung:
 *
 * 1. Token bertanda tangan (format MLITE1.<payload>.<signature>) yang
 *    diverifikasi lokal dengan Ed25519 (libsodium). Tidak ada panggilan
 *    jaringan saat render halaman, sehingga instalasi tetap jalan walau
 *    server lisensi tidak dapat dihubungi. Isi payload memuat entitlement
 *    modul berbayar, masa berlaku, dan pengikatan domain.
 * 2. Kode validasi lama (md5 email / kode pendaftaran) yang dicek ke server
 *    lisensi. Hasilnya kini di-cache 24 jam dan diberi masa tenggang agar
 *    tidak memanggil jaringan setiap kali halaman dirender.
 */
class License
{
    const UNREGISTERED = 1;
    const REGISTERED = 2;
    const ERROR = 3;
    const EXPIRED = 4;
    const TIME_OUT = 5;

    const TOKEN_PREFIX = 'MLITE1';
    const CACHE_TTL = 86400;   // 24 jam: kode validasi lama dicek ulang
    const GRACE = 1209600;     // 14 hari: tetap valid saat server tak terjangkau

    private static $feedURL = 'https://mlite.id/datars/cek';

    /**
     * Verifikasi kode validasi. Tidak menulis ke database untuk token
     * bertanda tangan; hanya cabang kode validasi lama yang menulis cache.
     */
    public static function verify($license)
    {
        $license = trim((string) $license);

        if ($license === '') {
            return self::UNREGISTERED;
        }

        if (self::isToken($license)) {
            return self::tokenStatus($license);
        }

        return self::legacyVerify($license);
    }

    /**
     * Apakah kode validasi berbentuk token bertanda tangan.
     */
    public static function isToken($license)
    {
        return (bool) preg_match('/^' . self::TOKEN_PREFIX . '\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', (string) $license);
    }

    /**
     * Status token bertanda tangan.
     */
    public static function tokenStatus($token, $publicKey = null)
    {
        $parsed = self::parseToken($token, $publicKey);

        if ($parsed === false || !$parsed['signature_ok']) {
            return self::ERROR;
        }

        if ($parsed['expired']) {
            return self::EXPIRED;
        }

        if (!$parsed['domain_ok']) {
            return self::ERROR;
        }

        return self::REGISTERED;
    }

    /**
     * Apakah kunci publik lisensi sudah dikonfigurasi. Tanpa kunci ini,
     * seluruh token MLITE1 akan ditolak karena tanda tangannya tidak bisa
     * diperiksa.
     */
    public static function hasPublicKey()
    {
        return self::publicKey() !== false;
    }

    /**
     * Diagnostic untuk token yang gagal diverifikasi. Mengembalikan kode
     * singkat agar pesan ke pengguna menyebut penyebab sebenarnya:
     *
     *   empty, legacy, public_key, format, signature, expired, domain, ok
     */
    public static function diagnose($token)
    {
        $token = trim((string) $token);

        if ($token === '') {
            return 'empty';
        }

        if (!self::isToken($token)) {
            return 'legacy';
        }

        if (!self::hasPublicKey()) {
            return 'public_key';
        }

        $parsed = self::parseToken($token);

        if ($parsed === false) {
            return 'format';
        }

        if (!$parsed['signature_ok']) {
            return 'signature';
        }

        if ($parsed['expired']) {
            return 'expired';
        }

        if (!$parsed['domain_ok']) {
            return 'domain';
        }

        return 'ok';
    }

    /**
     * Isi token bila tanda tangan valid, belum kedaluwarsa, dan domain cocok.
     * Mengembalikan null bila tidak ada token atau token tidak sah.
     */
    public static function verifyToken($token, $publicKey = null)
    {
        $parsed = self::parseToken($token, $publicKey);

        if ($parsed === false || !$parsed['signature_ok'] || $parsed['expired'] || !$parsed['domain_ok']) {
            return null;
        }

        return $parsed['payload'];
    }

    /**
     * Urai token tanpa menyentuh database. Berguna untuk pengujian dan
     * diagnostik aktifasi.
     *
     * @return array|false ['payload' => array, 'signature_ok' => bool,
     *                      'expired' => bool, 'domain_ok' => bool]
     */
    public static function parseToken($token, $publicKey = null)
    {
        $token = (string) $token;
        $parts = explode('.', $token);

        if (count($parts) !== 3 || $parts[0] !== self::TOKEN_PREFIX) {
            return false;
        }

        $payloadEncoded = $parts[1];
        $payloadJson = self::base64UrlDecode($payloadEncoded);

        if ($payloadJson === false) {
            return false;
        }

        $payload = json_decode($payloadJson, true);

        if (!is_array($payload)) {
            return false;
        }

        $key = $publicKey === null ? self::publicKey() : self::decodeKey($publicKey);

        $signatureOk = false;
        if ($key !== false) {
            $signature = self::base64UrlDecode($parts[2]);
            if ($signature !== false && strlen($signature) === SODIUM_CRYPTO_SIGN_BYTES) {
                // Tanda tangan dihitung atas payload ter-encode apa adanya,
                // sehingga tidak bergantung pada normalisasi JSON.
                $signatureOk = sodium_crypto_sign_verify_detached($signature, $payloadEncoded, $key);
            }
        }

        $expiry = isset($payload['exp']) ? (int) $payload['exp'] : 0;

        return [
            'payload'      => $payload,
            'signature_ok' => $signatureOk,
            'expired'      => $expiry > 0 && $expiry < time(),
            'domain_ok'    => self::domainAllowed($payload)
        ];
    }

    /**
     * Payload lisensi yang sedang terpasang, atau null bila belum ada /
     * tidak sah.
     */
    public static function payload()
    {
        $core = self::core();

        if (!$core) {
            return null;
        }

        $license = trim((string) $core->settings->get('settings.license'));

        if ($license === '' || !self::isToken($license)) {
            return null;
        }

        return self::verifyToken($license);
    }

    /**
     * Modul yang dibeli tercantum di payload lisensi.
     */
    public static function modules()
    {
        $payload = self::payload();

        if ($payload === null || !isset($payload['modules'])) {
            return [];
        }

        return array_values((array) $payload['modules']);
    }

    /**
     * Apakah modul berbayar boleh berjalan.
     *
     * Hanya token bertanda tangan yang memuat entitlement modul yang
     * membukanya. Modul gratis tidak memanggil metode ini sama sekali, jadi
     * instalasi tanpa lisensi tetap bisa memakai seluruh fitur gratis.
     */
    public static function can($module)
    {
        $core = self::core();

        if (!$core) {
            return true;
        }

        $license = trim((string) $core->settings->get('settings.license'));

        if ($license === '' || !self::isToken($license)) {
            return false;
        }

        $payload = self::payload();

        if ($payload === null) {
            return false;
        }

        return self::hasModule($payload, $module);
    }

    /**
     * Cek entitlement pada payload (dipisah agar mudah diuji).
     */
    public static function hasModule(array $payload, $module)
    {
        $modules = isset($payload['modules']) ? (array) $payload['modules'] : [];

        return in_array('*', $modules, true) || in_array($module, $modules, true);
    }

    private static function legacyVerify($license)
    {
        $core = self::core();

        if (!$core) {
            return self::TIME_OUT;
        }

        // Kode validasi lama (md5 e-mail) tetap diterima secara lokal, sama
        // seperti pemeriksaan di modul Settings. Tanpa ini, instalasi lama
        // tidak bisa dipakai saat server lisensi tidak menjawab.
        $email = trim((string) $core->settings->get('settings.email'));
        if ($email !== '' && hash_equals(md5($email), strtolower(trim((string) $license)))) {
            return self::REGISTERED;
        }

        $cachedStatus = (int) $core->settings->get('settings.license_status');
        $checkedAt = (int) $core->settings->get('settings.license_checked_at');

        if ($cachedStatus && $checkedAt && (time() - $checkedAt) < self::CACHE_TTL) {
            return $cachedStatus;
        }

        if (self::remoteCheck($license)) {
            self::cache(self::REGISTERED);
            return self::REGISTERED;
        }

        if (strpos((string) HttpRequest::getStatus(), 'timed out') !== false) {
            // Server lisensi tidak terjangkau: pakai hasil terakhir selama
            // masih dalam masa tenggang.
            if ($cachedStatus === self::REGISTERED && $checkedAt && (time() - $checkedAt) < self::GRACE) {
                return self::REGISTERED;
            }

            return self::TIME_OUT;
        }

        self::cache(self::UNREGISTERED);

        return self::UNREGISTERED;
    }

    private static function cache($status)
    {
        $core = self::core();

        if (!$core) {
            return;
        }

        self::saveSetting($core, 'license_status', (string) $status);
        self::saveSetting($core, 'license_checked_at', (string) time());
    }

    private static function saveSetting($core, $field, $value)
    {
        $exists = $core->db('mlite_settings')->where('module', 'settings')->where('field', $field)->oneArray();

        if ($exists) {
            $core->db('mlite_settings')->where('module', 'settings')->where('field', $field)->save(['value' => $value]);
        } else {
            $core->db('mlite_settings')->save(['module' => 'settings', 'field' => $field, 'value' => $value]);
        }
    }

    private static function remoteCheck($license)
    {
        $output = json_decode(HttpRequest::get(self::$feedURL . '/' . rawurlencode($license)), true);

        if (isset($output['status']) && $output['status'] === 'verified') {
            return true;
        }

        return false;
    }

    private static function core()
    {
        return isset($GLOBALS['core']) ? $GLOBALS['core'] : null;
    }

    private static function publicKey()
    {
        $key = defined('LICENSE_PUBLIC_KEY') ? trim((string) LICENSE_PUBLIC_KEY) : '';

        if ($key === '') {
            return false;
        }

        return self::decodeKey($key);
    }

    private static function decodeKey($key)
    {
        $key = trim((string) $key);
        $decoded = base64_decode($key, true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            // Terima juga kunci berformat base64url (hasil LicenseIssuer),
            // yang memakai - dan _ serta tanpa padding.
            $normalized = strtr($key, '-_', '+/');
            $normalized .= str_repeat('=', (4 - strlen($normalized) % 4) % 4);
            $decoded = base64_decode($normalized, true);
        }

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return $decoded;
    }

    private static function domainAllowed(array $payload)
    {
        $bound = isset($payload['domain']) ? strtolower(trim((string) $payload['domain'])) : '';

        if ($bound === '') {
            return true;
        }

        $host = self::currentHost();

        if ($host === '') {
            return false;
        }

        // Pengembangan lokal tidak diikat domain.
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || substr($host, -6) === '.local') {
            return true;
        }

        if ($bound === $host) {
            return true;
        }

        if (strpos($bound, '*.') === 0) {
            return substr($host, -strlen(substr($bound, 1))) === substr($bound, 1);
        }

        return false;
    }

    private static function currentHost()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '');
        $host = strtolower(trim((string) $host));

        if (strpos($host, ':') !== false) {
            $host = explode(':', $host)[0];
        }

        return rtrim($host, '.');
    }

    private static function base64UrlDecode($value)
    {
        $value = strtr((string) $value, '-_', '+/');
        $padding = strlen($value) % 4;

        if ($padding) {
            $value .= str_repeat('=', 4 - $padding);
        }

        return base64_decode($value, true);
    }
}
