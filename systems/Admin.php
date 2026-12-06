<?php
namespace Systems;

class Admin extends Main
{
    private $assign = [];
    private $registerPage = [];
    public $module = null;

    public function __construct()
    {
        parent::__construct();

        // Modul lama memakai "cari", modul daftar pasien memakai "q". Keduanya
        // diterima di semua modul tanpa mengubah perilaku yang sudah berjalan.
        alias_search_params();

        $this->router->set('logout', function () {
            $this->logout();
        });
    }

    public function drawTheme($file)
    {

        $username = '';
        $access = '';
        $this->assign['username'] = '';

        if(isset_or($_SESSION['mlite_user']) == '') {
          $id = 1;
        } else {
          $id = $_SESSION['mlite_user'];
        }

        if($this->db('mlite_users')->where('id', $id)->oneArray()) {
          $username = $this->getUserInfo('fullname', $id, true);
          $access = $this->getUserInfo('access');
          $this->assign['username']      = !empty($username) ? $username : $this->getUserInfo('username');
        }

        $this->assign['tanggal']       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $this->assign['notify']        = $this->getNotify();
        $this->assign['powered']       = 'Powered by <a href="https://mlite.id/">mLITE</a>';
        $this->assign['path']          = url();
        $this->assign['nama_instansi'] = $this->settings->get('settings.nama_instansi');
        $this->assign['logo'] = $this->settings->get('settings.logo');
        $this->assign['wallpaper'] = $this->settings->get('settings.wallpaper');
        $this->assign['theme_admin'] = $this->settings->get('settings.theme_admin');
        $this->assign['admin_theme'] = \Systems\Lib\AdminTheme::dir();
        $this->assign['admin_theme_locked'] = \Systems\Lib\AdminTheme::reason() === 'license';
        $this->assign['version']       = $this->settings->get('settings.version');
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        $this->assign['update_access'] = ($access == 'all') || in_array('settings', explode(',', $access)) ? true : false;

        // Level 1: hanya dipakai layar login untuk mengingat user terakhir.
        // Tidak berpengaruh pada sesi yang sedang berjalan.
        $this->assign['locked_user'] = empty($_SESSION['mlite_user']) ? $this->getLockedUserFromCookie() : null;

        $this->assign['header'] = isset_or($this->appends['header'], ['']);
        $this->assign['footer'] = isset_or($this->appends['footer'], ['']);

        $this->assign['pasien_access'] = ($access == 'all') || in_array('pasien', explode(',', $access)) ? true : false;
        $this->assign['module_pasien'] = $this->db('mlite_modules')->where('dir', 'pasien')->oneArray();
        $this->assign['oral_diagnostic_access'] = ($access == 'all') || in_array('oral_diagnostic', explode(',', $access)) ? true : false;
        $this->assign['module_oral_diagnostic'] = $this->db('mlite_modules')->where('dir', 'oral_diagnostic')->oneArray();
        $this->assign['igd_access'] = ($access == 'all') || in_array('igd', explode(',', $access)) ? true : false;
        $this->assign['module_igd'] = $this->db('mlite_modules')->where('dir', 'igd')->oneArray();
        $this->assign['rawat_jalan_access'] = ($access == 'all') || in_array('rawat_jalan', explode(',', $access)) ? true : false;
        $this->assign['module_rawat_jalan'] = $this->db('mlite_modules')->where('dir', 'rawat_jalan')->oneArray();
        $this->assign['rawat_inap_access'] = ($access == 'all') || in_array('rawat_inap', explode(',', $access)) ? true : false;
        $this->assign['module_rawat_inap'] = $this->db('mlite_modules')->where('dir', 'rawat_inap')->oneArray();
        $this->assign['module_apotek_ralan'] = $this->db('mlite_modules')->where('dir', 'apotek_ralan')->oneArray();
        $this->assign['apotek_ralan_access'] = ($access == 'all') || in_array('apotek_ralan', explode(',', $access)) ? true : false;
        $this->assign['module_laboratorium'] = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
        $this->assign['laboratorium_access'] = ($access == 'all') || in_array('laboratorium', explode(',', $access)) ? true : false;
        $this->assign['module_radiologi'] = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();
        $this->assign['radiologi_access'] = ($access == 'all') || in_array('radiologi', explode(',', $access)) ? true : false;
        // Pusat Notifikasi berasal dari modul rme_pro; tema menampilkannya hanya bila aktif.
        $this->assign['module_rme_pro'] = $this->db('mlite_modules')->where('dir', 'rme_pro')->oneArray();

        $this->assign['dokter_igd_access'] = ($access == 'all') || in_array('dokter_igd', explode(',', $access)) ? true : false;
        $this->assign['dokter_ralan_access'] = ($access == 'all') || in_array('dokter_ralan', explode(',', $access)) ? true : false;
        $this->assign['dokter_ranap_access'] = ($access == 'all') || in_array('dokter_ranap', explode(',', $access)) ? true : false;
        $this->assign['cek_anjungan'] = $this->db('mlite_modules')->where('dir', 'anjungan')->oneArray();

        $this->assign['poliklinik'] = '';
        if($this->assign['cek_anjungan']) {
          $this->assign['poliklinik'] = $this->_getPoliklinik($this->settings->get('anjungan.display_poli'));
        }

        $this->assign['presensi'] = $this->db('mlite_modules')->where('dir', 'presensi')->oneArray();

        $this->tpl->set('mlite', $this->assign);
        echo $this->tpl->draw(THEMES.'/'.$this->assign['admin_theme'].'/'.$file, true);
    }

    public function loadModule($name, $method, $params = [])
    {
        $row = $this->module->{$name};
        $userAccess = (string) ($this->getUserInfo('access') ?? '');
        $userAccessList = array_filter(explode(',', $userAccess));

        if ($row && ($details = $this->getModuleInfo($name))) {
            // Modul berbayar hanya berjalan bila tercantum di lisensi.
            if (!empty($details['requires']) && !\Systems\Lib\License::can($name)) {
                http_response_code(403);
                $this->setNotify('failure', "Modul '%s' belum termasuk dalam lisensi Anda.", $name);
                $this->tpl->set('module', [
                    'name' => 'Lisensi Diperlukan',
                    'dir' => $name,
                    'content' => '<div class="alert alert-danger">Modul <b>' . htmlspecialchars($name) . '</b> memerlukan lisensi aktif. Buka <b>Pengaturan &rarr; Umum &rarr; Status Aplikasi</b> untuk memasukkan token lisensi.</div>',
                ]);
                return;
            }

            if (($userAccess === 'all') || in_array($name, $userAccessList, true)) {
                // Catat otomatis akses baca & cetak e-RM ke mlite_rme_access_logs
                \Systems\Lib\RmeService::captureRequestAccess($this, $name, (string) $method, array_values($params));

                $anyMethod = 'any'.ucfirst($method);
                $method = strtolower($_SERVER['REQUEST_METHOD']).ucfirst($method);

                if (method_exists($this->module->{$name}, $method)) {
                    $details['content'] = $this->module->{$name}->{$method}(...array_values($params));
                } elseif (method_exists($this->module->{$name}, $anyMethod)) {
                    $details['content'] = $this->module->{$name}->{$anyMethod}(...array_values($params));
                } else {
                    http_response_code(404);
                    $this->setNotify('failure', "[@{$method}] Alamat yang Anda minta tidak ada.");
                    $details['content'] = null;
                }

                $details['dir'] = parseUrl()[0];

                $this->tpl->set('module', $details);
            } else {
                http_response_code(403);
                $this->setNotify('failure', "Akses ke modul '{$name}' ditolak.");
                $this->tpl->set('module', [
                    'name' => 'Forbidden',
                    'dir' => $name,
                    'content' => '<div class="alert alert-danger">Akses modul ditolak.</div>',
                ]);
            }
        } else {
            http_response_code(404);
            $this->setNotify('failure', "Modul '{$name}' tidak ditemukan.");
            $this->tpl->set('module', [
                'name' => 'Not Found',
                'dir' => $name,
                'content' => '<div class="alert alert-danger">Modul tidak ditemukan.</div>',
            ]);
        }
    }

    public function createNav($activeModule, $activeMethod)
    {
        $nav = [];
        $modules = $this->module->getArray();

        if($_SESSION['mlite_user'] == '') {
          $id = 1;
        } else {
          $id = $_SESSION['mlite_user'];
        }

        $userAccess = (string) ($this->getUserInfo('access', $id, $refresh = false) ?? '');
        $userAccessList = array_filter(explode(',', $userAccess));
        if ($userAccess !== 'all') {
            $modules = array_intersect_key($modules, array_fill_keys($userAccessList, null));
        }

        foreach ($modules as $dir => $module) {
            $subnav     = $this->getModuleNav($dir);
            $details    = $this->getModuleInfo($dir);

            if (isset($details['pages'])) {
                foreach ($details['pages'] as $pageName => $pageSlug) {
                    $this->registerPage($pageName, $pageSlug);
                }
            }
            if ($subnav) {
                if ($activeModule == $dir) {
                    $activeElement = 'active';
                } else {
                    $activeElement = null;
                }

                $subnavURLs = [];
                foreach ($subnav as $key => $val) {
                    if (($activeModule == $dir) && isset($activeMethod) && ($activeMethod == $val)) {
                        $activeSubElement = 'active';
                    } else {
                        $activeSubElement = null;
                    }

                    $subnavURLs[] = [
                        'name'      => $key,
                        'url'       => url([ADMIN, $dir, $val]),
                        'active'    => $activeSubElement,
                    ];
                }

                if (count($subnavURLs) == 1) {
                    $moduleURL = $subnavURLs[0]['url'];
                    $subnavURLs = [];
                } else {
                    $moduleURL = $subnavURLs[0]['url'];
                }

                $nav[] = [
                    'dir'       => $dir,
                    'name'      => $details['name'],
                    'category'  => $details['category'], 
                    'icon'      => $details['icon'],
                    'desc'      => $details['description'],
                    'url'       => $moduleURL,
                    'active'    => $activeElement,
                    'subnav'    => $subnavURLs,
                ];
            }
        }
        $this->assign['nav'] = $nav;
    }

    public function getModuleInfo($dir)
    {
        $file = MODULES.'/'.$dir.'/Info.php';
        $core = $this;

        if (file_exists($file)) {
            return include($file);
        } else {
            return false;
        }
    }

    public function getModuleNav($dir)
    {
        if ($this->module->has($dir)) {
            return $this->module->{$dir}->navigation();
        }

        return false;
    }

    /**
     * Call module method with parameters
     * Compatible with PHP 8+ variadic parameters
     * 
     * @param string $name Module name
     * @param string $method Method name
     * @param array $params Parameters array
     * @return mixed
     */
    public function getModuleMethod(string $name, string $method, array $params = [])
    {
        if (method_exists($this->module->{$name}, $method)) {
            return $this->module->{$name}->{$method}(...array_values($params));
        }

        $this->setNotify('failure', "[@{$method}] Alamat yang Anda minta tidak ada.");
        return false;
    }

    public function login($username, $password, $remember_me = false)
    {
        // Check attempt
        $attempt = $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->oneArray();

        // Create attempt if does not exist
        if($this->settings->get('settings.keamanan') == 'ya') {
            if (!$attempt) {
            $this->db('mlite_login_attempts')->save(['ip' => $_SERVER['REMOTE_ADDR'], 'attempts' => 0]);
            $attempt = ['ip' => $_SERVER['REMOTE_ADDR'], 'attempts' => 0, 'expires' => 0];
            } else {
                $attempt['attempts'] = intval($attempt['attempts']);
                $attempt['expires'] = intval($attempt['expires']);
            }
        }

        // Is IP blocked?
        if($this->settings->get('settings.keamanan') == 'ya') {
          if ((time() - $attempt['expires']) < 0) {
              $this->setNotify('failure', sprintf('Batas maksimum login tercapai. Tunggu %s menit untuk coba lagi.', ceil(($attempt['expires']-time())/60)));
              return false;
          }
        }

        $row = $this->db('mlite_users')->where('username', $username)->oneArray();

        if ($row && password_verify(trim($password), $row['password'])) {
            // Reset fail attempts for this IP
            $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['attempts' => 0]);

            // Check if OTP Login is enabled
            if ($this->settings->get('settings.login_otp') === 'ya') {
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expiresAt = date('Y-m-d H:i:s', time() + (10 * 60));
                
                // Save OTP to DB
                $this->db('mlite_users')->where('id', $row['id'])->save(['otp_code' => $otp, 'otp_expires' => $expiresAt]);

                // Set session variables for OTP pending state
                $_SESSION['mlite_otp_pending'] = true;
                $_SESSION['mlite_otp_user_id'] = $row['id'];
                if ($remember_me) {
                    $_SESSION['mlite_otp_remember_me'] = true;
                }

                try {
                    // Send OTP to WhatsApp mapped from dokter/petugas.no_telp
                    $number = '';
                    $uname = trim((string)$row['username']);
                    $dokter = $this->db('dokter')->where('kd_dokter', $uname)->oneArray();
                    if (!empty($dokter) && !empty($dokter['no_telp'])) {
                        $number = $dokter['no_telp'];
                    } else {
                        $petugas = $this->db('petugas')->where('nip', $uname)->oneArray();
                        if (!empty($petugas) && !empty($petugas['no_telp'])) {
                            $number = $petugas['no_telp'];
                        }
                    }
                    if (!empty($number)) {
                        $waServer = $this->settings->get('wagateway.server');
                        $waToken = $this->settings->get('wagateway.token');
                        $waSender = $this->settings->get('wagateway.phonenumber');
                        if (!empty($waServer) && !empty($waToken) && !empty($waSender)) {
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, rtrim($waServer, '/') . '/wagateway/kirimpesan');
                            curl_setopt($ch, CURLOPT_POST, 1);
                            $message = 'Kode OTP Anda: ' . $otp . "\nKode ini berlaku 10 menit. JANGAN bagikan kode ini kepada siapapun.";
                            curl_setopt($ch, CURLOPT_POSTFIELDS, 'type=text&api_key=' . urlencode($waToken) . '&sender=' . urlencode($waSender) . '&number=' . urlencode($number) . '&message=' . urlencode($message));
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_exec($ch);
                            curl_close($ch);
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore OTP sending errors
                }

                // Return true, but admin/index.php will catch the OTP pending state
                return true;
            }

            // Normal successful login (no OTP login needed)
            $_SESSION['mlite_user']= $row['id'];
            $_SESSION['token']      = bin2hex(openssl_random_pseudo_bytes(6));
            $_SESSION['userAgent']  = $_SERVER['HTTP_USER_AGENT'];
            $_SESSION['IPaddress']  = $_SERVER['REMOTE_ADDR'];
            $this->setLockedUserCookie($row);

            // Enforce password expiry (30 days) with OTP via WhatsApp
            try {
                $expired = false;
                $expireEnabled = $this->settings->get('settings.password_expire');
                if ($expireEnabled === 'ya') {
                    $expired = true;
                }
                if (!empty($row['password_changed_at'])) {
                    $expired = $expired && ((time() - strtotime($row['password_changed_at'])) > (30 * 24 * 60 * 60));
                }
                if ($expired) {
                    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $expiresAt = date('Y-m-d H:i:s', time() + (10 * 60));
                    $this->db('mlite_users')->where('id', $row['id'])->save(['otp_code' => $otp, 'otp_expires' => $expiresAt]);
                    $_SESSION['mlite_force_change'] = true;
                    // Send OTP to WhatsApp mapped from pegawai.no_telp using username as NIK
                    $number = '';
                    $uname = trim((string)$row['username']);
                    $dokter = $this->db('dokter')->where('kd_dokter', $uname)->oneArray();
                    if (!empty($dokter) && !empty($dokter['no_telp'])) {
                        $number = $dokter['no_telp'];
                    } else {
                        $petugas = $this->db('petugas')->where('nip', $uname)->oneArray();
                        if (!empty($petugas) && !empty($petugas['no_telp'])) {
                            $number = $petugas['no_telp'];
                        }
                    }
                    if (!empty($number)) {
                        $waServer = $this->settings->get('wagateway.server');
                        $waToken = $this->settings->get('wagateway.token');
                        $waSender = $this->settings->get('wagateway.phonenumber');
                        if (!empty($waServer) && !empty($waToken) && !empty($waSender)) {
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, $waServer . '/wagateway/kirimpesan');
                            curl_setopt($ch, CURLOPT_POST, 1);
                            $message = 'Kode OTP Anda: ' . $otp . "\nKode ini berlaku 10 menit. Mohon jangan membagikan kode kepada siapapun.";
                            curl_setopt($ch, CURLOPT_POSTFIELDS, 'type=text&api_key=' . urlencode($waToken) . '&sender=' . urlencode($waSender) . '&number=' . urlencode($number) . '&message=' . urlencode($message));
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_exec($ch);
                            curl_close($ch);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignore OTP errors, proceed with normal login
            }

            if ($remember_me) {
                $token = str_gen(64, "1234567890qwertyuiop[]asdfghjkl;zxcvbnm,./");
                $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

                $this->db('mlite_remember_me')->save(['user_id' => $row['id'], 'token' => $token, 'expiry' => time()+60*60*24*30]);

                setcookie('mlite_remember', $row['id'] . ':' . $token, [
                    'expires' => time() + 60 * 60 * 24 * 365,
                    'path' => '/',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            return true;
        } else {
            if($this->settings->get('settings.keamanan') == 'ya') {
                // Increase attempt
                $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['attempts' => $attempt['attempts']+1]);
                $attempt['attempts'] += 1;

                // ... and block if reached maximum attempts
                if ($attempt['attempts'] % 3 == 0) {
                    $this->db('mlite_login_attempts')->where('ip', $_SERVER['REMOTE_ADDR'])->save(['expires' => strtotime("+10 minutes")]);
                    $attempt['expires'] = strtotime("+10 minutes");

                    $this->setNotify('failure', sprintf('Batas maksimum login tercapai. Tunggu %s menit untuk coba lagi.', ceil(($attempt['expires']-time())/60)));
                } else {
                    $this->setNotify('failure', 'Username atau password salah!');
                }
            } else {
                $this->setNotify('failure', 'Username atau password salah!');
            }

            return false;
        }
    }

    private function logout()
    {
        $_SESSION = [];

        // Delete remember_me token from database and cookie
        if (isset($_COOKIE['mlite_remember'])) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
            $token = explode(':', $_COOKIE['mlite_remember'], 2);
            if (count($token) === 2 && ctype_digit($token[0]) && $token[1] !== '') {
                $this->db('mlite_remember_me')->where('user_id', $token[0])->where('token', $token[1])->delete();
            }
            setcookie('mlite_remember', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        session_unset();
        session_destroy();
        redirect(url());
    }

    private function registerPage($name, $path)
    {
        $this->registerPage[] = ['title' => $name, 'slug' => $path];
    }

    private function _getPoliklinik($kd_poli = null)
    {
        $result = [];
        $rows = $this->db('poliklinik')->toArray();

        if (!$kd_poli) {
            $kd_poliArray = [];
        } else {
            $kd_poliArray = explode(',', $kd_poli);
        }

        foreach ($rows as $row) {
            if (empty($kd_poliArray)) {
                $attr = '';
            } else {
                if (in_array($row['kd_poli'], $kd_poliArray)) {
                    $attr = 'selected';
                } else {
                    $attr = '';
                }
            }
            $result[] = ['kd_poli' => $row['kd_poli'], 'nm_poli' => $row['nm_poli'], 'attr' => $attr];
        }
        return $result;
    }

    public function getRegisteredPages()
    {
        return $this->registerPage;
    }
}
