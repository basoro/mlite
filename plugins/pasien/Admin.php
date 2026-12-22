<?php
namespace Plugins\Pasien;

use Systems\AdminModule;

class Admin extends AdminModule
{
  private $_uploads = WEBAPPS_PATH . '/berkasrawat/pages/upload';
  protected $assign = [];

  // Tabel yang mereferensi no_rkm_medis dan ikut dipindah saat penggabungan No. RM
  private const GABUNG_NRM_TABLES = [
    'reg_periksa',
    'skdp_bpjs',
    'booking_periksa_diterima',
    'mlite_antrian_loket',
    'mlite_antrian_referensi',
    'mlite_bridging_pcare',
    'mlite_duitku',
    'mlite_notifications',
    'mlite_odontogram',
    'mlite_ohis',
    'mlite_pendaftaran_oral_diagnostic',
    'mlite_pengaduan',
    'mlite_pengaduan_detail',
    'mlite_surat_rujukan',
    'mlite_surat_sakit',
    'mlite_surat_sehat',
    'mlite_triase_igd',
    'mlite_vedika',
    'mlite_veronisa',
    'booking_registrasi',
    'personal_pasien',
  ];

  // Field data pasien tujuan yang boleh diisi dari data pasien sumber jika masih kosong
  private const GABUNG_NRM_FILL_FIELDS = [
    'no_ktp',
    'no_tlp',
    'alamat',
    'email',
    'no_peserta',
    'tmp_lahir',
    'tgl_lahir',
    'nm_ibu',
    'namakeluarga',
    'pekerjaanpj',
    'alamatpj',
    'kelurahanpj',
    'kecamatanpj',
    'kabupatenpj',
    'propinsipj',
  ];

  public function navigation()
  {
    return [
      'Kelola' => 'manage',
      'Data Pasien' => 'data',
    ];
  }

  public function getManage()
  {
    $sub_modules = [
      ['name' => 'Data Pasien', 'url' => url([ADMIN, 'pasien', 'data']), 'icon' => 'users', 'desc' => 'Daftar dan pencarian data pasien'],
      ['name' => 'Pengaturan', 'url' => url([ADMIN, 'pasien', 'settings']), 'icon' => 'cogs', 'desc' => 'Pengaturan nomor rekam medis'],
    ];
    return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
  }

  public function getData()
  {
    $this->core->addJS(url(MODULES . '/dashboard/js/admin/webcam.js?v={$mlite.version}'));
    $this->_addHeaderFiles();

    if (isset($_POST['cari']))
      $_GET['s'] = $_POST['cari'];
    if (isset($_POST['halaman']))
      $_GET['page'] = $_POST['halaman'];

    $result = $this->apiList();

    if (isset($result['status']) && $result['status'] == 'error') {
      $pasien = [];
      $meta = [
        'page' => 1,
        'per_page' => 10,
        'total' => 0
      ];
    } else {
      $pasien = $result['data'];
      $meta = $result['meta'];
    }

    $halaman = $meta['page'];
    $jumlah_data = $meta['total'];
    $offset = $meta['per_page'];
    $jml_halaman = ceil($jumlah_data / $offset);

    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();

    return $this->draw('manage.html', [
      'pasien' => $pasien,
      'halaman' => $halaman,
      'jumlah_data' => $jumlah_data,
      'jml_halaman' => $jml_halaman,
      'cek_vclaim' => htmlspecialchars_array($cek_vclaim),
      'cek_pcare' => $cek_pcare,
      'offset' => $offset,
      'admin_mode' => htmlspecialchars_array($this->settings->get('settings.admin_mode')),
      'mlite_crud_permissions' => htmlspecialchars_array($this->core->loadCrudPermissions('pasien')),
      'token' => htmlspecialchars_array($_SESSION['token'])
    ]);
  }

  public function anyForm()
  {
    $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();
    $usernamePcare = '';
    if ($cek_pcare) {
      $usernamePcare = $this->settings('pcare', 'usernamePcare');
    }
    $penjab = $this->db('penjab')->where('status', '1')->toArray();
    $stts_nikah = array('BELUM MENIKAH', 'MENIKAH', 'JANDA', 'DUDHA', 'JOMBLO');
    $agama = array('ISLAM', 'KRISTEN', 'PROTESTAN', 'HINDU', 'BUDHA', 'KONGHUCU', 'KEPERCAYAAN');
    $pnd = array('TS', 'TK', 'SD', 'SMP', 'SMA', 'SLTA/SEDERAJAT', 'D1', 'D2', 'D3', 'D4', 'S1', 'S2', 'S3', '-');
    $keluarga = array('AYAH', 'IBU', 'ISTRI', 'SUAMI', 'SAUDARA', 'ANAK');
    $propinsi = $this->db('propinsi')->asc('kd_prop')->toArray();
    $isSqlite = defined('DBDRIVER') && DBDRIVER == 'sqlite';
    $__filterKabByKdProp = function($kd_p) use ($isSqlite) {
      $kd_p = (string)$kd_p;
      if ($isSqlite) {
        return $this->db()->pdo()->query("SELECT kd_kab, nm_kab FROM kabupaten WHERE SUBSTR(CAST(kd_kab AS TEXT), 1, " . strlen($kd_p) . ") = " . $this->db()->pdo()->quote($kd_p) . " ORDER BY CAST(kd_kab AS INTEGER)")->fetchAll(\PDO::FETCH_ASSOC);
      } else {
        return $this->db()->pdo()->query("SELECT kd_kab, nm_kab FROM kabupaten WHERE LEFT(CAST(kd_kab AS CHAR), " . strlen($kd_p) . ") = " . $this->db()->pdo()->quote($kd_p) . " ORDER BY CAST(kd_kab AS UNSIGNED)")->fetchAll(\PDO::FETCH_ASSOC);
      }
    };
    $__filterKecByKdKab = function($kd_k) use ($isSqlite) {
      $kd_k = (string)$kd_k;
      if ($isSqlite) {
        return $this->db()->pdo()->query("SELECT kd_kec, nm_kec FROM kecamatan WHERE SUBSTR(CAST(kd_kec AS TEXT), 1, " . strlen($kd_k) . ") = " . $this->db()->pdo()->quote($kd_k) . " ORDER BY CAST(kd_kec AS INTEGER)")->fetchAll(\PDO::FETCH_ASSOC);
      } else {
        return $this->db()->pdo()->query("SELECT kd_kec, nm_kec FROM kecamatan WHERE LEFT(CAST(kd_kec AS CHAR), " . strlen($kd_k) . ") = " . $this->db()->pdo()->quote($kd_k) . " ORDER BY CAST(kd_kec AS UNSIGNED)")->fetchAll(\PDO::FETCH_ASSOC);
      }
    };
    $__filterKelByKdKec = function($kd_k) use ($isSqlite) {
      $kd_k = (string)$kd_k;
      if ($isSqlite) {
        return $this->db()->pdo()->query("SELECT kd_kel, nm_kel FROM kelurahan WHERE SUBSTR(CAST(kd_kel AS TEXT), 1, " . strlen($kd_k) . ") = " . $this->db()->pdo()->quote($kd_k) . " ORDER BY kd_kel")->fetchAll(\PDO::FETCH_ASSOC);
      } else {
        return $this->db()->pdo()->query("SELECT kd_kel, nm_kel FROM kelurahan WHERE LEFT(CAST(kd_kel AS CHAR), " . strlen($kd_k) . ") = " . $this->db()->pdo()->quote($kd_k) . " ORDER BY kd_kel")->fetchAll(\PDO::FETCH_ASSOC);
      }
    };
    if (isset($_POST['no_rkm_medis'])) {
      $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();
      $pasien['propinsi'] = $this->db('propinsi')->where('kd_prop', $pasien['kd_prop'])->oneArray();
      $pasien['kabupaten'] = $this->db('kabupaten')->where('kd_kab', $pasien['kd_kab'])->oneArray();
      $pasien['kecamatan'] = $this->db('kecamatan')->where('kd_kec', $pasien['kd_kec'])->oneArray();
      $pasien['kelurahan'] = $this->db('kelurahan')->where('kd_kel', $pasien['kd_kel'])->oneArray();
      $kabupaten = $__filterKabByKdProp($pasien['kd_prop']);
      $kecamatan = $__filterKecByKdKab($pasien['kd_kab']);
      $kelurahan = $__filterKelByKdKec($pasien['kd_kec']);
      echo $this->draw('form.html', [
        'pasien' => htmlspecialchars_array($pasien),
        'penjab' => htmlspecialchars_array($penjab),
        'stts_nikah' => htmlspecialchars_array($stts_nikah),
        'agama' => htmlspecialchars_array($agama),
        'pnd' => htmlspecialchars_array($pnd),
        'keluarga' => htmlspecialchars_array($keluarga),
        'propinsi' => htmlspecialchars_array($propinsi),
        'kabupaten' => htmlspecialchars_array($kabupaten),
        'kecamatan' => htmlspecialchars_array($kecamatan),
        'kelurahan' => htmlspecialchars_array($kelurahan),
        'no_rkm_medis_baru' => htmlspecialchars($this->core->setNoRM(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'waapitoken' => htmlspecialchars($this->settings->get('wagateway.token'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'waapiphonenumber' => htmlspecialchars($this->settings->get('wagateway.phonenumber'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'admin_mode' => htmlspecialchars($this->settings->get('settings.admin_mode'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'urlUploadPhoto' => url([ADMIN, 'pasien', 'uploadphoto', htmlspecialchars($_POST['no_rkm_medis'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]),
        'cek_pcare' => htmlspecialchars_array($cek_pcare ?: []),
        'usernamePcare' => htmlspecialchars($usernamePcare, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'mlite_crud_permissions' => htmlspecialchars_array($this->core->loadCrudPermissions('pasien'))
      ]);
    } else {
      $pasien = [
        'no_rkm_medis' => '',
        'nm_pasien' => '',
        'no_ktp' => '',
        'jk' => '',
        'tmp_lahir' => '',
        'tgl_lahir' => '',
        'nm_ibu' => '-',
        'alamat' => '',
        'gol_darah' => '-',
        'pekerjaan' => '-',
        'stts_nikah' => '',
        'agama' => 'ISLAM',
        'tgl_daftar' => date('Y-m-d'),
        'no_tlp' => '',
        'umur' => '',
        'pnd' => '-',
        'keluarga' => '',
        'namakeluarga' => '-',
        'kd_pj' => '',
        'no_peserta' => '',
        'kd_kel' => '',
        'kd_kec' => '',
        'kd_kab' => '',
        'pekerjaanpj' => '',
        'alamatpj' => '',
        'kelurahanpj' => '',
        'kecamatanpj' => '',
        'kabupatenpj' => '',
        'perusahaan_pasien' => '',
        'suku_bangsa' => '',
        'bahasa_pasien' => '',
        'cacat_fisik' => '',
        'email' => '-',
        'nip' => '',
        'kd_prop' => '',
        'propinsipj' => '',
        'propinsi' => ['nm_prop' => '-'],
        'kabupaten' => ['nm_kab' => '-'],
        'kecamatan' => ['nm_kec' => '-'],
        'kelurahan' => ['nm_kel' => '-']
      ];
      $kabupaten = [];
      $kecamatan = [];
      $kelurahan = [];
      echo $this->draw('form.html', [
        'pasien' => $pasien,
        'penjab' => $penjab,
        'stts_nikah' => $stts_nikah,
        'agama' => $agama,
        'pnd' => $pnd,
        'keluarga' => $keluarga,
        'propinsi' => $propinsi,
        'kabupaten' => $kabupaten,
        'kecamatan' => $kecamatan,
        'kelurahan' => $kelurahan,
        'no_rkm_medis_baru' => $this->core->setNoRM(),
        'waapitoken' => $this->settings->get('wagateway.token'),
        'waapiphonenumber' => $this->settings->get('wagateway.phonenumber'),
        'admin_mode' => $this->settings->get('settings.admin_mode'),
        'urlUploadPhoto' => '',
        'cek_pcare' => $cek_pcare,
        'usernamePcare' => $usernamePcare,
        'mlite_crud_permissions' => $this->core->loadCrudPermissions('pasien')
      ]);
    }
    exit();
  }

  public function postMaxid()
  {
    echo $this->core->setNoRM();
    exit();
  }

  private function _isSafeUrl($url) {
      $parsed = parse_url($url);
      if (!$parsed || !isset($parsed['scheme'])) {
          return false;
      }
      $scheme = strtolower($parsed['scheme']);
      if ($scheme !== 'https' && $scheme !== 'http') {
          return false;
      }
      $host = $parsed['host'] ?? '';
      if ($host === '' || $host === 'localhost' || $host === '127.0.0.1') {
          return $scheme === 'http' || $scheme === 'https';
      }
      if ($scheme === 'https') {
          return true;
      }
      $ips = gethostbynamel($host);
      if (!$ips) {
          return false;
      }
      foreach ($ips as $ip) {
          if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
              return true;
          }
      }
      return false;
  }

  public function postKirimwa()
  {
      header('Content-Type: application/json; charset=utf-8');

      $waapitoken = (string)$this->settings->get('wagateway.token');
      $waapiphonenumber = (string)$this->settings->get('wagateway.phonenumber');
      $waapiserver = (string)$this->settings->get('wagateway.server');

      if ($waapitoken === '' || $waapiphonenumber === '' || $waapiserver === '') {
          echo json_encode([
              'status' => false,
              'msg' => 'Pengaturan WhatsApp Gateway belum lengkap (token/nomor/server). Silakan atur terlebih dahulu di Pengaturan WA Gateway.'
          ]);
          exit();
      }

      $number = trim((string)($_POST['number'] ?? ''));
      $message = (string)($_POST['message'] ?? '');

      if ($number === '') {
          echo json_encode(['status' => false, 'msg' => 'Nomor WhatsApp tujuan tidak boleh kosong.']);
          exit();
      }
      if (trim($message) === '') {
          echo json_encode(['status' => false, 'msg' => 'Isi pesan tidak boleh kosong.']);
          exit();
      }

      $url = rtrim($waapiserver, '/') . '/wagateway/kirimpesan';

      if (!$this->_isSafeUrl($url)) {
          echo json_encode([
              'status' => false,
              'msg' => 'URL WA Gateway tidak valid atau tidak aman ('.$url.').'
          ]);
          exit();
      }

      $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? 'https');

      try {
          $curlHandle = curl_init();
          curl_setopt($curlHandle, CURLOPT_URL, $url);
          if ($scheme === 'https') {
              curl_setopt($curlHandle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
              curl_setopt($curlHandle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
              curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
          } else {
              curl_setopt($curlHandle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
              curl_setopt($curlHandle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
              curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, false);
          }
          curl_setopt($curlHandle, CURLOPT_FOLLOWLOCATION, false);
          curl_setopt($curlHandle, CURLOPT_POSTFIELDS, http_build_query([
              'type' => 'text',
              'sender' => $waapiphonenumber,
              'number' => $number,
              'message' => $message,
              'api_key' => $waapitoken
          ]));
          curl_setopt($curlHandle, CURLOPT_HEADER, 0);
          curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, 1);
          curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);
          curl_setopt($curlHandle, CURLOPT_POST, 1);

          $response = curl_exec($curlHandle);
          $httpCode = curl_getinfo($curlHandle, CURLINFO_HTTP_CODE);
          $curlError = curl_error($curlHandle);
          curl_close($curlHandle);

          if ($response === false || $response === '') {
              echo json_encode([
                  'status' => false,
                  'msg' => 'Gagal terhubung ke WA Gateway. ' . ($curlError ? 'Curl error: ' . $curlError : 'Respons kosong.')
              ]);
              exit();
          }

          $decoded = json_decode($response, true);
          if (!is_array($decoded)) {
              $preview = mb_substr($response, 0, 200);
              echo json_encode([
                  'status' => false,
                  'msg' => 'Respons WA Gateway tidak valid (bukan JSON). HTTP ' . $httpCode . '. Preview: ' . $preview
              ]);
              exit();
          }

          $status = $decoded['status'] ?? false;
          $isSuccess = ($status === true || $status === 'true' || $status === 1 || $status === '1');
          $pesan = (string)($decoded['msg'] ?? $decoded['message'] ?? ($isSuccess ? 'Pesan berhasil dikirim.' : 'Pesan gagal dikirim.'));

          echo json_encode([
              'status' => $isSuccess,
              'msg' => $pesan,
              'raw' => $decoded
          ]);
      } catch (\Throwable $e) {
          echo json_encode([
              'status' => false,
              'msg' => 'Kesalahan sistem saat mengirim WA: ' . $e->getMessage()
          ]);
      }
      exit();
  }

  public function postSave()
  {
    $mlite_crud_permissions = $this->core->loadCrudPermissions('pasien');
    $_POST['tgl_daftar'] = date('Y-m-d', strtotime($_POST['tgl_daftar']));
    $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();
    $cek_prop = $this->db('propinsi')->where('kd_prop', $_POST['kd_prop'])->oneArray();
    if (!$cek_prop) {
      $this->db('propinsi')->save(['kd_prop' => $_POST['kd_prop'], 'nm_prop' => $_POST['nm_prop']]);
    }
    $cek_kab = $this->db('kabupaten')->where('kd_kab', $_POST['kd_kab'])->oneArray();
    if (!$cek_kab) {
      $this->db('kabupaten')->save(['kd_kab' => $_POST['kd_kab'], 'nm_kab' => $_POST['nm_kab']]);
    }
    $cek_kec = $this->db('kecamatan')->where('kd_kec', $_POST['kd_kec'])->oneArray();
    if (!$cek_kec) {
      $this->db('kecamatan')->save(['kd_kec' => $_POST['kd_kec'], 'nm_kec' => $_POST['nm_kec']]);
    }
    $cek_kel = $this->db('kelurahan')->where('nm_kel', $_POST['nm_kel'])->oneArray();
    if (!$cek_kel) {
      $result = $this->db('kelurahan')->select('kd_kel')->desc('kd_kel')->limit(1)->oneArray();
      $_POST['kd_kel'] = $result['kd_kel'] + 1;
      $this->db('kelurahan')->save(['kd_kel' => $_POST['kd_kel'], 'nm_kel' => $_POST['nm_kel']]);
    }

    $manual = $_POST['manual'];
    unset($_POST['manual']);

    if (!$pasien) {
      if ($mlite_crud_permissions['can_create'] == 'false') {
        echo json_encode(['status' => 'error', 'msg' => 'Anda tidak memiliki hak akses untuk menambah data!']);
        exit();
      }

      $maxRetries = 5;
      $retryCount = 0;
      $success = false;
      $lastError = '';

      while ($retryCount < $maxRetries && !$success) {
        $this->db()->pdo()->beginTransaction();
        try {
          if ($manual == '0') {
            $_POST['no_rkm_medis'] = $this->core->setNoRM();
          }

          $_POST['tmp_lahir'] = '-';
          $_POST['umur'] = $this->hitungUmur($_POST['tgl_lahir']);
          $_POST['pekerjaanpj'] = '-';
          $_POST['alamatpj'] = $_POST['alamat'];
          $_POST['kelurahanpj'] = $_POST['nm_kel'];
          $_POST['kecamatanpj'] = $_POST['nm_kec'];
          $_POST['kabupatenpj'] = $_POST['nm_kab'];
          $_POST['perusahaan_pasien'] = '-';
          $_POST['suku_bangsa'] = '1';
          $_POST['bahasa_pasien'] = '1';
          $_POST['cacat_fisik'] = '1';
          $_POST['nip'] = '-';
          $_POST['propinsipj'] = $_POST['nm_prop'];

          $tempPost = $_POST;
          unset($tempPost['nm_prop']);
          unset($tempPost['nm_kab']);
          unset($tempPost['nm_kec']);
          unset($tempPost['nm_kel']);

          $query = $this->db('pasien')->save($tempPost);

          if ($query) {
            if ($manual == '0') {
              $this->db()->pdo()->prepare("UPDATE set_no_rkm_medis SET no_rkm_medis=?")->execute([$_POST['no_rkm_medis']]);
            }
            $this->db()->pdo()->commit();
            $success = true;
          } else {
            $this->db()->pdo()->rollBack();
            $lastError = 'Gagal menyimpan data pasien.';
            break; // Bukan error duplikat, keluar dari loop
          }
        } catch (\Exception $e) {
          $this->db()->pdo()->rollBack();
          if ($e->getCode() == '23000' && $manual == '0') {
            $retryCount++;
            usleep(100000); // Tunggu 100ms sebelum mencoba lagi
            continue;
          }
          $lastError = $e->getMessage();
          break;
        }
      }

      if ($success) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($lastError ?: 'Terjadi kesalahan sistem.', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

    } else {
      if ($mlite_crud_permissions['can_update'] == 'false') {
        echo json_encode(['status' => 'error', 'msg' => 'Anda tidak memiliki hak akses untuk mengubah data!']);
        exit();
      }
      unset($_POST['nm_prop']);
      unset($_POST['nm_kab']);
      unset($_POST['nm_kec']);
      unset($_POST['nm_kel']);
      $_POST['umur'] = $this->hitungUmur($_POST['tgl_lahir']);
      $query = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->update($_POST);

      if ($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

    }

    exit();
  }

  public function getUploadPhoto()
  {
    $no_rkm_medis = parseURL()[2];
    $this->core->addJS(url(MODULES . '/dashboard/js/admin/webcam.js?v={$mlite.version}'));
    return $this->draw('uploadphoto.html', ['no_rkm_medis' => $no_rkm_medis]);
  }

  public function postSavePhoto($no_rkm_medis = null)
  {

    /*if($_FILES['file']['name'] != ''){
        $test = explode('.', $_FILES['file']['name']);
        $extension = end($test);
        $name = $_POST['no_rkm_medis'].'.'.$extension;

        $location = UPLOADS.'/'.$name;
        move_uploaded_file($_FILES['file']['tmp_name'], $location);

        echo '<img src="'.url().'/uploads/'.$name.'" height="100" width="100" />';
    }*/

    if ($no_rkm_medis != null) {
      $_POST['no_rkm_medis'] = $no_rkm_medis;
    }

    $personal_pasien = $this->db('personal_pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();

    if (($photo = isset_or($_FILES['file']['tmp_name'], false)) || !$_POST['no_rkm_medis']) {
      $img = new \Systems\Lib\Image;
      if ($img->load($photo)) {
        if ($img->getInfos('width') < $img->getInfos('height')) {
          $img->crop(0, 0, (int)$img->getInfos('width'), (int)$img->getInfos('width'));
        } else {
          $img->crop(0, 0, (int)$img->getInfos('height'), (int)$img->getInfos('height'));
        }

        if ($img->getInfos('width') > 512) {
          $img->resize(512, 512);
        }

        $gambar = "pages/upload/" . uniqid('photo') . "." . $img->getInfos('type');
        //$gambar = "pages/upload/".$_POST['no_rkm_medis'].".".$img->getInfos('type');
      }

    }

    //if (($photo = isset_or($_FILES['webcam']['tmp_name'], false)) || !$_POST['no_rkm_medis']) {
    if ($photo = isset_or($_FILES['webcam']['tmp_name'], false)) {
      $img = new \Systems\Lib\Image;
      if ($img->load($photo)) {
        if ($img->getInfos('width') < $img->getInfos('height')) {
          $img->crop(0, 0, (int)$img->getInfos('width'), (int)$img->getInfos('width'));
        } else {
          $img->crop(0, 0, (int)$img->getInfos('height'), (int)$img->getInfos('height'));
        }

        if ($img->getInfos('width') > 512) {
          $img->resize(512, 512);
        }

        $gambar = "pages/upload/" . uniqid('photo') . "." . $img->getInfos('type');
        //$gambar = "pages/upload/".$_POST['no_rkm_medis'].".".$img->getInfos('type');
      }

    }

    if ($personal_pasien == 0) {
      $this->db()->pdo()->prepare("INSERT INTO `personal_pasien` (`no_rkm_medis`, `gambar`, `password`) VALUES (?, ?, AES_ENCRYPT(?,'windi'))")->execute([$_POST['no_rkm_medis'], $gambar, $_POST['no_rkm_medis']]);
    } else {
      $this->db('personal_pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->update(['gambar' => $gambar]);
    }

    if (isset($img) && $img->getInfos('width')) {
      if ($personal_pasien) {
        unlink(WEBAPPS_PATH . "/photopasien/" . $personal_pasien['gambar']);
      }

      $img->save(WEBAPPS_PATH . "/photopasien/" . $gambar);

      echo '<img src="' . WEBAPPS_URL . '/photopasien/' . $gambar . '" height="100" width="100" />';

    }

    exit();

  }

  public function postHapus()
  {
    $mlite_crud_permissions = $this->core->loadCrudPermissions('pasien');
    if ($mlite_crud_permissions['can_delete'] == 'false') {
      echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki hak akses untuk menghapus data!']);
      exit();
    }

    try {
      $query = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->delete();
      if ($query) {
        echo json_encode(['status' => 'success', 'message' => 'Data berhasil dihapus']);
      } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data']);
      }
    } catch (\Throwable $e) {
      echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit();
  }

  private function gabungNrmTableExists(string $table): bool
  {
    static $cache = [];
    if (array_key_exists($table, $cache)) {
      return $cache[$table];
    }
    $isSqlite = defined('DBDRIVER') && DBDRIVER == 'sqlite';
    $pdo = $this->db()->pdo();
    if ($isSqlite) {
      $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
    } else {
      $stmt = $pdo->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
    }
    $stmt->execute([$table]);
    return $cache[$table] = (bool) $stmt->fetchColumn();
  }

  private function gabungNrmCount(string $table, string $noRm): int
  {
    $pdo = $this->db()->pdo();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE no_rkm_medis = ?");
    $stmt->execute([$noRm]);
    return (int) $stmt->fetchColumn();
  }

  public function getGabungnrminfo()
  {
    $mlite_crud_permissions = $this->core->loadCrudPermissions('pasien');
    if ($mlite_crud_permissions['can_update'] == 'false' || $mlite_crud_permissions['can_delete'] == 'false') {
      echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki hak akses untuk menggabungkan data pasien!']);
      exit();
    }

    header('Content-Type: application/json');
    $sumber = trim((string) ($_GET['no_rkm_medis'] ?? ''));
    $tujuan = trim((string) ($_GET['no_rkm_medis_tujuan'] ?? ''));

    // Pakai layanan gabung RM terpusat (soft archive, semua tabel berkolom no_rkm_medis).
    $pdoMerge = $this->db()->pdo();
    $cmp = \Systems\Lib\PasienMergeService::compareTwo($pdoMerge, $sumber, $tujuan);
    if (($cmp['status'] ?? '') !== 'success') {
      echo json_encode(['status' => 'error', 'message' => (string) ($cmp['message'] ?? 'Gagal memeriksa data.')]);
      exit();
    }
    $riwayat = [];
    $tables = array_merge(self::GABUNG_NRM_TABLES, ['mlite_rme_submission', 'mlite_rme_form_revision', 'mlite_rme_form_audit']);
    foreach ($tables as $table) {
      if (!$this->gabungNrmTableExists($table)) {
        continue;
      }
      $count = $this->gabungNrmCount($table, $sumber);
      if ($count > 0) {
        $riwayat[$table] = $count;
      }
    }
    echo json_encode([
      'status' => 'success',
      'sumber' => [
        'no_rkm_medis' => $cmp['source']['pasien']['no_rkm_medis'],
        'nm_pasien' => (string) $cmp['source']['pasien']['nm_pasien'],
      ],
      'tujuan' => [
        'no_rkm_medis' => $cmp['target']['pasien']['no_rkm_medis'],
        'nm_pasien' => (string) $cmp['target']['pasien']['nm_pasien'],
      ],
      'riwayat' => $riwayat,
    ]);
    exit();

    if ($sumber === '' || $tujuan === '') {
      echo json_encode(['status' => 'error', 'message' => 'No. RM sumber dan No. RM tujuan wajib diisi.']);
      exit();
    }
    if ($sumber === $tujuan) {
      echo json_encode(['status' => 'error', 'message' => 'No. RM sumber dan No. RM tujuan tidak boleh sama.']);
      exit();
    }

    $pasienSumber = $this->db('pasien')->where('no_rkm_medis', $sumber)->oneArray();
    $pasienTujuan = $this->db('pasien')->where('no_rkm_medis', $tujuan)->oneArray();

    if (!$pasienSumber && !$pasienTujuan) {
      echo json_encode(['status' => 'error', 'message' => "Pasien No. RM {$sumber} dan No. RM {$tujuan} tidak ditemukan."]);
      exit();
    }
    if (!$pasienSumber) {
      echo json_encode(['status' => 'error', 'message' => "Pasien No. RM {$sumber} (sumber) tidak ditemukan."]);
      exit();
    }
    if (!$pasienTujuan) {
      echo json_encode(['status' => 'error', 'message' => "Pasien No. RM {$tujuan} (tujuan) tidak ditemukan."]);
      exit();
    }

    $riwayat = [];
    foreach (self::GABUNG_NRM_TABLES as $table) {
      if (!$this->gabungNrmTableExists($table)) {
        continue;
      }
      $count = $this->gabungNrmCount($table, $sumber);
      if ($count > 0) {
        $riwayat[$table] = $count;
      }
    }

    echo json_encode([
      'status' => 'success',
      'sumber' => [
        'no_rkm_medis' => $pasienSumber['no_rkm_medis'],
        'nm_pasien' => (string) $pasienSumber['nm_pasien'],
      ],
      'tujuan' => [
        'no_rkm_medis' => $pasienTujuan['no_rkm_medis'],
        'nm_pasien' => (string) $pasienTujuan['nm_pasien'],
      ],
      'riwayat' => $riwayat,
    ]);
    exit();
  }

  public function postGabungnrm()
  {
    $mlite_crud_permissions = $this->core->loadCrudPermissions('pasien');
    if ($mlite_crud_permissions['can_update'] == 'false' || $mlite_crud_permissions['can_delete'] == 'false') {
      echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki hak akses untuk menggabungkan data pasien!']);
      exit();
    }

    header('Content-Type: application/json');
    $sumber = trim((string) ($_POST['no_rkm_medis'] ?? ''));
    $tujuan = trim((string) ($_POST['no_rkm_medis_tujuan'] ?? ''));
    $alasan = trim((string) ($_POST['alasan'] ?? ''));
    if ($alasan === '') {
      $alasan = 'Penggabungan melalui menu Data Pasien';
    }

    // Pindah lewat layanan terpusat: soft archive + log + semua tabel berkolom no_rkm_medis.
    $mergeRes = \Systems\Lib\PasienMergeService::executeMerge($this->core, $sumber, $tujuan, $alasan, true);
    if (($mergeRes['status'] ?? '') === 'success') {
      $pindah = [];
      foreach (($mergeRes['affected_tables'] ?? []) as $at) {
        if (!empty($at['moved'])) {
          $pindah[(string) $at['table']] = (int) $at['moved'];
        }
      }
      echo json_encode([
        'status' => 'success',
        'message' => (string) $mergeRes['message'],
        'detail' => [
          'pindah' => $pindah,
          'konflik_dihapus' => [],
          'field_diisi' => array_keys($mergeRes['biodata_updated'] ?? []),
          'pasien_sumber_dihapus' => false,
          'diarsipkan' => true,
        ],
      ]);
    } else {
      echo json_encode(['status' => 'error', 'message' => (string) ($mergeRes['message'] ?? 'Gagal menggabungkan data.')]);
    }
    exit();

    if ($sumber === '' || $tujuan === '') {
      echo json_encode(['status' => 'error', 'message' => 'No. RM sumber dan No. RM tujuan wajib diisi.']);
      exit();
    }
    if ($sumber === $tujuan) {
      echo json_encode(['status' => 'error', 'message' => 'No. RM sumber dan No. RM tujuan tidak boleh sama.']);
      exit();
    }

    $pasienSumber = $this->db('pasien')->where('no_rkm_medis', $sumber)->oneArray();
    $pasienTujuan = $this->db('pasien')->where('no_rkm_medis', $tujuan)->oneArray();

    if (!$pasienSumber) {
      echo json_encode(['status' => 'error', 'message' => "Pasien No. RM {$sumber} (sumber) tidak ditemukan."]);
      exit();
    }
    if (!$pasienTujuan) {
      echo json_encode(['status' => 'error', 'message' => "Pasien No. RM {$tujuan} (tujuan) tidak ditemukan."]);
      exit();
    }

    $pdo = $this->db()->pdo();
    $detail = [
      'pindah' => [],
      'konflik_dihapus' => [],
      'field_diisi' => [],
      'pasien_sumber_dihapus' => false,
    ];

    try {
      $pdo->beginTransaction();

      // 1. Pindahkan riwayat di tabel biasa (PK bukan no_rkm_medis)
      foreach (self::GABUNG_NRM_TABLES as $table) {
        if ($table == 'booking_registrasi' || $table == 'personal_pasien') {
          continue; // ditangani khusus di bawah karena PK-nya memuat no_rkm_medis
        }
        if (!$this->gabungNrmTableExists($table)) {
          continue;
        }
        $stmt = $pdo->prepare("UPDATE `{$table}` SET no_rkm_medis = ? WHERE no_rkm_medis = ?");
        $stmt->execute([$tujuan, $sumber]);
        $moved = $stmt->rowCount();
        if ($moved > 0) {
          $detail['pindah'][$table] = $moved;
        }
      }

      // 2. booking_registrasi (PK: no_rkm_medis + tanggal_periksa) —
      //    buang booking sumber yang bentrok dengan tanggal booking tujuan, sisanya dipindah
      $deletedBooking = 0;
      $movedBooking = 0;
      if ($this->gabungNrmTableExists('booking_registrasi')) {
        $stmtTanggal = $pdo->prepare("SELECT tanggal_periksa FROM booking_registrasi WHERE no_rkm_medis = ?");
        $stmtTanggal->execute([$sumber]);
        $tglSumber = $stmtTanggal->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        $stmtTanggal->execute([$tujuan]);
        $tglTujuan = $stmtTanggal->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        $conflictDates = array_values(array_intersect($tglSumber, $tglTujuan));
        if (!empty($conflictDates)) {
          $placeholders = implode(',', array_fill(0, count($conflictDates), '?'));
          $stmtHapus = $pdo->prepare("DELETE FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa IN ({$placeholders})");
          $stmtHapus->execute(array_merge([$sumber], $conflictDates));
          $deletedBooking = $stmtHapus->rowCount();
        }
        $stmtBooking = $pdo->prepare("UPDATE booking_registrasi SET no_rkm_medis = ? WHERE no_rkm_medis = ?");
        $stmtBooking->execute([$tujuan, $sumber]);
        $movedBooking = $stmtBooking->rowCount();
      }
      if ($deletedBooking > 0) {
        $detail['konflik_dihapus']['booking_registrasi'] = $deletedBooking;
      }
      if ($movedBooking > 0) {
        $detail['pindah']['booking_registrasi'] = $movedBooking;
      }

      // 3. personal_pasien (PK: no_rkm_medis) —
      //    jika tujuan sudah punya baris, baris sumber dihapus; jika tidak, dipindah
      $deletedPersonal = 0;
      $movedPersonal = 0;
      if ($this->gabungNrmTableExists('personal_pasien')) {
        $stmtPersonal = $pdo->prepare("SELECT COUNT(*) FROM personal_pasien WHERE no_rkm_medis = ?");
        $stmtPersonal->execute([$tujuan]);
        if ((int) $stmtPersonal->fetchColumn() > 0) {
          $stmtHapus = $pdo->prepare("DELETE FROM personal_pasien WHERE no_rkm_medis = ?");
          $stmtHapus->execute([$sumber]);
          $deletedPersonal = $stmtHapus->rowCount();
        } else {
          $stmtPindah = $pdo->prepare("UPDATE personal_pasien SET no_rkm_medis = ? WHERE no_rkm_medis = ?");
          $stmtPindah->execute([$tujuan, $sumber]);
          $movedPersonal = $stmtPindah->rowCount();
        }
      }
      if ($deletedPersonal > 0) {
        $detail['konflik_dihapus']['personal_pasien'] = $deletedPersonal;
      }
      if ($movedPersonal > 0) {
        $detail['pindah']['personal_pasien'] = $movedPersonal;
      }

      // 4. Isi field data pasien tujuan yang masih kosong dari data pasien sumber
      $updates = [];
      $fillValues = [];
      foreach (self::GABUNG_NRM_FILL_FIELDS as $field) {
        $valSumber = $pasienSumber[$field] ?? null;
        $valTujuan = $pasienTujuan[$field] ?? null;
        if (($valTujuan === null || $valTujuan === '') && $valSumber !== null && $valSumber !== '') {
          $updates[] = "`{$field}` = ?";
          $fillValues[] = $valSumber;
          $detail['field_diisi'][] = $field;
        }
      }
      if (!empty($updates) && in_array('tgl_lahir', $detail['field_diisi'], true)) {
        $umurTujuan = $pasienTujuan['umur'] ?? '';
        if ($umurTujuan === null || $umurTujuan === '') {
          $updates[] = "`umur` = ?";
          $fillValues[] = $this->hitungUmur($pasienSumber['tgl_lahir']);
          $detail['field_diisi'][] = 'umur';
        }
      }
      if (!empty($updates)) {
        $sqlUpdatePasien = "UPDATE pasien SET " . implode(', ', $updates) . " WHERE no_rkm_medis = ?";
        $fillValues[] = $tujuan;
        $pdo->prepare($sqlUpdatePasien)->execute($fillValues);
      }

      // 5. Hapus baris pasien sumber
      $pdo->prepare("DELETE FROM pasien WHERE no_rkm_medis = ?")->execute([$sumber]);
      $detail['pasien_sumber_dihapus'] = true;

      $pdo->commit();

      echo json_encode([
        'status' => 'success',
        'message' => "Riwayat No. RM {$sumber} berhasil digabung ke No. RM {$tujuan}.",
        'detail' => $detail,
      ]);
    } catch (\Throwable $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      $message = preg_replace('/`[^`]+`\./', '', $e->getMessage());
      echo json_encode([
        'status' => 'error',
        'message' => 'Gagal menggabungkan data: ' . $message,
      ]);
    }
    exit();
  }

  public function getCetakKartu($no_rkm_medis)
  {
    $kartu = [
      'settings' => $this->settings('settings'),
      'pasien' => $this->db('pasien')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->oneArray()
    ];

    // Render HTML langsung (tanpa echo & tmp)
    $html = $this->draw('kartu.html', [
      'kartu' => htmlspecialchars_array($kartu)
    ]);

    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'format' => [100, 70],
      'margin_left' => 4,
      'margin_right' => 4,
      'margin_top' => 4,
      'margin_bottom' => 4
    ]);

    $mpdf->WriteHTML($html);
    $mpdf->Output();

    exit;
  }


  public function getFolder($no_rkm_medis, $no_rawat = '')
  {
    $this->_addHeaderFiles();
    $pasien = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
    $reg_periksa = $this->db('reg_periksa')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->where('no_rkm_medis', $no_rkm_medis)
      ->toArray();
    $no_rawat_array = [];
    foreach ($reg_periksa as $row) {
      $no_rawat_array[] = $row['no_rawat'];
    }
    $berkas_digital_perawatan = [];
    if (!empty($no_rawat_array)) {
      $berkas_digital_perawatan = $this->db('berkas_digital_perawatan')
        ->join('master_berkas_digital', 'master_berkas_digital.kode = berkas_digital_perawatan.kode')
        ->in('no_rawat', $no_rawat_array)
        ->toArray();
    }
    if ($no_rawat) {
      $berkas_digital_perawatan = $this->db('berkas_digital_perawatan')
        ->join('master_berkas_digital', 'master_berkas_digital.kode = berkas_digital_perawatan.kode')
        ->where('no_rawat', revertNoRawat($no_rawat))
        ->toArray();
    }
    $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
    return $this->draw('folder.html', ['pasien' => htmlspecialchars_array($pasien), 'reg_periksa' => htmlspecialchars_array($reg_periksa), 'berkas_digital_perawatan' => htmlspecialchars_array($berkas_digital_perawatan), 'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital)]);
  }

  public function postSaveBerkasDigital()
  {
    $cekUpload = validateUploadedFile(
      $_FILES['file'] ?? [],
      ['jpg', 'jpeg', 'png', 'pdf'],
      ['image/jpeg', 'image/png', 'application/pdf'],
      5 * 1024 * 1024 // maks 5MB per berkas digital pasien
    );
    if (isset($cekUpload['error'])) {
      echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      exit();
    }

    if (MULTI_APP) {

      $curl = curl_init();
      $filePath = $_FILES['file']['tmp_name'];

      curl_setopt_array($curl, array(
        CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')) . '/api/berkasdigital',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => array('file' => new \CURLFILE($filePath), 'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
        CURLOPT_HTTPHEADER => array(),
      ));

      $response = curl_exec($curl);
      $curlError = curl_error($curl);

      curl_close($curl);
      $json = json_decode($response, true);
      if ($json['status'] == 'Success') {
        echo '<br><img src="' . WEBAPPS_URL . '/berkasrawat/' . $json['msg'] . '" width="150" />';
      } else {
        echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
      }

    } else {
      $dir = $this->_uploads;
      $cntr = 0;

      $id = convertNorawat($_POST['no_rawat']);
      $extension = $cekUpload['extension'];

      $imgName = time() . $cntr++;
      $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $extension;
      $FileName = $id . '_' . $imgName . '.' . $extension;
      $tmpFileName = $_FILES['file']['tmp_name'];
      $uploaded = move_uploaded_file($tmpFileName, $dir . '/' . $FileName);
      if ($uploaded) {
        $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
        if ($query) {
          echo '<br><img src="' . WEBAPPS_URL . '/berkasrawat/' . htmlspecialchars($lokasi_file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" width="150" />';
        }
      } else {
        echo 'Upload gagal';
      }
    }
    exit();

  }

  public function postHapusBerkasDigital()
  {
    if (file_exists(UPLOADS . '/berkasrawat/' . $_POST['lokasi_file'])) {
      $hapus = unlink(UPLOADS . '/berkasrawat/' . $_POST['lokasi_file']);
      if ($hapus) {
        $this->db('berkas_digital_perawatan')->where('lokasi_file', $_POST['lokasi_file'])->delete();
      }
    }
    exit();
  }

  public function getDownloadBerkasDigital()
  {
    $file_path_param = $_GET['lokasi_file'];

    // Basic validation to prevent directory traversal
    if (strpos($file_path_param, '..') !== false || strpos($file_path_param, '/') !== false || strpos($file_path_param, '\\') !== false) {
      echo 'Akses ditolak.';
      exit();
    }

    $file_name = $file_path_param;
    $file_url = WEBAPPS_URL . '/berkasrawat/' . $file_name;

    // Validate that the file exists and is within the allowed directory
    $real_path = realpath(UPLOADS . '/berkasrawat/' . $file_name);
    if ($real_path === false || strpos($real_path, realpath(UPLOADS . '/berkasrawat/')) !== 0) {
      echo 'File tidak ditemukan.';
      exit();
    }

    // Configure.
    header('Content-Type: application/octet-stream');
    header("Content-Transfer-Encoding: Binary");
    header("Content-disposition: attachment; filename=\"" . $file_name . "\"");

    // Actual download.
    readfile($real_path);

    exit();
  }

  public function getVclaim_ByNoKartu($noKartu, $tglPelayananSEP)
  {
    $url = url([ADMIN, 'vclaim', 'bynokartu', $noKartu, $tglPelayananSEP]);
    echo $this->draw('vclaim.bynokartu.html', ['url' => $url]);
    exit();
  }

  public function getVclaim_ByNIK($nik, $tglPelayananSEP)
  {
    $url = url([ADMIN, 'vclaim', 'bynik', $nik, $tglPelayananSEP]);
    echo $this->draw('vclaim.bynik.html', ['url' => $url]);
    exit();
  }

  public function getPcare_ByNoKartu($noKartu)
  {
    $url = url([ADMIN, 'pcare', 'byjeniskartu', 'noka', $noKartu]);
    echo $this->draw('pcare.bynokartu.html', ['url' => $url]);
    exit();
  }

  public function getPcare_ByNIK($nik)
  {
    $url = url([ADMIN, 'pcare', 'byjeniskartu', 'nik', $nik]);
    echo $this->draw('pcare.bynik.html', ['url' => $url]);
    exit();
  }

  public function getRiwayatPerawatan($no_rkm_medis)
  {
    // Modul RME dapat mengambil alih halaman ini lewat event. Handler
    // mengembalikan false bila sudah merender halamannya sendiri.
    if (\Systems\Lib\Event::call('pasien.riwayat_perawatan_page', [(string) $no_rkm_medis]) === false) {
      exit();
    }

    $riwayat = $this->_getRiwayatData($no_rkm_medis);
    $this->tpl->set('riwayat', $this->tpl->noParse_array(htmlspecialchars_array($riwayat)));
    echo $this->draw('riwayat.perawatan.html');
    exit();
  }

  public function getPdfRiwayatPerawatan($no_rkm_medis, $no_rawat = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'pasien')) {
      http_response_code(403);
      echo 'Forbidden';
      exit;
    }

    $data = $this->_getRiwayatData($no_rkm_medis, $no_rawat);
    if (empty($data['pasien'])) {
      http_response_code(404);
      echo 'Data pasien tidak ditemukan';
      exit;
    }

    // 📁 Direktori cache PDF
    $baseDir = BASE_DIR . '/uploads/sertisign';
    if (!is_dir($baseDir)) {
      mkdir($baseDir, 0777, true);
    }

    $safeRawat = preg_replace('/[^A-Za-z0-9]/', '', (string) $no_rawat);
    $fileName = 'Riwayat_Perawatan_' . $data['pasien']['no_rkm_medis'] . '_' . $safeRawat . '.pdf';
    $filePath = $baseDir . '/' . $fileName;

    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'format' => 'A4'
    ]);

    $mpdf->WriteHTML($this->_renderHtmlRiwayat($data));
    $mpdf->Output($filePath, 'F'); // ✅ SIMPAN KE FILE

    // 📤 Tampilkan ke browser
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $fileName . '"');
    header('Content-Length: ' . filesize($filePath));

    readfile($filePath);
    exit;
  }

  private function _renderHtmlRiwayat(array $data)
  {
    $pasien = $data['pasien'];
    $reg = $data['reg_periksa'];

    // helper placeholder
    $emptyRow = function ($colspan, $text = '— Tidak ada data —') {
      return '<tr><td colspan="' . $colspan . '" align="center"><i>' . $text . '</i></td></tr>';
    };

    $html = '
        <style>
            body { font-family: sans-serif; font-size: 9pt; }
            table { border-collapse: collapse; width: 100%; margin-bottom: 8px; }
            th, td { border: 1px solid #000; padding: 3px; vertical-align: top; }
            th { background: #f0f0f0; }
            h2 { text-align:center; margin-bottom: 10px; }
            h3 { margin: 8px 0 4px; background:#ddd; padding:4px; }
            b { display:block; margin-top:6px; }
            .sertisign { display:inline-block; padding:2px 4px; background:#f0f0f0; margin-top:60px; }
        </style>

        <h2>RIWAYAT PERAWATAN PASIEN</h2>

        <h3>Identitas Pasien</h3>
        <table>
            <tr><td>No RM</td><td>' . $pasien['no_rkm_medis'] . '</td><td>Nama</td><td>' . $pasien['nm_pasien'] . '</td></tr>
            <tr><td>NIK</td><td>' . $pasien['no_ktp'] . '</td><td>JK</td><td>' . $pasien['jk'] . '</td></tr>
            <tr><td>TTL</td><td>' . $pasien['tmp_lahir'] . ', ' . $pasien['tgl_lahir'] . '</td><td>Umur</td><td>' . $pasien['umur'] . '</td></tr>
            <tr><td>Alamat</td><td colspan="3">' . $pasien['alamat'] . '</td></tr>
            <tr><td>Agama</td><td>' . $pasien['agama'] . '</td><td>Status Nikah</td><td>' . $pasien['stts_nikah'] . '</td></tr>
            <tr><td>Pekerjaan</td><td>' . $pasien['pekerjaan'] . '</td><td>No Telp</td><td>' . $pasien['no_tlp'] . '</td></tr>
            <tr><td>No Peserta</td><td>' . $pasien['no_peserta'] . '</td><td>Penjamin</td><td>' . $pasien['kd_pj'] . '</td></tr>
        </table>

        <h3>Penanggung Jawab</h3>
        <table>
            <tr><td>Nama</td><td>' . $pasien['namakeluarga'] . '</td><td>Hubungan</td><td>' . $pasien['keluarga'] . '</td></tr>
            <tr><td>Pekerjaan</td><td>' . $pasien['pekerjaanpj'] . '</td><td>Alamat</td><td>' . $pasien['alamatpj'] . '</td></tr>
            <tr><td>Kelurahan</td><td>' . $pasien['kelurahanpj'] . '</td><td>Kecamatan</td><td>' . $pasien['kecamatanpj'] . '</td></tr>
            <tr><td>Kabupaten</td><td>' . $pasien['kabupatenpj'] . '</td><td>Propinsi</td><td>' . $pasien['propinsipj'] . '</td></tr>
        </table>
        ';

    foreach ($reg as $r) {

      $html .= '
            <h3>Kunjungan: ' . $r['no_rawat'] . '</h3>

            <table>
                <tr><td>Tanggal</td><td>' . $r['tgl_registrasi'] . ' ' . $r['jam_reg'] . '</td><td>Status</td><td>' . $r['stts'] . '</td></tr>
                <tr><td>Poli</td><td>' . $r['nm_poli'] . '</td><td>Status Bayar</td><td>' . $r['status_bayar'] . '</td></tr>
                <tr><td>Dokter</td><td colspan="3">' . $r['nm_dokter'] . '</td></tr>
            </table>';

      /* ===== DIAGNOSA ===== */
      $html .= '<b>Diagnosa</b><table>
            <tr><th>Kode</th><th>Nama</th><th>Keterangan</th></tr>';
      if (!empty($r['diagnosa_pasien'])) {
        foreach ($r['diagnosa_pasien'] as $d) {
          $html .= '<tr>
                        <td>' . $d['kd_penyakit'] . '</td>
                        <td>' . $d['nm_penyakit'] . '</td>
                        <td>' . $d['keterangan'] . '</td>
                    </tr>';
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== PROSEDUR ===== */
      $html .= '<b>Prosedur Pasien</b><table>
            <tr><th>Kode</th><th>Deskripsi</th><th>Status</th></tr>';
      if (!empty($r['prosedur_pasien'])) {
        foreach ($r['prosedur_pasien'] as $p) {
          $html .= '<tr>
                        <td>' . $p['kode'] . '</td>
                        <td>' . $p['deskripsi_panjang'] . '</td>
                        <td>' . $p['status'] . '</td>
                    </tr>';
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== PEMERIKSAAN RALAN ===== */
      $html .= '<b>Pemeriksaan Rawat Jalan</b><table>
            <tr><th>Tanggal</th><th>Tensi</th><th>Nadi</th><th>Resp</th><th>GCS</th><th>Keluhan</th></tr>';
      if (!empty($r['pemeriksaan_ralan'])) {
        foreach ($r['pemeriksaan_ralan'] as $p) {
          $html .= '<tr>
                        <td>' . $p['tgl_perawatan'] . ' ' . $p['jam_rawat'] . '</td>
                        <td>' . $p['tensi'] . '</td>
                        <td>' . $p['nadi'] . '</td>
                        <td>' . $p['respirasi'] . '</td>
                        <td>' . $p['gcs'] . '</td>
                        <td>' . $p['keluhan'] . '</td>
                    </tr>';
        }
      } else
        $html .= $emptyRow(6);
      $html .= '</table>';

      /* ===== LAB ===== */
      $html .= '<b>Laboratorium</b><table>
            <tr><th>Pemeriksaan</th><th>Nilai</th><th>Rujukan</th></tr>';
      if (!empty($r['periksa_lab'])) {
        foreach ($r['periksa_lab'] as $lab) {
          foreach ($lab['detail_periksa_lab'] as $d) {
            $html .= '<tr>
                            <td>' . $d['Pemeriksaan'] . '</td>
                            <td>' . $d['nilai'] . ' ' . $d['satuan'] . '</td>
                            <td>' . $d['nilai_rujukan'] . '</td>
                        </tr>';
          }
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== RADIOLOGI ===== */
      $html .= '<b>Radiologi</b><table>
            <tr><th>Jenis</th><th>Hasil</th><th>Keterangan</th></tr>';
      if (!empty($r['periksa_radiologi'])) {
        foreach ($r['periksa_radiologi'] as $rad) {
          foreach ($rad['hasil_radiologi'] as $h) {
            $html .= '<tr>
                            <td>Radiologi</td>
                            <td>' . $h['hasil'] . '</td>
                            <td>' . $h['tgl_periksa'] . ' ' . $h['jam'] . '</td>
                        </tr>';
          }
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== OBAT ===== */
      $html .= '<b>Pemberian Obat</b><table>
            <tr><th>Nama</th><th>Jumlah</th><th>Total</th></tr>';
      if (!empty($r['pemberian_obat'])) {
        foreach ($r['pemberian_obat'] as $o) {
          foreach ($o['data_pemberian_obat'] as $ob) {
            $html .= '<tr>
                            <td>' . $ob['nama_brng'] . '</td>
                            <td>' . $ob['jml'] . '</td>
                            <td>' . number_format($ob['total'], 0, ',', '.') . '</td>
                        </tr>';
          }
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== CATATAN ===== */
      $html .= '<b>Catatan Perawatan</b><table>
            <tr><th>Tanggal</th><th>Catatan</th><th>Petugas</th></tr>';
      if (!empty($r['catatan_perawatan'])) {
        foreach ($r['catatan_perawatan'] as $c) {
          $html .= '<tr>
                        <td>' . $c['tanggal'] . '</td>
                        <td>' . $c['catatan'] . '</td>
                        <td>' . $c['petugas'] . '</td>
                    </tr>';
        }
      } else
        $html .= $emptyRow(3);
      $html .= '</table>';

      /* ===== ODONTOGRAM ===== */
      if (!empty($r['mlite_odontogram'])) {
        $html .= '<b>Riwayat Odontogram</b><table>
              <tr><th>Tanggal</th><th>Elemen Gigi</th><th>Kondisi</th><th>Catatan</th></tr>';
        foreach ($r['mlite_odontogram'] as $odt) {
          $html .= '<tr>
                      <td>' . $odt['tgl_input'] . '</td>
                      <td>' . str_replace('gg_', 'Gigi ', $odt['pemeriksaan']) . '</td>
                      <td>' . $odt['kondisi'] . '</td>
                      <td>' . $odt['catatan'] . '</td>
                  </tr>';
        }
        $html .= '</table>';
      }

      /* ===== PETA MUKOSA ===== */
      if (!empty($r['mlite_peta_mukosa'])) {
        $html .= '<b>Peta Mukosa Rongga Mulut</b><table>
              <tr><th>Tanggal</th><th>Kelainan</th><th>Regio</th><th>Catatan</th></tr>';
        foreach ($r['mlite_peta_mukosa'] as $mukosa) {
          $html .= '<tr>
                      <td>' . $mukosa['tanggal'] . '</td>
                      <td>' . $mukosa['kelainan'] . '</td>
                      <td>' . $mukosa['regio'] . '</td>
                      <td>' . $mukosa['catatan'] . '</td>
                  </tr>';
        }
        $html .= '</table>';
      }

      /* ===== OHIS ===== */
      if (!empty($r['mlite_ohis'])) {
        $html .= '<b>Indeks Kebersihan Mulut (OHIS)</b><table>
              <tr><th>Tanggal</th><th>Debris Index</th><th>Calculus Index</th><th>Nilai OHIS</th><th>Kriteria</th></tr>';
        foreach ($r['mlite_ohis'] as $ohis) {
          $html .= '<tr>
                      <td>' . $ohis['tgl_input'] . '</td>
                      <td>' . $ohis['debris'] . '</td>
                      <td>' . $ohis['calculus'] . '</td>
                      <td>' . $ohis['nilai'] . '</td>
                      <td>' . $ohis['kriteria'] . '</td>
                  </tr>';
        }
        $html .= '</table>';
      }

      /* ===== RESUME ===== */
      if (!empty($r['resume_pasien'])) {
        foreach ($r['resume_pasien'] as $res) {
          $html .= '<b>Resume Medis</b><table>
                    <tr><td>Diagnosa Utama</td><td>' . $res['diagnosa_utama'] . '</td></tr>
                    <tr><td>Prosedur Utama</td><td>' . $res['prosedur_utama'] . '</td></tr>
                    <tr><td>Kondisi Pulang</td><td>' . $res['kondisi_pulang'] . '</td></tr>
                    <tr><td>Dokter</td><td>' . $res['nm_dokter'] . '</td></tr>
                    </table>';
        }
      }

      $html .= '
            <h3>Kunjungan: ' . $r['no_rawat'] . ' (' . $r['tgl_registrasi'] . ')</h3>
            <div class="sertisign">#1A</div>
            ';
    }

    return $html;
  }

  public function apiRiwayatPerawatan($no_rkm_medis = null, $no_rawat = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'pasien')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rkm_medis) {
      return ['status' => 'error', 'message' => 'no_rkm_medis required'];
    }

    if (!$no_rawat && isset($_GET['no_rawat'])) {
      $no_rawat = $_GET['no_rawat'];
    }

    $detail = isset($_GET['detail']) && $_GET['detail'] === 'false' ? false : true;

    $data = $this->_getRiwayatData($no_rkm_medis, $no_rawat, $detail);
    if (!$data['pasien']) {
      return ['status' => 'error', 'message' => 'Pasien not found'];
    }

    if ($no_rawat && empty($data['reg_periksa'])) {
      return ['status' => 'error', 'message' => 'No rawat not found'];
    }

    // Modul lain (mis. Form RME) dapat melengkapi respons lewat hook, sehingga
    // plugin ini tidak bergantung pada modul berbayar mana pun.
    \Systems\Lib\Event::call('pasien.riwayat_perawatan_api', [$data['pasien'], &$data, $detail]);

    return ['status' => 'success', 'data' => $data];
  }

  private function _getRiwayatData($no_rkm_medis, $no_rawat = null, $detail = true)
  {
    $riwayat['settings'] = $this->settings('settings');
    $riwayat['pasien'] = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
    $regQuery = $this->db('reg_periksa')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rkm_medis', $no_rkm_medis);

    // 🔹 FILTER JIKA no_rawat DIISI
    if ($no_rawat) {
      $regQuery->where('reg_periksa.no_rawat', revertNorawat($no_rawat));
    }

    $reg_periksa = $regQuery
      ->desc('tgl_registrasi')
      ->toArray();

    if ($detail == false) {
      $riwayat['reg_periksa'] = $reg_periksa;
      return $riwayat;
    }

    $riwayat['reg_periksa'] = [];
    foreach ($reg_periksa as $row) {

      $row['diagnosa_pasien'] = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $row['no_rawat'])
        ->asc('prioritas')
        ->toArray();
      $row['prosedur_pasien'] = $this->db('prosedur_pasien')
        ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
        ->where('no_rawat', $row['no_rawat'])
        ->asc('prioritas')
        ->toArray();
      $row['pemeriksaan_ralan'] = $this->db('pemeriksaan_ralan')
        ->join('pegawai', 'pegawai.nik=pemeriksaan_ralan.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();
      $row['pemeriksaan_ralan'] = array_values(array_filter($row['pemeriksaan_ralan'], function ($p) {
        return empty($p['deleted_at']);
      }));
      $row['rawat_jl_dr'] = $this->db('rawat_jl_dr')
        ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_dr.kd_jenis_prw')
        ->join('dokter', 'dokter.kd_dokter=rawat_jl_dr.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $row['rawat_jl_pr'] = $this->db('rawat_jl_pr')
        ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_pr.kd_jenis_prw')
        ->join('petugas', 'petugas.nip=rawat_jl_pr.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $rawat_jl_drpr_data = $this->db('rawat_jl_drpr')
        ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_drpr.kd_jenis_prw')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $row['rawat_jl_drpr'] = [];
      foreach ($rawat_jl_drpr_data as $drpr_item) {
        $dokter = $this->db('dokter')->where('kd_dokter', $drpr_item['kd_dokter'])->oneArray();
        $petugas = $this->db('petugas')->where('nip', $drpr_item['nip'])->oneArray();
        $drpr_item['nm_dokter'] = $dokter['nm_dokter'] ?? '';
        $drpr_item['nama'] = $petugas['nama'] ?? '';
        $row['rawat_jl_drpr'][] = $drpr_item;
      }
      $row['pemeriksaan_ranap'] = [];
      $row['rawat_inap_dr'] = [];
      $row['rawat_inap_pr'] = [];
      $row['rawat_inap_drpr'] = [];

      $row['pemeriksaan_ranap'] = $this->db('pemeriksaan_ranap')
        ->join('pegawai', 'pegawai.nik=pemeriksaan_ranap.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $row['pemeriksaan_ranap'] = array_values(array_filter($row['pemeriksaan_ranap'], function ($p) {
        return empty($p['deleted_at']);
      }));
      $row['rawat_inap_dr'] = $this->db('rawat_inap_dr')
        ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
        ->join('dokter', 'dokter.kd_dokter=rawat_inap_dr.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $row['rawat_inap_pr'] = $this->db('rawat_inap_pr')
        ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
        ->join('petugas', 'petugas.nip=rawat_inap_pr.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      $rawat_inap_drpr_data = $this->db('rawat_inap_drpr')
        ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_perawatan')
        ->desc('jam_rawat')
        ->toArray();
      foreach ($rawat_inap_drpr_data as $inap_drpr_item) {
        $dokter = $this->db('dokter')->where('kd_dokter', $inap_drpr_item['kd_dokter'])->oneArray();
        $petugas = $this->db('petugas')->where('nip', $inap_drpr_item['nip'])->oneArray();
        $inap_drpr_item['nm_dokter'] = $dokter['nm_dokter'] ?? '';
        $inap_drpr_item['nama'] = $petugas['nama'] ?? '';
        $row['rawat_inap_drpr'][] = $inap_drpr_item;
      }

      $rows_periksa_lab = $this->db('periksa_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_periksa')
        ->desc('jam')
        ->toArray();

      // Hasil lab dicocokkan ke header periksa_lab. Jam header dan jam detail
      // kadang beda beberapa detik, jadi bila cocok persis kosong, ambil semua
      // hasil untuk no_rawat + kd_jenis_prw yang sama.
      $row['periksa_lab'] = [];
      $labTerpakai = [];
      $labAdaHeader = [];
      $labKey = function ($item) {
        return $item['kd_jenis_prw'] . '|' . $item['tgl_periksa'] . '|' . $item['jam'];
      };
      foreach ($rows_periksa_lab as $value) {
        $detail = $this->db('detail_periksa_lab')
          ->join('template_laboratorium', 'template_laboratorium.id_template=detail_periksa_lab.id_template')
          ->where('detail_periksa_lab.no_rawat', $value['no_rawat'])
          ->where('detail_periksa_lab.kd_jenis_prw', $value['kd_jenis_prw'])
          ->where('tgl_periksa', $value['tgl_periksa'])
          ->where('jam', $value['jam'])
          ->toArray();
        if (empty($detail)) {
          $detail = $this->db('detail_periksa_lab')
            ->join('template_laboratorium', 'template_laboratorium.id_template=detail_periksa_lab.id_template')
            ->where('detail_periksa_lab.no_rawat', $value['no_rawat'])
            ->where('detail_periksa_lab.kd_jenis_prw', $value['kd_jenis_prw'])
            ->toArray();
        }
        foreach ($detail as $detailItem) {
          $labTerpakai[$labKey($detailItem)] = true;
        }
        $labAdaHeader[$value['kd_jenis_prw']] = true;
        $value['detail_periksa_lab'] = $detail;
        $row['periksa_lab'][] = $value;
      }

      // Hasil lab yang tidak punya header periksa_lab tetap ditampilkan sebagai
      // satu baris tersendiri, supaya hasilnya tidak hilang dari riwayat.
      $labTanpaHeader = $this->db('detail_periksa_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=detail_periksa_lab.kd_jenis_prw')
        ->join('template_laboratorium', 'template_laboratorium.id_template=detail_periksa_lab.id_template')
        ->where('detail_periksa_lab.no_rawat', $row['no_rawat'])
        ->asc('detail_periksa_lab.tgl_periksa')
        ->asc('detail_periksa_lab.jam')
        ->toArray();
      if (!empty($labTanpaHeader)) {
        $grup = [];
        foreach ($labTanpaHeader as $detailItem) {
          $key = $labKey($detailItem);
          // Tindakan yang sudah punya header tidak perlu ditambah lagi.
          if (isset($labTerpakai[$key]) || isset($labAdaHeader[$detailItem['kd_jenis_prw']])) {
            continue;
          }
          if (!isset($grup[$key])) {
            $grup[$key] = [
              'no_rawat' => $detailItem['no_rawat'],
              'kd_jenis_prw' => $detailItem['kd_jenis_prw'],
              'nm_perawatan' => isset($detailItem['nm_perawatan']) ? $detailItem['nm_perawatan'] : '',
              'tgl_periksa' => $detailItem['tgl_periksa'],
              'jam' => $detailItem['jam'],
              'detail_periksa_lab' => [],
            ];
          }
          $grup[$key]['detail_periksa_lab'][] = $detailItem;
        }
        foreach ($grup as $sesi) {
          $row['periksa_lab'][] = $sesi;
        }
      }

      $row['periksa_radiologi'] = [];
      $radiologi_sessions = $this->db('periksa_radiologi')
        ->select(['tgl_periksa', 'jam', 'nip', 'kd_jenis_prw'])
        ->where('periksa_radiologi.no_rawat', $row['no_rawat'])
        ->group('tgl_periksa')
        ->group('jam')
        ->group('nip')
        ->group('kd_jenis_prw')
        ->desc('tgl_periksa')
        ->desc('jam')
        ->toArray();

      foreach ($radiologi_sessions as $radiologi_session) {
        $radiologi_session['no_rawat'] = $row['no_rawat'];
        $radiologi_session['pemeriksaan_radiologi'] = $this->db('periksa_radiologi')
          ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
          ->where('no_rawat', $row['no_rawat'])
          ->where('tgl_periksa', $radiologi_session['tgl_periksa'])
          ->where('jam', $radiologi_session['jam'])
          ->asc('periksa_radiologi.kd_jenis_prw')
          ->toArray();
        $radiologi_session['hasil_radiologi'] = $this->db('hasil_radiologi')
          ->where('no_rawat', $row['no_rawat'])
          ->where('tgl_periksa', $radiologi_session['tgl_periksa'])
          ->where('jam', $radiologi_session['jam'])
          ->toArray();
        $radiologi_session['gambar_radiologi'] = $this->db('gambar_radiologi')
          ->where('no_rawat', $row['no_rawat'])
          ->where('tgl_periksa', $radiologi_session['tgl_periksa'])
          ->where('jam', $radiologi_session['jam'])
          ->toArray();
        $row['periksa_radiologi'][] = $radiologi_session;
      }

      $row['mini_pacs'] = [];
      if ($this->gabungNrmTableExists('mlite_mini_pacs_study')) {
        $row['mini_pacs'] = $this->db('mlite_mini_pacs_study')->where('no_rawat', $row['no_rawat'])->toArray();
        $mini_pacs_result = [];
        foreach ($row['mini_pacs'] as $mp) {
          $mp['series'] = $this->db('mlite_mini_pacs_series')->where('study_id', $mp['id'])->toArray();
          foreach ($mp['series'] as &$series) {
            $series['instances'] = $this->db('mlite_mini_pacs_instance')->where('series_id', $series['id'])->toArray();
          }
          $mini_pacs_result[] = $mp;
        }
        $row['mini_pacs'] = $mini_pacs_result;
      }

      $pemberian_obat_sessions = $this->db('detail_pemberian_obat')
        ->select(['tgl_perawatan', 'jam'])
        ->where('no_rawat', $row['no_rawat'])
        ->group('tgl_perawatan')
        ->group('jam')
        ->desc('tgl_perawatan')
        ->desc('jam')
        ->toArray();

      $row['pemberian_obat'] = [];
      foreach ($pemberian_obat_sessions as $obat_session) {
        $obat_session['no_rawat'] = $row['no_rawat'];
        $obat_session['data_pemberian_obat'] = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->where('detail_pemberian_obat.no_rawat', $row['no_rawat'])
          ->where('detail_pemberian_obat.tgl_perawatan', $obat_session['tgl_perawatan'])
          ->where('detail_pemberian_obat.jam', $obat_session['jam'])
          ->asc('detail_pemberian_obat.kode_brng')
          ->toArray();
        $row['pemberian_obat'][] = $obat_session;
      }

      $row['operasi'] = $this->db('operasi')
        ->join('paket_operasi', 'paket_operasi.kode_paket=operasi.kode_paket')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tgl_operasi')
        ->toArray();

      $row['obat_operasi'] = $this->db('beri_obat_operasi')
        ->join('obatbhp_ok', 'obatbhp_ok.kd_obat=beri_obat_operasi.kd_obat')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['catatan_perawatan'] = $this->db('catatan_perawatan')->where('no_rawat', $row['no_rawat'])->oneArray();
      $row['berkas_digital'] = $this->db('berkas_digital_perawatan')
        ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();

      $row['penilaian_medis_ralan'] = $this->db('penilaian_medis_ralan')
        ->join('dokter', 'dokter.kd_dokter=penilaian_medis_ralan.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();

      $row['penilaian_medis_igd'] = $this->db('penilaian_medis_igd')
        ->join('dokter', 'dokter.kd_dokter=penilaian_medis_igd.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['penilaian_medis_ranap'] = $this->db('penilaian_medis_ranap')
        ->join('dokter', 'dokter.kd_dokter=penilaian_medis_ranap.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['triase_igd'] = [];
      if ($this->gabungNrmTableExists('mlite_triase_igd')) {
        $row['triase_igd'] = $this->db('mlite_triase_igd')
          ->where('no_rawat', $row['no_rawat'])
          ->toArray();
      }

      if (file_exists(UPLOADS . '/lokalis/lokalis_' . convertNoRawat($row['no_rawat']) . '.png')) {
        $row['lokalis'] = url(UPLOADS . '/lokalis/lokalis_' . convertNoRawat($row['no_rawat']) . '.png');
      } else {
        $row['lokalis'] = '';
      }

      $row['penilaian_keperawatan_igd'] = $this->db('penilaian_awal_keperawatan_igd')
        ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_igd.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['penilaian_awal_keperawatan_ralan'] = $this->db('penilaian_awal_keperawatan_ralan')
        ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['penilaian_awal_keperawatan_ranap'] = $this->db('penilaian_awal_keperawatan_ranap')
        ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ranap.nip1')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['catatan_adime_gizi'] = $this->db('catatan_adime_gizi')
        ->join('petugas', 'petugas.nip=catatan_adime_gizi.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['penilaian_ulang_nyeri'] = $this->db('penilaian_ulang_nyeri')
        ->join('petugas', 'petugas.nip=penilaian_ulang_nyeri.nip')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['resume_pasien'] = $this->db('resume_pasien')
        ->join('dokter', 'dokter.kd_dokter=resume_pasien.kd_dokter')
        ->where('no_rawat', $row['no_rawat'])
        ->toArray();

      $row['laporan_operasi'] = $this->db('laporan_operasi')
        ->where('no_rawat', $row['no_rawat'])
        ->desc('tanggal')
        ->toArray();

      $row['mlite_odontogram'] = [];
      if ($this->gabungNrmTableExists('mlite_odontogram')) {
        $row['mlite_odontogram'] = $this->db('mlite_odontogram')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->where('tgl_input', $row['tgl_registrasi'])
          ->desc('tgl_input')
          ->toArray();
      }

      $row['mlite_ohis'] = [];
      if ($this->gabungNrmTableExists('mlite_ohis')) {
        $row['mlite_ohis'] = $this->db('mlite_ohis')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->where('tgl_input', $row['tgl_registrasi'])
          ->desc('tgl_input')
          ->toArray();
      }

      $row['mlite_peta_mukosa'] = [];
      if ($this->gabungNrmTableExists('mlite_peta_mukosa_rongga_mulut')) {
        $row['mlite_peta_mukosa'] = $this->db('mlite_peta_mukosa_rongga_mulut')
          ->where('no_rawat', $row['no_rawat'])
          ->toArray();
      }

      $app_tables = [];
      $row['app_data'] = [];
      if (DBDRIVER == 'mysql') {
        $stmt = $this->db()->pdo()->query("SHOW TABLES LIKE 'rsgm__%'");
        while ($r = $stmt->fetch(\PDO::FETCH_NUM)) {
          $app_tables[] = $r[0];
        }
        foreach ($app_tables as $app_table) {
          $data = $this->db($app_table)->where('no_rawat', $row['no_rawat'])->toArray();
          if (!empty($data)) {
            $row['app_data'][$app_table] = $data;
          }
        }
      }

      $riwayat['reg_periksa'][] = $row;
    }

    return $riwayat;
  }

  public function postCetak()
  {
    $this->db()->pdo()->exec("DELETE FROM `mlite_temporary`");
    $cari = isset_or($_POST['cari'], '');
    $tgl_awal = isset_or($_POST['tgl_awal'], date('Y-m-d'));
    $tgl_akhir = isset_or($_POST['tgl_akhir'], date('Y-m-d'));

    $stmt = $this->db()->pdo()->prepare("INSERT INTO `mlite_temporary` (
        `temp1`,
        `temp2`,
        `temp3`,
        `temp4`,
        `temp5`,
        `temp6`,
        `temp7`,
        `temp8`,
        `temp9`,
        `temp10`,
        `temp11`,
        `temp12`,
        `temp13`,
        `temp14`,
        `temp15`,
        `temp16`,
        `temp17`,
        `temp18`,
        `temp19`,
        `temp20`,
        `temp21`,
        `temp22`,
        `temp23`,
        `temp24`,
        `temp25`,
        `temp26`,
        `temp27`,
        `temp28`,
        `temp29`,
        `temp30`,
        `temp31`,
        `temp32`,
        `temp33`,
        `temp34`,
        `temp35`,
        `temp36`
      )
      SELECT *
      FROM `pasien`
      WHERE (`no_rkm_medis` LIKE ? OR `nm_pasien` LIKE ? OR `alamat` LIKE ?)
      AND `tgl_daftar` BETWEEN ? AND ?
      ");
    $stmt->execute(['%' . $cari . '%', '%' . $cari . '%', '%' . $cari . '%', $tgl_awal, $tgl_akhir]);

    exit();
  }

  public function anyWilayah()
  {
    $show = isset($_GET['show']) ? $_GET['show'] : "";
    $isSqlite = defined('DBDRIVER') && DBDRIVER == 'sqlite';
    switch ($show) {
      default:
        break;
      case "listkabupaten":
        $kd_prop = isset_or($_REQUEST['kd_prop']) ? $_REQUEST['kd_prop'] : (isset_or($_POST['kd_prop']) ? $_POST['kd_prop'] : "");
        $out = [];
        if ($kd_prop !== "") {
          if ($isSqlite) {
            $rows = $this->db()->pdo()->query("SELECT kd_kab, nm_kab FROM kabupaten WHERE SUBSTR(CAST(kd_kab AS TEXT), 1, " . strlen($kd_prop) . ") = " . $this->db()->pdo()->quote($kd_prop) . " ORDER BY CAST(kd_kab AS INTEGER)")->fetchAll(\PDO::FETCH_ASSOC);
          } else {
            $rows = $this->db()->pdo()->query("SELECT kd_kab, nm_kab FROM kabupaten WHERE LEFT(CAST(kd_kab AS CHAR), " . strlen($kd_prop) . ") = " . $this->db()->pdo()->quote($kd_prop) . " ORDER BY CAST(kd_kab AS UNSIGNED)")->fetchAll(\PDO::FETCH_ASSOC);
          }
          foreach ($rows as $r) $out[] = ['kd' => $r['kd_kab'], 'nm' => $r['nm_kab']];
        }
        header('Content-Type: application/json');
        echo json_encode($out);
        break;
      case "listkecamatan":
        $kd_kab = isset_or($_REQUEST['kd_kab']) ? $_REQUEST['kd_kab'] : (isset_or($_POST['kd_kab']) ? $_POST['kd_kab'] : "");
        $out = [];
        if ($kd_kab !== "") {
          if ($isSqlite) {
            $rows = $this->db()->pdo()->query("SELECT kd_kec, nm_kec FROM kecamatan WHERE SUBSTR(CAST(kd_kec AS TEXT), 1, " . strlen($kd_kab) . ") = " . $this->db()->pdo()->quote($kd_kab) . " ORDER BY CAST(kd_kec AS INTEGER)")->fetchAll(\PDO::FETCH_ASSOC);
          } else {
            $rows = $this->db()->pdo()->query("SELECT kd_kec, nm_kec FROM kecamatan WHERE LEFT(CAST(kd_kec AS CHAR), " . strlen($kd_kab) . ") = " . $this->db()->pdo()->quote($kd_kab) . " ORDER BY CAST(kd_kec AS UNSIGNED)")->fetchAll(\PDO::FETCH_ASSOC);
          }
          foreach ($rows as $r) $out[] = ['kd' => $r['kd_kec'], 'nm' => $r['nm_kec']];
        }
        header('Content-Type: application/json');
        echo json_encode($out);
        break;
      case "listkelurahan":
        $kd_kec = isset_or($_REQUEST['kd_kec']) ? $_REQUEST['kd_kec'] : (isset_or($_POST['kd_kec']) ? $_POST['kd_kec'] : "");
        $out = [];
        if ($kd_kec !== "") {
          if ($isSqlite) {
            $rows = $this->db()->pdo()->query("SELECT kd_kel, nm_kel FROM kelurahan WHERE SUBSTR(CAST(kd_kel AS TEXT), 1, " . strlen($kd_kec) . ") = " . $this->db()->pdo()->quote($kd_kec) . " ORDER BY kd_kel")->fetchAll(\PDO::FETCH_ASSOC);
          } else {
            $rows = $this->db()->pdo()->query("SELECT kd_kel, nm_kel FROM kelurahan WHERE LEFT(CAST(kd_kel AS CHAR), " . strlen($kd_kec) . ") = " . $this->db()->pdo()->quote($kd_kec) . " ORDER BY kd_kel")->fetchAll(\PDO::FETCH_ASSOC);
          }
          foreach ($rows as $r) $out[] = ['kd' => $r['kd_kel'], 'nm' => $r['nm_kel']];
        }
        header('Content-Type: application/json');
        echo json_encode($out);
        break;
      case "caripropinsi":
        if (isset($_POST["query"])) {
          $output = '';
          $key = "%" . $_POST["query"] . "%";
          $rows = $this->db('propinsi')->like('nm_prop', $key)->asc('kd_prop')->limit(50)->toArray();
          $output = '';
          if (count($rows)) {
            foreach ($rows as $row) {
              $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_prop"]) . ': ' . htmlspecialchars($row["nm_prop"]) . '</li>';
            }
          }
          echo $output;
        }
        break;
      case "carikabupaten":
        if (isset($_POST["query"])) {
          $output = '';
          $key = "%" . $_POST["query"] . "%";
          $rows = $this->db('kabupaten')->like('nm_kab', $key)->asc('kd_kab')->limit(50)->toArray();
          $output = '';
          if (count($rows)) {
            foreach ($rows as $row) {
              $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_kab"]) . ': ' . htmlspecialchars($row["nm_kab"]) . '</li>';
            }
          }
          echo $output;
        }
        break;
      case "carikecamatan":
        if (isset($_POST["query"])) {
          $output = '';
          $key = "%" . $_POST["query"] . "%";
          $rows = $this->db('kecamatan')->like('nm_kec', $key)->asc('kd_kec')->limit(50)->toArray();
          $output = '';
          if (count($rows)) {
            foreach ($rows as $row) {
              $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_kec"]) . ': ' . htmlspecialchars($row["nm_kec"]) . '</li>';
            }
          }
          echo $output;
        }
        break;
      case "carikelurahan":
        if (isset($_POST["query"])) {
          $output = '';
          $key = "%" . $_POST["query"] . "%";
          $rows = $this->db('kelurahan')->like('nm_kel', $key)->asc('kd_kel')->limit(50)->toArray();
          $output = '';
          if (count($rows)) {
            foreach ($rows as $row) {
              $output .= '<li class="list-group-item link-class">' . htmlspecialchars($row["kd_kel"]) . ': ' . htmlspecialchars($row["nm_kel"]) . '</li>';
            }
          }
          echo $output;
        }
        break;
    }
    exit();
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
      $umur = $y . " Th " . $m . " Bl " . $d . " Hr";
    }
    return $umur;
  }

  public function getExportPDF()
  {
    $query = $_GET['query'] ?? '';
    $tgl_awal = $_GET['tgl_awal'] ?? '';
    $tgl_akhir = $_GET['tgl_akhir'] ?? '';
    $filter = $_GET['filter'] ?? '';

    // Pakai QueryWrapper (lebih aman & konsisten)
    $db = $this->db('pasien');

    if ($tgl_awal !== '' && $tgl_akhir !== '') {
      $db->where('tgl_daftar', '>=', $tgl_awal)->where('tgl_daftar', '<=', $tgl_akhir);
    }

    if ($query !== '') {
      $db->like('nm_pasien', "%{$query}%");
    }

    if ($filter !== '') {
      $db->where('kd_pj', $filter);
    }

    $rows = $db->toArray();

    // Render HTML langsung
    $html = $this->draw('pasien.export.pdf.html', [
      'pasien' => htmlspecialchars_array($rows)
    ]);

    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'orientation' => 'L'
    ]);

    $mpdf->SetHTMLHeader($this->core->setPrintHeader());
    $mpdf->SetHTMLFooter($this->core->setPrintFooter());

    $mpdf->WriteHTML(
      $this->core->setPrintCss(),
      \Mpdf\HTMLParserMode::HEADER_CSS
    );
    $mpdf->WriteHTML(
      $html,
      \Mpdf\HTMLParserMode::HTML_BODY
    );

    $mpdf->Output();
    exit;
  }

  public function getExportXLS()
  {
    echo "Cetak XLS";
    exit();
  }

  public function getJavascript()
  {
    header('Content-type: text/javascript');
    $this->assign['websocket'] = $this->settings->get('settings.websocket');
    $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
    echo $this->draw(MODULES . '/pasien/js/admin/pasien.js', ['mlite' => htmlspecialchars_array($this->assign)]);
    exit();
  }

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));
    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
    $this->core->addJS(url([ADMIN, 'pasien', 'javascript']), 'footer');
  }

  public function getSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'pasien', 'uploadphoto']));
    }
    $set_no_rkm_medis = $this->db('set_no_rkm_medis')->oneArray();
    return $this->draw('settings.html', ['set_no_rkm_medis' => htmlspecialchars_array($set_no_rkm_medis)]);
  }

  public function postSaveSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'pasien', 'uploadphoto']));
    }
    $this->db()->pdo()->exec("DELETE FROM `set_no_rkm_medis`");
    $set_no_rkm_medis = $this->db('set_no_rkm_medis')->save(['no_rkm_medis' => $_POST['set_no_rkm_medis']]);
    if ($set_no_rkm_medis) {
      $this->notify('success', 'Pengaturan telah disimpan');
    } else {
      $this->notify('error', 'Pengaturan gagal disimpan');
    }
    redirect(url([ADMIN, 'pasien', 'settings']));
  }

  public function getCetakPdf()
  {
    $mpdf = new \Mpdf\Mpdf([
      'mode' => 'utf-8',
      'orientation' => 'L',
      'setAutoTopMargin' => 'stretch'
    ]);

    // header khusus halaman pertama
    $mpdf->DefHTMLHeaderByName(
      'page-header',
      $this->core->setPrintHeader()
    );
    $mpdf->SetHTMLFooter($this->core->setPrintFooter());

    // ambil data
    $cetak = $this->db('mlite_temporary')->toArray();

    // inject ke template
    $this->tpl->set('cetak', $cetak);

    // render template (PATH BENAR)
    $html = $this->draw('cetak.pasien.html');

    // CSS
    $mpdf->WriteHTML(
      $this->core->setPrintCss(),
      \Mpdf\HTMLParserMode::HEADER_CSS
    );

    // BODY
    $mpdf->WriteHTML(
      $html,
      \Mpdf\HTMLParserMode::HTML_BODY
    );

    $mpdf->Output();
    exit;
  }

  public function getCetakRiwayatMpdf($no_rkm_medis = null)
  {
    try {
      $username = $this->core->checkAuth('GET');
      if (!$this->core->checkPermission($username, 'can_read', 'pasien')) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
      }

      if (empty($no_rkm_medis)) {
        $no_rkm_medis = isset($_GET['no_rkm_medis']) ? trim((string) $_GET['no_rkm_medis']) : '';
      }
      if (empty($no_rkm_medis)) {
        http_response_code(400);
        echo 'Parameter no_rkm_medis tidak ditemukan. Pastikan anda membuka halaman Riwayat Perawatan Pasien dulu sebelum klik Cetak PDF.';
        exit;
      }

      $data = $this->_getRiwayatData($no_rkm_medis, null, true);
      if (empty($data['pasien'])) {
        http_response_code(404);
        echo 'Data pasien dengan No RM ' . htmlspecialchars($no_rkm_medis) . ' tidak ditemukan.';
        exit;
      }

      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4-L',
        'margin_left' => 10,
        'margin_right' => 10,
        'margin_top' => 15,
        'margin_bottom' => 15
      ]);

      $html = $this->_renderHtmlRiwayat($data);
      $mpdf->WriteHTML($html);

      $safeRm = preg_replace('/[^A-Za-z0-9]/', '', (string) $no_rkm_medis);
      $fileName = 'Riwayat_Perawatan_' . $safeRm . '.pdf';

      header('Content-Type: application/pdf');
      header('Content-Disposition: inline; filename="' . $fileName . '"');
      $mpdf->Output();
      exit;
    } catch (\Throwable $e) {
      http_response_code(500);
      header('Content-Type: text/plain; charset=utf-8');
      echo 'Error generate PDF: ' . $e->getMessage() . "\n";
      if (defined('DEV_MODE') && DEV_MODE) {
        echo "\nFile: " . $e->getFile() . ' Line: ' . $e->getLine() . "\n";
        echo "\nTrace:\n" . $e->getTraceAsString() . "\n";
      }
      exit;
    }
  }

  public function getExcel()
  {
    $file = "data.pasien.xls";
    $html = file_get_contents(url(ADMIN . '/tmp/cetak.pasien.html'));
    header("Content-type: application/vnd-ms-excel");
    header("Content-Disposition: attachment; filename=$file");
    echo "<!DOCTYPE html><html><head></head><body>";
    echo $html;
    echo "</body></html>";
    exit();
  }

  /**
   * API Routes
   */
  public function apiList()
  {

    if (isset($_SERVER['HTTP_X_API_KEY'])) {
      $username = $this->core->checkAuth('GET');
      if (!$this->core->checkPermission($username, 'can_read', 'pasien')) {
        return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
      }
    }

    $perpage = intval($_GET['per_page'] ?? 10);
    if ($perpage <= 0)
      $perpage = 10;

    $page = intval($_GET['page'] ?? 1);
    if ($page <= 0)
      $page = 1;

    $offset = ($page - 1) * $perpage;
    $phrase = trim((string) ($_GET['s'] ?? ''));

    $tgl_awal = $_GET['tgl_awal'] ?? '';
    $tgl_akhir = $_GET['tgl_akhir'] ?? '';

    $query = $this->db('pasien')->desc('no_rkm_medis');

    // filter tanggal (AMAN & konsisten)
    if ($tgl_awal !== '' && $tgl_akhir !== '') {
      $query
        ->where('tgl_daftar', '>=', $tgl_awal)
        ->where('tgl_daftar', '<=', $tgl_akhir);
    }

    // filter pencarian (DIGROUP)
    if ($phrase !== '') {
      $query->where(function ($st) use ($phrase) {
        $st->like('no_rkm_medis', "%$phrase%")
          ->orLike('nm_pasien', "%$phrase%")
          ->orLike('alamat', "%$phrase%")
          ->orLike('no_ktp', "%$phrase%")
          ->orLike('no_peserta', "%$phrase%")
          ->orLike('no_tlp', "%$phrase%");
      });
    }

    $total = $query->count();
    $rows = $query->offset($offset)->limit($perpage)->toArray();


    // Add extra data for display
    $pasien = [];
    $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
    $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();

    foreach ($rows as $row) {
      // Add extra URLs
      if (!isset($_SERVER['HTTP_X_API_KEY'])) {
        $row['cekbynokartu'] = url([ADMIN, 'pasien', 'vclaim_bynokartu', $row['no_peserta'], date('Y-m-d')]);
        $row['cekbynik'] = url([ADMIN, 'pasien', 'vclaim_bynik', $row['no_ktp'], date('Y-m-d')]);
        $row['pcare_bynokartu'] = url([ADMIN, 'pasien', 'pcare_bynokartu', $row['no_peserta']]);
        $row['pcare_bynik'] = url([ADMIN, 'pasien', 'pcare_bynik', $row['no_ktp']]);
        $row['oral_diagnostic'] = url([ADMIN, 'oral_diagnostic', 'data']) . '&no_rkm_medis=' . $row['no_rkm_medis'];
        $row['igd'] = url([ADMIN, 'igd', 'data']) . '&no_rkm_medis=' . $row['no_rkm_medis'];
        $row['rawat_jalan'] = url([ADMIN, 'rawat_jalan', 'data']) . '&no_rkm_medis=' . $row['no_rkm_medis'];
        $row['riwayatperawatan'] = url([ADMIN, 'pasien', 'riwayatperawatan', $row['no_rkm_medis']]);
        $row['folder'] = url([ADMIN, 'pasien', 'folder', $row['no_rkm_medis']]);
      }

      $pasien[] = $row;
    }

    $meta = [
      'page' => $page,
      'per_page' => $perpage,
      'total' => $total,
    ];

    if (!isset($_SERVER['HTTP_X_API_KEY'])) {
      $meta['cek_vclaim'] = $cek_vclaim ? true : false;
      $meta['cek_pcare'] = $cek_pcare ? true : false;
      $meta['active_modules'] = [
        'oral_diagnostic' => $this->core->ActiveModule('oral_diagnostic'),
        'igd' => $this->core->ActiveModule('igd')
      ];
    }

    return [
      'status' => 'success',
      'data' => $pasien,
      'meta' => $meta
    ];
  }

  public function apiShow($no_rkm_medis = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'pasien')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rkm_medis) {
      return ['status' => 'error', 'message' => 'no_rkm_medis required'];
    }
    $row = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
    if (!$row) {
      return ['status' => 'error', 'message' => 'Not found'];
    }
    return ['status' => 'success', 'data' => $row];
  }

  public function apiCreate()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'pasien')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    if (empty($input['nm_pasien'])) {
      return ['status' => 'error', 'message' => 'nm_pasien required'];
    }

    if (empty($input['no_rkm_medis'])) {
      $input['no_rkm_medis'] = $this->core->setNoRM();
    } else {
      $exists = $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray();
      if ($exists) {
        return ['status' => 'error', 'message' => 'no_rkm_medis exists'];
      }
    }

    // Set default values for required fields
    $defaults = [
      'nm_ibu' => '-',
      'alamat' => '-',
      'gol_darah' => '-',
      'pekerjaan' => '-',
      'stts_nikah' => 'BELUM MENIKAH',
      'agama' => 'ISLAM',
      'tgl_daftar' => date('Y-m-d'),
      'no_tlp' => '-',
      'umur' => '0 Th 0 Bl 0 Hr',
      'pnd' => '-',
      'keluarga' => 'AYAH',
      'namakeluarga' => '-',
      'kd_pj' => 'UMUM',
      'no_peserta' => '-',
      'kd_kel' => '1',
      'kd_kec' => '1',
      'kd_kab' => '1',
      'pekerjaanpj' => '-',
      'alamatpj' => '-',
      'kelurahanpj' => '-',
      'kecamatanpj' => '-',
      'kabupatenpj' => '-',
      'perusahaan_pasien' => '-',
      'suku_bangsa' => '1',
      'bahasa_pasien' => '1',
      'cacat_fisik' => '1',
      'email' => '-',
      'nip' => '-',
      'kd_prop' => '1',
      'propinsipj' => '-',
      'tmp_lahir' => '-',
      'tgl_lahir' => date('Y-m-d'),
      'jk' => 'L',
      'no_ktp' => '-'
    ];

    foreach ($defaults as $key => $value) {
      if (empty($input[$key])) {
        $input[$key] = $value;
      }
    }

    // Calculate umur if tgl_lahir provided
    if (!empty($input['tgl_lahir'])) {
      $input['umur'] = $this->hitungUmur($input['tgl_lahir']);
    }

    $input['tgl_daftar'] = date('Y-m-d');

    try {
      $saved = $this->db('pasien')->save($input);
      if ($saved) {
        $this->db()->pdo()->exec("UPDATE set_no_rkm_medis SET no_rkm_medis='{$input['no_rkm_medis']}'");
        return ['status' => 'success', 'data' => $input];
      } else {
        $errorInfo = $this->db()->pdo()->errorInfo();
        return ['status' => 'error', 'message' => 'Failed to create: ' . ($errorInfo[2] ?? 'Unknown error')];
      }
    } catch (\PDOException $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }

  public function apiUpdate($no_rkm_medis = null)
  {
    $username = $this->core->checkAuth('POST'); // Use POST for update if PUT not supported
    if (!$this->core->checkPermission($username, 'can_update', 'pasien')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rkm_medis) {
      return ['status' => 'error', 'message' => 'no_rkm_medis required'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input))
      $input = $_POST;

    $exists = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
    if (!$exists) {
      return ['status' => 'error', 'message' => 'Not found'];
    }

    $input['no_rkm_medis'] = $no_rkm_medis;
    $updated = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->update($input);

    if ($updated) {
      return ['status' => 'success', 'message' => 'Updated'];
    } else {
      return ['status' => 'error', 'message' => 'Failed to update'];
    }
  }

  public function apiDelete($no_rkm_medis = null)
  {
    $username = $this->core->checkAuth('DELETE');
    if (!$this->core->checkPermission($username, 'can_delete', 'pasien')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if (!$no_rkm_medis) {
      return ['status' => 'error', 'message' => 'no_rkm_medis required'];
    }

    try {
      $deleted = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->delete();
      if ($deleted) {
        return ['status' => 'success', 'message' => 'Deleted'];
      } else {
        return ['status' => 'error', 'message' => 'Failed to delete'];
      }
    } catch (\Throwable $e) {
      $message = $e->getMessage();
      $message = preg_replace('/`[^`]+`\./', '', $message);
      return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
    }
  }



}
