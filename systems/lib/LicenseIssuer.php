<?php

namespace Systems\Lib;

/**
 * Penerbit token lisensi mLITE (Ed25519).
 *
 * Dipakai oleh server lisensi (plugins/licenserver) dan alat CLI
 * tools/license.php supaya format token hanya ditulis di satu tempat.
 * Verifikatornya ada di Systems\Lib\License.
 */
class LicenseIssuer
{
    const PREFIX = 'MLITE1';

    /**
     * Buat pasangan kunci baru, dikembalikan dalam base64 (siap disimpan).
     *
     * @return array ['private' => string, 'public' => string]
     */
    public static function generateKeypair()
    {
        $keypair = sodium_crypto_sign_keypair();

        return [
            'private' => base64_encode(sodium_crypto_sign_secretkey($keypair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($keypair))
        ];
    }

    /**
     * Baca kunci privat biner dari berkas base64.
     *
     * @throws \RuntimeException bila berkas hilang atau isinya bukan kunci Ed25519
     */
    public static function privateKeyFromFile($path)
    {
        if (!is_file($path)) {
            throw new \RuntimeException('kunci privat tidak ditemukan: ' . $path);
        }

        return self::decodePrivateKey((string) file_get_contents($path), $path);
    }

    /**
     * @throws \RuntimeException
     */
    public static function decodePrivateKey($encoded, $source = 'kunci privat')
    {
        $key = base64_decode(trim((string) $encoded), true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \RuntimeException('isi kunci privat tidak valid: ' . $source);
        }

        return $key;
    }

    /**
     * Kunci publik (base64) yang berpasangan dengan kunci privat biner.
     */
    public static function publicKeyFromPrivate($privateKey)
    {
        return base64_encode(sodium_crypto_sign_publickey_from_secretkey($privateKey));
    }

    /**
     * Terbitkan token dari klaim lisensi.
     *
     * Kunci yang tidak diisi memakai nilai bawaan yang aman untuk pemakaian
     * normal; klaim yang diberikan selalu menimpa nilai bawaan.
     *
     * @param array  $claims     v, id, tier, modules, seats, domain, iat, exp
     * @param string $privateKey kunci privat biner (lihat privateKeyFromFile)
     */
    public static function mint(array $claims, $privateKey)
    {
        $now = time();

        $payload = array_merge([
            'v' => 1,
            'id' => 'lic_' . date('Ymd_His', $now) . '_' . bin2hex(random_bytes(3)),
            'tier' => 'klinik',
            'modules' => [],
            'seats' => 0,
            'domain' => '',
            'iat' => $now,
            'exp' => $now + 365 * 86400
        ], $claims);

        $payload['modules'] = array_values(array_filter(array_map('trim', (array) $payload['modules']), 'strlen'));
        $payload['seats'] = (int) $payload['seats'];
        $payload['exp'] = (int) $payload['exp'];
        $payload['iat'] = (int) $payload['iat'];
        $payload['domain'] = trim((string) $payload['domain']);

        $encoded = self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature = sodium_crypto_sign_detached($encoded, $privateKey);

        return self::PREFIX . '.' . $encoded . '.' . self::base64UrlEncode($signature);
    }

    public static function base64UrlEncode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function base64UrlDecode($value)
    {
        $value = strtr((string) $value, '-_', '+/');
        $padding = strlen($value) % 4;

        if ($padding) {
            $value .= str_repeat('=', 4 - $padding);
        }

        return base64_decode($value, true);
    }

    /**
     * Lokasi kunci privat di server lisensi. Bisa diarahkan lewat .env
     * LICENSE_PRIVATE_KEY (path berkas). Tidak pernah ikut dalam repo.
     */
    public static function keyPath()
    {
        if (defined('LICENSE_PRIVATE_KEY') && LICENSE_PRIVATE_KEY !== '') {
            return LICENSE_PRIVATE_KEY;
        }

        $base = defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2);

        return $base . '/tmp/license-keys/private.key';
    }
}
