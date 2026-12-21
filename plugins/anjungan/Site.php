<?php

namespace Plugins\Anjungan;

use Systems\SiteModule;
use Systems\Lib\BpjsService;
use Systems\Lib\KuotaDokterService;
use Systems\Lib\QRCode;
use LZCompressor\LZString;

class Site extends SiteModule
{

    protected $consid;
    protected $secretkey;
    protected $user_key;
    protected $api_url;
    protected $bpjsurl;

    public function init()
    {
      $this->consid = $this->settings->get('settings.BpjsConsID');
      $this->secretkey = $this->settings->get('settings.BpjsSecretKey');
      $this->user_key = $this->settings->get('settings.BpjsUserKey');
      $this->api_url = $this->settings->get('settings.BpjsApiUrl');
      $this->bpjsurl = $this->settings->get('jkn_mobile.BpjsAntrianUrl');
    }

    private function _maskNama($nama)
    {
        $nama = trim((string) $nama);
        if ($nama === '') {
            return $nama;
        }
        return preg_replace_callback('/\S+/u', function ($match) {
            $word = $match[0];
            $len = mb_strlen($word, 'UTF-8');
            if ($len <= 1) {
                return $word;
            }
            return mb_substr($word, 0, 1, 'UTF-8') . str_repeat('*', $len - 1);
        }, $nama);
    }

    private function _maskRowPatientNames(&$row)
    {
        if (isset($row['nm_pasien']) && $row['nm_pasien'] !== '') {
            $row['nm_pasien'] = $this->_maskNama($row['nm_pasien']);
        }
        if (isset($row['dalam_pemeriksaan']['nm_pasien']) && $row['dalam_pemeriksaan']['nm_pasien'] !== '') {
            $row['dalam_pemeriksaan']['nm_pasien'] = $this->_maskNama($row['dalam_pemeriksaan']['nm_pasien']);
        }
        if (!empty($row['selanjutnya']) && is_array($row['selanjutnya'])) {
            foreach ($row['selanjutnya'] as $i => $item) {
                if (isset($item['nm_pasien']) && $item['nm_pasien'] !== '') {
                    $row['selanjutnya'][$i]['nm_pasien'] = $this->_maskNama($item['nm_pasien']);
                }
            }
        }
        return $row;
    }

    public function routes()
    {
        // Auth or IP Restriction Check
        if (strpos($_SERVER['REQUEST_URI'], '/anjungan') !== false) {
            $this->_checkAccess();
        }

        $this->route('anjungan', 'getIndex');
        $this->route('anjungan/pasien', 'getDisplayAPM');
        $this->route('anjungan/loket', 'getDisplayAntrianLoket');
        $this->route('anjungan/loket2', 'getDisplayAntrianLoket2');
        $this->route('anjungan/poli', 'getDisplayAntrianPoli');

        $this->route('anjungan/panggil_loket', 'getAntrianPanggilLoket');


        /* Sumbangan Mbak Kiki Sagira RS Bhayangkara Makassar */
        $this->route('anjungan/display/poli/(:str)', 'getDisplayAntrianPoliSatu');
    		$this->route('anjungan/display/poli/(:str)/(:str)', 'getDisplayAntrianPoliDua');
    		$this->route('anjungan/display/poli/(:str)/(:str)/(:str)', 'getDisplayAntrianPoliTiga');
    		$this->route('anjungan/poli/(:str)/(:str)/(:str)', 'getDisplayAntrianPoliKodex');
        /* End Sumbangan Mbak Kiki Sagira RS Bhayangkara Makassar */

        $this->route('anjungan/poli/(:str)', 'getDisplayAntrianPoliKode');
        $this->route('anjungan/poli/(:str)/(:str)', 'getDisplayAntrianPoliKode');
        $this->route('anjungan/display/poli/(:str)', 'getDisplayAntrianPoliDisplay');
        $this->route('anjungan/display/poli/(:str)/(:str)', 'getDisplayAntrianPoliDisplay');
        $this->route('anjungan/laboratorium', 'getDisplayAntrianLaboratorium');
        $this->route('anjungan/radiologi', 'getDisplayAntrianRadiologi');
        $this->route('anjungan/apotek', 'getDisplayAntrianApotek');
        $this->route('anjungan/apotek/ambilantrian', 'getDisplayAntrianApotekAmbil');
        $this->route('anjungan/ajax', 'getAjax');
        $this->route('anjungan/panggilantrian', 'getPanggilAntrian');
        $this->route('anjungan/panggilpolistatus', 'getAntrianPoliStatus');
        $this->route('anjungan/panggilselesai', 'getPanggilSelesai');
        $this->route('anjungan/simpannorm', 'getSimpanNoRM');
        $this->route('anjungan/setpanggil', 'getSetPanggil');
        $this->route('anjungan/setpanggilnext', 'getSetPanggilNext');
        $this->route('anjungan/setskip', 'getSetSkip');
        $this->route('anjungan/presensi', 'getPresensi');
        $this->route('anjungan/presensi/upload', 'getUpload');
        $this->route('anjungan/bed', 'getDisplayBed');
        $this->route('anjungan/bedm', 'getDisplayBed');
        $this->route('anjungan/sep', 'getSepMandiri');
        $this->route('anjungan/sep/cek', 'getSepMandiriCek');
        $this->route('anjungan/sep/(:int)/(:int)', 'getSepMandiriNokaNorm');
        $this->route('anjungan/sep/bikin/(:str)/(:int)/(:str)', 'getSepMandiriBikin');
        $this->route('anjungan/sep/savesep', 'postSaveSep');
        $this->route('anjungan/sep/cetaksep/(:str)', 'getCetakSEP');
        $this->route('anjungan/checkin/(:str)', 'getDisplayCheckin');
        $this->route('anjungan/daftar/(:str)', 'getDaftarBPJS');
        $this->route('anjungan/jadwaloperasi', 'getDisplayJadwalOperasi');
        //$this->route('anjungan/daftar/baru/(:str)', 'getDaftarBPJS');
    }

    private function _checkAccess()
    {
        // 1. Check if user is logged in
        if (isset($_SESSION['mlite_user'])) {
            return true;
        }

        // 2. Check if IP is local/intranet
        $clientIP = $_SERVER['REMOTE_ADDR'];
        
        // Define local/intranet ranges
        // localhost, 127.0.0.1, ::1
        // 10.0.0.0 - 10.255.255.255
        // 172.16.0.0 - 172.31.255.255
        // 192.168.0.0 - 192.168.255.255
        
        $isLocal = false;

        // Check for IPv6 localhost
        if ($clientIP === '::1') {
            $isLocal = true;
        }
        
        // Check for IPv4
        $ipLong = ip2long($clientIP);

        if ($ipLong !== false) {
            // 127.0.0.0/8
            if (($ipLong & 0xFF000000) === 0x7F000000) {
                $isLocal = true;
            }
            // 10.0.0.0/8
            elseif (($ipLong & 0xFF000000) === 0x0A000000) {
                $isLocal = true;
            }
            // 172.16.0.0/12
            elseif (($ipLong & 0xFFF00000) === 0xAC100000) {
                $isLocal = true;
            }
            // 192.168.0.0/16
            elseif (($ipLong & 0xFFFF0000) === 0xC0A80000) {
                $isLocal = true;
            }
        }

        if (!$isLocal) {
            http_response_code(403);
            $logo = $this->settings->get('settings.logo');
            $instansi = $this->settings->get('settings.nama_instansi');
            $alamat = $this->settings->get('settings.alamat');
            $ip = $_SERVER['REMOTE_ADDR'];
            
            $html = '<!DOCTYPE html>
            <html>
            <head>
                <title>Access Denied - ' . htmlspecialchars($instansi) . '</title>
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <style>
                    body {
                        font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
                        background: #f0f2f5;
                        display: flex;
                        justify-content: center;
                        align-items: center;
                        height: 100vh;
                        margin: 0;
                    }
                    .container {
                        background: white;
                        padding: 40px;
                        border-radius: 12px;
                        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                        text-align: center;
                        max-width: 500px;
                        width: 90%;
                    }
                    .logo {
                        width: 80px;
                        height: auto;
                        margin-bottom: 20px;
                    }
                    h1 {
                        color: #dc3545;
                        font-size: 24px;
                        margin-bottom: 10px;
                    }
                    p {
                        color: #6c757d;
                        line-height: 1.6;
                        margin-bottom: 20px;
                    }
                    .ip-badge {
                        background: #e9ecef;
                        padding: 8px 16px;
                        border-radius: 50px;
                        font-family: monospace;
                        font-weight: bold;
                        color: #495057;
                        display: inline-block;
                        margin-bottom: 20px;
                    }
                    .footer {
                        margin-top: 30px;
                        font-size: 12px;
                        color: #adb5bd;
                        border-top: 1px solid #eee;
                        padding-top: 20px;
                    }
                    .btn {
                        display: inline-block;
                        background: #0d6efd;
                        color: white;
                        padding: 10px 20px;
                        text-decoration: none;
                        border-radius: 6px;
                        transition: background 0.3s;
                    }
                    .btn:hover {
                        background: #0b5ed7;
                    }
                </style>
            </head>
            <body>
                <div class="container">
                    ' . ($logo ? '<img src="' . url($logo) . '" alt="Logo" class="logo">' : '') . '
                    <h1>Akses Ditolak</h1>
                    <div class="ip-badge">IP Anda: ' . htmlspecialchars($ip) . '</div>
                    <p>
                        Maaf, halaman Anjungan hanya dapat diakses melalui jaringan lokal (Intranet) Rumah Sakit atau oleh pengguna yang telah terautentikasi.
                    </p>
                    <a href="' . url(ADMIN.'/login') . '" class="btn">Login Disini</a>
                    <div class="footer">
                        &copy; ' . date('Y') . ' ' . htmlspecialchars($instansi) . '<br>
                        ' . htmlspecialchars($alamat) . '
                    </div>
                </div>
            </body>
            </html>';
            
            die($html);
        }

        return true;
    }

    public function getIndex()
    {
        echo $this->draw('index.html', ['test' => 'Opo iki']);
        exit();
    }

    public function getDisplayAPM()
    {
        $title = 'Anjungan Pasien Mandiri (APM)';
        $logo  = $this->settings->get('settings.logo');
        $poliklinik = $this->db('poliklinik')->where('status', '1')->toArray();
        $carabayar_setting = $this->settings->get('anjungan.carabayar');
        $penjab = [];
        if (!empty($carabayar_setting)) {
            $carabayar = str_replace(",","','", $carabayar_setting);
            $stmt = $this->db()->pdo()->prepare("SELECT * FROM penjab WHERE kd_pj IN ('$carabayar')");
            $stmt->execute();
            $penjab = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }
        if (empty($penjab)) {
            $penjab = $this->db('penjab')->where('status', '1')->toArray();
        }

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_anjungan') ?: 'Selamat Datang di Anjungan Pasien Mandiri ' . ($this->settings->get('settings.nama_instansi') ?: 'Rumah Sakit') . '. Silakan pilih menu layanan yang Anda butuhkan.',
          'display_card2' => $this->settings->get('anjungan.display_card2') ?: 'loket2',
          'nama_loket_1' => $this->settings->get('anjungan.nama_loket_1') ?: 'Loket Pendaftaran 1',
          'nama_loket_2' => $this->settings->get('anjungan.nama_loket_2') ?: 'Loket Pendaftaran 2',
          'poliklinik' => $poliklinik,
          'penjab' => $penjab
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function getAksiLoket()
    {
      switch (isset($_GET['act'])) {
        case 'reseta':
          if (!isset($_GET['antrian'])){
              $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_loket')->update('value',0);
              $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_loket')->update('value',0);
          }
          else {
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_loket')->update('value',$_GET['antrian']);
              $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_loket')->update('value',$_GET['loket']);
          }
          break;

        case 'resetb':
          if (!isset($_GET['antrian'])){
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_cs')->update('value',0);
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_cs')->update('value',0);
          }
          else {
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_cs')->update('value',$_GET['antrian']);
              $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_cs')->update('value',$_GET['loket']);
          }
          break;

        case 'resetc':
          if (!isset($_GET['antrian'])){
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_igd')->update('value',0);
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_igd')->update('value',0);
          }
          else {
            $this->core->db('mlite_settings')->where('module','anjungan')->where('field','no_antrian_igd')->update('value',$_GET['antrian']);
              $this->core->db('mlite_settings')->where('module','anjungan')->where('field','konter_antrian_igd')->update('value',$_GET['loket']);
          }
          break;

        case 'getantriana':
          $tcounter = $this->settings->get('anjungan.no_antrian_loket');
          $_tcounter = $tcounter + 1;

          if (isset($_GET['loket'])) {
            $this->core->db('mlite_antrian_loket')
            ->where('noantrian',$_tcounter)
            ->where('type','Loket')
            ->where('postdate', date('Y-m-d'))
            ->update(['end_time' => date('H:i:s'), 'loket' => $_GET['loket'], 'status' => 1 ]);

            $this->core->db('mlite_settings')
            ->where('module','anjungan')
            ->where('field','no_antrian_loket')
            ->update('value',$_tcounter);

            $this->core->db('mlite_settings')
            ->where('module','anjungan')
            ->where('field','konter_antrian_loket')
            ->update('value',$_GET['loket']);
          }
          echo 'A'.$tcounter;
          break;

        case 'getaudioa' :
          $tcounter = $this->settings->get('anjungan.no_antrian_loket');
          $panjang = strlen($tcounter);

          for ($i = 0; $i < $panjang; $i++) {
            echo '<audio id="suarabela' . $i . '" src="'.url().'/plugins/anjungan/suara/' . substr($tcounter, $i, 1) . '.wav" ></audio>';
          }

          $this->core->db('mlite_antrian_loket')
            ->where('noantrian',$tcounter)
            ->where('type','Loket')
            ->where('postdate', date('Y-m-d'))
            ->update('status',2);

          echo '<audio id="a" src="'.url().'/plugins/anjungan/suara/a.wav"  ></audio>';
          break;

          case 'getantrianb':
            $tcounter = $this->settings->get('anjungan.no_antrian_cs');
            $_tcounter = $tcounter + 1;

            if (isset($_GET['loket'])) {
              $this->core->db('mlite_antrian_loket')
              ->where('noantrian',$_tcounter)
              ->where('type','CS')
              ->where('postdate', date('Y-m-d'))
              ->update(['end_time' => date('H:i:s'), 'loket' => $_GET['loket'], 'status' => 1 ]);

              $this->core->db('mlite_settings')
              ->where('module','anjungan')
              ->where('field','no_antrian_cs')
              ->update('value',$_tcounter);

              $this->core->db('mlite_settings')
              ->where('module','anjungan')
              ->where('field','konter_antrian_cs')
              ->update('value',$_GET['loket']);
            }
            echo 'B'.$tcounter;
            break;

          case 'getaudiob' :
            $tcounter = $this->settings->get('anjungan.no_antrian_cs');
            $panjang = strlen($tcounter);

            for ($i = 0; $i < $panjang; $i++) {
              echo '<audio id="suarabelb' . $i . '" src="'.url().'/plugins/anjungan/suara/' . substr($tcounter, $i, 1) . '.wav" ></audio>';
            }

            $this->core->db('mlite_antrian_loket')
              ->where('noantrian',$tcounter)
              ->where('type','CS')
              ->where('postdate', date('Y-m-d'))
              ->update('status',2);

            echo '<audio id="b" src="'.url().'/plugins/anjungan/suara/b.wav"  ></audio>';
            break;

            case 'getantrianc':
              $tcounter = $this->settings->get('anjungan.no_antrian_igd');
              $_tcounter = $tcounter + 1;

              if (isset($_GET['loket'])) {
                $this->core->db('mlite_antrian_loket')
                ->where('noantrian',$_tcounter)
                ->where('type','IGD')
                ->where('postdate', date('Y-m-d'))
                ->update(['end_time' => date('H:i:s'), 'loket' => $_GET['loket'], 'status' => 1 ]);

                $this->core->db('mlite_settings')
                ->where('module','anjungan')
                ->where('field','no_antrian_igd')
                ->update('value',$_tcounter);

                $this->core->db('mlite_settings')
                ->where('module','anjungan')
                ->where('field','konter_antrian_igd')
                ->update('value',$_GET['loket']);
              }
              echo 'C'.$tcounter;
              break;

            case 'getaudioc' :
              $tcounter = $this->settings->get('anjungan.no_antrian_igd');
              $panjang = strlen($tcounter);

              for ($i = 0; $i < $panjang; $i++) {
                echo '<audio id="suarabelc' . $i . '" src="'.url().'/plugins/anjungan/suara/' . substr($tcounter, $i, 1) . '.wav" ></audio>';
              }

              $this->core->db('mlite_antrian_loket')
                ->where('noantrian',$tcounter)
                ->where('type','IGD')
                ->where('postdate', date('Y-m-d'))
                ->update('status',2);

              echo '<audio id="c" src="'.url().'/plugins/anjungan/suara/c.wav"  ></audio>';
              break;

            case 'getallantriana' :
              $max = $this->core->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type','Loket')->where('postdate', date('Y-m-d'))->oneArray();

              $allantrian = 0;

              if(!empty($max['max_no'])){
                $allantrian = intval($max['max_no']);
              }

              echo $allantrian;
              break;

            case 'getallantrianb' :
              $max = $this->core->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type','CS')->where('postdate', date('Y-m-d'))->oneArray();

              $allantrian = 0;

              if(!empty($max['max_no'])){
                $allantrian = intval($max['max_no']);
              }

              echo $allantrian;
              break;

            case 'getallantrianc' :
              $max = $this->core->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type','IGD')->where('postdate', date('Y-m-d'))->oneArray();

              $allantrian = 0;

              if(!empty($max['max_no'])){
                $allantrian = intval($max['max_no']);
              }

              echo $allantrian;
              break;

        default:
          # code...
          break;
      }

      exit();
    }

    private function _getPenjab($kd_pj = null)
    {
        $result = [];
        $rows = $this->db('penjab')->where('status', '1')->toArray();

        if (!$kd_pj) {
            $kd_pjArray = [];
        } else {
            $kd_pjArray = explode(',', $kd_pj);
        }

        foreach ($rows as $row) {
            if (empty($kd_pjArray)) {
                $attr = '';
            } else {
                if (in_array($row['kd_pj'], $kd_pjArray)) {
                    $attr = 'selected';
                } else {
                    $attr = '';
                }
            }
            $result[] = ['kd_pj' => $row['kd_pj'], 'png_jawab' => $row['png_jawab'], 'attr' => $attr];
        }
        return $result;
    }

    public function getDisplayAntrianPoli()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayAntrianPoli();

        if(isset($_GET['ajax'])) {
          $this->setTemplate(false);
          header('Content-Type: application/json');
          echo json_encode([
            'status' => true,
            'display' => $display,
            'time' => date('H:i:s')
          ]);
          exit();
        }

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_poli'),
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianPoli()
    {
        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $poliklinik_setting = $this->settings->get('anjungan.display_poli');
        $filter_poli = "";
        if (!empty($poliklinik_setting)) {
            $poliklinik = str_replace(",","','", $poliklinik_setting);
            $filter_poli = " AND a.kd_poli IN ('$poliklinik')";
        }
        $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' $filter_poli");
        $query->execute();
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        // Fallback 1: Jika tabel jadwal kosong hari ini, ambil dari registrasi aktif hari ini
        if (empty($rows)) {
            $filter_reg_poli = !empty($poliklinik_setting) ? " AND reg_periksa.kd_poli IN ('$poliklinik')" : "";
            $query2 = $this->db()->pdo()->prepare("SELECT DISTINCT reg_periksa.kd_dokter, reg_periksa.kd_poli, poliklinik.nm_poli, dokter.nm_dokter, (SELECT j.jam_mulai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_mulai, (SELECT j.jam_selesai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_selesai FROM reg_periksa JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter WHERE reg_periksa.tgl_registrasi = '$date' $filter_reg_poli");
            $query2->execute();
            $rows = $query2->fetchAll(\PDO::FETCH_ASSOC);
        }


        $result = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row['dalam_pemeriksaan'] = $this->db('reg_periksa')
                  ->select('no_reg')
                  ->select('nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('tgl_registrasi', $date)
                  ->where('stts', 'Berkas Diterima')
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->limit(1)
                  ->oneArray();
                $row['dalam_antrian'] = $this->db('reg_periksa')
                  ->select(['jumlah' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->oneArray();
                $row['sudah_dilayani'] = $this->db('reg_periksa')
                  ->select(['count' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->where('reg_periksa.stts', 'Sudah')
                  ->oneArray();
                $row['sudah_dilayani']['jumlah'] = 0;
                if(!empty($row['sudah_dilayani'])) {
                  $row['sudah_dilayani']['jumlah'] = $row['sudah_dilayani']['count'];
                }
                $row['selanjutnya'] = $this->db('reg_periksa')
                  ->select('reg_periksa.no_reg')
                  ->select('pasien.nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('reg_periksa.tgl_registrasi', $date)
                  ->where('reg_periksa.stts', 'Belum')
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->asc('reg_periksa.no_reg')
                  ->toArray();
                $row['get_no_reg'] = $this->db('reg_periksa')
                    ->where('tgl_registrasi', $date)
                    ->where('kd_poli', $row['kd_poli'])
                    ->where('kd_dokter', $row['kd_dokter'])
                    ->nextRightNumber('no_reg', 3);

                $row['jam_mulai'] = !empty($row['jam_mulai']) ? $row['jam_mulai'] : '';
                $row['jam_selesai'] = !empty($row['jam_selesai']) ? $row['jam_selesai'] : '';
                $row['diff'] = ($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '') ? (strtotime($row['jam_selesai'])-strtotime($row['jam_mulai']))/60 : 0;
                $row['interval'] = 0;
                if($row['diff'] == 0) {
                  $maxReg = !empty($row['get_no_reg']['max']) ? (int) $row['get_no_reg']['max'] : 0;
                  $row['interval'] = $maxReg > 0 ? round($row['diff'] / $maxReg) : 0;
                }
                if($row['interval'] > 10){
                  $interval = 10;
                } else {
                  $interval = $row['interval'];
                }
                foreach ($row['selanjutnya'] as $value) {
                  //$minutes = $value['no_reg'] * $interval;
                  //$row['jam_mulai'] = date('H:i',strtotime('+10 minutes',strtotime($row['jam_mulai'])));
                }

                $this->_maskRowPatientNames($row);
                $result[] = $row;
            }
        }

        return $result;
    }

    public function getDisplayAntrianPoliKode()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $slug = parseURL();
        $vidio = $this->settings->get('anjungan.vidio');
        $_GET['vid'] = '';
        if(isset($_GET['vid']) && $_GET['vid'] !='') {
          $vidio = $_GET['vid'];
        }

        $date = date('Y-m-d');
        $kd_poli = isset($slug[2]) ? $slug[2] : '';
        $kd_dokter = isset($slug[3]) ? $slug[3] : '';

        // AJAX polling endpoint untuk TV Display Poli Spesifik
        if(isset($_GET['ajax'])) {
          $this->setTemplate(false);
          header('Content-Type: application/json');

          $qPoli = $this->db('reg_periksa')
            ->select('reg_periksa.no_reg')
            ->select('reg_periksa.no_rawat')
            ->select('reg_periksa.no_rkm_medis')
            ->select('reg_periksa.kd_poli')
            ->select('reg_periksa.kd_dokter')
            ->select('reg_periksa.stts')
            ->select('pasien.nm_pasien')
            ->select('dokter.nm_dokter')
            ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
            ->where('reg_periksa.tgl_registrasi', $date)
            ->where('reg_periksa.kd_poli', $kd_poli);

          if(!empty($kd_dokter)) {
            $qPoli->where('reg_periksa.kd_dokter', $kd_dokter);
          }
          $patients = $qPoli->asc('reg_periksa.no_reg')->toArray();

          $sedang_periksa = null;
          $selanjutnya = [];
          $total = count($patients);
          $menunggu = 0;
          $selesai = 0;

          foreach($patients as $pt) {
            if($pt['stts'] == 'Berkas Diterima' && $sedang_periksa === null) {
              $sedang_periksa = $pt;
            } elseif($pt['stts'] == 'Belum') {
              $menunggu++;
              if(count($selanjutnya) < 6) {
                $selanjutnya[] = [
                  'no_reg' => sprintf("%03d", intval($pt['no_reg'])),
                  'nm_pasien' => $this->_maskNama($pt['nm_pasien']),
                  'nm_dokter' => $pt['nm_dokter']
                ];
              }
            } elseif($pt['stts'] == 'Sudah') {
              $selesai++;
            }
          }

          // Panggilan aktif dari setting
          $set_nomor = $this->settings->get('anjungan.panggil_poli_nomor');
          $set_nama = $this->settings->get('anjungan.panggil_poli_nama');
          $set_dokter = $this->settings->get('anjungan.panggil_poli_dokter');
          $set_kd_poli = $this->settings->get('anjungan.panggil_poli_kd_poli');
          $set_tgl = $this->settings->get('anjungan.panggil_poli_tanggal');
          $set_time = intval($this->settings->get('anjungan.panggil_poli_time') ?: 0);

          $active_call = null;
          if($set_tgl == $date && $set_kd_poli == $kd_poli && !empty($set_nomor)) {
            $active_call = [
              'nomor' => sprintf("%03d", intval($set_nomor)),
              'nama' => $this->_maskNama($set_nama),
              'nama_asli' => $set_nama,
              'dokter' => $set_dokter,
              'time' => $set_time
            ];
          } elseif($sedang_periksa !== null) {
            $active_call = [
              'nomor' => sprintf("%03d", intval($sedang_periksa['no_reg'])),
              'nama' => $this->_maskNama($sedang_periksa['nm_pasien']),
              'nama_asli' => $sedang_periksa['nm_pasien'],
              'dokter' => $sedang_periksa['nm_dokter'],
              'time' => 0
            ];
          }

          echo json_encode([
            'status' => true,
            'kd_poli' => $kd_poli,
            'active_call' => $active_call,
            'selanjutnya' => $selanjutnya,
            'total' => $total,
            'menunggu' => $menunggu,
            'selesai' => $selesai,
            'time' => date('H:i:s')
          ]);
          exit();
        }

        $detail_poli = $this->db('poliklinik')->where('kd_poli', $kd_poli)->oneArray();
        $nm_poli = $detail_poli ? $detail_poli['nm_poli'] : 'Poliklinik';

        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $running_text = $this->settings->get('anjungan.text_poli');
        $jadwal = $this->db('jadwal')->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')->where('hari_kerja', $hari)->toArray();
        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.kode.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $vidio,
          'running_text' => $running_text,
          'jadwal' => $jadwal,
          'kd_poli' => $kd_poli,
          'nm_poli' => $nm_poli,
          'slug' => $slug
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    /* Sumbangan Mbak Kiki Sagira RS Bhayangkara Makassar */
    public function getDisplayAntrianPoliKodex()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $slug = parseURL();
        $vidio = $this->settings->get('anjungan.vidio');
        $_GET['vid'] = '';
        if(isset($_GET['vid']) && $_GET['vid'] !='') {
          $vidio = $_GET['vid'];
        }

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $running_text = $this->settings->get('anjungan.text_poli');
        $jadwal = $this->db('jadwal')->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')->where('hari_kerja', $hari)->toArray();
        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.tvb.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $vidio,
          'running_text' => $running_text,
          'jadwal' => $jadwal,
          'slug' => $slug
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function getDisplayAntrianPoliSatu()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayAntrianPoliKodeSatu();
        $slug = parseURL();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.displaytv.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $this->settings->get('anjungan.vidio'),
          'running_text' => $this->settings->get('anjungan.text_poli'),
          'slug' => $slug,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianPoliKodeSatu()
    {
        $slug = parseURL();

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $poliklinik = $slug[3];
        $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' AND a.kd_poli = '$poliklinik'");
        $query->execute();
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        // Fallback 1: Jika tabel jadwal kosong hari ini, ambil dari registrasi aktif hari ini
        if (empty($rows)) {
            $query2 = $this->db()->pdo()->prepare("SELECT DISTINCT reg_periksa.kd_dokter, reg_periksa.kd_poli, poliklinik.nm_poli, dokter.nm_dokter, (SELECT j.jam_mulai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_mulai, (SELECT j.jam_selesai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_selesai FROM reg_periksa JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter WHERE reg_periksa.tgl_registrasi = '$date' AND reg_periksa.kd_poli = '$poliklinik'");
            $query2->execute();
            $rows = $query2->fetchAll(\PDO::FETCH_ASSOC);
        }


        $result = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row['dalam_pemeriksaan'] = $this->db('reg_periksa')
                  ->select('no_reg')
                  ->select('nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('tgl_registrasi', $date)
                  ->where('stts', 'Berkas Diterima')
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->limit(1)
                  ->oneArray();
                $row['dalam_antrian'] = $this->db('reg_periksa')
                  ->select(['jumlah' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->oneArray();
                $row['sudah_dilayani'] = $this->db('reg_periksa')
                  ->select(['count' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->where('reg_periksa.stts', 'Sudah')
                  ->oneArray();
                $row['sudah_dilayani']['jumlah'] = 0;
                if(!empty($row['sudah_dilayani'])) {
                  $row['sudah_dilayani']['jumlah'] = $row['sudah_dilayani']['count'];
                }
                $row['selanjutnya'] = $this->db('reg_periksa')
                  ->select('reg_periksa.no_reg')
                  ->select('pasien.nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('reg_periksa.tgl_registrasi', $date)
                  ->where('reg_periksa.stts', 'Belum')
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->asc('reg_periksa.no_reg')
                  ->toArray();

                $row['get_no_reg'] = $this->db('reg_periksa')
                  ->where('tgl_registrasi', $date)
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->nextRightNumber('no_reg', 3);

                $row['jam_mulai'] = !empty($row['jam_mulai']) ? $row['jam_mulai'] : '';
                $row['jam_selesai'] = !empty($row['jam_selesai']) ? $row['jam_selesai'] : '';
                $row['diff'] = ($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '') ? (strtotime($row['jam_selesai'])-strtotime($row['jam_mulai']))/60 : 0;
                $row['interval'] = 0;
                if($row['diff'] == 0) {
                  $maxReg = !empty($row['get_no_reg']['max']) ? (int) $row['get_no_reg']['max'] : 0;
                  $row['interval'] = $maxReg > 0 ? round($row['diff'] / $maxReg) : 0;
                }
                if($row['interval'] > 10){
                  $interval = 10;
                } else {
                  $interval = $row['interval'];
                }
                foreach ($row['selanjutnya'] as $value) {
                  //$minutes = $value['no_reg'] * $interval;
                  //$row['jam_mulai'] = date('H:i',strtotime('+10 minutes',strtotime($row['jam_mulai'])));
                }

                $this->_maskRowPatientNames($row);
                $result[] = $row;
            }
        }

        return $result;
    }

    public function getDisplayAntrianPoliDua()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayAntrianPoliKodeDua();
        $slug = parseURL();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.displaytv.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $this->settings->get('anjungan.vidio'),
          'running_text' => $this->settings->get('anjungan.text_poli'),
          'slug' => $slug,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianPoliKodeDua()
    {
        $slug = parseURL();

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $poliklinik = $slug[4];
        $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' AND a.kd_poli = '$poliklinik'");
        $query->execute();
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        // Fallback 1: Jika tabel jadwal kosong hari ini, ambil dari registrasi aktif hari ini
        if (empty($rows)) {
            $filterDokter = (isset($slug[4]) && $slug[4] != '') ? " AND reg_periksa.kd_dokter = '" . addslashes($slug[4]) . "'" : "";
            $filterPoli = ($slug[3] != 'all') ? " AND reg_periksa.kd_poli = '" . addslashes($poliklinik) . "'" : "";
            $query2 = $this->db()->pdo()->prepare("SELECT DISTINCT reg_periksa.kd_dokter, reg_periksa.kd_poli, poliklinik.nm_poli, dokter.nm_dokter, (SELECT j.jam_mulai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_mulai, (SELECT j.jam_selesai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_selesai FROM reg_periksa JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter WHERE reg_periksa.tgl_registrasi = '$date' $filterPoli $filterDokter");
            $query2->execute();
            $rows = $query2->fetchAll(\PDO::FETCH_ASSOC);
        }


        $result = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row['dalam_pemeriksaan'] = $this->db('reg_periksa')
                  ->select('no_reg')
                  ->select('nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('tgl_registrasi', $date)
                  ->where('stts', 'Berkas Diterima')
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->limit(1)
                  ->oneArray();
                $row['dalam_antrian'] = $this->db('reg_periksa')
                  ->select(['jumlah' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->oneArray();
                $row['sudah_dilayani'] = $this->db('reg_periksa')
                  ->select(['count' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->where('reg_periksa.stts', 'Sudah')
                  ->oneArray();
                $row['sudah_dilayani']['jumlah'] = 0;
                if(!empty($row['sudah_dilayani'])) {
                  $row['sudah_dilayani']['jumlah'] = $row['sudah_dilayani']['count'];
                }
                $row['selanjutnya'] = $this->db('reg_periksa')
                  ->select('reg_periksa.no_reg')
                  ->select('pasien.nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('reg_periksa.tgl_registrasi', $date)
                  ->where('reg_periksa.stts', 'Belum')
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->asc('reg_periksa.no_reg')
                  ->toArray();
                $row['get_no_reg'] = $this->db('reg_periksa')
                  ->where('tgl_registrasi', $date)
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->nextRightNumber('no_reg', 3);
                $row['jam_mulai'] = !empty($row['jam_mulai']) ? $row['jam_mulai'] : '';
                $row['jam_selesai'] = !empty($row['jam_selesai']) ? $row['jam_selesai'] : '';
                $row['diff'] = ($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '') ? (strtotime($row['jam_selesai'])-strtotime($row['jam_mulai']))/60 : 0;
                $row['interval'] = 0;
                if($row['diff'] == 0) {
                  $maxReg = !empty($row['get_no_reg']['max']) ? (int) $row['get_no_reg']['max'] : 0;
                  $row['interval'] = $maxReg > 0 ? round($row['diff'] / $maxReg) : 0;
                }
                if($row['interval'] > 10){
                  $interval = 10;
                } else {
                  $interval = $row['interval'];
                }
                foreach ($row['selanjutnya'] as $value) {
                  //$minutes = $value['no_reg'] * $interval;
                  //$row['jam_mulai'] = date('H:i',strtotime('+10 minutes',strtotime($row['jam_mulai'])));
                }

                $this->_maskRowPatientNames($row);
                $result[] = $row;
            }
        }

        return $result;
    }

    public function getDisplayAntrianPoliTiga()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayAntrianPoliKodeTiga();
        $slug = parseURL();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.displaytv.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $this->settings->get('anjungan.vidio'),
          'running_text' => $this->settings->get('anjungan.text_poli'),
          'slug' => $slug,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianPoliKodeTiga()
    {
        $slug = parseURL();

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $poliklinik = $slug[5];
        $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' AND a.kd_poli = '$poliklinik'");
        $query->execute();
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        // Fallback 1: Jika tabel jadwal kosong hari ini, ambil dari registrasi aktif hari ini
        if (empty($rows)) {
            $filterDokter = (isset($slug[4]) && $slug[4] != '') ? " AND reg_periksa.kd_dokter = '" . addslashes($slug[4]) . "'" : "";
            $filterPoli = ($slug[3] != 'all') ? " AND reg_periksa.kd_poli = '" . addslashes($poliklinik) . "'" : "";
            $query2 = $this->db()->pdo()->prepare("SELECT DISTINCT reg_periksa.kd_dokter, reg_periksa.kd_poli, poliklinik.nm_poli, dokter.nm_dokter, (SELECT j.jam_mulai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_mulai, (SELECT j.jam_selesai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_selesai FROM reg_periksa JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter WHERE reg_periksa.tgl_registrasi = '$date' $filterPoli $filterDokter");
            $query2->execute();
            $rows = $query2->fetchAll(\PDO::FETCH_ASSOC);
        }


        $result = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row['dalam_pemeriksaan'] = $this->db('reg_periksa')
                  ->select('no_reg')
                  ->select('nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('tgl_registrasi', $date)
                  ->where('stts', 'Berkas Diterima')
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->limit(1)
                  ->oneArray();
                $row['dalam_antrian'] = $this->db('reg_periksa')
                  ->select(['jumlah' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->oneArray();
                $row['sudah_dilayani'] = $this->db('reg_periksa')
                  ->select(['count' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->where('reg_periksa.stts', 'Sudah')
                  ->oneArray();
                $row['sudah_dilayani']['jumlah'] = 0;
                if(!empty($row['sudah_dilayani'])) {
                  $row['sudah_dilayani']['jumlah'] = $row['sudah_dilayani']['count'];
                }
                $row['selanjutnya'] = $this->db('reg_periksa')
                  ->select('reg_periksa.no_reg')
                  ->select('pasien.nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('reg_periksa.tgl_registrasi', $date)
                  ->where('reg_periksa.stts', 'Belum')
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->asc('reg_periksa.no_reg')
                  ->toArray();
                $row['get_no_reg'] = $this->db('reg_periksa')
                  ->where('tgl_registrasi', $date)
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->nextRightNumber('no_reg', 3);
                $row['jam_mulai'] = !empty($row['jam_mulai']) ? $row['jam_mulai'] : '';
                $row['jam_selesai'] = !empty($row['jam_selesai']) ? $row['jam_selesai'] : '';
                $row['diff'] = ($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '') ? (strtotime($row['jam_selesai'])-strtotime($row['jam_mulai']))/60 : 0;
                $row['interval'] = 0;
                if($row['diff'] == 0) {
                  $maxReg = !empty($row['get_no_reg']['max']) ? (int) $row['get_no_reg']['max'] : 0;
                  $row['interval'] = $maxReg > 0 ? round($row['diff'] / $maxReg) : 0;
                }
                if($row['interval'] > 10){
                  $interval = 10;
                } else {
                  $interval = $row['interval'];
                }
                foreach ($row['selanjutnya'] as $value) {
                  //$minutes = $value['no_reg'] * $interval;
                  //$row['jam_mulai'] = date('H:i',strtotime('+10 minutes',strtotime($row['jam_mulai'])));
                }

                $this->_maskRowPatientNames($row);
                $result[] = $row;
            }
        }

        return $result;
    }
    /* End Sumbangan Mbak Kiki Sagira RS Bhayangkara Makassar */

    public function getDisplayAntrianPoliDisplay()
    {
        $title = 'Display Antrian Poliklinik';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayAntrianPoliKodeDisplay();
        $slug = parseURL();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.poli.display.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $this->settings->get('anjungan.vidio'),
          'running_text' => $this->settings->get('anjungan.text_poli'),
          'slug' => $slug,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianPoliKodeDisplay()
    {
        $slug = parseURL();

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $poliklinik = $slug[3];
        $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' AND a.kd_poli = '$poliklinik'");
        if(!isset($slug[4]) && $slug[3] == 'all') {
          $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari'");
        }
        if(isset($slug[4]) && $slug[4] != '') {
          $dokter = $slug[4];
          $query = $this->db()->pdo()->prepare("SELECT a.kd_dokter, a.kd_poli, b.nm_poli, c.nm_dokter, a.jam_mulai, a.jam_selesai FROM jadwal a, poliklinik b, dokter c WHERE a.kd_poli = b.kd_poli AND a.kd_dokter = c.kd_dokter AND a.hari_kerja = '$hari' AND a.kd_poli = '$poliklinik' AND a.kd_dokter = '$dokter'");
        }
        $query->execute();
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        // Fallback 1: Jika tabel jadwal kosong hari ini, ambil dari registrasi aktif hari ini
        if (empty($rows)) {
            $filterDokter = (isset($slug[4]) && $slug[4] != '') ? " AND reg_periksa.kd_dokter = '" . addslashes($slug[4]) . "'" : "";
            $filterPoli = ($slug[3] != 'all') ? " AND reg_periksa.kd_poli = '" . addslashes($poliklinik) . "'" : "";
            $query2 = $this->db()->pdo()->prepare("SELECT DISTINCT reg_periksa.kd_dokter, reg_periksa.kd_poli, poliklinik.nm_poli, dokter.nm_dokter, (SELECT j.jam_mulai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_mulai, (SELECT j.jam_selesai FROM jadwal j WHERE j.kd_dokter = reg_periksa.kd_dokter AND j.kd_poli = reg_periksa.kd_poli ORDER BY CASE WHEN j.hari_kerja = '$hari' THEN 0 ELSE 1 END, j.jam_mulai ASC LIMIT 1) as jam_selesai FROM reg_periksa JOIN poliklinik ON poliklinik.kd_poli = reg_periksa.kd_poli JOIN dokter ON dokter.kd_dokter = reg_periksa.kd_dokter WHERE reg_periksa.tgl_registrasi = '$date' $filterPoli $filterDokter");
            $query2->execute();
            $rows = $query2->fetchAll(\PDO::FETCH_ASSOC);
        }


        $result = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row['dalam_pemeriksaan'] = $this->db('reg_periksa')
                  ->select('no_reg')
                  ->select('nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('tgl_registrasi', $date)
                  ->where('stts', 'Berkas Diterima')
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->limit(1)
                  ->oneArray();
                $row['dalam_antrian'] = $this->db('reg_periksa')
                  ->select(['jumlah' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->oneArray();
                $row['sudah_dilayani'] = $this->db('reg_periksa')
                  ->select(['count' => 'COUNT(DISTINCT reg_periksa.no_rawat)'])
                  ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                  ->where('reg_periksa.tgl_registrasi', date('Y-m-d'))
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->where('reg_periksa.stts', 'Sudah')
                  ->oneArray();
                $row['sudah_dilayani']['jumlah'] = 0;
                if(!empty($row['sudah_dilayani'])) {
                  $row['sudah_dilayani']['jumlah'] = $row['sudah_dilayani']['count'];
                }
                $row['selanjutnya'] = $this->db('reg_periksa')
                  ->select('reg_periksa.no_reg')
                  ->select('pasien.nm_pasien')
                  ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                  ->where('reg_periksa.tgl_registrasi', $date)
                  ->where('reg_periksa.stts', 'Belum')
                  ->where('reg_periksa.kd_poli', $row['kd_poli'])
                  ->where('reg_periksa.kd_dokter', $row['kd_dokter'])
                  ->asc('reg_periksa.no_reg')
                  ->toArray();
                $row['get_no_reg'] = $this->db('reg_periksa')
                  ->where('tgl_registrasi', $date)
                  ->where('kd_poli', $row['kd_poli'])
                  ->where('kd_dokter', $row['kd_dokter'])
                  ->nextRightNumber('no_reg', 3);
                $row['jam_mulai'] = !empty($row['jam_mulai']) ? $row['jam_mulai'] : '';
                $row['jam_selesai'] = !empty($row['jam_selesai']) ? $row['jam_selesai'] : '';
                $row['diff'] = ($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '') ? (strtotime($row['jam_selesai'])-strtotime($row['jam_mulai']))/60 : 0;
                $row['interval'] = 0;
                if($row['diff'] == 0) {
                  $maxReg = !empty($row['get_no_reg']['max']) ? (int) $row['get_no_reg']['max'] : 0;
                  $row['interval'] = $maxReg > 0 ? round($row['diff'] / $maxReg) : 0;
                }
                if($row['interval'] > 10){
                  $interval = 10;
                } else {
                  $interval = $row['interval'];
                }
                foreach ($row['selanjutnya'] as $value) {
                  //$minutes = $value['no_reg'] * $interval;
                  //$row['jam_mulai'] = date('H:i',strtotime('+10 minutes',strtotime($row['jam_mulai'])));
                }

                $this->_maskRowPatientNames($row);
                $result[] = $row;
            }
        }

        return $result;
    }

    public function getDisplayAntrianLoket()
    {
        $title = 'Display Antrian Loket';
        $logo  = $this->settings->get('settings.logo');
        $display = '';

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        // Video URL parser
        $vidio_raw = trim($this->settings->get('anjungan.vidio') ?: '');
        $vidio_url = '';
        if(!empty($vidio_raw)) {
            if(strpos($vidio_raw, 'PL') === 0 || strpos($vidio_raw, 'list=') !== false) {
                $playlist_id = str_replace(['https://www.youtube.com/playlist?list=', 'list='], '', $vidio_raw);
                $vidio_url = "https://www.youtube.com/embed/videoseries?list=" . htmlspecialchars($playlist_id) . "&autoplay=1&mute=1&loop=1";
            } else {
                $vid_id = $vidio_raw;
                if(preg_match('/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/', $vidio_raw, $matches)) {
                    $vid_id = $matches[1];
                }
                $vidio_url = "https://www.youtube.com/embed/" . htmlspecialchars($vid_id) . "?autoplay=1&mute=1&loop=1&playlist=" . htmlspecialchars($vid_id) . "&enablejsapi=1";
            }
        }

        // Get settings and initial values for Loket 1, Loket 2 / CS, Apotek
        $dateToday = date('Y-m-d');
        $display_card2 = $this->settings->get('anjungan.display_card2') ?: 'loket2';
        $nama_loket_1 = $this->settings->get('anjungan.nama_loket_1') ?: 'Loket Pendaftaran 1';
        $nama_loket_2 = $this->settings->get('anjungan.nama_loket_2') ?: 'Loket Pendaftaran 2';
        $sebutan_loket = $this->settings->get('anjungan.sebutan_loket') ?: 'Loket';

        $loketList = array_values(array_filter(array_map('trim', explode(',', $this->settings->get('anjungan.antrian_loket') ?: '1,2'))));
        if (empty($loketList)) {
          $loketList = ['1', '2'];
        }
        $loketFirst = isset($loketList[0]) ? intval($loketList[0]) : 1;
        $loketSecond = isset($loketList[1]) ? intval($loketList[1]) : ($loketFirst + 1);

        // Loket 1 (Card 1: loket pertama yang aktif)
        $loket1DB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
          ->where('type', 'Loket')->where('loket', $loketFirst)->where('postdate', $dateToday)->where('status', '>=', 1)
          ->desc('kd')->oneArray();
        $init_loket1_no = !empty($loket1DB['noantrian']) ? $loket1DB['noantrian'] : 0;
        $init_loket1_counter = $loketFirst;

        // Card 2: Loket 2 atau CS
        if ($display_card2 == 'loket2') {
          $loket2DB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'Loket')->where('loket', $loketSecond)->where('postdate', $dateToday)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          if (empty($loket2DB)) {
            $loketOtherDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
              ->where('type', 'Loket')->where('loket', '!=', $loketFirst)->where('postdate', $dateToday)->where('status', '>=', 1)
              ->desc('kd')->oneArray();
            if ($loketOtherDB) $loket2DB = $loketOtherDB;
          }
          $init_card2_no = !empty($loket2DB['noantrian']) ? $loket2DB['noantrian'] : 0;
          $init_card2_counter = !empty($loket2DB['loket']) ? intval($loket2DB['loket']) : $loketSecond;
          $card2_prefix = 'A';
          $card2_title = ($init_card2_counter == $loketSecond) ? $nama_loket_2 : ($sebutan_loket . ' Pendaftaran ' . $init_card2_counter);
        } else {
          $csDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'CS')->where('postdate', $dateToday)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          $init_card2_no = !empty($csDB['noantrian']) ? $csDB['noantrian'] : 0;
          $init_card2_counter = !empty($csDB['loket']) ? $csDB['loket'] : 1;
          $card2_prefix = 'B';
          $card2_title = 'Customer Service / CS';
        }

        // Apotek (backend tetap, tidak dihapus)
        $apotekDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
          ->where('type', 'Apotek')->where('postdate', $dateToday)->where('status', '>=', 1)
          ->desc('kd')->oneArray();
        $init_apotek_no = !empty($apotekDB['noantrian']) ? $apotekDB['noantrian'] : 0;
        $init_apotek_counter = !empty($apotekDB['loket']) ? $apotekDB['loket'] : 1;

        // Geriatri (menggantikan Apotek di Card ke-3 display loket)
        $geriatriDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
          ->where('type', 'Geriatri')->where('postdate', $dateToday)->where('status', '>=', 1)
          ->desc('kd')->oneArray();
        $init_geriatri_no = !empty($geriatriDB['noantrian']) ? $geriatriDB['noantrian'] : 0;
        $init_geriatri_counter = !empty($geriatriDB['loket']) ? $geriatriDB['loket'] : 1;

        $content = $this->draw('display.antrian.loket.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'vidio' => $vidio_raw,
          'vidio_url' => $vidio_url,
          'display_card2' => $display_card2,
          'nama_loket_1' => $nama_loket_1,
          'nama_loket_2' => $nama_loket_2,
          'loket_first' => $loketFirst,
          'loket_second' => $loketSecond,
          'sebutan_loket' => $sebutan_loket,
          'sebutan_loket_upper' => strtoupper($sebutan_loket),
          'card2_prefix' => $card2_prefix,
          'card2_title' => $card2_title,
          'init_loket1_no' => sprintf("%03d", intval($init_loket1_no)),
          'init_loket1_counter' => $init_loket1_counter,
          'init_card2_no' => sprintf("%03d", intval($init_card2_no)),
          'init_card2_counter' => $init_card2_counter,
          'init_apotek_no' => sprintf("%03d", intval($init_apotek_no)),
          'init_apotek_counter' => $init_apotek_counter,
          'init_geriatri_no' => sprintf("%03d", intval($init_geriatri_no)),
          'init_geriatri_counter' => $init_geriatri_counter,
          // Legacy aliases
          'init_loket_no' => sprintf("%03d", intval($init_loket1_no)),
          'init_loket_counter' => $init_loket1_counter,
          'init_cs_no' => sprintf("%03d", intval($init_card2_no)),
          'init_cs_counter' => $init_card2_counter,
          'running_text' => $this->settings->get('anjungan.text_loket') ?: 'Selamat Datang di Rumah Sakit Gigi dan Mulut Gusti Hasan Aman. Silakan menunggu nomor antrian Anda dipanggil.',
          'suara_panggilan_mode' => $this->settings->get('anjungan.suara_panggilan_mode') ?: 'tts',
          'suara_panggilan_format' => $this->settings->get('anjungan.suara_panggilan_format') ?: 'di',
          'suara_panggilan_penyebutan' => $this->settings->get('anjungan.suara_panggilan_penyebutan') ?: 'kode',
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");
        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

    public function getDisplayAntrianLoket2()
    {
      $title = 'Display Antrian Loket';
      $logo  = $this->settings->get('settings.logo');
      $display = '';

      $_username = '';
      $__username = 'Tamu';
      if(isset($_SESSION['mlite_user'])) {
        $_username = $this->core->getUserInfo('fullname', null, true);
        $__username = $this->core->getUserInfo('username');
      }
      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $__username;

      $show = isset($_GET['show']) ? $_GET['show'] : "";
      switch($show){
        default:
          $display = 'Depan';
          $content = $this->draw('display.antrian.loket2.html', [
            'title' => $title,
            'logo' => $logo,
            'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
            'username' => $username,
            'tanggal' => $tanggal,
            'show' => $show,
            'vidio' => $this->settings->get('anjungan.vidio'),
            'running_text' => $this->settings->get('anjungan.text_loket'),
            'display' => $display
          ]);
        break;
      }
      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];
      $this->setTemplate("canvas.html");
      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

    public function getDisplayAntrianLaboratorium()
    {
        $logo  = $this->settings->get('settings.logo');
        $title = 'Display Antrian Laboratorium';
        $display = $this->_resultDisplayAntrianLaboratorium();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.laboratorium.html', [
          'logo' => $logo,
          'title' => $title,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_laboratorium'),
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

        //exit();
    }

    public function getDisplayAntrianRadiologi()
    {
        $logo  = $this->settings->get('settings.logo');
        $title = 'Display Antrian Radiologi';
        $display = $this->_resultDisplayAntrianRadiologi();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;
        $running_text = $this->settings->get('anjungan.text_radiologi');
        if(empty($running_text)) {
          $running_text = $this->settings->get('anjungan.text_laboratorium');
        }

        $content = $this->draw('display.antrian.radiologi.html', [
          'logo' => $logo,
          'title' => $title,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $running_text,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");
        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

  public function _resultDisplayAntrianLaboratorium()
  {
    $date_start = date('Y-m-d', strtotime('-1 month')); 
    $date = date('Y-m-d');

    $rows = $this->db('permintaan_lab')
      ->select('permintaan_lab.noorder')
      ->select('permintaan_lab.no_rawat')
      ->select('permintaan_lab.tgl_permintaan')
      ->select('permintaan_lab.jam_permintaan')
      ->select('permintaan_lab.tgl_sampel')
      ->select('permintaan_lab.jam_sampel')
      ->select('permintaan_lab.tgl_hasil')
      ->select('permintaan_lab.jam_hasil')
      ->select('reg_periksa.no_reg')
      ->select('pasien.no_rkm_medis')
      ->select('pasien.nm_pasien')
      ->select('poliklinik.nm_poli')
      ->select('dokter.nm_dokter')
      ->join('reg_periksa', 'reg_periksa.no_rawat=permintaan_lab.no_rawat')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->leftJoin('dokter', 'dokter.kd_dokter=permintaan_lab.dokter_perujuk')
      ->leftJoin('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('permintaan_lab.tgl_hasil', '0000-00-00')
      ->where('permintaan_lab.tgl_permintaan', '>=', $date_start)
      ->where('permintaan_lab.tgl_permintaan', '<=', $date)
      ->desc('permintaan_lab.tgl_permintaan')
      ->desc('permintaan_lab.jam_permintaan')
      ->toArray();
    
    $filteredRows = [];
    foreach ($rows as $row) {
      
      // Tentukan status untuk data yang akan ditampilkan
      if ($row['tgl_sampel'] == '0000-00-00' && $row['jam_sampel'] == '00:00:00') {
        $row['status_antrian'] = 'Menunggu';
        $row['status_class'] = 'label-warning';
      } elseif ($row['tgl_sampel'] != '0000-00-00' && $row['jam_sampel'] != '00:00:00') {
        $row['status_antrian'] = 'Diproses';
        $row['status_class'] = 'label-success';
      } else {
        $row['status_antrian'] = 'Diproses';
        $row['status_class'] = 'label-warning';
      }
      
      $this->_maskRowPatientNames($row);
      $filteredRows[] = $row;
    }
    
    return $filteredRows;
  }

  public function _resultDisplayAntrianRadiologi()
  {
    $date_start = date('Y-m-d', strtotime('-1 month'));
    $date = date('Y-m-d');

    $rows = $this->db('permintaan_radiologi')
      ->select('permintaan_radiologi.noorder')
      ->select('permintaan_radiologi.no_rawat')
      ->select('permintaan_radiologi.tgl_permintaan')
      ->select('permintaan_radiologi.jam_permintaan')
      ->select('permintaan_radiologi.tgl_sampel')
      ->select('permintaan_radiologi.jam_sampel')
      ->select('permintaan_radiologi.tgl_hasil')
      ->select('permintaan_radiologi.jam_hasil')
      ->select('reg_periksa.no_reg')
      ->select('pasien.no_rkm_medis')
      ->select('pasien.nm_pasien')
      ->select('poliklinik.nm_poli')
      ->select('dokter.nm_dokter')
      ->join('reg_periksa', 'reg_periksa.no_rawat=permintaan_radiologi.no_rawat')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->leftJoin('dokter', 'dokter.kd_dokter=permintaan_radiologi.dokter_perujuk')
      ->leftJoin('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('permintaan_radiologi.tgl_hasil', '0000-00-00')
      ->where('permintaan_radiologi.tgl_permintaan', '>=', $date_start)
      ->where('permintaan_radiologi.tgl_permintaan', '<=', $date)
      ->desc('permintaan_radiologi.tgl_permintaan')
      ->desc('permintaan_radiologi.jam_permintaan')
      ->toArray();

    $filteredRows = [];
    foreach ($rows as $row) {
      if ($row['tgl_sampel'] == '0000-00-00' && $row['jam_sampel'] == '00:00:00') {
        $row['status_antrian'] = 'Menunggu';
        $row['status_class'] = 'label-warning';
      } elseif ($row['tgl_sampel'] != '0000-00-00' && $row['jam_sampel'] != '00:00:00') {
        $row['status_antrian'] = 'Diproses';
        $row['status_class'] = 'label-success';
      } else {
        $row['status_antrian'] = 'Diproses';
        $row['status_class'] = 'label-warning';
      }

      $this->_maskRowPatientNames($row);
      $filteredRows[] = $row;
    }

    return $filteredRows;
  }

    public function getDisplayAntrianApotek()
    {
        $logo  = $this->settings->get('settings.logo');
        $title = 'Display Antrian Apotek';
        $display = $this->_resultDisplayAntrianApotek();

        $date = date('Y-m-d');
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $jadwal = $this->db('jadwal')->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')->where('hari_kerja', $hari)->toArray();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('display.antrian.apotek.html', [
          'logo' => $logo,
          'title' => $title,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_apotek'),
          'jadwal' => $jadwal,
          'display' => $display
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayAntrianApotek()
    {
        $today = date('Y-m-d');
        $rows = [];

        // 1. Ambil order resep obat hari ini (ralan & ranap)
        try {
            $reseps = $this->db('resep_obat')
                ->join('reg_periksa', 'reg_periksa.no_rawat=resep_obat.no_rawat')
                ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                ->leftJoin('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
                ->leftJoin('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
                ->where(function($q) use ($today) {
                    $q->where('resep_obat.tgl_peresepan', $today)
                      ->orWhere('resep_obat.tgl_perawatan', $today)
                      ->orWhere('resep_obat.tgl_penyerahan', $today);
                })
                ->select([
                    'no_resep'        => 'resep_obat.no_resep',
                    'no_rawat'        => 'resep_obat.no_rawat',
                    'tgl_peresepan'   => 'resep_obat.tgl_peresepan',
                    'jam_peresepan'   => 'resep_obat.jam_peresepan',
                    'tgl_perawatan'   => 'resep_obat.tgl_perawatan',
                    'jam'             => 'resep_obat.jam',
                    'tgl_penyerahan'  => 'resep_obat.tgl_penyerahan',
                    'jam_penyerahan'  => 'resep_obat.jam_penyerahan',
                    'status_layanan'  => 'resep_obat.status',
                    'no_reg'          => 'reg_periksa.no_reg',
                    'kd_poli'         => 'reg_periksa.kd_poli',
                    'nm_poli'         => 'poliklinik.nm_poli',
                    'no_rkm_medis'    => 'pasien.no_rkm_medis',
                    'nm_pasien'       => 'pasien.nm_pasien',
                    'nm_dokter'       => 'dokter.nm_dokter'
                ])
                ->desc('resep_obat.tgl_peresepan')
                ->desc('resep_obat.jam_peresepan')
                ->desc('resep_obat.no_resep')
                ->limit(100)
                ->toArray();
        } catch (\Throwable $e) {
            $reseps = [];
        }

        // Ambil data racikan hari ini
        $racik_resep = [];
        if (!empty($reseps)) {
            $resep_ids = array_column($reseps, 'no_resep');
            if (!empty($resep_ids)) {
                try {
                    $racik_rows = $this->db('resep_dokter_racikan')
                        ->whereIn('no_resep', $resep_ids)
                        ->select('no_resep')
                        ->toArray();
                    foreach ($racik_rows as $rr) {
                        $racik_resep[$rr['no_resep']] = true;
                    }
                } catch (\Throwable $e) {}
            }
        }

        // Ambil nomor antrean apotek di loket (jika ada)
        $antrian_loket_map = [];
        try {
            $loket_rows = $this->db('mlite_antrian_loket')
                ->where('type', 'Apotek')
                ->where('postdate', $today)
                ->toArray();
            foreach ($loket_rows as $lr) {
                if (!empty($lr['no_rkm_medis'])) {
                    $antrian_loket_map[$lr['no_rkm_medis']] = $lr['noantrian'];
                }
            }
        } catch (\Throwable $e) {}

        foreach ($reseps as $r) {
            $status_resep = 'Menunggu';
            if (!empty($r['tgl_penyerahan']) && $r['tgl_penyerahan'] != '0000-00-00' && $r['jam_penyerahan'] != '00:00:00') {
                $status_resep = 'Diserahkan';
            } elseif (!empty($r['tgl_perawatan']) && $r['tgl_perawatan'] != '0000-00-00' && $r['jam'] != '00:00:00') {
                $status_resep = 'Disiapkan';
            }

            // Ekstrak nomor antrean lokal dari no_resep (mulai dari 1: 001, 002, 003, ...)
            // Menghindari duplikat atau loncatan nomor antrean poliklinik / JKN Mobile
            $noantrian_lokal = '';
            if (!empty($r['no_resep']) && $r['no_resep'] != '-') {
                // Standar SIMRS Khanza/mLITE: YYYYMMDDXXXX (misal: 202611270001 -> 1 -> '001')
                if (strlen($r['no_resep']) >= 9 && is_numeric($r['no_resep'])) {
                    $seq = (int)substr($r['no_resep'], 8);
                    if ($seq > 0) {
                        $noantrian_lokal = sprintf('%03d', $seq);
                    }
                }
                if (empty($noantrian_lokal) && preg_match('/(\d{1,4})$/', $r['no_resep'], $m)) {
                    $seq = (int)$m[1];
                    if ($seq > 0) {
                        $noantrian_lokal = sprintf('%03d', $seq);
                    }
                }
            }

            // Prioritas penomoran antrean di display apotek:
            // 1. Nomor urut resep lokal farmasi (001, 002, 003, ...)
            // 2. Karcis loket mandiri jika ada tiket antrian apotek (F-001, ...)
            // 3. Fallback no_reg jika tidak ada nomor resep
            if (!empty($noantrian_lokal)) {
                $noantrian = $noantrian_lokal;
            } elseif (!empty($antrian_loket_map[$r['no_rkm_medis']])) {
                $noantrian = 'F-' . $antrian_loket_map[$r['no_rkm_medis']];
            } else {
                $noantrian = !empty($r['no_reg']) ? $r['no_reg'] : '-';
            }

            $rows[] = [
                'no_resep'       => $r['no_resep'],
                'no_rawat'       => $r['no_rawat'],
                'no_rkm_medis'   => $r['no_rkm_medis'],
                'nm_pasien'      => $r['nm_pasien'],
                'noantrian'      => $noantrian,
                'jenis_resep'    => isset($racik_resep[$r['no_resep']]) ? 'Racikan' : 'Non Racikan',
                'status_resep'   => $status_resep,
                'status_layanan' => $r['status_layanan'],
                'nm_poli'        => $r['nm_poli'],
                'nm_dokter'      => $r['nm_dokter'],
                'tgl_peresepan'  => $r['tgl_peresepan'],
                'jam_peresepan'  => $r['jam_peresepan']
            ];
        }

        // 2. Tambahkan juga pasien yang mengambil karcis antrian apotek mandiri namun belum ada resep_obat
        try {
            $query_loket = $this->db('mlite_antrian_loket')
              ->join('pasien', 'pasien.no_rkm_medis=mlite_antrian_loket.no_rkm_medis')
              ->where('type', 'Apotek')
              ->where('postdate', $today)
              ->where('status', '<>', '3')
              ->toArray();
            foreach ($query_loket as $ql) {
                $found = false;
                foreach ($rows as $rw) {
                    if ($rw['no_rkm_medis'] == $ql['no_rkm_medis']) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $rows[] = [
                        'no_resep'       => '-',
                        'no_rawat'       => '-',
                        'no_rkm_medis'   => $ql['no_rkm_medis'],
                        'nm_pasien'      => $ql['nm_pasien'],
                        'noantrian'      => 'F-' . $ql['noantrian'],
                        'jenis_resep'    => 'Non Racikan',
                        'status_resep'   => 'Menunggu',
                        'status_layanan' => 'ralan',
                        'nm_poli'        => 'Loket Apotek',
                        'nm_dokter'      => '-',
                        'jam_peresepan'  => $ql['start_time'] ?? ''
                    ];
                }
            }
        } catch (\Throwable $e) {}

        foreach ($rows as $idx => $rowItem) {
            $rows[$idx] = $this->_maskRowPatientNames($rowItem);
        }

        return $rows;
    }

    public function getDisplayAntrianApotekAmbil()
    {
          $logo  = $this->settings->get('settings.logo');
          $title = 'Display Antrian Farmasi';
          $display = '';

          $_username = '';
          if(isset($_SESSION['mlite_user'])) {
            $_username = $this->core->getUserInfo('fullname', null, true);
          }
          $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
          $username      = !empty($_username) ? $_username : $this->core->getUserInfo('username');

          $content = $this->draw('display.antrian.apotek.ambil.html', [
            'logo' => $logo,
            'title' => $title,
            'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
            'username' => $username,
            'vidio' => $this->settings->get('anjungan.vidio'),
            'tanggal' => $tanggal,
            'running_text' => $this->settings->get('anjungan.text_farmasi'),
            'display' => $display
          ]);

          $assign = [
              'title' => $this->settings->get('settings.nama_instansi'),
              'desc' => $this->settings->get('settings.alamat'),
              'content' => $content
          ];

          $this->setTemplate("canvas.html");

          $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

          //exit();
    }

    public function getDisplayJadwalOperasi()
    {
      $logo  = $this->settings->get('settings.logo');
      $title = 'Display Jadwal Operasi';
      $display = $this->_resultDisplayJadwalOperasi();

      $_username = $this->core->getUserInfo('fullname', null, true);
      $tanggal       = getDayIndonesia(date('Y-m-d')) . ', ' . dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $this->core->getUserInfo('username');

      $content = $this->draw('display.jadwal.operasi.html', [
        'logo' => $logo,
        'title' => $title,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'username' => $username,
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_laboratorium'),
        'display' => $display
      ]);

      $assign = [
        'title' => $this->settings->get('settings.nama_instansi'),
        'desc' => $this->settings->get('settings.alamat'),
        'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayJadwalOperasi()
    {
      $date = date('Y-m-d');
      $tentukan_hari = date('D', strtotime(date('Y-m-d')));
      $day = array(
        'Sun' => 'AKHAD',
        'Mon' => 'SENIN',
        'Tue' => 'SELASA',
        'Wed' => 'RABU',
        'Thu' => 'KAMIS',
        'Fri' => 'JUMAT',
        'Sat' => 'SABTU'
      );
      $hari = $day[$tentukan_hari];

      $rows = $this->db('booking_operasi')
        ->join('reg_periksa', 'reg_periksa.no_rawat=booking_operasi.no_rawat')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('dokter', 'dokter.kd_dokter=booking_operasi.kd_dokter')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->select(['nm_pasien' => 'pasien.nm_pasien',
                  'no_rkm_medis' => 'reg_periksa.no_rkm_medis',
                  'kd_dokter'    => 'booking_operasi.kd_dokter',
                  'status'       => 'booking_operasi.status',
                  'kode'         => 'dokter.kd_dokter',
                  'namadok'      => 'dokter.nm_dokter',
                  'kd_poli'      => 'reg_periksa.kd_poli',
                  'kodepoli'     => 'poliklinik.kd_poli',
                  'namapoli'     => 'poliklinik.nm_poli',
                  'no_rawat'     => 'booking_operasi.no_rawat'
                ])
        ->where('tanggal', date('Y-m-d'))
        ->toArray();

      $result = [];
      if (count($rows)) {
        foreach ($rows as $row) {
          $norawat = $row['no_rawat'];
          $row['kamar'] = $this->db('reg_periksa')
            ->join('kamar_inap', 'reg_periksa.no_rawat=kamar_inap.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
            ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
            ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
            ->where('reg_periksa.no_rawat', $norawat)
            ->where('kamar_inap.tgl_keluar', '0000:00:00')
            ->select([
              'namabangsal' => 'bangsal.nm_bangsal',
              'kodekmr' => 'kamar_inap.kd_kamar'
            ])
            ->select('bangsal.nm_bangsal')
            ->oneArray();

          $this->_maskRowPatientNames($row);
          $result[] = $row;
        }
      }
      return $result;
    }

    public function getPanggilAntrian()
    {
      $this->setTemplate(false);
      $res = [];
      $date = date('Y-m-d');

      // Ambil panggilan antrian TERAKHIR (kd DESC) yang berstatus 1 hari ini
      $sql = $this->db()->pdo()->prepare("SELECT * FROM mlite_antrian_loket WHERE status = 1 AND postdate = '$date' ORDER BY kd DESC LIMIT 1");

      if($sql) {
          $sql->execute();
          $data = $sql->fetchAll(\PDO::FETCH_OBJ);
          if (empty($data)) {
              header('Content-Type: application/json');
              echo json_encode(['status' => false]);
              exit();
          }

          $item = $data[0];
          $type = strtolower($item->type);
          switch ($type) {
              case 'loket':
                  $kode = 'a';
                  break;
              case 'cs':
                  $kode = 'b';
                  break;
              case 'apotek':
                  $kode = 'f';
                  break;
              case 'geriatri':
                  $kode = 'g';
                  break;
              default:
                  $kode = 'a';
                  break;
          }

          $numAntrian = intval($item->noantrian);
          if ($numAntrian <= 0) $numAntrian = 1;
          $numLoket = intval($item->loket);
          if ($numLoket <= 0) $numLoket = 1;

          $terbilang = strtolower(terbilang($numAntrian));
          $loketTerbilang = strtolower(terbilang($numLoket));
          
          $sebutan = strtolower($this->settings->get('anjungan.sebutan_loket') ?: 'loket');
          $sebutanAudio = ($sebutan == 'konter' || $sebutan == 'counter') ? 'counter' : 'loket';

          // Audio sequence: Chime notification -> antrian -> huruf -> nomor -> loket/counter -> nomor loket
          $text = "notification antrian $kode $terbilang $sebutanAudio $loketTerbilang";

          // Selesaikan status antrian ini dan antrian lama yang tertinggal agar tidak berulang/stuck
          $this->db('mlite_antrian_loket')->where('kd', $item->kd)->save(['status' => 2, 'end_time' => date('H:i:s')]);
          $this->db('mlite_antrian_loket')->where('postdate', $date)->where('kd', '<=', $item->kd)->where('status', 1)->save(['status' => 2, 'end_time' => date('H:i:s')]);

          $res = [
              'id' => $item->kd,
              'status' => true,
              'type' => $item->type,
              'kode' => $kode,
              'noantrian' => sprintf("%03d", $numAntrian),
              'raw_noantrian' => $numAntrian,
              'loket' => (string) $numLoket,
              'sebutan' => ($sebutanAudio == 'counter') ? 'Konter' : 'Loket',
              'suara_mode' => $this->settings->get('anjungan.suara_panggilan_mode') ?: 'tts',
              'suara_format' => $this->settings->get('anjungan.suara_panggilan_format') ?: 'di',
              'suara_penyebutan' => $this->settings->get('anjungan.suara_panggilan_penyebutan') ?: 'kode',
              'panggil' => array_values(array_filter(explode(" ", $text)))
          ];

      } else {
          $res = [
              'status' => false
          ];
      }

      header('Content-Type: application/json');
      echo json_encode($res);
      exit();
    }

    public function getPanggilSelesai()
    {
      $this->setTemplate(false);
      header('Content-Type: application/json');
      if(!isset($_GET['id']) || $_GET['id'] == '') {
        echo json_encode(['status' => false]);
        exit();
      }
      $kode  = $_GET['id'];
      $query = $this->db('mlite_antrian_loket')->where('kd', $kode)->save(['status' => 2, 'end_time' => date('H:i:s')]);
      echo json_encode([
          'status' => true,
          'message' => 'Berhasil update status panggilan'
      ]);
      exit();
    }

    public function getAntrianPoliStatus()
    {
      $this->setTemplate(false);
      header('Content-Type: application/json');

      $date = date('Y-m-d');
      $kd_poli = $_GET['kd_poli'] ?? '';
      $set_nomor = $this->settings->get('anjungan.panggil_poli_nomor') ?: '';
      $set_nama = $this->settings->get('anjungan.panggil_poli_nama') ?: '';
      $set_dokter = $this->settings->get('anjungan.panggil_poli_dokter') ?: '';
      $set_kd_poli = $this->settings->get('anjungan.panggil_poli_kd_poli') ?: '';
      $set_tujuan = $this->settings->get('anjungan.panggil_poli_tujuan') ?: '';
      $set_tanggal = $this->settings->get('anjungan.panggil_poli_tanggal') ?: '';
      $set_time = intval($this->settings->get('anjungan.panggil_poli_time') ?: 0);

      $is_active = ($set_tanggal == $date && !empty($set_nomor));
      if(!empty($kd_poli) && $kd_poli != $set_kd_poli) {
        $is_active = false;
      }

      echo json_encode([
        'status' => $is_active,
        'nomor' => sprintf("%03d", intval($set_nomor)),
        'nama' => $set_nama,
        'dokter' => $set_dokter,
        'kd_poli' => $set_kd_poli,
        'poli' => $set_tujuan,
        'time' => $set_time,
        'date' => $set_tanggal
      ]);
      exit();
    }

    public function getSetPanggil()
    {
      $this->setTemplate(false);
      header('Content-Type: application/json');
      $typeParam = strtolower($_GET['type'] ?? 'loket');
      $type = 'Loket';
      if($typeParam == 'cs') {
        $type = 'CS';
      }
      if($typeParam == 'apotek') {
        $type = 'Apotek';
      }
      if($typeParam == 'geriatri') {
        $type = 'Geriatri';
      }
      $noantrian  = intval($_GET['noantrian'] ?? 1);
      if ($noantrian <= 0) $noantrian = 1;
      $loket  = intval($_GET['loket'] ?? 1);
      if ($loket <= 0) $loket = 1;
      $date = date('Y-m-d');
      $silent = isset($_GET['silent']) && ($_GET['silent'] == '1' || $_GET['silent'] == 'true');
      $targetStatus = $silent ? 2 : 1;

      // Selesaikan panggilan aktif sebelumnya hari ini
      $this->db('mlite_antrian_loket')
        ->where('postdate', $date)
        ->where('type', $type)
        ->where('status', 1)
        ->save(['status' => 2, 'end_time' => date('H:i:s')]);

      $cek = $this->db('mlite_antrian_loket')->where('type', $type)->where('noantrian', $noantrian)->where('postdate', $date)->oneArray();
      if ($cek) {
          $this->db('mlite_antrian_loket')->where('kd', $cek['kd'])->save([
              'status' => $targetStatus,
              'loket' => $loket,
              'start_time' => date('H:i:s')
          ]);
      } else {
          $this->db('mlite_antrian_loket')->save([
              'type' => $type,
              'noantrian' => $noantrian,
              'loket' => $loket,
              'postdate' => $date,
              'start_time' => date('H:i:s'),
              'end_time' => '00:00:00',
              'status' => $targetStatus
          ]);
      }

      // Update settings agar tampilan layar display sinkron seketika
      $settingFieldNum = 'panggil_' . strtolower($type) . '_nomor';
      $settingFieldLoket = 'panggil_' . strtolower($type);
      $settingFieldDate = 'panggil_' . strtolower($type) . '_tanggal';
      $this->settings->set('anjungan.' . $settingFieldNum, $noantrian);
      $this->settings->set('anjungan.' . $settingFieldLoket, $loket);
      $this->settings->set('anjungan.' . $settingFieldDate, $date);

      echo json_encode([
          'status' => true,
          'noantrian' => sprintf("%03d", $noantrian),
          'raw_noantrian' => $noantrian,
          'loket' => (string) $loket,
          'type' => $type,
          'silent' => $silent,
          'message' => $silent ? ('Nomor antrian ' . $type . ' nomor ' . $noantrian . ' disinkronkan ke loket ' . $loket . ' (tanpa suara)') : ('Berhasil memanggil antrian ' . $type . ' nomor ' . $noantrian . ' di loket ' . $loket)
      ]);
      exit();
    }

    public function getSetPanggilNext()
    {
      $this->setTemplate(false);
      header('Content-Type: application/json');
      $typeParam = strtolower($_GET['type'] ?? 'loket');
      $type = 'Loket';
      if($typeParam == 'cs') $type = 'CS';
      if($typeParam == 'apotek') $type = 'Apotek';
      if($typeParam == 'geriatri') $type = 'Geriatri';

      $loket = intval($_GET['loket'] ?? 1);
      if ($loket <= 0) $loket = 1;
      $date = date('Y-m-d');

      // NEXT/SKIP HARUS SELALU SENYAP (STATUS = 2), TIDAK BOLEH MEMICU SUARA PANGGILAN
      $targetStatus = 2;

      $settingFieldNum = 'panggil_' . strtolower($type) . '_nomor';
      $settingFieldLoket = 'panggil_' . strtolower($type);
      $settingFieldDate = 'panggil_' . strtolower($type) . '_tanggal';

      // 1. Cek antrian yang berstatus 0 (menunggu tiket diambil dari anjungan) hari ini
      $waiting = $this->db('mlite_antrian_loket')
        ->where('type', $type)
        ->where('postdate', $date)
        ->where('status', 0)
        ->asc('CAST(noantrian AS UNSIGNED)')
        ->oneArray();

      if (!empty($waiting)) {
        $nextNo = intval($waiting['noantrian']);
        $targetKd = $waiting['kd'];
      } else {
        // 2. Jika tidak ada yang berstatus 0, ambil nomor antrian tertinggi hari ini
        $latest = $this->db('mlite_antrian_loket')
          ->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')
          ->where('type', $type)
          ->where('postdate', $date)
          ->oneArray();

        if (!empty($latest['max_no'])) {
          $nextNo = intval($latest['max_no']) + 1;
        } else {
          // Awal hari: jika belum ada antrian sama sekali hari ini, mulai dari 1
          $nextNo = 1;
        }
        $targetKd = null;
      }

      if ($nextNo <= 0) $nextNo = 1;

      // Bersihkan SEMUA status 1 hari ini agar tidak ada suara tertinggal yang berbunyi
      $this->db('mlite_antrian_loket')
        ->where('postdate', $date)
        ->where('status', 1)
        ->save(['status' => 2, 'end_time' => date('H:i:s')]);

      if ($targetKd) {
        $this->db('mlite_antrian_loket')->where('kd', $targetKd)->save([
          'status' => $targetStatus,
          'loket' => $loket,
          'start_time' => date('H:i:s')
        ]);
      } else {
        $cek = $this->db('mlite_antrian_loket')->where('type', $type)->where('noantrian', $nextNo)->where('postdate', $date)->oneArray();
        if ($cek) {
          $this->db('mlite_antrian_loket')->where('kd', $cek['kd'])->save([
            'status' => $targetStatus,
            'loket' => $loket,
            'start_time' => date('H:i:s')
          ]);
        } else {
          $this->db('mlite_antrian_loket')->save([
            'type' => $type,
            'noantrian' => $nextNo,
            'loket' => $loket,
            'postdate' => $date,
            'start_time' => date('H:i:s'),
            'end_time' => '00:00:00',
            'status' => $targetStatus
          ]);
        }
      }

      $this->settings->set('anjungan.' . $settingFieldNum, $nextNo);
      $this->settings->set('anjungan.' . $settingFieldLoket, $loket);
      $this->settings->set('anjungan.' . $settingFieldDate, $date);

      echo json_encode([
          'status' => true,
          'noantrian' => sprintf("%03d", $nextNo),
          'raw_noantrian' => $nextNo,
          'loket' => (string) $loket,
          'type' => $type,
          'silent' => true,
          'message' => 'Nomor antrian ' . $type . ' nomor ' . $nextNo . ' disiapkan di loket ' . $loket . ' (tanpa suara)'
      ]);
      exit();
    }

    public function getSetSkip()
    {
      $this->setTemplate(false);
      header('Content-Type: application/json');
      $typeParam = strtolower($_GET['type'] ?? 'loket');
      $type = 'Loket';
      if($typeParam == 'cs') $type = 'CS';
      if($typeParam == 'apotek') $type = 'Apotek';
      if($typeParam == 'geriatri') $type = 'Geriatri';

      $noantrian = intval($_GET['noantrian'] ?? 0);
      $kd = intval($_GET['kd'] ?? 0);
      $date = date('Y-m-d');

      if ($kd > 0) {
        $this->db('mlite_antrian_loket')->where('kd', $kd)->save([
          'status' => 4,
          'end_time' => date('H:i:s')
        ]);
      } elseif ($noantrian > 0) {
        $this->db('mlite_antrian_loket')
          ->where('type', $type)
          ->where('noantrian', $noantrian)
          ->where('postdate', $date)
          ->save([
            'status' => 4,
            'end_time' => date('H:i:s')
          ]);
      } else {
        echo json_encode(['status' => false, 'message' => 'Parameter nomor antrian tidak valid']);
        exit();
      }

      echo json_encode([
        'status' => true,
        'message' => 'Antrian ' . $noantrian . ' berhasil ditandai sebagai dilewati (skip).'
      ]);
      exit();
    }

    public function getSimpanNoRM()
    {
      if(!isset($_GET['no_rkm_medis']) || $_GET['no_rkm_medis'] == '') die(json_encode(array('status' => false,'message' => 'Gagal! No RM Kosong')));
      if(!isset($_GET['type']) || $_GET['type'] == '') die(json_encode(array('status' => false,'message' => 'Gagal! Type antrian salah')));
      if(!isset($_GET['noantrian']) || $_GET['noantrian'] == '') die(json_encode(array('status' => false,'message' => 'Gagal! nomor antrian kosong')));

      $type = '';
      if($_GET['type'] == 'loket') {
        $type = 'Loket';
      }
      if($_GET['type'] == 'cs') {
        $type = 'CS';
      }
      if($_GET['type'] == 'apotek') {
        $type = 'Apotek';
      }
      if($_GET['type'] == 'geriatri') {
        $type = 'Geriatri';
      }

      if(strlen($_GET['no_rkm_medis']) != 6) die(json_encode(array('status' => false,'message' => 'Gagal! Nomor Rekam Medis Tidak Valid')));

      $noantrian  = $_GET['noantrian'];
      $no_rkm_medis = $_GET['no_rkm_medis'];
      $query = $this->db('mlite_antrian_loket')->where('noantrian', $noantrian)->where('type', $type)->where('postdate', date('Y-m-d'))->update('no_rkm_medis', $no_rkm_medis);
      if($query) {
          $res = [
              'status' => true,
              'message' => 'Berhasil menyimpan No RM :'.$no_rkm_medis,
          ];
          if($type == 'Apotek') {
            $reg_periksa = $this->db('reg_periksa')->where('tgl_registrasi', date('Y-m-d'))->where('kd_poli', '<>', 'IGDK')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
            $this->db('resep_obat')
              ->where('tgl_peresepan', date('Y-m-d'))
              ->where('no_rawat', $reg_periksa['no_rawat'])
              ->where('tgl_perawatan', '<>', '0000-00-00')
              ->where('jam', '<>', '00:00:00')
              ->where('status', 'ralan')
              ->save([
                'tgl_penyerahan' => date('Y-m-d'),
                'jam_penyerahan' => date('H:i:s')
              ]);
            $this->db('mlite_antrian_loket')->where('type', $type)->where('postdate', date('Y-m-d'))->where('no_rkm_medis', $no_rkm_medis)->update('status', 3);
          }
      } else {
          $res = [
              'status' => false,
              'message' => 'Gagal! Terjadi kesalahan pada pada server',
          ];
      }

      die(json_encode($res));
      exit();
    }

    public function getAjax()
    {
      $this->setTemplate(false);
      $show = isset($_GET['show']) ? $_GET['show'] : "";
      switch($show){
       default:
        exit();
        break;
        case "tampilloket":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'Loket')->where('postdate', date('Y-m-d'))->oneArray();
          $noantrian = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $noantrian + 1;
          echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="font-weight:bold;color:#28a745;">';
          echo 'A-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '<span class="badge badge-light" style="font-size:16px;">['.date('d-m-Y').']</span>';
          echo '</div>';
          echo '<br>';
          exit();
        break;
        case "printloket":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'Loket')->where('postdate', date('Y-m-d'))->oneArray();
          $noantrian = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $noantrian + 1;
          echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="font-weight:bold;color:#28a745;">';
          echo 'A-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '<span class="badge badge-light" style="font-size:16px;">['.date('d-m-Y').']</span>';
          echo '</div>';
          echo '<br>';
          exit();
        break;
        case "simpanloket":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'Loket')->where('postdate', date('Y-m-d'))->oneArray();
          $last_no = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $last_no + 1;
          if (isset($_REQUEST['noantrian']) && intval($_REQUEST['noantrian']) > 0) {
            $next_antrian = intval($_REQUEST['noantrian']);
          }
          $this->db('mlite_antrian_loket')
            ->save([
              'type' => 'Loket',
              'noantrian' => $next_antrian,
              'postdate' => date('Y-m-d'),
              'start_time' => date('H:i:s'),
              'end_time' => '00:00:00',
              'status' => 0
            ]);
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 'ok',
            'noantrian' => $next_antrian,
            'formatted' => 'A-' . sprintf("%03d", $next_antrian),
            'type' => 'Loket',
            'nama_loket' => 'Loket Pendaftaran',
            'nama_instansi' => $this->settings->get('settings.nama_instansi'),
            'alamat' => $this->settings->get('settings.alamat'),
            'nomor_telepon' => $this->settings->get('settings.nomor_telepon'),
            'tanggal' => date('d-m-Y'),
            'jam' => date('H:i:s')
          ]);
          exit();
        case "tampilcs":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'CS')->where('postdate', date('Y-m-d'))->oneArray();
          $noantrian = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $noantrian + 1;
          echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="font-weight:bold;color:#007bff;">';
          echo 'B-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '<span class="badge badge-light" style="font-size:16px;">['.date('d-m-Y').']</span>';
          echo '</div>';
          echo '<br>';
          exit();
        break;
        case "printcs":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'CS')->where('postdate', date('Y-m-d'))->oneArray();
          $noantrian = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $noantrian + 1;
          echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="font-weight:bold;color:#007bff;">';
          echo 'B-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '<span class="badge badge-light" style="font-size:16px;">['.date('d-m-Y').']</span>';
          echo '</div>';
          echo '<br>';
          exit();
        break;
        case "simpancs":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'CS')->where('postdate', date('Y-m-d'))->oneArray();
          $last_no = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $last_no + 1;
          if (isset($_REQUEST['noantrian']) && intval($_REQUEST['noantrian']) > 0) {
            $next_antrian = intval($_REQUEST['noantrian']);
          }
          $this->db('mlite_antrian_loket')
            ->save([
              'type' => 'CS',
              'noantrian' => $next_antrian,
              'postdate' => date('Y-m-d'),
              'start_time' => date('H:i:s'),
              'end_time' => '00:00:00',
              'status' => 0
            ]);
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 'ok',
            'noantrian' => $next_antrian,
            'formatted' => 'B-' . sprintf("%03d", $next_antrian),
            'type' => 'CS',
            'nama_loket' => 'Layanan Pelanggan (CS)',
            'nama_instansi' => $this->settings->get('settings.nama_instansi'),
            'alamat' => $this->settings->get('settings.alamat'),
            'nomor_telepon' => $this->settings->get('settings.nomor_telepon'),
            'tanggal' => date('d-m-Y'),
            'jam' => date('H:i:s')
          ]);
          exit();

        case "tampilapotek":
          $result = $this->db('mlite_antrian_loket')->select('noantrian')->where('type', 'Apotek')->where('postdate', date('Y-m-d'))->desc('start_time')->oneArray();
          $noantrian = '';
          if($result) {
            $noantrian = $result['noantrian'];
          }
        	if($noantrian > 0) {
        		$next_antrian = $noantrian + 1;
        	} else {
        		$next_antrian = 1;
        	}
        	echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1">';
          echo 'F'.$next_antrian;
          echo '</h1>';
          echo '['.date('Y-m-d').']';
          echo '</div>';
          echo '<br>';
        break;
        case "tampilgeriatri":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'Geriatri')->where('postdate', date('Y-m-d'))->oneArray();
          $noantrian = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $noantrian + 1;
          echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="color:#e74c3c;font-weight:bold;">';
          echo 'G-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '<span class="badge badge-light" style="font-size:16px;">['.date('d-m-Y').']</span>';
          echo '</div>';
          echo '<br>';
          exit();
        break;
        case "printapotek":
          $result = $this->db('mlite_antrian_loket')->select('noantrian')->where('type', 'Apotek')->where('postdate', date('Y-m-d'))->desc('start_time')->oneArray();
          $noantrian = '';
          if($result) {
            $noantrian = $result['noantrian'];
          }
        	if($noantrian > 0) {
        		$next_antrian = $noantrian + 1;
        	} else {
        		$next_antrian = 1;
        	}
        	echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1">';
          echo 'F'.$next_antrian;
          echo '</h1>';
          echo '['.date('Y-m-d').']';
          echo '</div>';
          echo '<br>';
          ?>
          <script>
        	$(document).ready(function(){
        		$("#btnKRM").on('click', function(){
              var no_rkm_medis = $('#norm').val();
        			$("#formloket").submit(function(e){
                e.preventDefault();
                e.stopImmediatePropagation();
        				$.ajax({
        					url: "<?php echo url().'/anjungan/ajax?show=simpanapotek&noantrian='.$next_antrian; ?>",
        					type:"POST",
        					//data:$(this).serialize(),
                  data: {no_rkm_medis:no_rkm_medis},
        					success:function(data){
        						setTimeout('$("#loading").hide()',1000);
        						//window.location.href = "{?=url('anjungan/pasien')?}";
        						}
        					});
        				return false;
        			});
        		});
        	})
        	</script>
          <?php
        break;
        case "simpanapotek":
          $this->db('mlite_antrian_loket')
            ->save([
              'type' => 'Apotek',
              'noantrian' => $_GET['noantrian'],
              'no_rkm_medis' => $_POST['no_rkm_medis'],
              'postdate' => date('Y-m-d'),
              'start_time' => date('H:i:s'),
              'end_time' => '00:00:00'
            ]);

            $cariKodeBooking = $this->db('mlite_antrian_referensi')->where('no_rkm_medis',$_POST['no_rkm_medis'])->where('tanggal_periksa',date('Y-m-d'))->oneArray();
            if($cariKodeBooking){
              $no_rawat = $this->db('reg_periksa')->where('no_rkm_medis',$_POST['no_rkm_medis'])->where('tgl_registrasi',date('Y-m-d'))->oneArray();
              $resep_obat = $this->db('resep_obat')
              ->where('tgl_peresepan', $no_rawat['tgl_registrasi'])
              ->where('no_rawat', $no_rawat['no_rawat'])
              ->where('status', 'ralan')
              ->oneArray();

              $jenisresep = 'Non Racikan';

              $resep_dokter_racikan = $this->db('resep_dokter_racikan')->where('no_resep', $resep_obat['no_resep'])->oneArray();
              if(!empty($resep_dokter_racikan)) {
                $jenisresep = 'Racikan';
              }

              $data_antrian_farmasi = [
                'kodebooking' => $cariKodeBooking['kodebooking'],
                'jenisresep' => $jenisresep,
                'nomorantrean' => $_GET['noantrian'],
                'keterangan' => 'Resep dibuat secara elektronik di poli.'
              ];

              echo 'Request:<br>';
              echo "<pre>".print_r($data_antrian_farmasi,true)."</pre>";
              $data_antrian_farmasi = json_encode($data_antrian_farmasi);
              $url = $this->bpjsurl.'antrean/farmasi/add';
              BpjsService::post($url, $data_antrian_farmasi, $this->consid, $this->secretkey, $this->user_key, NULL);
            }
          //redirect(url('anjungan/pasien'));
        break;
        case "printgeriatri":
          $result = $this->db('mlite_antrian_loket')->select('noantrian')->where('type', 'Geriatri')->where('postdate', date('Y-m-d'))->desc('start_time')->oneArray();
          $noantrian = '';
          if($result) {
            $noantrian = $result['noantrian'];
          }
        	if($noantrian > 0) {
        		$next_antrian = $noantrian + 1;
        	} else {
        		$next_antrian = 1;
        	}
        	echo '<div id="nomernya" align="center">';
          echo '<h1 class="display-1" style="color:#e74c3c;">';
          echo 'G-'.sprintf("%03d", $next_antrian);
          echo '</h1>';
          echo '['.date('Y-m-d').']';
          echo '</div>';
          echo '<br>';
        break;
        case "simpangeriatri":
          $result = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as max_no')->where('type', 'Geriatri')->where('postdate', date('Y-m-d'))->oneArray();
          $last_no = !empty($result['max_no']) ? intval($result['max_no']) : 0;
          $next_antrian = $last_no + 1;
          if (isset($_REQUEST['noantrian']) && intval($_REQUEST['noantrian']) > 0) {
            $next_antrian = intval($_REQUEST['noantrian']);
          }
          $this->db('mlite_antrian_loket')
            ->save([
              'type' => 'Geriatri',
              'noantrian' => $next_antrian,
              'no_rkm_medis' => $_POST['no_rkm_medis'] ?? '',
              'postdate' => date('Y-m-d'),
              'start_time' => date('H:i:s'),
              'end_time' => '00:00:00',
              'status' => 0
            ]);
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 'ok',
            'noantrian' => $next_antrian,
            'formatted' => 'G-' . sprintf("%03d", $next_antrian),
            'type' => 'Geriatri',
            'nama_loket' => 'PASIEN PRIORITAS',
            'nama_instansi' => $this->settings->get('settings.nama_instansi'),
            'alamat' => $this->settings->get('settings.alamat'),
            'nomor_telepon' => $this->settings->get('settings.nomor_telepon'),
            'tanggal' => date('d-m-Y'),
            'jam' => date('H:i:s')
          ]);
          exit();
        break;
        case "loket":
          $loketDB = $this->db('mlite_antrian_loket')->select('loket')->where('type', 'Loket')->where('postdate', date('Y-m-d'))->where('status', '>=', 1)->desc('kd')->oneArray();
          echo !empty($loketDB['loket']) ? $loketDB['loket'] : ($this->settings->get('anjungan.panggil_loket') ?: 1);
        break;
        case "antriloket":
          $loketDB = $this->db('mlite_antrian_loket')->select('noantrian')->where('type', 'Loket')->where('postdate', date('Y-m-d'))->where('status', '>=', 1)->desc('kd')->oneArray();
          $antrian = !empty($loketDB['noantrian']) ? intval($loketDB['noantrian']) : 0;
          echo $antrian;
        break;
        case "cs":
          $csDB = $this->db('mlite_antrian_loket')->select('loket')->where('type', 'CS')->where('postdate', date('Y-m-d'))->where('status', '>=', 1)->desc('kd')->oneArray();
          echo !empty($csDB['loket']) ? $csDB['loket'] : ($this->settings->get('anjungan.panggil_cs') ?: 1);
        break;
        case "antrics":
          $csDB = $this->db('mlite_antrian_loket')->select('noantrian')->where('type', 'CS')->where('postdate', date('Y-m-d'))->where('status', '>=', 1)->desc('kd')->oneArray();
          $antrian = !empty($csDB['noantrian']) ? intval($csDB['noantrian']) : 0;
          echo $antrian;
        break;
        case "get-skdp":
          if(!empty($_POST['no_rkm_medis'])){
              $data = array();
              $query = $this->db('skdp_bpjs')
                ->join('dokter', 'dokter.kd_dokter = skdp_bpjs.kd_dokter')
                ->join('booking_registrasi', 'booking_registrasi.tanggal_periksa = skdp_bpjs.tanggal_datang')
                ->join('poliklinik', 'poliklinik.kd_poli = booking_registrasi.kd_poli')
                ->join('pasien', 'pasien.no_rkm_medis = skdp_bpjs.no_rkm_medis')
                ->where('skdp_bpjs.no_rkm_medis', $_POST['no_rkm_medis'])
                ->where('booking_registrasi.kd_poli', $_POST['kd_poli'])
                ->desc('skdp_bpjs.tanggal_datang')
                ->oneArray();
              if(!empty($query)){
                  $data['status'] = 'ok';
                  $data['result'] = $query;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = '';
              }
              echo json_encode(htmlspecialchars_array($data));
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM tidak boleh kosong']);
          exit();
        break;

        case "get-daftar":
          if(!empty($_POST['no_rkm_medis_daftar'])){
              $data = array();
              $query = $this->db('pasien')
                ->where('no_rkm_medis', $_POST['no_rkm_medis_daftar'])
                ->oneArray();
              if(!empty($query)){
                  $data['status'] = 'ok';
                  $data['result'] = $query;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = '';
              }
              echo json_encode(htmlspecialchars_array($data));
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM tidak boleh kosong']);
          exit();
        break;

        case "get-poli":
          $this->setTemplate(false);
          header('Content-Type: application/json');
          if(!empty($_POST['no_rkm_medis'])){
              $data = array();
              $norm = $_POST['no_rkm_medis'];
              $tanggal = !empty($_POST['tgl_registrasi']) ? $_POST['tgl_registrasi'] : date('Y-m-d');

              // Cek apakah sudah terdaftar di tanggal tersebut
              $cekDaftar = $this->db('reg_periksa')->where('no_rkm_medis', $norm)->where('tgl_registrasi', $tanggal)->oneArray();
              if($cekDaftar) {
                $data['status'] = 'exist';
                $data['result'] = '';
                $data['message'] = 'Pasien sudah terdaftar pada tanggal ' . $tanggal;
                echo json_encode($data);
                exit();
              }

              $tentukan_hari = date('D', strtotime($tanggal));
              $day = array('Sun' => 'AKHAD', 'Mon' => 'SENIN', 'Tue' => 'SELASA', 'Wed' => 'RABU', 'Thu' => 'KAMIS', 'Fri' => 'JUMAT', 'Sat' => 'SABTU');
              $hari = $day[$tentukan_hari] ?? 'SENIN';

              // Poliklinik filter setting dari admin
              $poliklinik_setting = $this->settings->get('anjungan.display_poli');

              // 1. Coba cari dari tabel jadwal jika ada
              $query = $this->db('jadwal')
                ->select(['kd_poli' => 'jadwal.kd_poli'])
                ->select(['nm_poli' => 'poliklinik.nm_poli'])
                ->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')
                ->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')
                ->where('dokter.status', '1')
                ->like('jadwal.hari_kerja', $hari);

              if (!empty($poliklinik_setting)) {
                  $query = $query->where('jadwal.kd_poli', 'IN', explode(',', $poliklinik_setting));
              }
              $rawPoli = $query->toArray();

              // Deduplikasi poliklinik agar setiap poliklinik hanya tampil 1 kali di dropdown
              $uniquePolis = [];
              if (!empty($rawPoli)) {
                  foreach ($rawPoli as $r) {
                      $kp = $r['kd_poli'];
                      if (!isset($uniquePolis[$kp])) {
                          $uniquePolis[$kp] = [
                              'kd_poli' => $kp,
                              'nm_poli' => $r['nm_poli']
                          ];
                      }
                  }
              }

              // 2. Fallback: Jika tabel jadwal kosong, ambil dari master poliklinik aktif
              if (empty($uniquePolis)) {
                  $pQuery = $this->db('poliklinik')->where('status', '1');
                  if (!empty($poliklinik_setting)) {
                      $pQuery = $pQuery->where('kd_poli', 'IN', explode(',', $poliklinik_setting));
                  }
                  $activePolis = $pQuery->toArray();
                  if (empty($activePolis)) {
                      $activePolis = $this->db('poliklinik')->where('status', '1')->toArray();
                  }
                  foreach ($activePolis as $ap) {
                      // Skip unit non-klinis jika ada
                      if (in_array($ap['kd_poli'], ['CSUL', 'UA', 'RANAP', '-'])) continue;
                      $uniquePolis[$ap['kd_poli']] = [
                          'kd_poli' => $ap['kd_poli'],
                          'nm_poli' => $ap['nm_poli']
                      ];
                  }
              }

              $rows = array_values($uniquePolis);

              if(!empty($rows)){
                  $data['status'] = 'ok';
                  $data['result'] = $rows;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = [];
                  $data['message'] = 'Tidak ada poliklinik tersedia';
              }
              echo json_encode($data);
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM kosong']);
          exit();
        break;

        case "get-dokter":
          $this->setTemplate(false);
          header('Content-Type: application/json');
          $kd_poli = !empty($_POST['kd_poli']) ? $_POST['kd_poli'] : '';
          $tanggal = !empty($_POST['tgl_registrasi']) ? $_POST['tgl_registrasi'] : date('Y-m-d');

          if(!empty($kd_poli)){
              $tentukan_hari = date('D', strtotime($tanggal));
              $day = array('Sun' => 'AKHAD', 'Mon' => 'SENIN', 'Tue' => 'SELASA', 'Wed' => 'RABU', 'Thu' => 'KAMIS', 'Fri' => 'JUMAT', 'Sat' => 'SABTU');
              $hari = $day[$tentukan_hari] ?? 'SENIN';
              $data = array();

              // Helper closure untuk menghitung pasien terdaftar untuk dokter & poli pada tanggal kunjungan
              $hitungTerdaftar = function($kd_dok, $kp, $tgl) {
                  $stmt1 = $this->db()->pdo()->prepare("SELECT COUNT(*) FROM reg_periksa WHERE kd_dokter = :kd_dok AND kd_poli = :kp AND tgl_registrasi = :tgl AND stts != 'Batal'");
                  $stmt1->execute(['kd_dok' => $kd_dok, 'kp' => $kp, 'tgl' => $tgl]);
                  $cnt1 = intval($stmt1->fetchColumn());

                  $stmt2 = $this->db()->pdo()->prepare("SELECT COUNT(*) FROM booking_registrasi WHERE kd_dokter = :kd_dok AND kd_poli = :kp AND tanggal_periksa = :tgl AND status = 'Belum'");
                  $stmt2->execute(['kd_dok' => $kd_dok, 'kp' => $kp, 'tgl' => $tgl]);
                  $cnt2 = intval($stmt2->fetchColumn());

                  $cnt3 = 0;
                  try {
                      $stmt3 = $this->db()->pdo()->prepare("SELECT COUNT(*) FROM mlite_jkn_booking_baru WHERE kd_dokter = :kd_dok AND kd_poli = :kp AND tanggal_periksa = :tgl AND status = 'Belum'");
                      $stmt3->execute(['kd_dok' => $kd_dok, 'kp' => $kp, 'tgl' => $tgl]);
                      $cnt3 = intval($stmt3->fetchColumn());
                  } catch (\Throwable $e) {
                      $cnt3 = 0;
                  }

                  return $cnt1 + $cnt2 + $cnt3;
              };

              $getJamJadwal = function($kd_dok) use ($kd_poli, $hari) {
                  $rowJam = [];
                  try {
                      $stmtJam = $this->db()->pdo()->prepare("SELECT jam_mulai, jam_selesai FROM jadwal WHERE kd_dokter = ? AND kd_poli = ? ORDER BY CASE WHEN hari_kerja = ? THEN 0 ELSE 1 END, jam_mulai ASC LIMIT 1");
                      $stmtJam->execute([$kd_dok, $kd_poli, $hari]);
                      $rowJam = $stmtJam->fetch(\PDO::FETCH_ASSOC) ?: [];
                  } catch (\Throwable $e) {
                      $rowJam = [];
                  }
                  $jm = !empty($rowJam['jam_mulai']) ? substr($rowJam['jam_mulai'], 0, 5) : '';
                  $js = !empty($rowJam['jam_selesai']) ? substr($rowJam['jam_selesai'], 0, 5) : '';
                  return [$jm, $js, ($jm !== '' && $js !== '') ? $jm . ' - ' . $js : '-'];
              };

              // 1. Coba ambil dari tabel jadwal jika ada
              $queryJadwal = $this->db('jadwal')
                ->select(['kd_dokter' => 'jadwal.kd_dokter'])
                ->select(['nm_dokter' => 'dokter.nm_dokter'])
                ->select(['jam_mulai' => 'jadwal.jam_mulai'])
                ->select(['jam_selesai' => 'jadwal.jam_selesai'])
                ->select(['kuota' => 'jadwal.kuota'])
                ->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')
                ->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')
                ->where('jadwal.kd_poli', $kd_poli)
                ->where('dokter.status', '1')
                ->like('jadwal.hari_kerja', $hari)
                ->asc('jadwal.jam_mulai')
                ->toArray();

              $dokters = [];
              if (!empty($queryJadwal)) {
                  foreach ($queryJadwal as $j) {
                      $kuota = intval($j['kuota'] ?? 0);
                      $terdaftar = $hitungTerdaftar($j['kd_dokter'], $kd_poli, $tanggal);
                      $sisa_kuota = null;
                      $is_penuh = false;

                      if ($kuota > 0) {
                          $sisa_kuota = max(0, $kuota - $terdaftar);
                          if ($sisa_kuota <= 0) {
                              $is_penuh = true;
                          }
                      }

                      $jam_mulai = !empty($j['jam_mulai']) ? substr($j['jam_mulai'], 0, 5) : '';
                      $jam_selesai = !empty($j['jam_selesai']) ? substr($j['jam_selesai'], 0, 5) : '';

                      $dokters[] = [
                          'kd_dokter' => $j['kd_dokter'],
                          'nm_dokter' => $j['nm_dokter'],
                          'jam_mulai' => $jam_mulai,
                          'jam_selesai' => $jam_selesai,
                          'jam_praktek' => ($jam_mulai !== '' && $jam_selesai !== '') ? $jam_mulai . ' - ' . $jam_selesai : '-',
                          'kuota' => $kuota,
                          'terdaftar' => $terdaftar,
                          'sisa_kuota' => $sisa_kuota,
                          'is_penuh' => $is_penuh
                      ];
                  }
              }

              // 2. Fallback 1: Ambil dokter dari riwayat pelayanan di poliklinik ini (reg_periksa) jika jadwal belum ada
              if (empty($dokters)) {
                  $sql = "SELECT DISTINCT d.kd_dokter, d.nm_dokter 
                          FROM reg_periksa r 
                          JOIN dokter d ON d.kd_dokter = r.kd_dokter 
                          WHERE r.kd_poli = :kd_poli AND d.status = '1' 
                          ORDER BY d.nm_dokter ASC";
                  $stmt = $this->db()->pdo()->prepare($sql);
                  $stmt->execute(['kd_poli' => $kd_poli]);
                  $rawDokters = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                  foreach ($rawDokters as $d) {
                      $terdaftar = $hitungTerdaftar($d['kd_dokter'], $kd_poli, $tanggal);
                      list($jm, $js, $jp) = $getJamJadwal($d['kd_dokter']);
                      $dokters[] = [
                          'kd_dokter' => $d['kd_dokter'],
                          'nm_dokter' => $d['nm_dokter'],
                          'jam_mulai' => $jm,
                          'jam_selesai' => $js,
                          'jam_praktek' => $jp,
                          'kuota' => 0,
                          'terdaftar' => $terdaftar,
                          'sisa_kuota' => null,
                          'is_penuh' => false
                      ];
                  }
              }

              // 3. Fallback 2: Ambil dokter berdasarkan kesamaan kode spesialis poliklinik
              if (empty($dokters)) {
                  $sql = "SELECT d.kd_dokter, d.nm_dokter 
                          FROM dokter d 
                          JOIN poliklinik p ON p.kd_poli = :kd_poli
                          WHERE d.status = '1' 
                          AND (d.kd_sps = :kd_poli OR p.nm_poli LIKE CONCAT('%', d.kd_sps, '%') OR d.kd_sps LIKE CONCAT('%', :kd_poli, '%'))
                          ORDER BY d.nm_dokter ASC";
                  $stmt = $this->db()->pdo()->prepare($sql);
                  $stmt->execute(['kd_poli' => $kd_poli]);
                  $rawDokters = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                  foreach ($rawDokters as $d) {
                      $terdaftar = $hitungTerdaftar($d['kd_dokter'], $kd_poli, $tanggal);
                      list($jm, $js, $jp) = $getJamJadwal($d['kd_dokter']);
                      $dokters[] = [
                          'kd_dokter' => $d['kd_dokter'],
                          'nm_dokter' => $d['nm_dokter'],
                          'jam_mulai' => $jm,
                          'jam_selesai' => $js,
                          'jam_praktek' => $jp,
                          'kuota' => 0,
                          'terdaftar' => $terdaftar,
                          'sisa_kuota' => null,
                          'is_penuh' => false
                      ];
                  }
              }

              // 4. Fallback 3: Seluruh dokter aktif
              if (empty($dokters)) {
                  $sql = "SELECT d.kd_dokter, d.nm_dokter 
                          FROM dokter d 
                          WHERE d.status = '1' 
                          ORDER BY d.nm_dokter ASC LIMIT 30";
                  $stmt = $this->db()->pdo()->prepare($sql);
                  $stmt->execute();
                  $rawDokters = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                  foreach ($rawDokters as $d) {
                      $terdaftar = $hitungTerdaftar($d['kd_dokter'], $kd_poli, $tanggal);
                      list($jm, $js, $jp) = $getJamJadwal($d['kd_dokter']);
                      $dokters[] = [
                          'kd_dokter' => $d['kd_dokter'],
                          'nm_dokter' => $d['nm_dokter'],
                          'jam_mulai' => $jm,
                          'jam_selesai' => $js,
                          'jam_praktek' => $jp,
                          'kuota' => 0,
                          'terdaftar' => $terdaftar,
                          'sisa_kuota' => null,
                          'is_penuh' => false
                      ];
                  }
              }

              if(!empty($dokters)){
                  $data['status'] = 'ok';
                  $data['result'] = $dokters;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = [];
                  $data['message'] = 'Dokter tidak ditemukan untuk poliklinik ini';
              }
              echo json_encode($data);
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'Poli tidak boleh kosong']);
          exit();
        break;
        case "get-namapoli":
          //$_POST['kd_poli'] = 'INT';
          if(!empty($_POST['kd_poli'])){
              $data = array();
              $result = $this->db('poliklinik')->where('kd_poli', $_POST['kd_poli'])->oneArray();
              if(!empty($result)){
                  $data['status'] = 'ok';
                  $data['result'] = $result;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = '';
              }
              echo json_encode(htmlspecialchars_array($data));
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM tidak boleh kosong']);
          exit();
        break;
        case "get-namadokter":
          //$_POST['kd_dokter'] = 'DR001';
          if(!empty($_POST['kd_dokter'])){
              $data = array();
              $result = $this->db('dokter')->where('kd_dokter', $_POST['kd_dokter'])->oneArray();
              if(!empty($result)){
                  $data['status'] = 'ok';
                  $data['result'] = $result;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = '';
              }
              echo json_encode(htmlspecialchars_array($data));
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM tidak boleh kosong']);
          exit();
        break;
        case "post-registrasi":
          if(!empty($_POST['no_rkm_medis'])){
              $data = array();
              $date = date('Y-m-d');
              $tgl_periksa = !empty($_POST['tgl_registrasi']) ? $_POST['tgl_registrasi'] : $date;

              // Validasi kuota dokter jika kuota > 0
              $tentukan_hari = date('D', strtotime($tgl_periksa));
              $day = array('Sun' => 'AKHAD', 'Mon' => 'SENIN', 'Tue' => 'SELASA', 'Wed' => 'RABU', 'Thu' => 'KAMIS', 'Fri' => 'JUMAT', 'Sat' => 'SABTU');
              $hari = $day[$tentukan_hari] ?? 'SENIN';

              $lockKeyApm = KuotaDokterService::acquireLock(
                $this->db()->pdo(),
                KuotaDokterService::buildLockKey($this->db()->pdo(), [
                  'kd_dokter' => $_POST['kd_dokter'],
                  'kd_poli'   => $_POST['kd_poli'],
                  'tanggal'   => $tgl_periksa,
                ])
              );
              if ($lockKeyApm === null && KuotaDokterService::wasLockTimedOut()) {
                echo json_encode(['status' => 'err', 'message' => 'Sedang memproses antrean lain pada jadwal dokter ini. Silakan ulangi beberapa detik lagi.']);
                exit();
              }
              try {
                $cekKuotaApm = KuotaDokterService::cek($this->db()->pdo(), [
                  'kd_dokter'    => $_POST['kd_dokter'],
                  'kd_poli'      => $_POST['kd_poli'],
                  'tanggal'      => $tgl_periksa,
                  'no_rkm_medis' => $_POST['no_rkm_medis'],
                  'kd_pj'        => trim((string)($_POST['kd_pj'] ?? '')),
                  'per_dokter'   => true,
                  'include_bpjs_antrean' => true,
                ]);
                if (!empty($cekKuotaApm['dibatasi']) && empty($cekKuotaApm['boleh'])) {
                  KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyApm);
                  echo json_encode(['status' => 'err', 'message' => $cekKuotaApm['pesan']]);
                  exit();
                }

                $perDokApm = ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true');
                $_POST['no_reg']     = KuotaDokterService::nextNoRegTerpadu($this->db()->pdo(), $_POST['kd_dokter'], $_POST['kd_poli'], $tgl_periksa, $perDokApm);
                $_POST['hubunganpj'] = $this->core->getPasienInfo('keluarga', $_POST['no_rkm_medis']);
                $_POST['almt_pj']    = $this->core->getPasienInfo('alamat', $_POST['no_rkm_medis']);
                $_POST['p_jawab']    = $this->core->getPasienInfo('namakeluarga', $_POST['no_rkm_medis']);
                $_POST['stts']       = 'Belum';

                $cek_stts_daftar = $this->db('reg_periksa')->where('no_rkm_medis', $_POST['no_rkm_medis'])->count();
                $_POST['stts_daftar'] = 'Baru';
                if($cek_stts_daftar > 0) {
                  $_POST['stts_daftar'] = 'Lama';
                }

                $biaya_reg = $this->db('poliklinik')->where('kd_poli', $_POST['kd_poli'])->oneArray();
                $_POST['biaya_reg'] = $biaya_reg['registrasi'];
                if($_POST['stts_daftar'] == 'Lama') {
                  $_POST['biaya_reg'] = $biaya_reg['registrasilama'];
                }

                $cek_status_poli = $this->db('reg_periksa')->where('no_rkm_medis', $_POST['no_rkm_medis'])->where('kd_poli', $_POST['kd_poli'])->count();
                $_POST['status_poli'] = 'Baru';
                if($cek_status_poli > 0) {
                  $_POST['status_poli'] = 'Lama';
                }

                $tanggal = new \DateTime($this->core->getPasienInfo('tgl_lahir', $_POST['no_rkm_medis']));
                $today = new \DateTime($date);
                $y = $today->diff($tanggal)->y;
                $m = $today->diff($tanggal)->m;
                $d = $today->diff($tanggal)->d;

                $umur="0";
                $sttsumur="Th";
                if($y>0){
                    $umur=$y;
                    $sttsumur="Th";
                }else if($y==0){
                    if($m>0){
                        $umur=$m;
                        $sttsumur="Bl";
                    }else if($m==0){
                        $umur=$d;
                        $sttsumur="Hr";
                    }
                }
                $_POST['umurdaftar'] = $umur;
                $_POST['sttsumur'] = $sttsumur;
                $_POST['status_lanjut']   = 'Ralan';
                // $_POST['kd_pj']           = $this->settings->get('anjungan.carabayar_umum');
                $_POST['status_bayar']    = 'Belum Bayar';
                $_POST['no_rawat'] = $this->core->setNoRawat($date);
                $_POST['jam_reg'] = date('H:i:s');

                $query = $this->db('reg_periksa')->save($_POST);
                if ($query) {
                  KuotaDokterService::logPendaftaran($this->db()->pdo(), [
                    'tanggal_periksa' => $tgl_periksa,
                    'no_rawat'        => $_POST['no_rawat'],
                    'no_rkm_medis'    => $_POST['no_rkm_medis'],
                    'kd_poli'         => $_POST['kd_poli'],
                    'kd_dokter'       => $_POST['kd_dokter'],
                    'sumber'          => 'Anjungan Mandiri (APM)',
                    'username'        => 'anjungan',
                    'nama_user'       => 'Anjungan Mandiri (APM)',
                  ]);
                }
              } finally {
                KuotaDokterService::releaseLock($this->db()->pdo(), $lockKeyApm);
              }

              $result = $this->db('reg_periksa')
                ->select('reg_periksa.no_rkm_medis')
                ->select('pasien.nm_pasien')
                ->select('pasien.alamat')
                ->select('reg_periksa.tgl_registrasi')
                ->select('reg_periksa.jam_reg')
                ->select('reg_periksa.no_rawat')
                ->select('reg_periksa.no_reg')
                ->select('poliklinik.nm_poli')
                ->select('dokter.nm_dokter')
                ->select('reg_periksa.status_lanjut')
                ->select('penjab.png_jawab')
                ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
                ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
                ->join('penjab', 'penjab.kd_pj = reg_periksa.kd_pj')
                ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                ->where('reg_periksa.tgl_registrasi', $_POST['tgl_registrasi'])
                ->where('reg_periksa.no_rkm_medis', $_POST['no_rkm_medis'])
                ->oneArray();

              if(!empty($result)){
                  $data['status'] = 'ok';
                  $data['result'] = $result;
              }else{
                  $data['status'] = 'err';
                  $data['result'] = '';
              }
              echo json_encode(htmlspecialchars_array($data));
              exit();
          }
          echo json_encode(['status' => 'err', 'message' => 'No RM tidak boleh kosong']);
          exit();
        break;
        case "loket-display":
          $date = date('Y-m-d');
          $display_card2 = $this->settings->get('anjungan.display_card2') ?: 'loket2';
          $nama_loket_1 = $this->settings->get('anjungan.nama_loket_1') ?: 'Loket Pendaftaran 1';
          $nama_loket_2 = $this->settings->get('anjungan.nama_loket_2') ?: 'Loket Pendaftaran 2';
          $sebutanLoket = $this->settings->get('anjungan.sebutan_loket') ?: 'Loket';

          $loketList = array_values(array_filter(array_map('trim', explode(',', $this->settings->get('anjungan.antrian_loket') ?: '1,2'))));
          if (empty($loketList)) {
            $loketList = ['1', '2'];
          }
          $loketFirst = isset($loketList[0]) ? intval($loketList[0]) : 1;
          $loketSecond = isset($loketList[1]) ? intval($loketList[1]) : ($loketFirst + 1);

          // Loket 1 (Loket pertama yang beroperasi)
          $loket1DB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'Loket')->where('loket', $loketFirst)->where('postdate', $date)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          $noLoket1 = !empty($loket1DB['noantrian']) ? $loket1DB['noantrian'] : 0;

          // Loket 2 (Loket kedua atau loket aktif lainnya)
          $loket2DB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'Loket')->where('loket', $loketSecond)->where('postdate', $date)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          if (empty($loket2DB)) {
            $loketOtherDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
              ->where('type', 'Loket')->where('loket', '!=', $loketFirst)->where('postdate', $date)->where('status', '>=', 1)
              ->desc('kd')->oneArray();
            if ($loketOtherDB) $loket2DB = $loketOtherDB;
          }
          $noLoket2 = !empty($loket2DB['noantrian']) ? $loket2DB['noantrian'] : 0;
          $konter2 = !empty($loket2DB['loket']) ? intval($loket2DB['loket']) : $loketSecond;

          // CS
          $csDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'CS')->where('postdate', $date)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          $noCS = !empty($csDB['noantrian']) ? $csDB['noantrian'] : 0;
          $konterCS = !empty($csDB['loket']) ? $csDB['loket'] : 1;

          // Apotek
          $apotekDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'Apotek')->where('postdate', $date)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          $noApotek = !empty($apotekDB['noantrian']) ? $apotekDB['noantrian'] : 0;
          $konterApotek = !empty($apotekDB['loket']) ? $apotekDB['loket'] : 1;

          // Geriatri
          $geriatriStateDB = $this->db('mlite_antrian_loket')->select('noantrian')->select('loket')
            ->where('type', 'Geriatri')->where('postdate', $date)->where('status', '>=', 1)
            ->desc('kd')->oneArray();
          $noGeriatri = !empty($geriatriStateDB['noantrian']) ? $geriatriStateDB['noantrian'] : 0;
          $konterGeriatri = !empty($geriatriStateDB['loket']) ? $geriatriStateDB['loket'] : 1;

          $totLoket = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as noantrian')->where('type', 'Loket')->where('postdate', $date)->oneArray();
          $totCS = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as noantrian')->where('type', 'CS')->where('postdate', $date)->oneArray();
          $totApotek = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as noantrian')->where('type', 'Apotek')->where('postdate', $date)->oneArray();
          $totGeriatri = $this->db('mlite_antrian_loket')->select('MAX(CAST(noantrian AS UNSIGNED)) as noantrian')->where('type', 'Geriatri')->where('postdate', $date)->oneArray();
          $totWaiting = $this->db('mlite_antrian_loket')->select('COUNT(*) as total')->where('type', 'Loket')->where('postdate', $date)->where('status', 0)->oneArray();

          // Ambil daftar nomor antrian loket yang masih menunggu (status = 0)
          $waitingRows = $this->db('mlite_antrian_loket')
            ->select('noantrian')
            ->where('type', 'Loket')
            ->where('postdate', $date)
            ->where('status', 0)
            ->asc('CAST(noantrian AS UNSIGNED)')
            ->toArray();
          $waitingNums = [];
          foreach($waitingRows as $wr) {
            $waitingNums[] = 'A-' . sprintf("%03d", intval($wr['noantrian']));
          }
          $nextWaiting = !empty($waitingNums) ? $waitingNums[0] : '-';

          if ($display_card2 == 'cs') {
            $card2No = $noCS;
            $card2Counter = (string)$konterCS;
            $card2Prefix = 'B';
            $card2Title = 'Customer Service / CS';
          } else {
            $card2No = $noLoket2;
            $card2Counter = (string)$konter2;
            $card2Prefix = 'A';
            $card2Title = ($konter2 == $loketSecond) ? $nama_loket_2 : ($sebutanLoket . ' Pendaftaran ' . $konter2);
          }

          header('Content-Type: application/json');
          echo json_encode([
            'sebutan_loket' => $sebutanLoket,
            'loket_first' => $loketFirst,
            'loket_second' => $loketSecond,
            'display_card2' => $display_card2,
            'loket1' => [
              'antrian' => sprintf("%03d", intval($noLoket1)),
              'raw_antrian' => intval($noLoket1),
              'counter' => (string) $loketFirst,
              'nama' => $nama_loket_1,
              'total' => !empty($totLoket['noantrian']) ? intval($totLoket['noantrian']) : 0,
              'waiting' => !empty($totWaiting['total']) ? intval($totWaiting['total']) : 0,
              'waiting_numbers' => $waitingNums,
              'next_waiting' => $nextWaiting
            ],
            'loket2' => [
              'antrian' => sprintf("%03d", intval($noLoket2)),
              'raw_antrian' => intval($noLoket2),
              'counter' => (string) $loketSecond,
              'nama' => $nama_loket_2,
              'total' => !empty($totLoket['noantrian']) ? intval($totLoket['noantrian']) : 0,
              'waiting' => !empty($totWaiting['total']) ? intval($totWaiting['total']) : 0,
              'waiting_numbers' => $waitingNums,
              'next_waiting' => $nextWaiting
            ],
            'card2' => [
              'mode' => $display_card2,
              'prefix' => $card2Prefix,
              'title' => $card2Title,
              'antrian' => sprintf("%03d", intval($card2No)),
              'raw_antrian' => intval($card2No),
              'counter' => (string) $card2Counter
            ],
            'cs' => [
              'antrian' => sprintf("%03d", intval($noCS)),
              'raw_antrian' => intval($noCS),
              'counter' => (string) $konterCS,
              'total' => !empty($totCS['noantrian']) ? intval($totCS['noantrian']) : 0
            ],
            'apotek' => [
              'antrian' => sprintf("%03d", intval($noApotek)),
              'raw_antrian' => intval($noApotek),
              'counter' => (string) $konterApotek,
              'total' => !empty($totApotek['noantrian']) ? intval($totApotek['noantrian']) : 0
            ],
            'geriatri' => [
              'antrian' => sprintf("%03d", intval($noGeriatri)),
              'raw_antrian' => intval($noGeriatri),
              'counter' => (string) $konterGeriatri,
              'total' => !empty($totGeriatri['noantrian']) ? intval($totGeriatri['noantrian']) : 0
            ],
            // Backward compatibility
            'loket' => [
              'antrian' => sprintf("%03d", intval($noLoket1)),
              'raw_antrian' => intval($noLoket1),
              'counter' => '1',
              'total' => !empty($totLoket['noantrian']) ? intval($totLoket['noantrian']) : 0,
              'waiting' => !empty($totWaiting['total']) ? intval($totWaiting['total']) : 0,
              'waiting_numbers' => $waitingNums,
              'next_waiting' => $nextWaiting
            ]
          ]);
          exit();
        case "antrian-list":
          $date = date('Y-m-d');
          $sebutanLoket = $this->settings->get('anjungan.sebutan_loket') ?: 'Loket';
          $typeParam = strtolower($_GET['type'] ?? 'loket');
          $type = 'Loket';
          $prefix = 'A';
          if($typeParam == 'cs') {
            $type = 'CS';
            $prefix = 'B';
          } elseif($typeParam == 'apotek') {
            $type = 'Apotek';
            $prefix = 'F';
          } elseif($typeParam == 'geriatri') {
            $type = 'Geriatri';
            $prefix = 'G';
          } elseif($typeParam == 'poli') {
            $type = 'Poli';
            $prefix = 'P';
          }

          // Auto-migrasi / perapihan rekaman check-in poli lama agar tidak mencemari daftar antrean loket pendaftaran
          try {
            $this->db()->pdo()->exec("UPDATE mlite_antrian_loket SET type = 'Poli' WHERE type = 'Loket' AND (loket = '0' OR loket IS NULL OR loket = '') AND status = '2' AND no_rkm_medis IS NOT NULL AND no_rkm_medis != ''");
          } catch (\Throwable $e) {}

          $rows = $this->db('mlite_antrian_loket')
            ->where('type', $type)
            ->where('postdate', $date)
            ->asc('CAST(noantrian AS UNSIGNED)')
            ->toArray();

          $total = count($rows);
          $waiting = 0;
          $calling = 0;
          $done = 0;
          $skipped = 0;
          $waiting_numbers = [];
          $next_waiting = null;
          $list = [];

          $normList = [];
          foreach($rows as $r) {
            if(!empty($r['no_rkm_medis'])) {
              $normList[] = $r['no_rkm_medis'];
            }
          }
          $pasienMap = [];
          $normList = array_values(array_unique(array_filter($normList)));
          if(!empty($normList)) {
            try {
              $pasienRows = $this->db('pasien')->where('no_rkm_medis', 'IN', $normList)->toArray();
              foreach($pasienRows as $p) {
                $pasienMap[$p['no_rkm_medis']] = $p['nm_pasien'];
              }
            } catch (\Throwable $e) {
              // fallback gracefully jika query pasien bermasalah
            }
          }

          foreach($rows as $r) {
            $numInt = intval($r['noantrian']);
            $formatted = $prefix . '-' . sprintf("%03d", $numInt);
            $st = (string) $r['status'];

            if ($st === '0') {
              $status_label = 'Menunggu';
              $status_badge = 'warning';
              $waiting++;
              $waiting_numbers[] = $formatted;
              if ($next_waiting === null) {
                $next_waiting = $formatted;
              }
            } elseif ($st === '1') {
              $status_label = 'Sedang Dipanggil';
              $status_badge = 'success';
              $calling++;
            } elseif ($st === '4') {
              $status_label = 'Dilewati / Skip';
              $status_badge = 'danger';
              $skipped++;
            } else {
              $status_label = !empty($r['no_rkm_medis']) ? 'Selesai (RM)' : 'Sudah Dipanggil';
              $status_badge = 'info';
              $done++;
            }

            $nmPasien = !empty($r['no_rkm_medis']) && isset($pasienMap[$r['no_rkm_medis']]) ? $pasienMap[$r['no_rkm_medis']] : '';

            $list[] = [
              'kd' => $r['kd'],
              'noantrian' => $numInt,
              'formatted' => $formatted,
              'raw_noantrian' => $numInt,
              'loket' => !empty($r['loket']) ? intval($r['loket']) : null,
              'loket_label' => !empty($r['loket']) ? ($sebutanLoket . ' ' . $r['loket']) : '-',
              'start_time' => !empty($r['start_time']) ? substr($r['start_time'], 0, 5) : '-',
              'end_time' => (!empty($r['end_time']) && $r['end_time'] != '00:00:00') ? substr($r['end_time'], 0, 5) : '-',
              'status' => $st,
              'status_label' => $status_label,
              'status_badge' => $status_badge,
              'no_rkm_medis' => $r['no_rkm_medis'] ?? '',
              'nm_pasien' => $nmPasien
            ];
          }

          header('Content-Type: application/json');
          echo json_encode([
            'status' => 'success',
            'type' => $type,
            'prefix' => $prefix,
            'date' => $date,
            'summary' => [
              'total' => $total,
              'waiting' => $waiting,
              'calling' => $calling,
              'done' => $done,
              'skipped' => $skipped,
              'next_waiting' => $next_waiting ?: '-',
              'waiting_numbers' => $waiting_numbers
            ],
            'data' => $list
          ]);
          exit();
        break;
        // FOR DISPLAY
        case "apotek-display":
          $rows = $this->_resultDisplayAntrianApotek();
          $callNomor   = (string) ($this->settings->get('anjungan.panggil_apotek_nomor') ?: '');
          $callNoResep = (string) ($this->settings->get('anjungan.panggil_apotek_no_resep') ?: '');
          $callNoRawat = (string) ($this->settings->get('anjungan.panggil_apotek_no_rawat') ?: '');
          $callWaktu   = intval($this->settings->get('anjungan.panggil_apotek_waktu') ?: 0);
          $isCallActive = (!empty($callNomor) && (time() - $callWaktu <= 120));

          if (empty($rows)) {
            echo '<li style="padding: 30px; text-align: center; color: rgba(255,255,255,0.7); font-size: 18px;">'
               . '<i class="fa fa-info-circle fa-2x" style="display:block; margin-bottom:12px; color:#38bdf8;"></i>'
               . 'Belum ada antrian atau orderan resep obat saat ini.'
               . '</li>';
          } else {
            foreach ($rows as $row) {
              $badgeBg = '#ef4444'; // merah
              $badgeText = 'Order Masuk';
              if ($row['status_resep'] == 'Diserahkan') {
                $badgeBg = '#10b981'; // hijau
                $badgeText = 'Selesai Dilayani';
              } elseif ($row['status_resep'] == 'Disiapkan') {
                $badgeBg = '#f59e0b'; // kuning
                $badgeText = 'Sedang Disiapkan';
              }

              $isBeingCalled = false;
              if ($isCallActive) {
                if ($callNoResep !== '' && !empty($row['no_resep']) && $row['no_resep'] === $callNoResep) {
                  $isBeingCalled = true;
                } elseif ($callNoResep === '' && $callNoRawat !== '' && !empty($row['no_rawat']) && $row['no_rawat'] === $callNoRawat && $row['noantrian'] === $callNomor) {
                  $isBeingCalled = true;
                } elseif ($callNoResep === '' && $callNoRawat === '' && $row['noantrian'] === $callNomor) {
                  $isBeingCalled = true;
                }
              }

              $rowBg     = $isBeingCalled ? 'rgba(250,204,21,0.16)' : 'rgba(255,255,255,0.08)';
              $borderCol = $isBeingCalled ? '#facc15' : $badgeBg;
              $numBg     = $isBeingCalled ? '#facc15' : $badgeBg;
              $numCol    = $isBeingCalled ? '#0f172a' : '#ffffff';
              $callTag   = $isBeingCalled
                ? '<span style="background:#facc15; color:#0f172a; font-size:12px; font-weight:800; padding:3px 10px; border-radius:12px; margin-right:6px; display:inline-block;"><i class="fa fa-volume-up"></i> Dipanggil</span>'
                : '';

              $jenisBadge = ($row['jenis_resep'] == 'Racikan') 
                ? '<span style="background:rgba(236,72,153,0.3); border:1px solid #f472b6; color:#fbcfe8; padding:2px 8px; border-radius:12px; font-size:12px; font-weight:700; margin-left:8px;"><i class="fa fa-flask"></i> Racikan</span>' 
                : '<span style="background:rgba(59,130,246,0.3); border:1px solid #60a5fa; color:#bfdbfe; padding:2px 8px; border-radius:12px; font-size:12px; font-weight:700; margin-left:8px;"><i class="fa fa-medkit"></i> Non-Racik</span>';
              
              $asal = !empty($row['nm_poli']) ? $row['nm_poli'] : (!empty($row['status_layanan']) && $row['status_layanan'] == 'ranap' ? 'Rawat Inap' : 'Poliklinik');
              $jamResepHtml = (!empty($row['jam_peresepan']) && $row['jam_peresepan'] != '00:00:00')
                ? ' &bull; ' . htmlspecialchars(substr((string)$row['jam_peresepan'], 0, 5), ENT_QUOTES, 'UTF-8')
                : '';

              echo '<li class="apotek-item-row" style="padding:14px 18px; margin-bottom:10px; border-radius:10px; background:' . $rowBg . '; border-left:5px solid ' . $borderCol . '; display:flex; align-items:center; justify-content:space-between; box-shadow:0 2px 8px rgba(0,0,0,0.25);">'
                 . '<div style="display:flex; align-items:center; gap:16px;">'
                 . '  <span style="background:' . $numBg . '; color:' . $numCol . '; font-size:24px; font-weight:800; padding:6px 16px; border-radius:8px; min-width:70px; text-align:center; box-shadow:0 3px 8px rgba(0,0,0,0.3);">' . htmlspecialchars($row['noantrian'], ENT_QUOTES, 'UTF-8') . '</span>'
                 . '  <div>'
                 . '    <div style="font-size:19px; font-weight:700; color:#ffffff; letter-spacing:0.3px;">' . htmlspecialchars($row['nm_pasien'], ENT_QUOTES, 'UTF-8') . $jenisBadge . '</div>'
                 . '    <div style="font-size:13px; color:#cbd5e1; margin-top:4px;"><i class="fa fa-hospital-o"></i> ' . htmlspecialchars($asal, ENT_QUOTES, 'UTF-8') . (!empty($row['nm_dokter']) && $row['nm_dokter'] != '-' ? ' &bull; <i class="fa fa-user-md"></i> ' . htmlspecialchars($row['nm_dokter'], ENT_QUOTES, 'UTF-8') : '') . '</div>'
                 . '  </div>'
                 . '</div>'
                 . '<div style="text-align:right;">'
                 . '  <div>' . $callTag . '<span style="background:' . $badgeBg . '; color:#fff; font-size:14px; font-weight:700; padding:6px 14px; border-radius:20px; display:inline-block; letter-spacing:0.5px; box-shadow:0 2px 8px rgba(0,0,0,0.2);">' . $badgeText . '</span></div>'
                 . (!empty($row['no_resep']) && $row['no_resep'] != '-' ? '  <div style="font-size:12px; color:#94a3b8; margin-top:4px;">No. Resep: ' . htmlspecialchars($row['no_resep'], ENT_QUOTES, 'UTF-8') . $jamResepHtml . '</div>' : '')
                 . '</div>'
                 . '</li>';
            }
          }
        break;
        case "apotek-panggil-status":
          $set_nomor    = $this->settings->get('anjungan.panggil_apotek_nomor') ?: '';
          $set_nama     = $this->settings->get('anjungan.panggil_apotek_nama') ?: '';
          $set_unit     = $this->settings->get('anjungan.panggil_apotek_unit') ?: 'Apotek';
          $set_lokasi   = $this->settings->get('anjungan.panggil_apotek_lokasi') ?: '';
          $set_no_resep = $this->settings->get('anjungan.panggil_apotek_no_resep') ?: '';
          $set_no_rawat = $this->settings->get('anjungan.panggil_apotek_no_rawat') ?: '';
          $set_waktu    = intval($this->settings->get('anjungan.panggil_apotek_waktu') ?: 0);
          
          // Aktif jika baru dipanggil dalam 120 detik terakhir
          $is_active = (!empty($set_nama) && (time() - $set_waktu <= 120));
          
          header('Content-Type: application/json');
          echo json_encode([
            'status'   => $is_active,
            'has_call' => !empty($set_nama),
            'nomor'    => $set_nomor,
            'nama'     => $this->_maskNama($set_nama),
            'nama_asli' => $set_nama,
            'unit'     => $set_unit,
            'lokasi'   => $set_lokasi,
            'no_resep' => $set_no_resep,
            'no_rawat' => $set_no_rawat,
            'waktu'    => $set_waktu
          ]);
          exit();
        break;
        case "geriatri-panggil-status":
          $set_nomor  = $this->settings->get('anjungan.panggil_geriatri_nomor') ?: '';
          $set_nama   = $this->settings->get('anjungan.panggil_geriatri_nama') ?: '';
          $set_unit   = $this->settings->get('anjungan.panggil_geriatri_unit') ?: ($this->settings->get('anjungan.sebutan_loket') ?: 'Loket');
          $set_lokasi = $this->settings->get('anjungan.panggil_geriatri_lokasi') ?: '';
          $set_waktu  = intval($this->settings->get('anjungan.panggil_geriatri_waktu') ?: 0);
          
          // Aktif jika baru dipanggil dalam 120 detik terakhir
          $is_active = (!empty($set_nama) && (time() - $set_waktu <= 120));
          
          header('Content-Type: application/json');
          echo json_encode([
            'status' => $is_active,
            'nomor'  => $set_nomor,
            'nama'   => $set_nama,
            'unit'   => $set_unit,
            'lokasi' => $set_lokasi,
            'waktu'  => $set_waktu
          ]);
          exit();
        break;
        case "laboratorium-display":
          $rows = $this->_resultDisplayAntrianLaboratorium();  
          foreach ($rows as $row) {      
           
            echo '<li style="padding:10px;">'
               .  '<button type="button" class="btn btn-lg btn-warning">' . $row['no_reg'] . '</button>' . ' Nama: ' . $row['nm_pasien'] . ' <span class="pull-right">Status: <b class="label ' . $row['status_class'] . '">' . $row['status_antrian'] . '</b></span><br>'
               . '</li>'; 
          }
        break;
        case "radiologi-display":
          $rows = $this->_resultDisplayAntrianRadiologi();
          foreach ($rows as $row) {
            echo '<li style="padding:10px;">'
               .  '<button type="button" class="btn btn-lg btn-warning">' . $row['no_reg'] . '</button>' . ' Nama: ' . $row['nm_pasien'] . ' <span class="pull-right">Status: <b class="label ' . $row['status_class'] . '">' . $row['status_antrian'] . '</b></span><br>'
               . '</li>';
          }
        break;
        case "bed-display":
          $rows = $this->_resultDisplayBed();
          if (isset($_GET['format']) && $_GET['format'] == 'json') {
            header('Content-Type: application/json');
            $total_kapasitas = 0; $total_terisi = 0; $total_kosong = 0;
            foreach ($rows as $r) {
                $total_kapasitas += (int) $r['kapasitas'];
                $total_terisi    += (int) $r['terisi'];
                $total_kosong    += (int) $r['tersedia'];
            }
            $total_okupansi = $total_kapasitas > 0 ? round(($total_terisi / $total_kapasitas) * 100) : 0;
            echo json_encode([
                'status'  => 'success',
                'summary' => [
                    'total_kapasitas' => $total_kapasitas,
                    'total_terisi'    => $total_terisi,
                    'total_kosong'    => $total_kosong,
                    'total_okupansi'  => $total_okupansi,
                    'total_bangsal'   => count($rows),
                    'waktu'           => date('H:i:s'),
                    'tanggal'         => getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'))
                ],
                'beds' => $rows
            ]);
            exit();
          }
          foreach ($rows as $row) {      
            echo '<tr>'
               .  '<td width="30%">' . $row['nm_bangsal'] . '</td>'
               .  '<td width="20%">' . $row['kelas'] . '</td>'
               .  '<td>'
               .  'Jumlah Kosong : ' . $row['tersedia'] . ' | Jumlah Terisi : ' . $row['terisi']
               .  '</td>'
               . '</tr>';
          }
        break;
        case "operasi-display":
          $rows = $this->_resultDisplayJadwalOperasi();
          foreach ($rows as $row) {
            echo '<li style="padding:10px;">'
               .  'Nama: ' . $row['nm_pasien'] . '<span class="pull-right">Status: <b {if: $row.status == "Selesai"}style="color:red;"{/if}>' . $row['status'] . '</b></span><br>'
               . '[ Operator : ' . $row['namadok'] . ' ] [ Rujukan Dari : '
               . '{if: $row.kd_poli == "IGDK"}' . $row['kamar.namabangsal'] . '{elseif: $row.kd_poli == "U0027"}' . $row['kamar.namabangsal'] . '{else}' . $row['namapoli'] . '{/if} ]<br>' 
               . '</li>';
          }
        break;
      }
      return;
    }

    public function getPresensi()
    {

      $title = 'Presensi Pegawai';
      $logo  = $this->settings->get('settings.logo');
      $wallpaper  = $this->settings->get('settings.wallpaper');
      $text_color  = $this->settings->get('settings.text_color');

      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));

      $content = $this->draw('presensi.html', [
        'title' => $title,
        'notify' => $this->core->getNotify(),
        'logo' => $logo,
        'wallpaper' => $wallpaper,
        'text_color' => $text_color,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_poli'),
        'jam_jaga' => $this->db('jam_jaga')->select('jam_masuk')->select('jam_pulang')->group('jam_masuk')->toArray()
      ]);

      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

    public function getGeolocation()
    {

      $idpeg = $this->db('barcode')->where('barcode', $this->core->getUserInfo('username', null, true))->oneArray();

      if(isset($_GET['lat'], $_GET['lng'])) {
          if(!$this->db('mlite_geolocation_presensi')->where('id', $idpeg['id'])->where('tanggal', date('Y-m-d'))->oneArray()) {
              $this->db('mlite_geolocation_presensi')
                ->save([
                  'id' => $idpeg['id'],
                  'tanggal' => date('Y-m-d'),
                  'latitude' => $_GET['lat'],
                  'longitude' => $_GET['lng']
              ]);
          }
      }

      exit();
    }

    public function getUpload()
    {
      if ($photo = isset_or($_FILES['webcam']['tmp_name'], false)) {
          $img = new \Systems\Lib\Image;
          if ($img->load($photo)) {
              if ($img->getInfos('width') < $img->getInfos('height')) {
                  $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
              } else {
                  $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
              }

              if ($img->getInfos('width') > 512) {
                  $img->resize(512, 512);
              }
              $gambar = uniqid('photo').".".$img->getInfos('type');
          }

          if (isset($img) && $img->getInfos('width')) {

              $img->save(WEBAPPS_PATH."/presensi/".$gambar);

              $urlnya         = WEBAPPS_URL.'/presensi/'.$gambar;
              $barcode        = $_GET['barcode'];

              $idpeg          = $this->db('barcode')->where('barcode', $barcode)->oneArray();
              $jam_jaga       = $this->db('jam_jaga')->join('pegawai', 'pegawai.departemen = jam_jaga.dep_id')->where('pegawai.id', $idpeg['id'])->where('jam_jaga.shift', $_GET['shift'])->oneArray();
              $jadwal_pegawai = $this->db('jadwal_pegawai')->where('id', $idpeg['id'])->where('h'.date('j'), $_GET['shift'])->where('bulan', date('m'))->where('tahun', date('Y'))->oneArray();

              $set_keterlambatan  = $this->db('set_keterlambatan')->oneArray();
              $toleransi      = $set_keterlambatan['toleransi'] ?? 0;
              $terlambat1     = $set_keterlambatan['terlambat1'] ?? 0;
              $terlambat2     = $set_keterlambatan['terlambat2'] ?? 0;

              $valid = $this->db('rekap_presensi')->where('id', $idpeg['id'])->where('shift', $jam_jaga['shift'] ?? '')->like('jam_datang', '%'.date('Y-m-d').'%')->oneArray();

              if($valid){
                  echo "Anda sudah presensi untuk tanggal ".date('Y-m-d');
              //}elseif((!empty($idpeg['id']))&&(!empty($jam_jaga['shift']))&&($jadwal_pegawai)&&(!$valid)) {
              }elseif((!empty($idpeg['id']))) {
                  $cek = $this->db('temporary_presensi')->where('id', $idpeg['id'])->oneArray();

                  if(!$cek){
                      if(empty($urlnya)){
                          echo "Pilih shift dulu...!!!!";
                      }else{
                          
                          $keterlambatan = '00:00:00';
                          $status = 'Tepat Waktu';
                          $jam_masuk = $jam_jaga['jam_masuk'] ?? '00:00:00';
                          $shift_jaga = $jam_jaga['shift'] ?? '';

                          if((strtotime(date('Y-m-d H:i:s'))-strtotime(date('Y-m-d').' '.$jam_masuk))>($toleransi*60)) {
                            $status = 'Terlambat Toleransi';
                          }
                          if((strtotime(date('Y-m-d H:i:s'))-strtotime(date('Y-m-d').' '.$jam_masuk))>($terlambat1*60)) {
                            $status = 'Terlambat I';
                          }
                          if((strtotime(date('Y-m-d H:i:s'))-strtotime(date('Y-m-d').' '.$jam_masuk))>($terlambat2*60)) {
                            $status = 'Terlambat II';
                          }

                          if((strtotime(date('Y-m-d H:i:s')) - strtotime(date('Y-m-d').' '.$jam_masuk)) > ($toleransi*60)) {
                            $awal  = new \DateTime(date('Y-m-d').' '.$jam_masuk);
                            $akhir = new \DateTime();
                            $diff = $akhir->diff($awal,true); // to make the difference to be always positive.
                            $keterlambatan = $diff->format('%H:%I:%S');

                          }

                          $insert = $this->db('temporary_presensi')
                            ->save([
                              'id' => $idpeg['id'],
                              'shift' => $shift_jaga,
                              'jam_datang' => date('Y-m-d H:i:s'),
                              'jam_pulang' => NULL,
                              'status' => $status,
                              'keterlambatan' => $keterlambatan,
                              'durasi' => '',
                              'photo' => $urlnya
                            ]);

                          if($insert) {
                            echo htmlspecialchars("Presensi Masuk jam ".$jam_masuk." ".$status." ".$keterlambatan." telah disimpan", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                          }
                      }
                  }elseif($cek){

                      $status = $cek['status'];
                      $jam_pulang = $jam_jaga['jam_pulang'] ?? '00:00:00';

                      if((strtotime(date('Y-m-d H:i:s'))-strtotime(date('Y-m-d').' '.$jam_pulang))<0) {
                        $status = $cek['status'].' & PSW';
                      }

                      $awal  = new \DateTime($cek['jam_datang']);
                      $akhir = new \DateTime();
                      $diff = $akhir->diff($awal,true); // to make the difference to be always positive.
                      $durasi = $diff->format('%H:%I:%S');

                      $ubah = $this->db('temporary_presensi')
                        ->where('id', $idpeg['id'])
                        ->save([
                          'jam_pulang' => date('Y-m-d H:i:s'),
                          'status' => $status,
                          'durasi' => $durasi
                        ]);

                      if($ubah) {
                          $presensi = $this->db('temporary_presensi')->where('id', $cek['id'])->oneArray();
                          $insert = $this->db('rekap_presensi')
                            ->save([
                              'id' => $presensi['id'],
                              'shift' => $presensi['shift'],
                              'jam_datang' => $presensi['jam_datang'],
                              'jam_pulang' => $presensi['jam_pulang'],
                              'status' => $presensi['status'],
                              'keterlambatan' => $presensi['keterlambatan'],
                              'durasi' => $presensi['durasi'],
                              'keterangan' => '-',
                              'photo' => $presensi['photo']
                            ]);
                          if($insert) {
                              $this->db('temporary_presensi')->where('id', $cek['id'])->delete();
                              echo htmlspecialchars("Presensi Masuk jam ".$presensi['jam_datang']." ".$presensi['status']." ".$presensi['keterlambatan']." telah disimpan", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                          }
                      }
                  }
              }else{
                  echo "ID Pegawai atau jadwal shift tidak sesuai. Silahkan pilih berdasarkan shift departemen anda!";
              }
          }
      }
      //echo 'Upload';
      exit();
    }

    public function getDisplayBed()
    {
        $title = 'Display Ketersediaan Tempat Tidur (Bed Management)';
        $logo  = $this->settings->get('settings.logo');
        $display = $this->_resultDisplayBed();

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $total_kapasitas = 0;
        $total_terisi = 0;
        $total_kosong = 0;
        foreach ($display as $d) {
            $total_kapasitas += (int)$d['kapasitas'];
            $total_terisi    += (int)$d['terisi'];
            $total_kosong    += (int)$d['tersedia'];
        }
        $total_okupansi = $total_kapasitas > 0 ? round(($total_terisi / $total_kapasitas) * 100) : 0;

        $content = $this->draw('display.bed.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_poli') ?: 'Informasi Ketersediaan Tempat Tidur Rawat Inap Rumah Sakit Terkini.',
          'nama_instansi' => $this->settings->get('settings.nama_instansi'),
          'alamat' => $this->settings->get('settings.alamat'),
          'nomor_telepon' => $this->settings->get('settings.nomor_telepon'),
          'display' => $display,
          'total_kapasitas' => $total_kapasitas,
          'total_terisi' => $total_terisi,
          'total_kosong' => $total_kosong,
          'total_okupansi' => $total_okupansi,
          'total_bangsal' => count($display)
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function _resultDisplayBed()
    {
        $rows = [];
        try {
            $sql = "SELECT a.kd_bangsal, a.nm_bangsal, b.kelas,
                           COUNT(b.kd_kamar) AS kapasitas,
                           SUM(CASE WHEN b.status = 'ISI' THEN 1 ELSE 0 END) AS terisi,
                           SUM(CASE WHEN b.status = 'KOSONG' THEN 1 ELSE 0 END) AS tersedia
                    FROM bangsal a
                    JOIN kamar b ON a.kd_bangsal = b.kd_bangsal
                    WHERE b.statusdata = '1'
                    GROUP BY a.kd_bangsal, a.nm_bangsal, b.kelas
                    ORDER BY a.nm_bangsal ASC, b.kelas ASC";
            $query = $this->db()->pdo()->prepare($sql);
            $query->execute();
            $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('[anjungan] _resultDisplayBed DB error: ' . $e->getMessage());
        }

        $result = [];
        foreach ($rows as $row) {
            $kap = (int) $row['kapasitas'];
            $terisi = (int) $row['terisi'];
            $kosong = max(0, $kap - $terisi);
            $pct = $kap > 0 ? round(($terisi / $kap) * 100) : 0;

            $result[] = [
                'nm_bangsal' => $row['nm_bangsal'],
                'kd_bangsal' => $row['kd_bangsal'],
                'kelas'      => $row['kelas'],
                'kapasitas'  => $kap,
                'terisi'     => $terisi,
                'tersedia'   => $kosong,
                'okupansi'   => $pct,
                'kosong'     => ['jumlah' => $kosong],
                'isi'        => ['jumlah' => $terisi],
            ];
        }

        return $result;
    }

    public function getSepMandiri()
    {
        $title = 'Display SEP Mandiri';
        $logo  = $this->settings->get('settings.logo');

        $_username = '';
        $__username = 'Tamu';
        if(isset($_SESSION['mlite_user'])) {
          $_username = $this->core->getUserInfo('fullname', null, true);
          $__username = $this->core->getUserInfo('username');
        }
        $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
        $username      = !empty($_username) ? $_username : $__username;

        $content = $this->draw('sep.mandiri.html', [
          'title' => $title,
          'logo' => $logo,
          'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
          'username' => $username,
          'tanggal' => $tanggal,
          'running_text' => $this->settings->get('anjungan.text_anjungan'),
        ]);

        $assign = [
            'title' => $this->settings->get('settings.nama_instansi'),
            'desc' => $this->settings->get('settings.alamat'),
            'content' => $content
        ];

        $this->setTemplate("canvas.html");

        $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function getSepMandiriCek()
    {
      if(isset($_POST['cekrm']) && isset($_POST['no_rkm_medis']) && $_POST['no_rkm_medis'] !='') {
        $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();
        redirect(url('anjungan/sep/'.$pasien['no_peserta'].'/'.$_POST['no_rkm_medis']));
      } else {
        redirect(url('anjungan/sep'));
      }
      exit();
    }

    public function getSepMandiriNokaNorm()
    {
      $dateNow = date('Y-m-d');
      date_default_timezone_set('UTC');
      $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
      $key = $this->consid.$this->secretkey.$tStamp;

      date_default_timezone_set($this->settings->get('settings.timezone'));
      $slug = parseURL();
      $sep_response = '';
      if (count($slug) == 4 && $slug[0] == 'anjungan' && $slug[1] == 'sep') {

          $url = "Rujukan/List/Peserta/".$slug[2];

          $url = $this->api_url.''.$url;
          $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
          $json = json_decode($output, true);
          //var_dump($json);
          if($json['metaData']['code'] == 201){
            $url = "Rujukan/RS/List/Peserta/" . $slug[2];

            $url = $this->api_url . '' . $url;
            $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
            $json = json_decode($output, true);
          }
          $code = $json['metaData']['code'];
          $message = $json['metaData']['message'];
          $stringDecrypt = stringDecrypt($key, $json['response']);
          $decompress = '""';
          $biometrik = '';

          if(!empty($json)):
            if ($code != "200") {
              $sep_response = $message;
            } else {
              if(!empty($stringDecrypt)) {
                $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
                $sep_response = json_decode($decompress, true);

                $url = $this->api_url . '/SEP/FingerPrint/Peserta/' . $slug[2] . '/TglPelayanan/'.$dateNow.'';
                $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
                $json = json_decode($output, true);
                //echo json_encode(htmlspecialchars_array($json));
                $code = $json['metaData']['code'];
                $message = $json['metaData']['message'];
                $stringDecrypt = stringDecrypt($key, $json['response']);
                $decompress = '""';
                if (!empty($stringDecrypt)) {
                  $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
                }
                if ($json != null) {
                  $biometrik = json_decode($decompress, true)['status'];
                }                

              } else {
                $sep_response = "Sambungan ke server BPJS sedang ada gangguan. Silahkan ulangi lagi dengan menekan tombol REFRESH";
              }
            }
          else:
            $sep_response = "Sambungan ke server BPJS sedang ada gangguan. Silahkan ulangi lagi dengan menekan tombol REFRESH";
          endif;

      }

      $title = 'Display SEP Mandiri';
      $logo  = $this->settings->get('settings.logo');

      $_username = '';
      $__username = 'Tamu';
      if(isset($_SESSION['mlite_user'])) {
        $_username = $this->core->getUserInfo('fullname', null, true);
        $__username = $this->core->getUserInfo('username');
      }
      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $__username;

      $content = $this->draw('sep.mandiri.noka.norm.html', [
        'title' => $title,
        'logo' => $logo,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'username' => $username,
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_anjungan'),
        'no_rkm_medis' => $slug[3],
        'sep_response' => $sep_response, 
        'biometrik' => $biometrik
      ]);

      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

    public function getSepMandiriBikin()
    {
      date_default_timezone_set('UTC');
      $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
      $key = $this->consid.$this->secretkey.$tStamp;

      date_default_timezone_set($this->settings->get('settings.timezone'));
      $slug = parseURL();

      $title = 'Display SEP Mandiri';
      $logo  = $this->settings->get('settings.logo');
      $kode_ppk  = $this->settings->get('settings.ppk_bpjs');
      $nama_ppk  = $this->settings->get('settings.nama_instansi');

      $_username = '';
      $__username = 'Tamu';
      if(isset($_SESSION['mlite_user'])) {
        $_username = $this->core->getUserInfo('fullname', null, true);
        $__username = $this->core->getUserInfo('username');
      }
      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $__username;

      $date = date('Y-m-d');

      $url = 'Rujukan/'.$slug[3];
      $url = $this->api_url.''.$url;
      $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
      $json = json_decode($output, true);

      if($json['metaData']['code'] == 201){
        $url = 'Rujukan/RS/' . $slug[3];

        $url = $this->api_url . '' . $url;
        $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $json = json_decode($output, true);
      }

      //var_dump($json);
      $code = $json['metaData']['code'];
      $message = $json['metaData']['message'];
      $stringDecrypt = stringDecrypt($key, $json['response']);
      $decompress = '""';
      //$rujukan = [];
      if ($code == "200") {
          $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
          $rujukan = json_decode($decompress, true);
      }

      if(!$this->db('reg_periksa')->where('no_rkm_medis', $slug[4])->where('tgl_registrasi', $date)->oneArray()) {
        $tentukan_hari=date('D',strtotime(date('Y-m-d')));
        $day = array(
          'Sun' => 'AKHAD',
          'Mon' => 'SENIN',
          'Tue' => 'SELASA',
          'Wed' => 'RABU',
          'Thu' => 'KAMIS',
          'Fri' => 'JUMAT',
          'Sat' => 'SABTU'
        );
        $hari=$day[$tentukan_hari];

        $maping_poli_bpjs = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $slug[5])->oneArray();
        $jadwal = $this->db('jadwal')->where('hari_kerja', $hari)->where('kd_poli', $maping_poli_bpjs['kd_poli_rs'])->oneArray();
        $poliklinik = $this->db('poliklinik')->where('kd_poli', $jadwal['kd_poli'])->oneArray();

        $pasien = $this->db('pasien')->where('no_rkm_medis', $slug['4'])->oneArray();

        $birthDate = new \DateTime($pasien['tgl_lahir']);
      	$today = new \DateTime("today");
      	$umur_daftar = "0";
        $status_umur = 'Hr';
        if ($birthDate < $today) {
        	$y = $today->diff($birthDate)->y;
        	$m = $today->diff($birthDate)->m;
        	$d = $today->diff($birthDate)->d;
          $umur_daftar = $d;
          $status_umur = "Hr";
          if($y !='0'){
            $umur_daftar = $y;
            $status_umur = "Th";
          }
          if($y =='0' && $m !='0'){
            $umur_daftar = $m;
            $status_umur = "Bl";
          }
        }

        $insert = $this->db('reg_periksa')
          ->save([
            'no_reg' => $this->core->setNoReg($jadwal['kd_dokter'], $jadwal['kd_poli']),
            'no_rawat' => $this->core->setNoRawat(date('Y-m-d')),
            'tgl_registrasi' => date('Y-m-d'),
            'jam_reg' => date('H:i:s'),
            'kd_dokter' => $jadwal['kd_dokter'],
            'no_rkm_medis' => $slug['4'],
            'kd_poli' => $jadwal['kd_poli'],
            'p_jawab' => $this->core->getPasienInfo('namakeluarga', $slug['4']),
            'almt_pj' => $this->core->getPasienInfo('alamatpj', $slug['4']),
            'hubunganpj' => $this->core->getPasienInfo('keluarga', $slug['4']),
            'biaya_reg' => $poliklinik['registrasi'],
            'stts' => 'Belum',
            'stts_daftar' => 'Baru',
            'status_lanjut' => 'Ralan',
            'kd_pj' => 'BPJ',
            'umurdaftar' => $umur_daftar,
            'sttsumur' => $status_umur,
            'status_bayar' => 'Belum Bayar',
            'status_poli' => 'Baru'
          ]);

      }

      $reg_periksa = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->where('reg_periksa.tgl_registrasi', $date)
        ->where('reg_periksa.no_rkm_medis', $slug[4])
        ->oneArray();

      $no_surat_kontrol_bpjs = "";
      $dpjp = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $reg_periksa['kd_dokter'])->oneArray();
      //$skdp_bpjs = $this->db('skdp_bpjs')->where('no_rkm_medis', $slug[4])->where('tanggal_datang', $date)->oneArray();
      $surat_kontrol_bpjs = $this->db('bridging_surat_kontrol_bpjs')
        ->select('no_surat')
        ->join('bridging_sep', 'bridging_sep.no_sep=bridging_surat_kontrol_bpjs.no_sep')
        ->where('bridging_sep.nomr', $slug[4])
        ->where('tgl_rencana', $date)
        ->oneArray();

      if(!$surat_kontrol_bpjs){
        $cari_rujukan = $this->db('bridging_sep')->where('no_rujukan',$slug[3])->where('kdpolitujuan',$rujukan['rujukan']['poliRujukan']['kode'])->asc('tglsep')->oneArray();
        if($cari_rujukan){
          $skdp_bpjs = $this->createKontrol($slug[3],$rujukan['rujukan']['poliRujukan']['kode'],$dpjp['kd_dokter_bpjs']);
          $no_surat_kontrol_bpjs = $skdp_bpjs;
        }
      }else{
        $no_surat_kontrol_bpjs = $surat_kontrol_bpjs['no_surat'];
      }

      $content = $this->draw('sep.mandiri.bikin.html', [
        'title' => $title,
        'logo' => $logo,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'username' => $username,
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_anjungan'),
        'kode_ppk' => $kode_ppk,
        'nama_ppk' => $nama_ppk,
        'reg_periksa' => $reg_periksa,
        'skdp_bpjs' => $no_surat_kontrol_bpjs,
        'rujukan' => $rujukan,
        'dpjp' => $dpjp
      ]);

      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);
    }

    public function postSaveSEP()
    {
        date_default_timezone_set('UTC');
        $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
        $key = $this->consid.$this->secretkey.$tStamp;

        $_POST['kdppkpelayanan'] = $this->settings->get('settings.ppk_bpjs');
        $_POST['nmppkpelayanan'] = $this->settings->get('settings.nama_instansi');
        $_POST['sep_user']	= 'SEP Mandiri';
        $jenisKunjungan = '1';
        $nomorreferensi = $_POST['norujukan'];
        if(isset($_POST['tujuanKunj']) == '2') {
          $nomorreferensi = $_POST['noskdp'];
          $jenisKunjungan = '3';
        }
        $referensi = $this->db('mlite_antrian_referensi')->where('nomor_referensi', $nomorreferensi)->oneArray();
        if($this->settings->get('jkn_mobile.kirimantrian') == 'ya' && !$this->db('mlite_antrian_referensi_taskid')->where('tanggal_periksa', date('Y-m-d'))->where('nomor_referensi', $referensi['kodebooking'])->where('taskid', 3)->oneArray()) {
          $tentukan_hari=date('D',strtotime(date('Y-m-d')));
          $day = array(
            'Sun' => 'AKHAD',
            'Mon' => 'SENIN',
            'Tue' => 'SELASA',
            'Wed' => 'RABU',
            'Thu' => 'KAMIS',
            'Fri' => 'JUMAT',
            'Sat' => 'SABTU'
          );
          $hari=$day[$tentukan_hari];

          $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['nomr'])->oneArray();
          $reg_periksa = $this->db('reg_periksa')->where('tgl_registrasi', date('Y-m-d'))->where('no_rkm_medis', $_POST['nomr'])->oneArray();
          $maping_dokter_dpjpvclaim = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $reg_periksa['kd_dokter'])->oneArray();
          $maping_poli_bpjs = $this->db('maping_poli_bpjs')->where('kd_poli_rs', $reg_periksa['kd_poli'])->oneArray();
          $jadwaldokter = $this->db('jadwal')->where('kd_dokter', $reg_periksa['kd_dokter'])->where('kd_poli', $reg_periksa['kd_poli'])->where('hari_kerja', $hari)->oneArray();

          $no_urut_reg = max(1, intval(preg_replace('/\D/', '', substr((string)$reg_periksa['no_reg'], 0, 3))));
          $estApm = KuotaDokterService::hitungEstimasiDokter(
            $this->db()->pdo(),
            (string)($reg_periksa['kd_dokter'] ?? ''),
            (string)($reg_periksa['kd_poli'] ?? ''),
            (string)($reg_periksa['tgl_registrasi'] ?? date('Y-m-d')),
            (string)($jadwaldokter['jam_mulai'] ?? '08:00:00'),
            (string)($jadwaldokter['jam_selesai'] ?? ''),
            (int)($jadwaldokter['kuota'] ?? 0),
            $no_urut_reg,
            false
          );
          $cek_kuota['jam_mulai'] = $estApm['jam_est'];

          $kodebooking = $this->settings->get('settings.ppk_bpjs').''.convertNorawat($reg_periksa['no_rawat']).''.$maping_poli_bpjs['kd_poli_bpjs'].''.$reg_periksa['no_reg'];

          // Cegah duplikasi antrean di BPJS jika pasien sudah terdaftar (mis. Mobile JKN)
          $existingApmAnt = KuotaDokterService::findExistingActiveBookingForAntreanAdd(
            $this->db()->pdo(),
            date('Y-m-d'),
            (string)$reg_periksa['no_rkm_medis'],
            (string)($pasien['no_peserta'] ?? ''),
            (string)($maping_poli_bpjs['kd_poli_bpjs'] ?? '')
          );
          if ($existingApmAnt !== null) {
            if (($existingApmAnt['source'] ?? '') === 'bpjs' && !empty($existingApmAnt['kodebooking'])) {
              try {
                $this->db('mlite_antrian_referensi')->save([
                  'tanggal_periksa' => date('Y-m-d'),
                  'no_rkm_medis' => $reg_periksa['no_rkm_medis'],
                  'nomor_kartu' => $pasien['no_peserta'],
                  'nomor_referensi' => !empty($existingApmAnt['nomor_referensi']) ? $existingApmAnt['nomor_referensi'] : ($_POST['norujukan'] ?? ''),
                  'kodebooking' => $existingApmAnt['kodebooking'],
                  'jenis_kunjungan' => !empty($existingApmAnt['jenis_kunjungan']) ? $existingApmAnt['jenis_kunjungan'] : '1',
                  'status_kirim' => 'Sudah',
                  'keterangan' => 'Sinkron antrean aktif BPJS (' . ($existingApmAnt['sumberdata'] ?? 'Mobile JKN') . ')'
                ]);
              } catch (\Throwable $eApmSync) {
              }
            }
          } else {
          $tlp = substr($pasien['no_tlp'], 0, 13);
          
          $data = [
              'kodebooking' => $kodebooking,
              'jenispasien' => 'JKN',
              'nomorkartu' => $pasien['no_peserta'],
              'nik' => $pasien['no_ktp'],
              'nohp' => $tlp, 
              'kodepoli' => $maping_poli_bpjs['kd_poli_bpjs'],
              'namapoli' => $maping_poli_bpjs['nm_poli_bpjs'],
              'pasienbaru' => '0',
              'norm' => $_POST['nomr'],
              'tanggalperiksa' => date('Y-m-d'),
              'kodedokter' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'],
              'namadokter' => $maping_dokter_dpjpvclaim['nm_dokter_bpjs'],
              'jampraktek' => substr($jadwaldokter['jam_mulai'],0,5).'-'.substr($jadwaldokter['jam_selesai'],0,5),
              'jeniskunjungan' => $jenisKunjungan,
              'nomorreferensi' => $nomorreferensi,
              'nomorantrean' => $maping_poli_bpjs['kd_poli_bpjs'].'-'.$reg_periksa['no_reg'],
              'angkaantrean' => $reg_periksa['no_reg'],
              'estimasidilayani' => strtotime($reg_periksa['tgl_registrasi'].' '.$cek_kuota['jam_mulai']) * 1000,
              'sisakuotajkn' => $jadwaldokter['kuota']-ltrim($reg_periksa['no_reg'],'0'),
              'kuotajkn' => intval($jadwaldokter['kuota']),
              'sisakuotanonjkn' => $jadwaldokter['kuota']-ltrim($reg_periksa['no_reg'],'0'),
              'kuotanonjkn' => intval($jadwaldokter['kuota']),
              'keterangan' => 'Peserta harap 30 menit lebih awal guna pencatatan administrasi.'
          ];
          // echo 'Request:<br>';
          // echo "<pre>".print_r($data,true)."</pre>";
          $data = json_encode($data);
          $url = $this->bpjsurl.'antrean/add';
          $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, NULL);
          $data = json_decode($output, true);
          if($data['metadata']['code'] == 200 || $data['metadata']['code'] == 208) {
            $this->db('mlite_antrian_referensi')->save([
                'tanggal_periksa' => date('Y-m-d'),
                'no_rkm_medis' => $reg_periksa['no_rkm_medis'],
                'nomor_kartu' => $pasien['no_peserta'],
                'nomor_referensi' => $nomorreferensi,
                'kodebooking' => $kodebooking,
                'jenis_kunjungan' => $jenisKunjungan,
                'status_kirim' => 'Sudah',
                'keterangan' => $data['metadata']['code'].': '.$data['metadata']['message']
            ]);
            KuotaDokterService::logPendaftaran($this->db()->pdo(), [
                'tanggal_periksa' => date('Y-m-d'),
                'no_rawat'        => $reg_periksa['no_rawat'],
                'no_rkm_medis'    => $reg_periksa['no_rkm_medis'],
                'kodebooking'     => $kodebooking,
                'kd_poli'         => $reg_periksa['kd_poli'],
                'kd_dokter'       => $reg_periksa['kd_dokter'],
                'sumber'          => 'SEP Mandiri (APM)',
                'username'        => 'anjungan',
                'nama_user'       => 'Anjungan Mandiri (APM)',
            ]);
          } else if ($data == null) {
            $this->db('mlite_antrian_referensi')->save([
              'tanggal_periksa' => date('Y-m-d'),
              'no_rkm_medis' => $reg_periksa['no_rkm_medis'],
              'nomor_kartu' => $pasien['no_peserta'],
              'nomor_referensi' => $nomorreferensi,
              'kodebooking' => $kodebooking,
              'jenis_kunjungan' => $jenisKunjungan,
              'status_kirim' => 'Sudah',
              'keterangan' => $data['metadata']['code'].' null : null '.$data['metadata']['message']
            ]);
          }
          }
        }

        // Normalisasi parameter sesuai Spesifikasi Resmi BPJS Kesehatan VClaim v2.0
        $tujuanKunj = trim((string)($_POST['tujuanKunj'] ?? '0'));
        if ($tujuanKunj === '') {
            $tujuanKunj = '0';
        }

        $flagProcedure = trim((string)($_POST['flagProcedure'] ?? ''));
        $kdPenunjang = trim((string)($_POST['kdPenunjang'] ?? ''));
        $assesmentPel = trim((string)($_POST['assesmentPel'] ?? ''));

        if ($tujuanKunj === '0') {
            $flagProcedure = '';
            $kdPenunjang = '';
            $assesmentPel = '';
        } elseif ($tujuanKunj === '1') {
            if ($flagProcedure !== '0' && $flagProcedure !== '1') {
                $flagProcedure = '0';
            }
            $assesmentPel = '';
        } elseif ($tujuanKunj === '2') {
            $flagProcedure = '';
            $kdPenunjang = '';
            if (!in_array($assesmentPel, ['1', '2', '3', '4', '5'], true)) {
                $assesmentPel = '5';
            }
        } else {
            $tujuanKunj = '0';
            $flagProcedure = '';
            $kdPenunjang = '';
            $assesmentPel = '';
        }

        $_POST['tujuanKunj'] = $tujuanKunj;
        $_POST['flagProcedure'] = $flagProcedure;
        $_POST['kdPenunjang'] = $kdPenunjang;
        $_POST['assesmentPel'] = $assesmentPel;

        $data = [
            'request' => [
               't_sep' => [
                  'noKartu' => $_POST['no_kartu'],
                  'tglSep' => $_POST['tglsep'],
                  'ppkPelayanan' => $_POST['kdppkpelayanan'],
                  'jnsPelayanan' => $_POST['jnspelayanan'],
                  'klsRawat' => [
                      'klsRawatHak' => $_POST['klsrawat'],
                      'klsRawatNaik' => '',
                      'pembiayaan' => '',
                      'penanggungJawab' => ''
                  ],
                  'noMR' => $_POST['nomr'],
                  'rujukan' => [
                     'asalRujukan' => $_POST['asal_rujukan'],
                     'tglRujukan' => $_POST['tglrujukan'],
                     'noRujukan' => $_POST['norujukan'],
                     'ppkRujukan' => $_POST['kdppkrujukan']
                  ],
                  'catatan' => $_POST['catatan'],
                  'diagAwal' => $_POST['diagawal'],
                  'poli' => [
                     'tujuan' => $_POST['kdpolitujuan'],
                     'eksekutif' => $_POST['eksekutif']
                  ],
                  'cob' => [
                     'cob' => $_POST['cob']
                  ],
                  'katarak' => [
                     'katarak' => $_POST['katarak']
                  ],
                  'jaminan' => [
                     'lakaLantas' => $_POST['lakalantas'],
                     'noLP' => '',
                     'penjamin' => [
                         'tglKejadian' => $_POST['tglkkl'],
                         'keterangan' => $_POST['keterangankkl'],
                         'suplesi' => [
                             'suplesi' => $_POST['suplesi'],
                             'noSepSuplesi' => $_POST['no_sep_suplesi'],
                             'lokasiLaka' => [
                                 'kdPropinsi' => $_POST['kdprop'],
                                 'kdKabupaten' => $_POST['kdkab'],
                                 'kdKecamatan' => $_POST['kdkec']
                             ]
                         ]
                     ]
                  ],
                  'tujuanKunj' => $_POST['tujuanKunj'],
                  'flagProcedure' => $_POST['flagProcedure'],
                  'kdPenunjang' => $_POST['kdPenunjang'],
                  'assesmentPel' => $_POST['assesmentPel'],
                  'skdp' => [
                     'noSurat' => $_POST['noskdp'],
                     'kodeDPJP' => $_POST['kddpjp']
                  ],
                  'dpjpLayan' => $_POST['kddpjp'],
                  'noTelp' => $_POST['notelep'],
                  'user' => $_POST['sep_user']
               ]
            ]
        ];

        $data = json_encode($data);

        //echo $data;
        $url = $this->api_url.'SEP/2.0/insert';
        $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $data = json_decode($output, true);

        if($data == NULL) {

          echo 'Koneksi ke server BPJS terputus. Silahkan ulangi beberapa saat lagi!';

        } else if($data['metaData']['code'] == 200){

          $code = $data['metaData']['code'];
          $message = $data['metaData']['message'];

          $stringDecrypt = stringDecrypt($key, $data['response']);
          $decompress = '""';
          if(!empty($stringDecrypt)) {
            $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
          }

          $data = '{
            "metaData": {
              "code": "'.$code.'",
              "message": "'.$message.'"
            },
            "response": '.$decompress.'}';

          $data = json_decode($data, true);

          $_POST['sep_no_sep'] = $data['response']['sep']['noSep'];

          $simpan_sep = $this->db('bridging_sep')->save([
            'no_sep' => $_POST['sep_no_sep'],
            'no_rawat' => $_POST['no_rawat'],
            'tglsep' => $_POST['tglsep'],
            'tglrujukan' => $_POST['tglrujukan'],
            'no_rujukan' => $_POST['norujukan'],
            'kdppkrujukan' => $_POST['kdppkrujukan'],
            'nmppkrujukan' => $_POST['nmppkrujukan'],
            'kdppkpelayanan' => $_POST['kdppkpelayanan'],
            'nmppkpelayanan' => $_POST['nmppkpelayanan'],
            'jnspelayanan' => $_POST['jnspelayanan'],
            'catatan' => $_POST['catatan'],
            'diagawal' => $_POST['diagawal'],
            'nmdiagnosaawal' => $_POST['nmdiagnosaawal'],
            'kdpolitujuan' => $_POST['kdpolitujuan'],
            'nmpolitujuan' => $_POST['nmpolitujuan'],
            'klsrawat' => $_POST['klsrawat'],
            'klsnaik' => '',
            'pembiayaan' => '',
            'pjnaikkelas' => '',
            'lakalantas' => $_POST['lakalantas'],
            'user' => $_POST['sep_user'],
            'nomr' => $_POST['nomr'],
            'nama_pasien' => $_POST['nama_pasien'],
            'tanggal_lahir' => $_POST['tanggal_lahir'],
            'peserta' => $_POST['peserta'],
            'jkel' => $_POST['jenis_kelamin'],
            'no_kartu' => $_POST['no_kartu'],
            'tglpulang' => $_POST['tglpulang'],
            'asal_rujukan' => $_POST['asal_rujukan'],
            'eksekutif' => $_POST['eksekutif'],
            'cob' => $_POST['cob'],
            'notelep' => $_POST['notelep'],
            'katarak' => $_POST['katarak'],
            'tglkkl' => $_POST['tglkkl'],
            'keterangankkl' => $_POST['keterangankkl'],
            'suplesi' => $_POST['suplesi'],
            'no_sep_suplesi' => $_POST['no_sep_suplesi'],
            'kdprop' => $_POST['kdprop'],
            'nmprop' => $_POST['nmprop'],
            'kdkab' => $_POST['kdkab'],
            'nmkab' => $_POST['nmkab'],
            'kdkec' => $_POST['kdkec'],
            'nmkec' => $_POST['nmkec'],
            'noskdp' => $_POST['noskdp'],
            'kddpjp' => $_POST['kddpjp'],
            'nmdpdjp' => $_POST['nmdpdjp'],
            'tujuankunjungan' => $_POST['tujuanKunj'],
            'flagprosedur' => $_POST['flagProcedure'],
            'penunjang' => $_POST['kdPenunjang'],
            'asesmenpelayanan' => $_POST['assesmentPel'],
            'kddpjplayanan' => $_POST['kddpjp'],
            'nmdpjplayanan' => $_POST['nmdpdjp']
          ]);

          if($simpan_sep) {
            if($_POST['prolanis_prb'] !=='') {
              $simpan_prb = $this->db('bpjs_prb')->save([
                'no_sep' => $_POST['sep_no_sep'],
                'prb' => $_POST['prolanis_prb']
              ]);
            }
            echo htmlspecialchars($_POST['sep_no_sep']);
          } else {
            $simpan_sep = $this->db('bridging_sep_internal')->save([
              'no_sep' => $_POST['sep_no_sep'],
              'no_rawat' => $_POST['no_rawat'],
              'tglsep' => $_POST['tglsep'],
              'tglrujukan' => $_POST['tglrujukan'],
              'no_rujukan' => $_POST['norujukan'],
              'kdppkrujukan' => $_POST['kdppkrujukan'],
              'nmppkrujukan' => $_POST['nmppkrujukan'],
              'kdppkpelayanan' => $_POST['kdppkpelayanan'],
              'nmppkpelayanan' => $_POST['nmppkpelayanan'],
              'jnspelayanan' => $_POST['jnspelayanan'],
              'catatan' => $_POST['catatan'],
              'diagawal' => $_POST['diagawal'],
              'nmdiagnosaawal' => $_POST['nmdiagnosaawal'],
              'kdpolitujuan' => $_POST['kdpolitujuan'],
              'nmpolitujuan' => $_POST['nmpolitujuan'],
              'klsrawat' => $_POST['klsrawat'],
              'klsnaik' => $_POST['klsnaik'],
              'pembiayaan' => $_POST['pembiayaan'],
              'pjnaikkelas' => $_POST['pjnaikkelas'],
              'lakalantas' => $_POST['lakalantas'],
              'user' => $_POST['sep_user'],
              'nomr' => $_POST['nomr'],
              'nama_pasien' => $_POST['nama_pasien'],
              'tanggal_lahir' => $_POST['tanggal_lahir'],
              'peserta' => $_POST['peserta'],
              'jkel' => $_POST['jenis_kelamin'],
              'no_kartu' => $_POST['no_kartu'],
              'tglpulang' => $_POST['tglpulang'],
              'asal_rujukan' => $_POST['asal_rujukan'],
              'eksekutif' => $_POST['eksekutif'],
              'cob' => $_POST['cob'],
              'notelep' => $_POST['notelep'],
              'katarak' => $_POST['katarak'],
              'tglkkl' => $_POST['tglkkl'],
              'keterangankkl' => $_POST['keterangankkl'],
              'suplesi' => $_POST['suplesi'],
              'no_sep_suplesi' => $_POST['no_sep_suplesi'],
              'kdprop' => $_POST['kdprop'],
              'nmprop' => $_POST['nmprop'],
              'kdkab' => $_POST['kdkab'],
              'nmkab' => $_POST['nmkab'],
              'kdkec' => $_POST['kdkec'],
              'nmkec' => $_POST['nmkec'],
              'noskdp' => $_POST['noskdp'],
              'kddpjp' => $_POST['kddpjp'],
              'nmdpdjp' => $_POST['nmdpdjp'],
              'tujuankunjungan' => $_POST['tujuanKunj'],
              'flagprosedur' => $_POST['flagProcedure'],
              'penunjang' => $_POST['kdPenunjang'],
              'asesmenpelayanan' => $_POST['assesmentPel'],
              'kddpjplayanan' => $_POST['kddpjppelayanan'],
              'nmdpjplayanan' => $_POST['nmdpjppelayanan']
            ]);
          }

        } else {

          echo htmlspecialchars($data['metaData']['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        }
        exit();

    }

    public function getCetakSEP()
    {
        $slug = parseURL();
        $no_sep = $slug[3];
        $settings = $this->settings('settings');
        $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
        $data_sep = $this->db('bridging_sep')->where('no_sep', $no_sep)->oneArray();
        if(!$data_sep) {
          $data_sep = $this->db('bridging_sep_internal')->where('no_sep', $no_sep)->oneArray();
        }
        $batas_rujukan = strtotime('+87 days', strtotime($data_sep['tglrujukan']));

        $qr=QRCode::getMinimumQRCode($data_sep['no_sep'],QR_ERROR_CORRECT_LEVEL_L);
        //$qr=QRCode::getMinimumQRCode('Petugas: '.$this->core->getUserInfo('fullname', null, true).'; Lokasi: '.UPLOADS.'/invoices/'.$result['kd_billing'].'.pdf',QR_ERROR_CORRECT_LEVEL_L);
        $im=$qr->createImage(4,4);
        imagepng($im,BASE_DIR.'/tmp/qrcode.png');
        imagedestroy($im);

        $image = "/tmp/qrcode.png";

        $data_sep['qrCode'] = url($image);
        $data_sep['batas_rujukan'] = date('Y-m-d', $batas_rujukan);
        $potensi_prb = $this->db('bpjs_prb')->where('no_sep', $no_sep)->oneArray();
        $data_sep['potensi_prb'] = $potensi_prb['prb'];

        echo $this->draw('cetak.sep.html', ['data_sep' => $data_sep]);
        $this->db('mutasi_berkas')->save([
          'no_rawat' => $data_sep['no_rawat'],
          'status' => 'Sudah Dikirim',
          'dikirim' => date('Y-m-d H:i:s'),
          'diterima' => '0000-00-00 00:00:00',
          'kembali' => '0000-00-00 00:00:00',
          'tidakada' => '0000-00-00 00:00:00',
          'ranap' => '0000-00-00 00:00:00'
        ]);
        exit();
    }

    public function createKontrol($rujukan,$poli,$dokter)
    {
      $date = date('Y-m-d');
      $cari_rujukan = $this->db('bridging_sep')->where('no_rujukan',$rujukan)->where('kdpolitujuan',$poli)->asc('tglsep')->oneArray();
      $dpjp = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $dokter)->oneArray();
      $nmPoli = $this->db('maping_poli_bpjs')->where('kd_poli_bpjs', $poli)->oneArray();

      $cekKuota = KuotaDokterService::cek($this->db()->pdo(), [
        'kd_dokter'      => $dpjp['kd_dokter'] ?? '',
        'kd_poli'        => $nmPoli['kd_poli_rs'] ?? '',
        'kd_dokter_bpjs' => $dokter,
        'kd_poli_bpjs'   => $poli,
        'tanggal'        => $date,
        'no_sep'         => $cari_rujukan['no_sep'] ?? '',
        'per_dokter'     => true,
      ]);
      if (!empty($cekKuota['dibatasi']) && empty($cekKuota['boleh'])) {
        return '';
      }

      $origTz = date_default_timezone_get();
      date_default_timezone_set('UTC');
      $tStamp = strval(time() - strtotime('1970-01-01 00:00:00'));
      $key = $this->consid.$this->secretkey.$tStamp;
      $_POST['kdppkpelayanan'] = $this->settings->get('settings.ppk_bpjs');
      $_POST['nmppkpelayanan'] = $this->settings->get('settings.nama_instansi');
      $_POST['sep_user']  = 'SEP Mandiri';

      $data = [
        'request' => [
            'noSEP' => $cari_rujukan['no_sep'],
            'kodeDokter' => $dokter,
            'poliKontrol' => $poli,
            'tglRencanaKontrol' => $date,
            'user' => $_POST['sep_user']
        ]
      ];

      $data = json_encode($data);
      // echo $data;
      $url = $this->api_url . 'RencanaKontrol/insert';
      $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, $tStamp);
      date_default_timezone_set($origTz);
      $data = json_decode($output, true);

      //$noKontrol = $data['metaData']['message'];
      $noKontrol = '';
      if ($data == NULL) {

        echo 'Koneksi ke server BPJS terputus. Silahkan ulangi beberapa saat lagi!';
      } else if ($data['metaData']['code'] == 200) {
        $stringDecrypt = stringDecrypt($key, $data['response']);
        $decompress = '""';
        //$rujukan = [];
        $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
        $rujukan = json_decode($decompress, true);
        //var_dump($rujukan);
        $noKontrol = $rujukan['noSuratKontrol'];

        $simpanKontrol = $this->db('bridging_surat_kontrol_bpjs')->save([
          'no_sep' => $cari_rujukan['no_sep'],
          'tgl_surat' => $cari_rujukan['tglsep'],
          'no_surat' => $noKontrol,
          'tgl_rencana' => $date,
          'kd_dokter_bpjs' => $dokter,
          'nm_dokter_bpjs' => $dpjp['nm_dokter_bpjs'],
          'kd_poli_bpjs' => $poli,
          'nm_poli_bpjs' => $nmPoli['nm_poli_bpjs']
        ]);
        if($simpanKontrol){
          $noKontrol = $noKontrol;
        }
      }
      return $noKontrol;
      //exit();
    }

    public function getDisplayCheckin($referensi)
    {
      $title = 'Display Antrian Poliklinik';
      $logo  = $this->settings->get('settings.logo');

      $_username = '';
      $__username = 'Tamu';
      if(isset($_SESSION['mlite_user'])) {
        $_username = $this->core->getUserInfo('fullname', null, true);
        $__username = $this->core->getUserInfo('username');
      }
      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $__username;

      //echo 'Checkin';
      $referensi = $this->db('mlite_antrian_referensi')->where('kodebooking', $referensi)->oneArray();
      $pasien = $this->db('pasien')->where('no_peserta', $referensi['nomor_kartu'])->oneArray();
      $no_peserta = $referensi['nomor_kartu'];
      $no_rkm_medis = $pasien['no_rkm_medis'];
      $tgl_periksa = $referensi['tanggal_periksa'];
      $booking_registrasi = $this->db('booking_registrasi')->where('tanggal_periksa', date('Y-m-d'))->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      $reg_periksa = $this->db('reg_periksa')->where('tgl_registrasi', date('Y-m-d'))->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      if($booking_registrasi['status'] == 'Terdaftar') {
        $this->notify('failure', 'Anda sudah terdaftar!. Halaman akan beralih dalam 3 detik.');
        $redirect = url().'/anjungan/sep';
      } elseif($booking_registrasi['tanggal_periksa'] != date('Y-m-d')) {
        $this->notify('failure', 'Anda tidak bisa checkin hari ini. Booking anda terdaftar untuk tanggal '.$tgl_periksa.'.  Halaman akan beralih dalam 3 detik.');
        $redirect = url().'/anjungan/sep';
      } else {
        if(!$this->db('mlite_antrian_referensi_taskid')->where('tanggal_periksa', date('Y-m-d'))->where('nomor_referensi', $referensi['kodebooking'])->where('taskid', 3)->oneArray()) {
          date_default_timezone_set($this->settings->get('settings.timezone'));
          $waktu = date('Y-m-d H:i:s');
          $data = [
              'kodebooking' => $referensi['kodebooking'],
              'taskid' => 3,
              'waktu' => strtotime($waktu) * 1000
          ];
          $data = json_encode($data);
          // echo 'Request:<br>';
          // echo $data;

          // echo '<br>';
          $url = $this->bpjsurl.'antrean/updatewaktu';
          $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, NULL);
          $json = json_decode($output, true);
          // echo 'Response:<br>';
          // echo json_encode(htmlspecialchars_array($json));
          if(isset($json['metadata']['code']) == 200){
            $this->db('mlite_antrian_referensi_taskid')
            ->save([
              'tanggal_periksa' => date('Y-m-d'),
              'nomor_referensi' => $referensi['kodebooking'],
              'taskid' => 3,
              'waktu' => strtotime($waktu) * 1000,
              'status' => 'Sudah',
              'keterangan' => htmlspecialchars($json['metadata']['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            ]);
          }
        }
        // Insert ke tabel reg_periksa //
        $cek_stts_daftar = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->count();
        $_POST['stts_daftar'] = 'Baru';
        if($cek_stts_daftar > 0) {
          $_POST['stts_daftar'] = 'Lama';
        }

        $biaya_reg = $this->db('poliklinik')->where('kd_poli', $booking_registrasi['kd_poli'])->oneArray();
        $_POST['biaya_reg'] = $biaya_reg['registrasi'];
        if($_POST['stts_daftar'] == 'Lama') {
          $_POST['biaya_reg'] = $biaya_reg['registrasilama'];
        }

        $cek_status_poli = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->where('kd_poli', $booking_registrasi['kd_poli'])->count();
        $_POST['status_poli'] = 'Baru';
        if($cek_status_poli > 0) {
          $_POST['status_poli'] = 'Lama';
        }

        // set umur
        $date = new \DateTime($this->core->getPasienInfo('tgl_lahir', $no_rkm_medis));
        $today = new \DateTime(date('Y-m-d'));
        $y = $today->diff($date)->y;
        $m = $today->diff($date)->m;
        $d = $today->diff($date)->d;

        $umur="0";
        $sttsumur="Th";
        if($y>0){
            $umur=$y;
            $sttsumur="Th";
        }else if($y==0){
            if($m>0){
                $umur=$m;
                $sttsumur="Bl";
            }else if($m==0){
                $umur=$d;
                $sttsumur="Hr";
            }
        }

        if($booking_registrasi['status'] == 'Belum') {
          $insert = $this->db('reg_periksa')
            ->save([
              'no_reg' => $booking_registrasi['no_reg'],
              'no_rawat' => $this->core->setNoRawat(date('Y-m-d')),
              'tgl_registrasi' => date('Y-m-d'),
              'jam_reg' => date('H:i:s'),
              'kd_dokter' => $booking_registrasi['kd_dokter'],
              'no_rkm_medis' => $no_rkm_medis,
              'kd_poli' => $booking_registrasi['kd_poli'],
              'p_jawab' => $this->core->getPasienInfo('namakeluarga', $no_rkm_medis),
              'almt_pj' => $this->core->getPasienInfo('alamatpj', $no_rkm_medis),
              'hubunganpj' => $this->core->getPasienInfo('keluarga', $no_rkm_medis),
              'biaya_reg' => $_POST['biaya_reg'],
              'stts' => 'Belum',
              'stts_daftar' => $_POST['stts_daftar'],
              'status_lanjut' => 'Ralan',
              'kd_pj' => $booking_registrasi['kd_pj'],
              'umurdaftar' => $umur,
              'sttsumur' => $sttsumur,
              'status_bayar' => 'Belum Bayar',
              'status_poli' => $_POST['status_poli']
            ]);

            if ($insert) {
                $this->db('booking_registrasi')->where('no_rkm_medis', $no_rkm_medis)->where('tanggal_periksa', date('Y-m-d'))->update('status', 'Terdaftar');
                $this->notify('success', 'Anda berhasil checkin untuk pelayanan hari ini. Halaman akan beralih dalam 3 detik untuk proses pencetakan SEP.');
                $redirect = url().'/anjungan/sep/'.$no_peserta.'/'.$no_rkm_medis;
            } else {
                $this->notify('failure', 'Checkin gagal');
                $redirect = url().'/anjungan/sep';
            }
        }
      }

      $content = $this->draw('checkin.html', [
        'title' => $title,
        'notify' => $this->core->getNotify(),
        'logo' => $logo,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'username' => $username,
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_poli'),
        'redirect' => $redirect
      ]);

      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function getDaftarBPJS($nik)
    {
      $title = 'Display Antrian Poliklinik';
      $logo  = $this->settings->get('settings.logo');

      $_username = '';
      $__username = 'Tamu';
      if(isset($_SESSION['mlite_user'])) {
        $_username = $this->core->getUserInfo('fullname', null, true);
        $__username = $this->core->getUserInfo('username');
      }
      $tanggal       = getDayIndonesia(date('Y-m-d')).', '.dateIndonesia(date('Y-m-d'));
      $username      = !empty($_username) ? $_username : $__username;

      $nik = trim((string)$nik);
      $pasien = ($nik !== '') ? $this->db('pasien')->where('no_ktp', $nik)->oneArray() : null;
      $no_peserta = $pasien['no_peserta'] ?? '';
      $no_rkm_medis = $pasien['no_rkm_medis'] ?? '';
      if($pasien) {
        $this->notify('failure', 'Anda sudah terdaftar sebagai pasien. Halaman akan beralih dalam 3 detik.');
        $redirect = url().'/anjungan/sep/'.$no_peserta.'/'.$no_rkm_medis;
      } else if(!preg_match('/^[0-9]{16}$/', $nik)) {
        $this->notify('failure', 'Format NIK tidak valid (harus 16 digit angka). Halaman akan beralih dalam 3 detik.');
        $redirect = url().'/anjungan/sep';
      } else if(!$pasien) {
        date_default_timezone_set('UTC');
        $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
        $key = $this->consid . $this->secretkey . $tStamp;
        $tglPelayananSEP = date('Y-m-d');

        $url = $this->api_url . 'Peserta/nik/' . $nik . '/tglSEP/' . $tglPelayananSEP;
        $output = BpjsService::get($url, NULL, $this->consid, $this->secretkey, $this->user_key, $tStamp);
        $json = json_decode($output, true);
        //echo json_encode(htmlspecialchars_array($json));
        $code = $json['metaData']['code'] ?? null;
        $message = $json['metaData']['message'] ?? '';
        $stringDecrypt = !empty($json['response']) ? stringDecrypt($key, $json['response']) : '';
        $decompress = '""';
        if (!empty($stringDecrypt)) {
          $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
        }

        $data = null;
        if (is_array($json) && (string)$code === '200' && $decompress !== '""') {
          $decodedResponse = json_decode($decompress, true);
          if (is_array($decodedResponse)) {
            $data = [
              'metaData' => [
                'code' => $code,
                'message' => $message
              ],
              'response' => $decodedResponse
            ];
          }
        }

        $peserta = $data['response']['peserta'] ?? null;
        $nm_pasien = trim((string)($peserta['nama'] ?? ''));
        $nikPeserta = trim((string)($peserta['nik'] ?? ''));
        $noKartu = trim((string)($peserta['noKartu'] ?? ''));
        $sex = trim((string)($peserta['sex'] ?? ''));
        $tglLahir = trim((string)($peserta['tglLahir'] ?? ''));
        $alamatPeserta = trim((string)($peserta['alamat'] ?? '')) ?: '-';
        $telpPeserta = trim((string)($peserta['noTelepon'] ?? '')) ?: '-';
        $golDarahPeserta = trim((string)($peserta['golDarah'] ?? '')) ?: '-';

        if ($nm_pasien !== '' && $nikPeserta !== '' && $noKartu !== '' && $tglLahir !== '') {
          // Cek ulang berdasarkan no_peserta untuk menghindari RM ganda
          $existingByNoka = $this->db('pasien')->where('no_peserta', $noKartu)->oneArray();
          if ($existingByNoka) {
            $this->notify('failure', 'Anda sudah terdaftar sebagai pasien. Halaman akan beralih dalam 3 detik.');
            $redirect = url().'/anjungan/sep/'.$noKartu.'/'.$existingByNoka['no_rkm_medis'];
          } else {
            $no_rkm_medis = $this->core->setNoRM();
            $umurPasien = $this->hitungUmur($tglLahir);

            $simpanPasien = $this->db('pasien')->save([
              'no_rkm_medis' => $no_rkm_medis,
              'nm_pasien' => $nm_pasien,
              'no_ktp' => $nikPeserta,
              'jk' => $sex,
              'tmp_lahir' => '-',
              'tgl_lahir' => $tglLahir,
              'nm_ibu' => '-',
              'alamat' => $alamatPeserta,
              'gol_darah' => $golDarahPeserta,
              'pekerjaan' => '-',
              'stts_nikah' => '-',
              'agama' => '-',
              'tgl_daftar' => date('Y-m-d'),
              'no_tlp' => $telpPeserta,
              'umur' => $umurPasien,
              'pnd' => '-',
              'keluarga' => 'SAUDARA',
              'namakeluarga' => '',
              'kd_pj' => 'BPJ',
              'no_peserta' => $noKartu,
              'kd_kel' => '1',
              'kd_kec' => '1',
              'kd_kab' => '1',
              'pekerjaanpj' => '',
              'alamatpj' => $alamatPeserta,
              'kelurahanpj' => '-',
              'kecamatanpj' => '-',
              'kabupatenpj' => '-',
              'perusahaan_pasien' => '-',
              'suku_bangsa' => '1',
              'bahasa_pasien' => '1',
              'cacat_fisik' => '1',
              'email' => '',
              'nip' => '',
              'kd_prop' => '1',
              'propinsipj' => '-'
            ]);
            if ($simpanPasien) {
              $stmtSetRm = $this->db()->pdo()->prepare("UPDATE set_no_rkm_medis SET no_rkm_medis = ?");
              $stmtSetRm->execute([(string)$no_rkm_medis]);
              $this->notify('success', 'Pendaftaran periksa sukses. Halaman akan beralih dalam 3 detik.');
              $redirect = url().'/anjungan/sep/'.$noKartu.'/'.$no_rkm_medis;
            } else {
              $this->notify('failure', 'Pendaftaran periksa gagal disimpan. Silahkan coba lagi. Halaman akan beralih dalam 3 detik.');
              $redirect = url().'/anjungan/sep';
            }
          }
        } else {
          $this->notify('failure', 'Pendaftaran periksa gagal. Data peserta BPJS tidak ditemukan. Halaman akan beralih dalam 3 detik.');
          $redirect = url().'/anjungan/sep';
        }
      } else {
        $this->notify('failure', 'Ada kegagalan sistem. Halaman akan beralih dalam 3 detik.');
        $redirect = url().'/anjungan/sep';
      }

      $content = $this->draw('daftar.html', [
        'title' => $title,
        'notify' => $this->core->getNotify(),
        'logo' => $logo,
        'powered' => 'Powered by <a href="https://mlite.id/">mLITE</a>',
        'username' => $username,
        'tanggal' => $tanggal,
        'running_text' => $this->settings->get('anjungan.text_poli'),
        'redirect' => $redirect
      ]);

      $assign = [
          'title' => $this->settings->get('settings.nama_instansi'),
          'desc' => $this->settings->get('settings.alamat'),
          'content' => $content
      ];

      $this->setTemplate("canvas.html");

      $this->tpl->set('page', ['title' => $assign['title'], 'desc' => $assign['desc'], 'content' => $assign['content']]);

    }

    public function hitungUmur($tanggal_lahir)
    {
      $birthDate = new \DateTime($tanggal_lahir);
      $today = new \DateTime("today");
      $umur = "0 Th 0 Bl 0 Hr";
      if ($birthDate < $today) {
        $y = $today->diff($birthDate)->y;
        $m = $today->diff($birthDate)->m;
        $d = $today->diff($birthDate)->d;
        $umur =  $y." Th ".$m." Bl ".$d." Hr";
      }
      return $umur;
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/anjungan/js/antrian.js');
        exit();
    }

}
