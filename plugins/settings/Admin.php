<?php

namespace Plugins\Settings;

use Systems\AdminModule;
use Systems\Lib\AdminTheme;
use Systems\Lib\License;
use Systems\Lib\HttpRequest;
use Systems\Lib\ModulePackage;
use Systems\Lib\Updater;

use ZipArchive;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use FilesystemIterator;
use Plugins\Settings\Inc\RecursiveDotFilterIterator;
use Plugins\Settings\Inc\Backup_Database;
use Plugins\Settings\Inc\Restore_Database;

class Admin extends AdminModule
{
    private $assign = [];

    public function navigation()
    {
        return [
            'Pengaturan'          => 'manage',
            'Umum'          => 'general',
            'Toko' => 'toko',
            'Tampilan Admin' => 'tampilan',
            'Tema' => 'theme',
            'Pembaruan'          => 'updates',
            'Backup & Restore'   => 'backuprestore',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Pengaturan Umum', 'url' => url([ADMIN, 'settings', 'general']), 'icon' => 'wrench', 'desc' => 'Pengaturan umum mLITE'],
        ['name' => 'Toko Modul & Tema', 'url' => url([ADMIN, 'settings', 'toko']), 'icon' => 'shopping-cart', 'desc' => 'Modul dan tema berbayar: harga, status, dan pemasangan'],
        ['name' => 'Tampilan Admin', 'url' => url([ADMIN, 'settings', 'tampilan']), 'icon' => 'desktop', 'desc' => 'Pilih layout panel admin, termasuk tema berbayar'],
        ['name' => 'Tema Publik', 'url' => url([ADMIN, 'settings', 'theme']), 'icon' => 'cubes', 'desc' => 'Pengaturan tema tampilan publik'],
        ['name' => 'Pembaruan Sistem', 'url' => url([ADMIN, 'settings', 'updates']), 'icon' => 'cubes', 'desc' => 'Pembaruan sistem'],
        ['name' => 'Backup & Restore', 'url' => url([ADMIN, 'settings', 'backuprestore']), 'icon' => 'database', 'desc' => 'Backup dan restore database'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function getGeneral()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $this->_addHeaderFiles();
        $settings = $this->settings('settings');
        $settings['module_pasien'] = $this->db('mlite_modules')->where('dir', 'pasien')->oneArray();
        $settings['module_rawat_igd'] = $this->db('mlite_modules')->where('dir', 'igd')->oneArray();
        $settings['module_laboratorium'] = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
        $settings['module_radiologi'] = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();
        $settings['module_wagateway'] = $this->db('mlite_modules')->where('dir', 'wagateway')->oneArray();
        $settings['master'] = $this->db('mlite_modules')->where('dir', 'master')->oneArray();
        $settings['poliklinik'] = [];
        $settings['dokter'] = [];
        if($settings['master']) {
          $settings['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
          $settings['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
        }
        $settings['bridging_sep'] = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $settings['rawat_jalan'] = $this->db('mlite_modules')->where('dir', 'rawat_jalan')->oneArray();
        $settings['presensi'] = $this->db('mlite_modules')->where('dir', 'presensi')->oneArray();
        $settings['themes'] = $this->_getThemes();
        $settings['timezones'] = $this->_getTimezones();
        
        $mysql_version = '';
        if (DBDRIVER == 'sqlite') {
            $mysql_version = $this->db()->pdo()->query('SELECT sqlite_version()')->fetch()[0];
        } else {
            $mysql_version = $this->db()->pdo()->query('SELECT VERSION() as version')->fetch()[0];
        }

        $settings['system'] = [
            'php'           => PHP_VERSION,
            'mysql'         => $mysql_version
        ];

        $settings['license'] = [];
        $settings['license']['type'] = $this->_verifyLicense();
        switch ($settings['license']['type']) {
            case License::UNREGISTERED:
                $settings['license']['name'] = 'Tidak Terdaftar';
                break;
            case License::REGISTERED:
                $settings['license']['name'] = 'Terdaftar';
                break;
            case License::EXPIRED:
                $settings['license']['name'] = 'Kedaluwarsa';
                break;
            default:
                $settings['license']['name'] = 'Tidak Valid';
        }

        foreach ($this->core->getRegisteredPages() as $page) {
            $settings['pages'][] = $page;
        }

        if (!empty($redirectData = getRedirectData())) {
            $settings = array_merge($settings, $redirectData);
        }

        $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
        $this->tpl->set('url', url([ADMIN, 'settings', 's']));
        $this->tpl->set('set_no_rkm_medis', $this->db('set_no_rkm_medis')->oneArray());
        $this->tpl->set('set_nomor_surat',  $this->settings->get('settings.set_nomor_surat'));

        return $this->draw('general.html');
    }

    private function isSafeUrl($url) {
        $parsed = parse_url($url);
        if (!$parsed || !isset($parsed['scheme']) || strtolower($parsed['scheme']) !== 'https') {
            return false;
        }
        $host = $parsed['host'] ?? '';
        $ips = gethostbynamel($host);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    public function postSaveGeneral()
    {
        unset($_POST['save']);

        if (!empty($_POST['_b64'])) {
            unset($_POST['_b64']);
            $encodedFields = [];
            if (!empty($_POST['_b64_fields'])) {
                $decodedFields = json_decode($_POST['_b64_fields'], true);
                if (is_array($decodedFields)) {
                    $encodedFields = $decodedFields;
                }
            }
            unset($_POST['_b64_fields']);
            foreach ($encodedFields as $field) {
                if (isset($_POST[$field]) && is_string($_POST[$field])) {
                    $decoded = base64_decode($_POST[$field], true);
                    if ($decoded !== false) {
                        $_POST[$field] = $decoded;
                    }
                }
            }
        }

        if (($_logo = isset_or($_FILES['logo']['tmp_name'], false))) {
            $img = new \Systems\Lib\Image;

            if ($img->load($_logo)) {
                if ($img->getInfos('width') < $img->getInfos('height')) {
                    $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
                } else {
                    $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
                }

                if ($img->getInfos('width') > 512) {
                    $img->resize(512, 512);
                }

                $logo_ = uniqid('logo_');
                $img->save(UPLOADS."/settings/".$logo_.".".$img->getInfos('type'));
                $logo = "uploads/settings/".$logo_.".".$img->getInfos('type');
            }
        } else {
          $logo = $this->settings->get('settings.logo');
        }

        if (($_wallpaper = isset_or($_FILES['wallpaper']['tmp_name'], false))) {
            $img = new \Systems\Lib\Image;

            if ($img->load($_wallpaper)) {
                $wallpaper_ = uniqid('wallpaper_');
                $img->save(UPLOADS."/settings/".$wallpaper_.".".$img->getInfos('type'));
                $wallpaper = "uploads/settings/".$wallpaper_.".".$img->getInfos('type');
            }
        } else {
          $wallpaper = $this->settings->get('settings.wallpaper');
        }

        $errors = 0;

        $_POST['logo'] = $logo;
        $_POST['wallpaper'] = $wallpaper;

        foreach ($_POST as $field => $value) {
            if (!$this->db('mlite_settings')->where('module', 'settings')->where('field', $field)->save(['value' => $value])) {
                $errors++;
            }
        }

        if($_POST['set_no_rkm_medis']) {
            $this->db('set_no_rkm_medis')->delete();
            $this->db('set_no_rkm_medis')->save(['no_rkm_medis' => $_POST['set_no_rkm_medis']]);
        }

        if (!$errors) {

            $url = "https://mlite.id/datars/save";
            // SSRF protection: validate that the URL is strictly the intended public endpoint
            if ($url === "https://mlite.id/datars/save" && $this->isSafeUrl($url)) {
                $curlHandle = curl_init();
                curl_setopt($curlHandle, CURLOPT_URL, $url);
                curl_setopt($curlHandle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
                curl_setopt($curlHandle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
                curl_setopt($curlHandle, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($curlHandle, CURLOPT_POSTFIELDS, http_build_query([
                    'nama_instansi'   => $_POST['nama_instansi'],
                    'alamat_instansi' => $_POST['alamat'],
                    'kabupaten'       => $_POST['kota'],
                    'propinsi'        => $_POST['propinsi'],
                    'kontak'          => $_POST['nomor_telepon'],
                    'email'           => $_POST['email'],
                ]));
                curl_setopt($curlHandle, CURLOPT_HEADER, 0);
                curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($curlHandle, CURLOPT_TIMEOUT,30);
                curl_setopt($curlHandle, CURLOPT_POST, 1);
                curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
                curl_exec($curlHandle);
                curl_close($curlHandle);
            }

            $this->notify('success', 'Pengaturan berhasil disimpan.');

        } else {
            $this->notify('failure', 'Gagal menyimpan pengaturan.');
        }

        redirect(url([ADMIN, 'settings', 'general']));
    }

    public function anyLicense()
    {
        if (isset($_POST['license-key'])) {
            $licenseKey = trim((string) $_POST['license-key']);

            $verify = License::verify($licenseKey);
            if ($verify != License::REGISTERED) {
                $this->notify('failure', $this->_licenseFailureMessage($licenseKey));
            } else {
                // Simpan token agar gating modul berbayar langsung berlaku.
                $this->settings('settings', 'license', $licenseKey);
                $this->notify('success', 'Lisensi berhasil disimpan.');
            }
        } elseif (isset($_GET['downgrade'])) {
            $this->db('mlite_settings')->where('module', 'settings')->where('field', 'license')->save(['value' => '']);
        }

        redirect(url([ADMIN,'settings','general']));
    }

    /**
     * Pesan kegagalan aktivasi yang menyebut penyebabnya, bukan sekadar
     * "token tidak valid". Tanpa ini, token yang ditolak karena kunci publik
     * berbeda terlihat sama dengan token yang salah ketik.
     */
    private function _licenseFailureMessage($licenseKey)
    {
        $reason = License::diagnose($licenseKey);
        $parsed = License::isToken($licenseKey) ? License::parseToken($licenseKey) : false;
        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';

        switch ($reason) {
            case 'public_key':
                return 'Kunci publik lisensi (LICENSE_PUBLIC_KEY) belum diisi di .env, sehingga token MLITE1 tidak bisa diperiksa. Isi dengan hasil <code>php tools/license.php pubkey</code> dari server lisensi.';

            case 'format':
                return 'Format token tidak dikenali. Token harus berbentuk MLITE1.&lt;payload&gt;.&lt;signature&gt; tanpa spasi atau baris tambahan.';

            case 'signature':
                return 'Token tidak cocok dengan kunci publik instalasi ini. Pastikan token diterbitkan oleh server lisensi yang kunci publiknya dipasang di LICENSE_PUBLIC_KEY (bukan kunci dari instalasi/server lain).';

            case 'expired':
                $exp = is_array($parsed) && isset($parsed['payload']['exp']) ? (int) $parsed['payload']['exp'] : 0;

                return 'Token sudah kedaluwarsa' . ($exp > 0 ? ' pada ' . date('d-m-Y H:i', $exp) : '') . '. Minta perpanjangan ke penyedia lisensi.';

            case 'domain':
                $bound = is_array($parsed) && isset($parsed['payload']['domain']) ? (string) $parsed['payload']['domain'] : '';

                return 'Token terikat domain <code>' . htmlspecialchars($bound, ENT_QUOTES, 'UTF-8') . '</code>, sedangkan aplikasi diakses dari <code>' . htmlspecialchars($host, ENT_QUOTES, 'UTF-8') . '</code>. Gunakan token untuk domain ini atau minta token tanpa ikatan domain.';

            case 'legacy':
                return 'Kode validasi lama tidak cocok dengan e-mail instalasi ini. Untuk fitur berbayar, gunakan token MLITE1 dari server lisensi.';

            default:
                return 'Token lisensi tidak valid, sudah kedaluwarsa, atau kode validasi tidak sesuai.';
        }
    }

    public function anyTheme($theme = null, $file = null)
    {
        $this->core->addCSS(url(MODULES.'/settings/css/admin/settings.css'));

        if (empty($theme) && empty($file)) {
            $this->tpl->set('settings', $this->settings('settings'));
            $this->tpl->set('themes', $this->_getThemes());
            return $this->draw('themes.html');
        } else {
            if ($file == 'activate') {
                $this->db('mlite_settings')->where('module', 'settings')->where('field', 'theme')->save(['value' => $theme]);
                $this->notify('success', 'Templat utama sudah diubah.');
                redirect(url([ADMIN, 'settings', 'theme']));
            }

            // Source code editor
            $this->core->addCSS(url('/assets/jscripts/editor/markitup.min.css'));
            $this->core->addCSS(url('/assets/jscripts/editor/markitup.highlight.min.css'));
            $this->core->addCSS(url('/assets/jscripts/editor/sets/html/set.min.css'));
            $this->core->addJS(url('/assets/jscripts/editor/highlight.min.js'));
            $this->core->addJS(url('/assets/jscripts/editor/markitup.min.js'));
            $this->core->addJS(url('/assets/jscripts/editor/markitup.highlight.min.js'));
            $this->core->addJS(url('/assets/jscripts/editor/sets/html/set.min.js'));

            $this->assign['files'] = $this->_getThemeFiles($file, $theme);

            if ($file) {
                $file = $this->assign['files'][$file]['path'];
            } else {
                $file = reset($this->assign['files'])['path'];
            }

            $this->assign['content'] = $this->tpl->noParse(htmlspecialchars(file_get_contents($file)));
            $this->assign['lang']    = pathinfo($file, PATHINFO_EXTENSION);

            if (isset($_POST['save']) && !FILE_LOCK) {
                if (file_put_contents($file, htmlspecialchars_decode($_POST['content']))) {
                    $this->notify('success', 'Berkas berhasil disimpan.');
                } else {
                    $this->notify('failure', 'Tidak dapat menyimpan berkas.');
                }

                redirect(url([ADMIN, 'settings', 'theme', $theme, md5($file)]));
            }

            $this->tpl->set('settings', $this->settings('settings'));
            $this->tpl->set('theme', array_merge($this->_getThemes($theme), $this->assign));
            return $this->draw('theme.html');
        }
    }

    public function anyUpdates()
    {

        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $this->tpl->set('allow_curl', intval(function_exists('curl_init')));
        $settings = $this->settings('settings');

        if (isset($_POST['check'])) {
            $url  = "https://api.github.com/repos/basoro/mlite/releases/latest";

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'mlite');
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: application/vnd.github+json'
            ]);

            $json = curl_exec($ch);
            $err  = curl_error($ch);
            curl_close($ch);

            $obj = json_decode($json, true);

            $this->settings('settings', 'update_check', time());

            if ($err || !is_array($obj)) {
                $this->tpl->set('error', $json);
            } else {
                $this->settings('settings', 'update_version', $obj['tag_name']);
                $this->settings('settings', 'update_changelog', $obj['body']);
                $this->tpl->set('update_version', $obj['tag_name']);
            }
        } elseif (isset($_POST['upgrade_local'])) {
            $upgradeFile = BASE_DIR . '/systems/upgrade.php';
            if (!is_file($upgradeFile)) {
                $this->tpl->set('error', "File upgrade tidak ditemukan: systems/upgrade.php");
                return $this->draw('update.html');
            }

            $version = $this->settings->get('settings.version');

            define("UPGRADABLE", true);
            $new_version = include($upgradeFile);

            if ($new_version === true || $new_version === 1) {
                // upgrade script didn't return a version number
                $new_version = $version; 
            }

            $this->settings('settings', 'version', $new_version);
            $this->settings('settings', 'update_check', time());

            $this->notify('success', 'Upgrade lokal berhasil dijalankan.');
            redirect(url([ADMIN, 'settings', 'updates']));

        } elseif (isset($_POST['update_nightly'])) {
            if (!class_exists("ZipArchive")) {
                $this->tpl->set('error', "ZipArchive is required to update mLITE.");
                return $this->draw('update.html');
            }

            $zipFile = BASE_DIR . '/tmp/latest.zip';
            $url = "https://github.com/basoro/mlite/archive/refs/heads/master.zip";

            // Pastikan folder tmp ada
            if (!is_dir(BASE_DIR . '/tmp')) {
                mkdir(BASE_DIR . '/tmp', 0755, true);
            }

            $ch = curl_init($url);
            $fp = fopen($zipFile, 'w+');

            if ($fp === false) {
                $this->tpl->set('error', "Gagal membuat file zip: $zipFile. Pastikan permissions folder benar.");
                return $this->draw('update.html');
            }

            curl_setopt_array($ch, [
                CURLOPT_FILE            => $fp,
                CURLOPT_FOLLOWLOCATION  => true,
                CURLOPT_FAILONERROR     => true,
                CURLOPT_USERAGENT       => 'mlite-updater',
                CURLOPT_TIMEOUT         => 300,
            ]);

            $ok  = curl_exec($ch);
            $err = curl_error($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            curl_close($ch);
            fclose($fp);

            if (!$ok || $err || $http_code != 200) {
                $this->tpl->set('error', "Download gagal: $err (HTTP $http_code)");
                @unlink($zipFile);
                return $this->draw('update.html');
            }

            define("UPGRADABLE", true);

            // Making backup
            $backup_date = date('YmdHis');
            $this->rcopy(BASE_DIR.'/systems', BASE_DIR.'/backup/'.$backup_date.'/systems');
            $this->rcopy(BASE_DIR.'/plugins', BASE_DIR.'/backup/'.$backup_date.'/plugins');
            $this->rcopy(BASE_DIR.'/assets', BASE_DIR.'/backup/'.$backup_date.'/assets');
            $this->rcopy(BASE_DIR.'/themes', BASE_DIR.'/backup/'.$backup_date.'/themes');
            $this->rcopy(BASE_DIR.'/config.php', BASE_DIR.'/backup/'.$backup_date.'/config.php');
            $this->rcopy(BASE_DIR.'/manifest.json', BASE_DIR.'/backup/'.$backup_date.'/manifest.json');

            // Unzip latest update
            $zip = new \ZipArchive;
            if ($zip->open(BASE_DIR.'/tmp/latest.zip') === TRUE) {
                // Extract to base tmp/update
                $zip->extractTo(BASE_DIR.'/tmp/update');
                $zip->close();
            } else {
                $this->tpl->set('error', "Gagal membuka file zip.");
                @unlink(BASE_DIR.'/tmp/latest.zip');
                return $this->draw('update.html');
            }

            // Detect extracted update root folder
            $updateBase = BASE_DIR.'/tmp/update';
            $extractedRoot = null;
            
            // For nightly build from github, it usually extracts to mlite-master
            if (is_dir($updateBase.'/mlite-master')) {
                $extractedRoot = $updateBase.'/mlite-master';
            } else {
                $dirs = glob($updateBase.'/mlite-*', GLOB_ONLYDIR);
                if (!empty($dirs)) {
                    $extractedRoot = $dirs[0];
                }
            }
            
            if (!$extractedRoot && is_dir($updateBase.'/systems')) {
                $extractedRoot = $updateBase;
            }

            if (!$extractedRoot) {
                $this->tpl->set('error', "Update extraction failed: 'mlite-*' folder not found.");
                @unlink(BASE_DIR.'/tmp/latest.zip');
                $this->rrmdir(BASE_DIR.'/tmp/update');
                return $this->draw('update.html');
            }

            // Copy files using detected root
            $this->rcopy($extractedRoot.'/systems', BASE_DIR.'/systems');
            $this->rcopy($extractedRoot.'/plugins', BASE_DIR.'/plugins');
            $this->rcopy($extractedRoot.'/assets', BASE_DIR.'/assets');
            $this->rcopy($extractedRoot.'/themes', BASE_DIR.'/themes');

            // Restore defines
            $this->rcopy(BASE_DIR.'/backup/'.$backup_date.'/config.php', BASE_DIR.'/config.php');
            $this->rcopy(BASE_DIR.'/backup/'.$backup_date.'/manifest.json', BASE_DIR.'/manifest.json');

            // Run upgrade script
            $version = $settings['version'];
            $upgradeFile = $extractedRoot.'/systems/upgrade.php';
            $new_version = $version;
            if (is_file($upgradeFile)) {
                $new_version = include($upgradeFile);
            }

            // Delete all unnecessary files
            unlink(BASE_DIR.'/tmp/latest.zip');
            $this->rrmdir(BASE_DIR.'/tmp/update');

            $this->settings('settings', 'version', $new_version);
            $this->settings('settings', 'update_check', time());

            sleep(2);
            $this->notify('success', 'Update Nightly Build berhasil.');
            redirect(url([ADMIN, 'settings', 'updates']));

        } elseif (isset($_POST['update'])) {
            if (!class_exists('ZipArchive')) {
                $this->tpl->set(
                    'error',
                    'Ekstensi zip PHP tidak aktif, pembaruan otomatis tidak bisa dijalankan. '
                    . 'Unduh paket terbaru dari https://github.com/basoro/mlite/releases lalu pasang manual.'
                );
                return $this->draw('update.html');
            }

            $tag = ltrim((string) $this->settings->get('settings.update_version'), 'vV');
            if ($tag === '' || $tag === '0') {
                $this->tpl->set('error', 'Versi pembaruan belum diketahui. Klik "Cek Update" terlebih dahulu.');
                return $this->draw('update.html');
            }

            if (!is_dir(BASE_DIR . '/tmp')) {
                mkdir(BASE_DIR . '/tmp', 0755, true);
            }
            $zipFile = BASE_DIR . '/tmp/latest.zip';

            if (!isset($_GET['manual'])) {
                $url = "https://github.com/basoro/mlite/archive/refs/tags/{$tag}.zip";

                $fp = fopen($zipFile, 'w+');
                if ($fp === false) {
                    $this->tpl->set('error', "Gagal membuat file zip: $zipFile. Pastikan permissions folder benar.");
                    return $this->draw('update.html');
                }

                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_FILE           => $fp,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_FAILONERROR    => true,
                    CURLOPT_USERAGENT      => 'mlite-updater',
                    CURLOPT_TIMEOUT        => 300,
                ]);

                $ok        = curl_exec($ch);
                $err       = curl_error($ch);
                $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

                curl_close($ch);
                fclose($fp);

                if (!$ok || $err || $http_code !== 200 || !is_file($zipFile) || filesize($zipFile) < 1) {
                    @unlink($zipFile);
                    $this->tpl->set('error', "Download gagal: {$err} (HTTP {$http_code})");
                    return $this->draw('update.html');
                }
            } else {
                $package = glob(BASE_DIR . '/mlite-*.zip');
                if (empty($package)) {
                    $this->tpl->set('error', 'Paket mlite-*.zip tidak ditemukan di direktori aplikasi.');
                    return $this->draw('update.html');
                }

                $package = array_shift($package);
                if (!$this->rcopy($package, $zipFile)) {
                    $this->tpl->set('error', 'Gagal menyalin paket manual: ' . basename($package));
                    return $this->draw('update.html');
                }
            }

            define("UPGRADABLE", true);

            // Making backup
            $backup_date = date('YmdHis');
            $this->rcopy(BASE_DIR . '/systems', BASE_DIR . '/backup/' . $backup_date . '/systems');
            $this->rcopy(BASE_DIR . '/plugins', BASE_DIR . '/backup/' . $backup_date . '/plugins');
            $this->rcopy(BASE_DIR . '/assets', BASE_DIR . '/backup/' . $backup_date . '/assets');
            $this->rcopy(BASE_DIR . '/themes', BASE_DIR . '/backup/' . $backup_date . '/themes');
            $this->rcopy(BASE_DIR . '/config.php', BASE_DIR . '/backup/' . $backup_date . '/config.php');
            $this->rcopy(BASE_DIR . '/manifest.json', BASE_DIR . '/backup/' . $backup_date . '/manifest.json');

            $updateBase  = BASE_DIR . '/tmp/update/' . bin2hex(random_bytes(6));
            $new_version = $settings['version'];

            try {
                if (!Updater::extract($zipFile, $updateBase)) {
                    throw new \RuntimeException('Paket pembaruan tidak valid atau berisi path yang tidak aman.');
                }

                $extractedRoot = Updater::findRoot($updateBase);
                if (!$extractedRoot) {
                    throw new \RuntimeException("Update extraction failed: 'mlite-*' folder not found.");
                }

                Updater::apply($extractedRoot, BASE_DIR);

                // Kembalikan konfigurasi milik instalasi ini.
                $this->rcopy(BASE_DIR . '/backup/' . $backup_date . '/config.php', BASE_DIR . '/config.php');
                $this->rcopy(BASE_DIR . '/backup/' . $backup_date . '/manifest.json', BASE_DIR . '/manifest.json');

                // upgrade.php memakai $version sebagai versi yang sedang terpasang.
                $version = $settings['version'];
                $upgradeFile = $extractedRoot . '/systems/upgrade.php';
                if (is_file($upgradeFile)) {
                    $returned = include($upgradeFile);
                    if (is_string($returned) && $returned !== '') {
                        $new_version = $returned;
                    }
                }

                if (!is_file(BASE_DIR . '/systems/Main.php')) {
                    throw new \RuntimeException('Berkas inti tidak lengkap setelah pembaruan.');
                }
            } catch (\Throwable $e) {
                $this->rrmdir($updateBase);
                @unlink($zipFile);
                $this->tpl->set(
                    'error',
                    'Pembaruan gagal: ' . $e->getMessage()
                    . ' Cadangan sebelum pembaruan ada di backup/' . $backup_date . '.'
                );
                return $this->draw('update.html');
            }

            $this->rrmdir($updateBase);
            @unlink($zipFile);

            $this->settings('settings', 'version', $new_version);
            $this->settings('settings', 'update_version', 0);
            $this->settings('settings', 'update_changelog', '');
            $this->settings('settings', 'update_check', time());

            if (!is_file(BASE_DIR . '/vendor/autoload.php')) {
                $this->notify('success', 'Pembaruan ke versi ' . $new_version . ' berhasil. Catatan: vendor/ tidak ditemukan; jalankan composer install atau unduh paket built-in terbaru untuk fitur PDF/email.');
            } else {
                $this->notify('success', 'Pembaruan ke versi ' . $new_version . ' berhasil.');
            }

            sleep(2);
            redirect(url([ADMIN, 'settings', 'updates']));
        } elseif (isset($_GET['reset'])) {
            $this->settings('settings', 'update_version', 0);
            $this->settings('settings', 'update_changelog', '');
            $this->settings('settings', 'update_check', 0);
        } elseif (isset($_GET['manual'])) {
            $package = glob(BASE_DIR.'/mlite-*.zip');
            $version = false;
            if (!empty($package)) {
                $package_path = array_shift($package);
                preg_match('/mlite\-([0-9\.a-z]+)\.zip$/', $package_path, $matches);
                $version = $matches[1];
            }
            $manual_mode = ['version' => $version];
        }

        $this->settings->reload();
        $settings = $this->settings('settings');
        $this->tpl->set('settings', $settings);
        $this->tpl->set('manual_mode', isset_or($manual_mode, false));
        return $this->draw('update.html');
    }

    public function postChangeOrderOfNavItem()
    {
        foreach ($_POST as $module => $order) {
            $this->db('mlite_modules')->where('dir', $module)->save(['sequence' => $order]);
        }
        exit();
    }

    private function download($source, $dest)
    {
        set_time_limit(0);
        $fp = fopen($dest, 'w+');
        $ch = curl_init($source);
        curl_setopt($ch, CURLOPT_TIMEOUT, 50);
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_exec($ch);
        curl_close($ch);
        fclose($fp);
    }

    private function _getThemes($theme = null)
    {
        $themes = glob(THEMES.'/*', GLOB_ONLYDIR);
        $return = [];
        foreach ($themes as $e) {
            if (!AdminTheme::isAdminTheme(basename($e))) {
                $manifest = array_fill_keys(['name', 'version', 'author', 'email', 'thumb'], 'Unknown');
                $manifest['name'] = basename($e);
                $manifest['thumb'] = '../admin/img/unknown_theme.png';

                if (file_exists($e.'/manifest.json')) {
                    $manifest = array_merge($manifest, json_decode(file_get_contents($e.'/manifest.json'), true));
                }

                if ($theme == basename($e)) {
                    return array_merge($manifest, ['dir' => basename($e)]);
                }

                $return[] = array_merge($manifest, ['dir' => basename($e)]);
            }
        }

        return $return;
    }

    private function _getThemeFiles($selected = null, $theme = null)
    {
        $theme = ($theme ? $theme : $this->settings('settings', 'theme'));
        $files = $this->rglob(THEMES.'/'.$theme.'/*.html');
        $files = array_merge($files, $this->rglob(THEMES.'/'.$theme.'/*.css'));
        $files = array_merge($files, $this->rglob(THEMES.'/'.$theme.'/*.js'));

        $result = [];
        foreach ($files as $file) {
            if ($selected && ($selected == md5($file))) {
                $attr = 'selected';
            } else {
                $attr = null;
            }

            $result[md5($file)] = ['name' => basename($file), 'path' => $file, 'short' => str_replace(BASE_DIR, '', $file), 'attr' => $attr];
        }

        return $result;
    }

    private function _updateSettings($field, $value)
    {
        return $this->settings('settings', $field, $value);
    }

    private function rcopy($source, $dest, $permissions = 0755, $expect = [])
    {
        foreach ($expect as $e) {
            if ($e == $source) {
                return;
            }
        }

        if (is_link($source)) {
            return symlink(readlink($source), $dest);
        }

        if (is_file($source)) {
            if (!is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0777, true);
            }

            return copy($source, $dest);
        }

        if (!is_dir($dest)) {
            mkdir($dest, $permissions, true);
        }

        // Guard: source must be an existing directory before iterating
        if (!is_dir($source)) {
            return false;
        }

        $dir = dir($source);
        if ($dir === false) {
            return false;
        }
        while (false !== $entry = $dir->read()) {
            if ($entry == '.' || $entry == '..') {
                continue;
            }

            $this->rcopy("$source/$entry", "$dest/$entry", $permissions, $expect);
        }

        $dir->close();
        return true;
    }

    private function rrmdir($dir)
    {
        if (!file_exists($dir)) {
            return;
        }
        if (is_file($dir) || is_link($dir)) {
            @unlink($dir);
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            @rmdir($dir);
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->rrmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function _verifyLicense()
    {

        //$licenseArray = (array) json_decode(base64_decode($this->settings('settings', 'license')), true);
        //$license = array_replace(array_fill(0, 5, null), $licenseArray);
        //list($md5hash, $pid, $lcode, $dcode, $tstamp) = $license;
        $md5hash = $this->settings('settings', 'license');

        if (empty($md5hash)) {
            return License::UNREGISTERED;
        }

        // Token bertanda tangan diverifikasi lokal (termasuk masa berlaku).
        if (License::isToken($md5hash)) {
            return License::verify($md5hash);
        }

        if ($md5hash == md5($this->settings('settings', 'email'))) {
            return License::REGISTERED;
        }

        return License::ERROR;
    }

    private function _getTimezones()
    {
        $regions = array(
            \DateTimeZone::AFRICA,
            \DateTimeZone::AMERICA,
            \DateTimeZone::ANTARCTICA,
            \DateTimeZone::ASIA,
            \DateTimeZone::ATLANTIC,
            \DateTimeZone::AUSTRALIA,
            \DateTimeZone::EUROPE,
            \DateTimeZone::INDIAN,
            \DateTimeZone::PACIFIC,
            \DateTimeZone::UTC,
        );

        $timezones = array();
        foreach ($regions as $region) {
            $timezones = array_merge($timezones, \DateTimeZone::listIdentifiers($region));
        }

        $timezone_offsets = array();
        foreach ($timezones as $timezone) {
            $tz = new \DateTimeZone($timezone);
            $timezone_offsets[$timezone] = $tz->getOffset(new \DateTime);
        }

        // sort timezone by offset
        asort($timezone_offsets);

        $timezone_list = array();
        foreach ($timezone_offsets as $timezone => $offset) {
            $offset_prefix = $offset < 0 ? '-' : '+';
            $offset_formatted = gmdate('H:i', abs($offset));

            $pretty_offset = "UTC{$offset_prefix}{$offset_formatted}";

            $timezone_list[$timezone] = "({$pretty_offset}) $timezone";
        }

        return $timezone_list;
    }

    private function rglob($pattern, $flags = 0)
    {
        $files = glob($pattern, $flags);
        foreach (glob(dirname($pattern).'/*', GLOB_ONLYDIR|GLOB_NOSORT) as $dir) {
            $files = array_merge($files, $this->rglob($dir.'/'.basename($pattern), $flags));
        }
        return $files;
    }

    private function _directorySize($path)
    {
        $bytestotal = 0;
        $path = realpath($path);
        if ($path!==false) {
            foreach (new RecursiveIteratorIterator(new RecursiveDotFilterIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))) as $object) {
                try {
                    $bytestotal += $object->getSize();
                } catch (\Exception $e) {
                }
            }
        }

        return $bytestotal;
    }

    private function roundSize($bytes)
    {
        if ($bytes/1024 < 1) {
            return $bytes.' B';
        }
        if ($bytes/1024/1024 < 1) {
            return round($bytes/1024).' KB';
        }
        if ($bytes/1024/1024/1024 < 1) {
            return round($bytes/1024/1024, 2).' MB';
        } else {
            return round($bytes/1024/1024/1024, 2).' GB';
        }
    }

    public function anyCekDaftar()
    {
        if (isset($_POST['request_code'])) {
            $url = "https://mlite.id/datars/aktif";
            // SSRF protection: validate that the URL is strictly the intended public endpoint
            if ($url === "https://mlite.id/datars/aktif" && $this->isSafeUrl($url)) {
                $curlHandle = curl_init();
                curl_setopt($curlHandle, CURLOPT_URL, $url);
                curl_setopt($curlHandle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
                curl_setopt($curlHandle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
                curl_setopt($curlHandle, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($curlHandle, CURLOPT_POSTFIELDS, "email=" . $_POST['email']);
                curl_setopt($curlHandle, CURLOPT_HEADER, 0);
                curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);
                curl_setopt($curlHandle, CURLOPT_POST, 1);
                curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
                $response = curl_exec($curlHandle);
                curl_close($curlHandle);
                $response = json_decode($response, true);
                if ($response['status'] == 'error') {
                    $this->notify('failure', 'Request kode validasi pendaftaran aplikasi tidak bisa dilakukan. Silahkan simpan dulu pengaturan aplikasi anda. Atau pastikan email request sama dengan email di pengaturan aplikasi.');
                } else {
                    $this->notify('success', 'Request kode validasi pendaftaran aplikasi sukses. Silahkan cek inbox email / spam folder yang anda daftarkan.');
                }
            }
        }
      return $this->draw('cek.daftar.html');
    }

    public function getBackupRestore()
    {
        $database = DBNAME;
        if (DBDRIVER == 'sqlite') {
            $get_table = $this->db()->pdo()->prepare("SELECT name AS TABLE_NAME FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        } else {
            $get_table = $this->db()->pdo()->prepare("SELECT DISTINCT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='$database'");
        }
	    $get_table->execute();
	    $result = $get_table->fetchAll();

        $backup_files = glob(BASE_DIR . '/backups/*.sql.gz');
        // $backup_files = pathinfo($backup_files);
        return $this->draw('backup.restore.html', ['databases' => htmlspecialchars_array($result), 'files' => htmlspecialchars_array($backup_files)]);
    }

    public function getBackupDatabase()
    {
        // Report all errors
        error_reporting(E_ALL);
        // Set script max execution time
        set_time_limit(9000); // 15 minutes

        if (php_sapi_name() != "cli") {
            echo '<div style="font-family: monospace;padding:10px;">';
        }

        $backupDatabase = new Backup_Database(DBHOST, DBUSER, DBPASS, DBNAME, CHARSET);

        // Option-1: Backup tables already defined above
        $result = $backupDatabase->backupTables(TABLES) ? 'OK' : 'KO';

        // Option-2: Backup changed tables only - uncomment block below
        /*
        $since = '1 day';
        $changed = $backupDatabase->getChangedTables($since);
        if(!$changed){
        $backupDatabase->obfPrint('No tables modified since last ' . $since . '! Quitting..', 1);
        die();
        }
        $result = $backupDatabase->backupTables($changed) ? 'OK' : 'KO';
        */

        $backupDatabase->obfPrint('Backup result: ' . $result, 1);

        // Use $output variable for further processing, for example to send it by email
        $output = $backupDatabase->getOutput();

        if (php_sapi_name() != "cli") {
            echo '</div>';
        }        
        exit();
    }

    public function getRestoreDatabase()
    {
        $file_name = $_GET['filename'];

        // Security: Prevent path traversal
        if (strpos($file_name, '..') !== false || strpos($file_name, '/') !== false) {
             $this->notify('failure', 'Invalid filename.');
             exit();
        }

        define("BACKUP_FILE", $file_name); // Script will autodetect if backup file is gzipped based on .gz extension
        // Report all errors
        error_reporting(E_ALL);
        // Set script max execution time
        set_time_limit(900); // 15 minutes

        if (php_sapi_name() != "cli") {
            echo '<div style="font-family: monospace;padding:10px;">';
        }

        $restoreDatabase = new Restore_Database(DBHOST, DBUSER, DBPASS, DBNAME);
        $result = $restoreDatabase->restoreDb(BACKUP_DIR, BACKUP_FILE) ? 'OK' : 'KO';
        $restoreDatabase->obfPrint("Restoration result: ".$result, 1);

        if (php_sapi_name() != "cli") {
            echo '</div>';
        }        
        exit();
    }

    public function getDeleteDatabase()
    {
        $file_name = $_GET['filename'];

        // Security: Prevent path traversal
        if (strpos($file_name, '..') !== false || strpos($file_name, '/') !== false) {
             $this->notify('failure', 'Invalid filename.');
             exit();
        }

        if (file_exists(BASE_DIR . '/backups/' . $file_name)) {
            unlink(BASE_DIR . '/backups/' . $file_name);
        }
        exit();
    }

    public function apiSettings()
    {

        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'settings')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        try {
            $settings = $this->settings('settings');
            $settings['themes'] = $this->_getThemes();
            $settings['timezones'] = $this->_getTimezones();
            
            return ['status' => 'success', 'data' => $settings];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveSettings()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_write', 'settings')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            foreach ($input as $field => $value) {
                if ($field == 'save') continue;
                
                $this->db('mlite_settings')
                    ->where('module', 'settings')
                    ->where('field', $field)
                    ->save(['value' => $value]);
            }
            
            return ['status' => 'success', 'message' => 'Pengaturan berhasil disimpan.'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Halaman katalog modul berbayar. Katalog diambil dari server lisensi,
     * diverifikasi tanda tangannya, lalu dibandingkan dengan plugin yang
     * benar-benar ada di direktori plugins/.
     */
    /**
     * Pengaturan -> Tampilan Admin.
     *
     * Menampilkan seluruh layout panel yang terpasang, status lisensi, dan
     * harga tema berbayar. Tema yang belum termasuk lisensi tetap tampil
     * (dengan tombol nonaktif) agar pengguna tahu cara mengaktifkannya.
     */
    public function getTampilan()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $license = License::payload();
        $entitled = License::modules();
        $catalog = $this->_catalog(false);
        $catalogEntries = [];

        foreach ($catalog['modules'] as $entry) {
            if (isset($entry['slug'])) {
                $catalogEntries[(string) $entry['slug']] = $entry;
            }
        }

        $activeDir = AdminTheme::dir();
        $layouts = [];

        foreach (AdminTheme::available() as $layout) {
            $slug = $layout['requires'];
            $owned = $slug === '' || in_array('*', $entitled, true) || in_array($slug, $entitled, true);
            $pricing = isset($catalogEntries[$slug]['pricing']) && is_array($catalogEntries[$slug]['pricing'])
                ? $catalogEntries[$slug]['pricing']
                : $layout['pricing'];
            $price = $this->_pricingDisplay(['pricing' => $pricing]);

            $layouts[] = array_merge($layout, [
                'owned' => $owned,
                'active' => $layout['dir'] === $activeDir,
                'price' => $price['monthly'],
                'price_yearly' => $price['yearly'],
                'price_note' => $price['note'],
                'thumb_url' => url(THEMES . '/' . $layout['dir'] . '/' . $layout['thumb']),
                'license_label' => $slug === '' ? 'Gratis' : ($owned ? 'Termasuk lisensi' : 'Berbayar'),
                // Berkas tampilan plugin yang dibawa tema ini (override view).
                'view_overrides' => AdminTheme::viewOverrides($layout['dir'])
            ]);
        }

        return $this->draw('tampilan.html', [
            'layouts' => htmlspecialchars_array($layouts),
            'active_dir' => $activeDir,
            'requested_dir' => AdminTheme::requested(),
            'locked' => AdminTheme::reason() === 'license',
            'license_ok' => $license !== null,
            'license_id' => $license !== null && isset($license['id']) ? (string) $license['id'] : '',
            'license_exp' => $license !== null && isset($license['exp']) ? date('d-m-Y', (int) $license['exp']) : '',
            'license_modules' => !empty($entitled) ? implode(', ', $entitled) : '-',
            'url_save' => url([ADMIN, 'settings', 'tampilan']),
            'url_general' => url([ADMIN, 'settings', 'general']) . '#status-aplikasi'
        ]);
    }

    /**
     * Simpan pilihan layout panel. Tema berbayar ditolak bila entitlement
     * tidak ada, sehingga pilihan tidak bisa dipaksa lewat POST.
     */
    public function postTampilan()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $selected = basename(trim((string) isset_or($_POST['layout'])));
        $layout = null;

        foreach (AdminTheme::available() as $item) {
            if ($item['dir'] === $selected) {
                $layout = $item;
                break;
            }
        }

        if ($layout === null) {
            $this->notify('failure', 'Tema yang dipilih tidak tersedia.');
            redirect(url([ADMIN, 'settings', 'tampilan']));
        }

        if ($layout['requires'] !== '' && !License::can($layout['requires'])) {
            $this->notify('failure', 'Tema %s memerlukan lisensi aktif. Masukkan token lisensi di Pengaturan -> Umum -> Status Aplikasi.', $layout['name']);
            redirect(url([ADMIN, 'settings', 'tampilan']));
        }

        $exists = $this->db('mlite_settings')->where('module', 'settings')->where('field', 'admin_theme_layout')->oneArray();

        if ($exists) {
            $saved = $this->db('mlite_settings')->where('module', 'settings')->where('field', 'admin_theme_layout')->save(['value' => $layout['dir']]);
        } else {
            $saved = $this->db('mlite_settings')->save(['module' => 'settings', 'field' => 'admin_theme_layout', 'value' => $layout['dir']]);
        }

        if ($saved) {
            $this->notify('success', 'Tampilan admin diatur ke %s.', $layout['name']);
        } else {
            $this->notify('failure', 'Tampilan admin gagal disimpan.');
        }

        redirect(url([ADMIN, 'settings', 'tampilan']));
    }

    /**
     * Rute lama `settings/modul` tetap dilayani agar bookmark dan tautan yang
     * sudah beredar tidak berakhir 404.
     */
    public function getModul()
    {
        redirect(url([ADMIN, 'settings', 'toko']));
    }

    public function getToko()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $catalog = $this->_catalog(false);
        $license = License::payload();
        $entitled = License::modules();
        $modules = [];

        foreach ($catalog['modules'] as $module) {
            $slug = isset($module['slug']) ? (string) $module['slug'] : '';

            if (!preg_match('/^[a-z0-9_]{2,50}$/', $slug)) {
                continue;
            }

            $installed = $this->_installedVersion($slug);
            $latest = isset($module['latest']) ? (string) $module['latest'] : '';

            if ($installed === '') {
                $status = 'Belum terpasang';
                $statusClass = 'default';
            } elseif ($latest !== '' && version_compare($latest, $installed, '>')) {
                $status = 'Update tersedia';
                $statusClass = 'warning';
            } else {
                $status = 'Terpasang';
                $statusClass = 'success';
            }

            $owned = in_array('*', $entitled, true) || in_array($slug, $entitled, true);
            $pricing = $this->_pricingDisplay($module);

            $type = isset($module['type']) ? (string) $module['type'] : 'plugin';

            $modules[] = [
                'slug' => $slug,
                'type' => in_array($type, ['theme', 'admin_theme'], true) ? 'Tema' : 'Modul',
                'name' => isset($module['name']) && trim((string) $module['name']) !== '' ? (string) $module['name'] : $slug,
                'installed' => $installed !== '' ? $installed : '-',
                'latest' => $latest !== '' ? $latest : '-',
                'status' => $status,
                'status_class' => $statusClass,
                'owned_text' => $owned ? 'Termasuk lisensi' : 'Tidak termasuk',
                'owned_class' => $owned ? 'success' : 'default',
                'size' => !empty($module['size_bytes']) ? number_format(((int) $module['size_bytes']) / 1024, 0, ',', '.') . ' KB' : '-',
                'min_core' => isset($module['min_core']) ? (string) $module['min_core'] : '',
                'requires' => isset($module['requires']) && is_array($module['requires']) ? implode(', ', $module['requires']) : '',
                'price' => $pricing['monthly'],
                'price_yearly' => $pricing['yearly'],
                'price_note' => $pricing['note'],
                'url_install' => ($owned && $statusClass !== 'success') ? url([ADMIN, 'settings', 'tokoinstall', $slug]) : '',
                'install_label' => $installed === '' ? 'Pasang' : 'Perbarui'
            ];
        }

        usort($modules, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        return $this->draw('modul.html', [
            'modules' => htmlspecialchars_array($modules),
            'total' => count($modules),
            'server' => $catalog['server'],
            'fetched_at' => $catalog['fetched_at'],
            'signature_ok' => $catalog['signature_ok'],
            'error' => $catalog['error'],
            'license_ok' => $license !== null,
            'license_id' => $license !== null && isset($license['id']) ? $license['id'] : '',
            'license_exp' => $license !== null && isset($license['exp']) ? date('d-m-Y', (int) $license['exp']) : '',
            'license_modules' => !empty($entitled) ? implode(', ', $entitled) : '-',
            'url_refresh' => url([ADMIN, 'settings', 'toko']),
            'url_general' => url([ADMIN, 'settings', 'general']) . '#status-aplikasi'
        ]);
    }

    /**
     * Format harga modul dari katalog server lisensi. Harga tahunan memakai
     * nilai `yearly` pada katalog; bila tidak ada, dihitung dari harga
     * bulanan dikali jumlah bulan bayar (setelah diskon bonus).
     */
    private function _pricingDisplay(array $module)
    {
        $pricing = isset($module['pricing']) && is_array($module['pricing']) ? $module['pricing'] : [];
        $monthly = isset($pricing['monthly']) ? (int) $pricing['monthly'] : 0;

        if ($monthly <= 0) {
            return ['monthly' => '', 'yearly' => '', 'note' => ''];
        }

        $currency = isset($pricing['currency']) ? strtoupper(trim((string) $pricing['currency'])) : 'IDR';
        $symbol = $currency === 'IDR' ? 'Rp' : $currency;

        $yearlyMonths = isset($pricing['yearly_months']) ? (int) $pricing['yearly_months'] : 12;

        if ($yearlyMonths < 1) {
            $yearlyMonths = 12;
        }

        $bonusMonths = isset($pricing['bonus_months']) ? (int) $pricing['bonus_months'] : 0;

        if ($bonusMonths < 0 || $bonusMonths >= $yearlyMonths) {
            $bonusMonths = 0;
        }

        $yearly = isset($pricing['yearly']) ? (int) $pricing['yearly'] : 0;

        if ($yearly <= 0) {
            $yearly = $monthly * ($yearlyMonths - $bonusMonths);
        }

        $money = function ($amount) use ($symbol) {
            return $symbol . ' ' . number_format((float) $amount, 0, ',', '.');
        };

        return [
            'monthly' => $money($monthly) . ' / bulan',
            'yearly' => $money($yearly) . ' / tahun',
            'note' => $bonusMonths > 0
                ? 'Diskon ' . $bonusMonths . ' bulan (' . $money($monthly * $bonusMonths) . ')'
                : ''
        ];
    }

    public function postModul()
    {
        redirect(url([ADMIN, 'settings', 'toko']));
    }

    public function postToko()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $catalog = $this->_catalog(true);

        if ($catalog['signature_ok']) {
            $this->notify('success', 'Katalog dimuat: %d item.', $catalog['total']);
        } else {
            $this->notify('failure', 'Katalog gagal dimuat: %s', $catalog['error'] !== '' ? $catalog['error'] : 'data tidak lolos pemeriksaan');
        }

        redirect(url([ADMIN, 'settings', 'toko']));
    }

    /**
     * Pasang/perbarui satu modul langsung dari panel: aktivasi ke server
     * lisensi, unduh, verifikasi penuh, lalu ekstrak ke plugins/<slug>.
     */
    public function postTokoinstall($slug = null)
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'settings', 'manage']));
        }

        $slug = strtolower(trim((string) $slug));

        if (!preg_match('/^[a-z0-9_]{2,50}$/', $slug)) {
            $this->notify('failure', 'Slug modul tidak valid.');
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $license = License::payload();

        if ($license === null) {
            $this->notify('failure', 'Lisensi belum aktif. Isi token lisensi di Pengaturan -> Umum -> Status Aplikasi.');
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        if (!License::hasModule($license, $slug)) {
            $this->notify('failure', 'Modul %s tidak termasuk dalam lisensi Anda.', $slug);
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $release = $this->_latestRelease($slug);

        if ($release === null) {
            $this->notify('failure', 'Versi modul %s belum tersedia. Coba muat ulang daftar modul.', $slug);
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $version = (string) $release['version'];
        $installed = $this->_installedVersion($slug);

        if ($installed !== '' && !version_compare($version, $installed, '>')) {
            $this->notify('success', 'Modul %s sudah versi terbaru (%s).', $slug, $installed);
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $token = trim((string) $this->settings('settings', 'license'));
        $server = $this->_licenseServer();
        $installId = $this->_licenseInstallId();
        $activationCode = isset($_POST['activation_code']) ? trim((string) $_POST['activation_code']) : '';

        if ($activationCode !== '' && !preg_match('/^[A-Za-z0-9-]{12,32}$/', $activationCode)) {
            $this->notify('failure', 'Format kode aktivasi tidak valid (contoh: XXXX-XXXX-XXXX-XXXX).');
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $activation = json_encode([
            'token' => $token,
            'code' => $activationCode,
            'slug' => $slug,
            'version' => $version,
            'install_id' => $installId,
            'domain' => isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''
        ], JSON_UNESCAPED_SLASHES);

        list($code, $body) = $this->_httpPost($server . '/license-api/activate', $activation);
        $response = json_decode($body, true);

        if ($code !== 200 || !is_array($response) || empty($response['ok']) || empty($response['download_url'])) {
            $message = is_array($response) && isset($response['error']) ? $response['error'] : 'HTTP ' . $code;
            $this->notify('failure', 'Aktivasi ditolak: %s', $message);
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        if (!hash_equals((string) $release['zip_sha256'], (string) $response['sha256'])) {
            $this->notify('failure', 'Berkas modul tidak sama dengan yang tercatat. Pemasangan dibatalkan.');
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $publicKey = $this->_catalogPublicKey();

        if ($publicKey === false) {
            $this->notify('failure', 'Pemeriksaan berkas modul belum siap di server ini. Hubungi penyedia layanan mLITE.');
            redirect(url([ADMIN, 'settings', 'toko']));
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mlite-module-');

        try {
            $this->_download((string) $response['download_url'], $tmp);

            $package = ModulePackage::verify($tmp, [
                'slug' => $slug,
                'version' => $version,
                'zip_sha256' => (string) $release['zip_sha256'],
                'manifest_sha256' => isset($response['manifest_sha256']) ? (string) $response['manifest_sha256'] : ''
            ], $publicKey);

            $isTheme = isset($package['root']) && $package['root'] === 'themes';

            $result = ModulePackage::install(
                $package['files'],
                $slug,
                $isTheme ? THEMES : MODULES,
                $isTheme ? 'themes' : 'plugins'
            );

            $this->notify(
                'success',
                'Modul %s %s terpasang di %s.%s',
                $slug,
                $version,
                $result['target'],
                $result['backup'] !== null ? ' Versi lama dicadangkan di ' . $result['backup'] . '.' : ''
            );
        } catch (\RuntimeException $e) {
            $this->notify('failure', 'Pemasangan %s dibatalkan: %s', $slug, $e->getMessage());
        } catch (\Throwable $e) {
            $this->notify('failure', 'Pemasangan %s gagal: %s', $slug, $e->getMessage());
        } finally {
            @unlink($tmp);
        }

        redirect(url([ADMIN, 'settings', 'toko']));
    }

    private function _catalogEntry($slug)
    {
        $catalog = $this->_catalog(false);

        foreach ($catalog['modules'] as $module) {
            if (isset($module['slug']) && (string) $module['slug'] === $slug) {
                return $module;
            }
        }

        return null;
    }

    private function _latestRelease($slug)
    {
        $catalog = $this->_catalog(false);

        foreach ($catalog['modules'] as $module) {
            if (!isset($module['slug']) || (string) $module['slug'] !== $slug) {
                continue;
            }

            $releases = isset($module['releases']) && is_array($module['releases']) ? $module['releases'] : [];
            usort($releases, function ($a, $b) {
                return version_compare((string) $b['version'], (string) $a['version']);
            });

            return empty($releases) ? null : $releases[0];
        }

        return null;
    }

    private function _licenseInstallId()
    {
        $row = $this->db('mlite_settings')->where('module', 'settings')->where('field', 'license_install_id')->oneArray();
        $id = !empty($row) && isset($row['value']) ? trim((string) $row['value']) : '';

        if ($id !== '') {
            return $id;
        }

        $id = substr(hash('sha256', php_uname('n') . '|' . BASE_DIR . '|' . bin2hex(random_bytes(8))), 0, 32);

        if (!empty($row)) {
            $this->db('mlite_settings')->where('module', 'settings')->where('field', 'license_install_id')->save(['value' => $id]);
        } else {
            $this->db('mlite_settings')->save(['module' => 'settings', 'field' => 'license_install_id', 'value' => $id]);
        }

        return $id;
    }

    private function _httpPost($url, $body)
    {
        if (!function_exists('curl_init')) {
            return [0, ''];
        }

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'mLITE/' . (defined('MLITE_VERSION') ? MLITE_VERSION : 'license')
        ]);

        $response = curl_exec($handle);
        $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        return [$code, is_string($response) ? $response : ''];
    }

    private function _download($url, $destination)
    {
        $handle = fopen($destination, 'wb');

        if ($handle === false) {
            throw new \RuntimeException('Tidak dapat menulis berkas sementara.');
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_USERAGENT => 'mLITE/' . (defined('MLITE_VERSION') ? MLITE_VERSION : 'license')
        ]);

        $ok = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        fclose($handle);

        if ($ok === false || $code !== 200) {
            throw new \RuntimeException('Unduhan gagal (HTTP ' . $code . ').');
        }
    }

    /**
     * Ambil katalog dari cache, atau muat ulang dari server lisensi bila
     * diminta. Katalog hanya disimpan setelah tanda tangannya sah.
     */
    private function _catalog($force = false)
    {
        $dir = BASE_DIR . '/tmp/license-catalog';
        $catalogFile = $dir . '/catalog.json';
        $metaFile = $dir . '/meta.json';

        $result = [
            'modules' => [],
            'total' => 0,
            'server' => $this->_licenseServer(),
            'fetched_at' => '',
            'signature_ok' => false,
            'error' => ''
        ];

        if (is_file($catalogFile)) {
            $doc = json_decode((string) file_get_contents($catalogFile), true);
            $meta = is_file($metaFile) ? json_decode((string) file_get_contents($metaFile), true) : null;

            if (is_array($doc) && is_array($meta)) {
                $result['modules'] = isset($doc['modules']) && is_array($doc['modules']) ? $doc['modules'] : [];
                $result['total'] = count($result['modules']);
                $result['fetched_at'] = isset($meta['fetched_at']) ? (string) $meta['fetched_at'] : '';
                $result['signature_ok'] = !empty($meta['signature_ok']);
                $result['server'] = isset($meta['server']) ? (string) $meta['server'] : $result['server'];

                if (!$force) {
                    return $result;
                }
            }
        }

        $fetch = $this->_fetchCatalog();

        if (!$fetch['ok']) {
            $result['error'] = $fetch['error'];
            return $result;
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        @file_put_contents($catalogFile, $fetch['body']);
        @file_put_contents($metaFile, json_encode([
            'server' => $fetch['server'],
            'fetched_at' => date('d-m-Y H:i'),
            'signature_ok' => true
        ], JSON_UNESCAPED_SLASHES));

        $result['modules'] = isset($fetch['doc']['modules']) && is_array($fetch['doc']['modules']) ? $fetch['doc']['modules'] : [];
        $result['total'] = count($result['modules']);
        $result['server'] = $fetch['server'];
        $result['fetched_at'] = date('d-m-Y H:i');
        $result['signature_ok'] = true;
        $result['error'] = '';

        return $result;
    }

    private function _fetchCatalog()
    {
        $server = $this->_licenseServer();
        $failure = ['ok' => false, 'server' => $server, 'error' => '', 'body' => '', 'doc' => []];

        $key = $this->_catalogPublicKey();

        if ($key === false) {
            $failure['error'] = 'Pemeriksaan daftar modul belum disiapkan di server ini. Hubungi penyedia layanan mLITE.';
            return $failure;
        }

        list($code, $body) = $this->_http($server . '/license-api/modules.json');

        if ($code !== 200 || $body === '') {
            $failure['error'] = 'Server lisensi tidak merespons (HTTP ' . $code . ').';
            return $failure;
        }

        list($sigCode, $sigBody) = $this->_http($server . '/license-api/modules.json.sig');

        if ($sigCode !== 200 || $sigBody === '') {
            $failure['error'] = 'Berkas pemeriksaan daftar modul tidak dapat diunduh (HTTP ' . $sigCode . ').';
            return $failure;
        }

        $signature = base64_decode(trim($sigBody), true);
        $valid = $signature !== false
            && strlen($signature) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($signature, $body, $key);

        if (!$valid) {
            $failure['error'] = 'Daftar modul tidak lolos pemeriksaan keamanan, jadi tidak disimpan.';
            return $failure;
        }

        $doc = json_decode($body, true);

        if (!is_array($doc) || !isset($doc['format']) || $doc['format'] !== 'mlite-catalog/1') {
            $failure['error'] = 'Format daftar modul tidak dikenali.';
            return $failure;
        }

        return ['ok' => true, 'server' => $server, 'error' => '', 'body' => $body, 'doc' => $doc];
    }

    private function _http($url)
    {
        if (!function_exists('curl_init')) {
            return [0, ''];
        }

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
            CURLOPT_USERAGENT => 'mLITE/' . (defined('MLITE_VERSION') ? MLITE_VERSION : 'license')
        ]);

        $body = curl_exec($handle);
        $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        return [$code, is_string($body) ? $body : ''];
    }

    private function _licenseServer()
    {
        $env = function_exists('env') ? env('LICENSE_SERVER_URL') : false;

        if (!is_string($env) || trim($env) === '') {
            $env = getenv('LICENSE_SERVER_URL');
        }

        if (is_string($env) && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }

        if (defined('LICENSE_SERVER_URL') && LICENSE_SERVER_URL !== '') {
            return rtrim((string) LICENSE_SERVER_URL, '/');
        }

        return 'https://mlite.id';
    }

    private function _catalogPublicKey()
    {
        $encoded = '';
        $env = function_exists('env') ? env('RELEASE_PUBLIC_KEY') : false;

        if (!is_string($env) || trim($env) === '') {
            $env = getenv('RELEASE_PUBLIC_KEY');
        }

        if (is_string($env) && trim($env) !== '') {
            $encoded = trim($env);
        } elseif (defined('RELEASE_PUBLIC_KEY') && RELEASE_PUBLIC_KEY !== '') {
            $encoded = RELEASE_PUBLIC_KEY;
        } elseif (defined('LICENSE_PUBLIC_KEY')) {
            $encoded = LICENSE_PUBLIC_KEY;
        }

        $key = base64_decode(trim((string) $encoded), true);

        return ($key !== false && strlen($key) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) ? $key : false;
    }

    private function _installedVersion($slug)
    {
        if (!preg_match('/^[a-z0-9_]{2,50}$/', (string) $slug)) {
            return '';
        }

        // Tema layout admin menyimpan versinya di manifest.json.
        $themeManifest = THEMES . '/' . $slug . '/manifest.json';

        if (is_file($themeManifest)) {
            $manifest = json_decode((string) @file_get_contents($themeManifest), true);

            return is_array($manifest) && isset($manifest['version']) ? trim((string) $manifest['version']) : '';
        }

        if (!is_file(MODULES . '/' . $slug . '/Info.php')) {
            return '';
        }

        try {
            $info = $this->core->getModuleInfo($slug);
        } catch (\Throwable $e) {
            return '';
        }

        return is_array($info) && isset($info['version']) ? trim((string) $info['version']) : '';
    }

    private function _addHeaderFiles()
    {
      $this->core->addCSS(url('assets/css/bootstrap-colorpicker.css'));
      $this->core->addJS(url('assets/jscripts/bootstrap-colorpicker.js'), 'footer');
    }

}
