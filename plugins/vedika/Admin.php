<?php

namespace Plugins\Vedika;

use Systems\AdminModule;
use Systems\Lib\BpjsService;
use LZCompressor\LZString;

class Admin extends AdminModule
{
  private $_uploads = WEBAPPS_PATH . '/berkasrawat/pages/upload';

  protected $consid;
  protected $secretkey;
  protected $user_key;
  protected $api_url;
  protected $assign;

  public function init()
  {
    $this->consid = $this->settings->get('settings.BpjsConsID');
    $this->secretkey = $this->settings->get('settings.BpjsSecretKey');
    $this->user_key = $this->settings->get('settings.BpjsUserKey');
    $this->api_url = $this->settings->get('settings.BpjsApiUrl');
  }

  public function navigation()
  {
    return [
      'Manage' => 'manage',
      'Index' => 'data',
      'Lengkap' => 'lengkap',
      'Pengajuan' => 'pengajuan',
      'Perbaikan' => 'perbaikan',
      'IDR Codes' => 'idrcodes',
      'INACBG Codes' => 'inacbgcodes',
      'Mapping Inacbgs' => 'mappinginacbgs',
      'Bridging Eklaim' => 'bridgingeklaim',
      'Logs e-Klaim' => 'logseklaim',
      'User Vedika' => 'uservedika',
      'Pengaturan' => 'settings',
    ];
  }

  public function apiList()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $columnIndex = $_GET['order'][0]['column'] ?? 0;
    $columnName = $_GET['columns'][$columnIndex]['data'] ?? 'tanggal';
    $columnSortOrder = $_GET['order'][0]['dir'] ?? 'desc';
    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

    $carabayar = str_replace(",","','", $this->settings->get('vedika.carabayar'));
    $type = $_GET['type'] ?? 'ralan';

    $params = [];

    if ($type == 'ranap') {
        $sql = "SELECT reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, kamar_inap.tgl_keluar, kamar_inap.jam_keluar, kamar_inap.kd_kamar 
            FROM reg_periksa, pasien, dokter, poliklinik, penjab, kamar_inap 
            WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            AND reg_periksa.no_rawat = kamar_inap.no_rawat 
            AND reg_periksa.kd_dokter = dokter.kd_dokter 
            AND reg_periksa.kd_poli = poliklinik.kd_poli 
            AND reg_periksa.kd_pj = penjab.kd_pj 
            AND penjab.kd_pj IN ('$carabayar') 
            AND kamar_inap.tgl_keluar BETWEEN :tgl_awal AND :tgl_akhir 
            AND reg_periksa.status_lanjut = 'Ranap'";
        $params[':tgl_awal'] = $tgl_awal;
        $params[':tgl_akhir'] = $tgl_akhir;
    } else {
        $sql = "SELECT reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
            FROM reg_periksa, pasien, dokter, poliklinik, penjab 
            WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            AND reg_periksa.kd_dokter = dokter.kd_dokter 
            AND reg_periksa.kd_poli = poliklinik.kd_poli 
            AND reg_periksa.kd_pj = penjab.kd_pj 
            AND penjab.kd_pj IN ('$carabayar') 
            AND reg_periksa.tgl_registrasi BETWEEN :tgl_awal AND :tgl_akhir 
            AND reg_periksa.status_lanjut = 'Ralan' 
            AND reg_periksa.no_rawat NOT IN (SELECT no_rawat FROM mlite_vedika)";
        $params[':tgl_awal'] = $tgl_awal;
        $params[':tgl_akhir'] = $tgl_akhir;
    }

    if (!empty($searchValue)) {
      $sql .= " AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3)";
      $params[':search1'] = "%$searchValue%";
      $params[':search2'] = "%$searchValue%";
      $params[':search3'] = "%$searchValue%";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    // Order and Limit
    //$sql .= " ORDER BY $columnName $columnSortOrder LIMIT $start, $length";
    $sql .= " LIMIT " . intval($start) . ", " . intval($length);

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $data = [];
    if (count($rows)) {
      foreach ($rows as $row) {
        $berkas_digital = $this->db('berkas_digital_perawatan')
          ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
          ->where('berkas_digital_perawatan.no_rawat', $row['no_rawat'])
          ->asc('master_berkas_digital.nama')
          ->toArray();

        $row = htmlspecialchars_array($row);
        $row['no_sep'] = $this->_getSEPInfo('no_sep', $row['no_rawat']);
        $row['no_peserta'] = $this->_getSEPInfo('no_kartu', $row['no_rawat']);
        $row['no_rujukan'] = $this->_getSEPInfo('no_rujukan', $row['no_rawat']);
        $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['nm_penyakit'] = $this->_getDiagnosa('nm_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['kode'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
        $row['deskripsi_panjang'] = $this->_getProsedur('deskripsi_panjang', $row['no_rawat'], $row['status_lanjut']);
        $row['berkas_digital'] = $berkas_digital;
        // $row['formSepURL'] = url([ADMIN, 'vedika', 'formsepvclaim', '?no_rawat=' . $row['no_rawat']]);
        // $row['pdfURL'] = url([ADMIN, 'vedika', 'pdf', $this->convertNorawat($row['no_rawat'])]);
        // $row['setstatusURL']  = url([ADMIN, 'vedika', 'setstatus', $this->_getSEPInfo('no_sep', $row['no_rawat'])]);
        $row['status_pengajuan'] = $this->db('mlite_vedika')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('id')->limit(1)->toArray();
        // $row['berkasPasien'] = url([ADMIN, 'vedika', 'berkaspasien', $this->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat'])]);
        // $row['berkasPerawatan'] = url([ADMIN, 'vedika', 'berkasperawatan', $this->convertNorawat($row['no_rawat'])]);
        if ($row['status_lanjut'] == 'Ranap') {
          $_get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', $row['no_rawat'])->limit(1)->desc('tgl_keluar')->toArray();
          $row['tgl_registrasi'] = $_get_kamar_inap[0]['tgl_keluar'];
          $row['jam_reg'] = $_get_kamar_inap[0]['jam_keluar'];
          $get_kamar = $this->db('kamar')->where('kd_kamar', $_get_kamar_inap[0]['kd_kamar'])->oneArray();
          $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
          $row['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
          $row['nm_dokter'] = $this->db('dpjp_ranap')
            ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
            ->where('no_rawat', $row['no_rawat'])
            ->toArray();
        }
        $data[] = $row;
      }
    }

    return [
      "status" => "success",
      "data" => $data,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

  public function apiShow($nosep = null)
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if(!$nosep) {
      return ['status' => 'error', 'message' => 'No SEP missing'];
    }

    $row = $this->db('bridging_sep')
      ->join('reg_periksa', 'reg_periksa.no_rawat=bridging_sep.no_rawat')
      ->where('bridging_sep.no_sep', $nosep)
      ->oneArray();

    if($row) {
      $result = $this->_getRiwayatData($row['no_rkm_medis'], convertNorawat($row['no_rawat']));
      return ['status' => 'success', 'data' => htmlspecialchars_array($result)];
    } else {
      return ['status' => 'error', 'message' => 'Not found'];
    }
  }

  public function apiCreate()
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_create', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;

    if (empty($input['no_rkm_medis']) || empty($input['no_rawat']) || empty($input['nosep'])) {
      return ['status' => 'error', 'message' => 'Data incomplete'];
    }

    $input['tanggal'] = date('Y-m-d');
    $input['username'] = $this->core->getUserInfo('username', null, true);

    $row = $this->db('reg_periksa')->where('no_rawat', $input['no_rawat'])->oneArray();
    if(!$row) {
      return ['status' => 'error', 'message' => 'No Rawat not found'];
    }

    try {
      $this->db('mlite_vedika')->save([
        'tanggal' => date('Y-m-d'),
        'no_rkm_medis' => $input['no_rkm_medis'],
        'no_rawat' => $input['no_rawat'],
        'tgl_registrasi' => $row['tgl_registrasi'],
        'nosep' => $input['nosep'],
        'jenis' => $row['status_lanjut'],
        'status' => $input['status'],
        'username' => $input['username'],
      ]);
      
      // Also save feedback/log if needed
      if(isset($input['catatan'])) {
          $this->db('mlite_vedika_feedback')->save([
            'nosep' => $input['nosep'],
            'tanggal' => date('Y-m-d'),
            'catatan' => ($input['status'] ?? '') .' - '.$input['catatan'],
            'username' => $input['username']
          ]);
      }

      return ['status' => 'created', 'data' => $input];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiUpdate($nosep = null)
  {
    $username = $this->core->checkAuth('POST');
    if (!$this->core->checkPermission($username, 'can_update', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if(!$nosep) {
      return ['status' => 'error', 'message' => 'No SEP missing'];
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;

    try {
      $this->db('mlite_vedika')->where('nosep', $nosep)->save([
        'status' => $input['status'],
        'username' => $this->core->getUserInfo('username', null, true) 
      ]);
      
      if(isset($input['catatan']) && isset($input['status'])) {
          $this->db('mlite_vedika_feedback')->save([
            'nosep' => $nosep,
            'tanggal' => date('Y-m-d'),
            'catatan' => $input['status'].' - '.$input['catatan'],
            'username' => $this->core->getUserInfo('username', null, true)
          ]);
      }
      
      return ['status' => 'updated', 'data' => $input];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiDelete($nosep = null)
  {
    $username = $this->core->checkAuth('DELETE');
    if (!$this->core->checkPermission($username, 'can_delete', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    if(!$nosep) {
      return ['status' => 'error', 'message' => 'No SEP missing'];
    }

    try {
      $this->db('mlite_vedika')->where('nosep', $nosep)->delete();
      return ['status' => 'deleted', 'nosep' => $nosep];
    } catch (\PDOException $e) {
      return ['status' => 'error', 'message' => $e->getMessage()];
    }
  }

  public function apiLengkap()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

    $type = $_GET['type'] ?? 'ralan';

    if ($type == 'ranap') {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, kamar_inap.tgl_keluar, kamar_inap.jam_keluar, kamar_inap.kd_kamar 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            JOIN kamar_inap ON reg_periksa.no_rawat = kamar_inap.no_rawat 
            WHERE mlite_vedika.status = 'Lengkap' 
            AND mlite_vedika.jenis = '1' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND kamar_inap.tgl_keluar BETWEEN :tgl_awal AND :tgl_akhir";
    } else {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            WHERE mlite_vedika.status = 'Lengkap' 
            AND mlite_vedika.jenis = '2' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND mlite_vedika.tgl_registrasi BETWEEN :tgl_awal AND :tgl_akhir";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $params = [
        ':search1' => '%' . $searchValue . '%',
        ':search2' => '%' . $searchValue . '%',
        ':search3' => '%' . $searchValue . '%',
        ':tgl_awal' => $tgl_awal,
        ':tgl_akhir' => $tgl_akhir
    ];
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    $sql .= " ORDER BY mlite_vedika.nosep ASC LIMIT ".(int)$start.", ".(int)$length;

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    return [
      "status" => "success",
      "data" => $rows,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

  public function apiPengajuan()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

    $type = $_GET['type'] ?? 'ralan';

    if ($type == 'ranap') {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, kamar_inap.tgl_keluar, kamar_inap.jam_keluar, kamar_inap.kd_kamar 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            JOIN kamar_inap ON reg_periksa.no_rawat = kamar_inap.no_rawat 
            WHERE mlite_vedika.status = 'Pengajuan' 
            AND mlite_vedika.jenis = '1' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND kamar_inap.tgl_keluar BETWEEN :tgl_awal AND :tgl_akhir";
    } else {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            WHERE mlite_vedika.status = 'Pengajuan' 
            AND mlite_vedika.jenis = '2' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND mlite_vedika.tgl_registrasi BETWEEN :tgl_awal AND :tgl_akhir";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $params = [
        ':search1' => '%' . $searchValue . '%',
        ':search2' => '%' . $searchValue . '%',
        ':search3' => '%' . $searchValue . '%',
        ':tgl_awal' => $tgl_awal,
        ':tgl_akhir' => $tgl_akhir
    ];
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    $sql .= " ORDER BY mlite_vedika.nosep ASC LIMIT ".(int)$start.", ".(int)$length;

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    return [
      "status" => "success",
      "data" => $rows,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

  public function apiPerbaikan()
  {
    $username = $this->core->checkAuth('GET');
    if (!$this->core->checkPermission($username, 'can_read', 'vedika')) {
      return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
    }

    $draw = $_GET['draw'] ?? 0;
    $start = $_GET['start'] ?? 0;
    $length = $_GET['length'] ?? 10;
    $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

    $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
    $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

    $type = $_GET['type'] ?? 'ralan';

    if ($type == 'ranap') {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, kamar_inap.tgl_keluar, kamar_inap.jam_keluar, kamar_inap.kd_kamar 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            JOIN kamar_inap ON reg_periksa.no_rawat = kamar_inap.no_rawat 
            WHERE mlite_vedika.status = 'Perbaiki' 
            AND mlite_vedika.jenis = '1' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND kamar_inap.tgl_keluar BETWEEN :tgl_awal AND :tgl_akhir";
    } else {
        $sql = "SELECT mlite_vedika.*, reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
            FROM mlite_vedika 
            JOIN reg_periksa ON mlite_vedika.no_rawat = reg_periksa.no_rawat
            JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
            JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
            JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
            JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj 
            WHERE mlite_vedika.status = 'Perbaiki' 
            AND mlite_vedika.jenis = '2' 
            AND (mlite_vedika.no_rkm_medis LIKE :search1 OR mlite_vedika.no_rawat LIKE :search2 OR mlite_vedika.nosep LIKE :search3) 
            AND mlite_vedika.tgl_registrasi BETWEEN :tgl_awal AND :tgl_akhir";
    }

    $stmt = $this->db()->pdo()->prepare($sql);
    $params = [
        ':search1' => '%' . $searchValue . '%',
        ':search2' => '%' . $searchValue . '%',
        ':search3' => '%' . $searchValue . '%',
        ':tgl_awal' => $tgl_awal,
        ':tgl_akhir' => $tgl_akhir
    ];
    $stmt->execute($params);
    $totalRecords = $stmt->rowCount();

    $sql .= " ORDER BY mlite_vedika.nosep ASC LIMIT ".(int)$start.", ".(int)$length;

    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    return [
      "status" => "success",
      "data" => $rows,
      "meta" => [
        "page" => floor($start / $length) + 1,
        "per_page" => intval($length),
        "total" => $totalRecords
      ]
    ];
  }

    private function _getRiwayatData($no_rkm_medis, $no_rawat = null)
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
        $row['pemeriksaan_ralan'] = $this->db('pemeriksaan_ralan')->where('no_rawat', $row['no_rawat'])->toArray();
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
          ->where('no_rawat', $row['no_rawat'])
          ->desc('tgl_perawatan')
        ->desc('jam_rawat')
          ->toArray();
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

        $row['periksa_lab'] = [];
        foreach ($rows_periksa_lab as $value) {
          $value['detail_periksa_lab'] = $this->db('detail_periksa_lab')
            ->join('template_laboratorium', 'template_laboratorium.id_template=detail_periksa_lab.id_template')
            ->where('detail_periksa_lab.no_rawat', $value['no_rawat'])
            ->where('detail_periksa_lab.kd_jenis_prw', $value['kd_jenis_prw'])
            ->where('tgl_periksa', $value['tgl_periksa'])
            ->where('jam', $value['jam'])
            ->toArray();
          $row['periksa_lab'][] = $value;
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

        $row['triase_igd'] = $this->db('mlite_triase_igd')
          ->where('no_rawat', $row['no_rawat'])
          ->desc('tgl_triase')
          ->toArray();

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

        $row['mlite_odontogram'] = $this->db('mlite_odontogram')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->where('tgl_input', $row['tgl_registrasi'])
          ->desc('tgl_input')
          ->toArray();

        $riwayat['reg_periksa'][] = $row;
      }
      
      return $riwayat;
    }

  public function getManage()
  {
    $this->_addHeaderFiles();
    $this->core->addJS(url(BASE_DIR.'/assets/jscripts/Chart.bundle.min.js'));
    $carabayar = str_replace(",","','", $this->settings->get('vedika.carabayar'));
    $carabayarArr = explode(',', $carabayar); 
    $inPlaceholders = implode(',', array_fill(0, count($carabayarArr), '?'));
    $stats['Chart'] = $this->Chart();
    $date = $this->settings->get('vedika.periode');
    if(isset($_GET['periode']) && $_GET['periode'] !=''){
      $date = $_GET['periode'];
    }

    // Validasi dan normalisasi format tanggal
    if (strlen($date) == 7 && preg_match('/^\d{4}-\d{2}$/', $date)) {
        // Format YYYY-MM, konversi ke YYYY-MM-01
        $date = $date . '-01';
    } elseif (strlen($date) == 4 && preg_match('/^\d{4}$/', $date)) {
        // Format YYYY, konversi ke YYYY-01-01
        $date = $date . '-01-01';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        // Format tidak valid, gunakan bulan current
        $date = date('Y-m-01');
    }

    // Cache key untuk statistik
    $cache_key = 'vedika_stats_' . md5($date . $carabayar);
    
    // Cek cache terlebih dahulu
    if(function_exists('apcu_fetch') && \apcu_exists($cache_key)) {
      $stats = array_merge($stats, \apcu_fetch($cache_key));
    } else {
      // Optimized single query untuk semua statistik klaim
      if (DBDRIVER === 'sqlite') {
          $addMonth = "date(?, '+1 month')";
      } else { // mysql
          $addMonth = "DATE_ADD(?, INTERVAL 1 MONTH)";
      }

      $sql_klaim = "
      SELECT 
        COUNT(CASE 
          WHEN reg_periksa.status_lanjut = 'Ralan' 
          THEN 1 
        END) AS KlaimRalan,

        COUNT(CASE 
          WHEN reg_periksa.status_lanjut = 'Ranap' 
              AND kamar_inap.no_rawat IS NOT NULL 
          THEN 1 
        END) AS KlaimRanap

      FROM reg_periksa
      JOIN penjab 
        ON reg_periksa.kd_pj = penjab.kd_pj

      LEFT JOIN kamar_inap 
        ON reg_periksa.no_rawat = kamar_inap.no_rawat
      AND kamar_inap.tgl_keluar >= ?
      AND kamar_inap.tgl_keluar < $addMonth

      WHERE penjab.kd_pj IN ($inPlaceholders)
      AND (
        (
          reg_periksa.status_lanjut = 'Ralan'
          AND reg_periksa.tgl_registrasi >= ?
          AND reg_periksa.tgl_registrasi < $addMonth
        )
        OR
        (
          reg_periksa.status_lanjut = 'Ranap'
          AND kamar_inap.no_rawat IS NOT NULL
        )
      )
      ";

      $params_klaim = [];

      /* 1–2: untuk kamar_inap */
      $params_klaim[] = $date;
      $params_klaim[] = $date;

      /* 3: IN (...) carabayar */
      foreach ($carabayarArr as $pj) {
          $params_klaim[] = $pj;
      }

      /* 4–5: tgl_registrasi */
      $params_klaim[] = $date;
      $params_klaim[] = $date;

      $stmt_klaim = $this->db()->pdo()->prepare($sql_klaim);
      $stmt_klaim->execute($params_klaim);      
      $klaim_result = $stmt_klaim->fetch(\PDO::FETCH_ASSOC);
      
      $stats['KlaimRalan'] = (int)$klaim_result['KlaimRalan'];
      $stats['KlaimRanap'] = (int)$klaim_result['KlaimRanap'];
      $stats['totalKlaim'] = $stats['KlaimRalan'] + $stats['KlaimRanap'];

      // Optimized query untuk statistik vedika dengan JOIN instead of subquery
      $sql_vedika = "
      SELECT 
        COUNT(CASE 
          WHEN v.status = 'Lengkap' AND v.jenis = '2' 
          THEN 1 
        END) AS LengkapRalan,

        COUNT(CASE 
          WHEN v.status = 'Lengkap' 
              AND v.jenis = '1' 
              AND ki.no_rawat IS NOT NULL 
          THEN 1 
        END) AS LengkapRanap,

        COUNT(CASE 
          WHEN v.status = 'Pengajuan' AND v.jenis = '2' 
          THEN 1 
        END) AS PengajuanRalan,

        COUNT(CASE 
          WHEN v.status = 'Pengajuan' 
              AND v.jenis = '1' 
              AND ki.no_rawat IS NOT NULL 
          THEN 1 
        END) AS PengajuanRanap,

        COUNT(CASE 
          WHEN v.status = 'Perbaiki' 
              AND v.jenis = '2' 
              AND uv.username IS NOT NULL 
          THEN 1 
        END) AS PerbaikanRalan,

        COUNT(CASE 
          WHEN v.status = 'Perbaiki' 
              AND v.jenis = '2' 
              AND uv.username IS NULL 
          THEN 1 
        END) AS PerbaikanRalan1,

        COUNT(CASE 
          WHEN v.status = 'Perbaiki' 
              AND v.jenis = '1' 
              AND ki.no_rawat IS NOT NULL 
              AND uv.username IS NOT NULL 
          THEN 1 
        END) AS PerbaikanRanap,

        COUNT(CASE 
          WHEN v.status = 'Perbaiki' 
              AND v.jenis = '1' 
              AND ki.no_rawat IS NOT NULL 
              AND uv.username IS NULL 
          THEN 1 
        END) AS PerbaikanRanap1

      FROM mlite_vedika v

      LEFT JOIN kamar_inap ki 
        ON v.no_rawat = ki.no_rawat
      AND ki.tgl_keluar >= ?
      AND ki.tgl_keluar < $addMonth

      LEFT JOIN mlite_users_vedika uv 
        ON v.username = uv.username

      WHERE v.tgl_registrasi >= ?
        AND v.tgl_registrasi < $addMonth
      ";
      
      $stmt_vedika = $this->db()->pdo()->prepare($sql_vedika);
      $stmt_vedika->execute([$date, $date, $date, $date]);
      $vedika_result = $stmt_vedika->fetch(\PDO::FETCH_ASSOC);
      
      $stats['LengkapRalan'] = (int)$vedika_result['LengkapRalan'];
      $stats['LengkapRanap'] = (int)$vedika_result['LengkapRanap'];
      $stats['totalLengkap'] = $stats['LengkapRalan'] + $stats['LengkapRanap'];
      
      $stats['PengajuanRalan'] = (int)$vedika_result['PengajuanRalan'];
      $stats['PengajuanRanap'] = (int)$vedika_result['PengajuanRanap'];
      $stats['totalPengajuan'] = $stats['PengajuanRalan'] + $stats['PengajuanRanap'];
      
      $stats['PerbaikanRalan'] = (int)$vedika_result['PerbaikanRalan'];
      $stats['PerbaikanRalan1'] = (int)$vedika_result['PerbaikanRalan1'];
      $stats['PerbaikanRanap'] = (int)$vedika_result['PerbaikanRanap'];
      $stats['PerbaikanRanap1'] = (int)$vedika_result['PerbaikanRanap1'];
      $stats['totalPerbaikan'] = $stats['PerbaikanRalan'] + $stats['PerbaikanRanap'];
      
      $stats['rencanaRalan'] = $stats['KlaimRalan'];
      $stats['rencanaRanap'] = $stats['KlaimRanap'];
      
      // Cache hasil untuk 5 menit
      if(function_exists('apcu_store')) {
        $cache_data = [
          'KlaimRalan' => $stats['KlaimRalan'],
          'KlaimRanap' => $stats['KlaimRanap'],
          'totalKlaim' => $stats['totalKlaim'],
          'LengkapRalan' => $stats['LengkapRalan'],
          'LengkapRanap' => $stats['LengkapRanap'],
          'totalLengkap' => $stats['totalLengkap'],
          'PengajuanRalan' => $stats['PengajuanRalan'],
          'PengajuanRanap' => $stats['PengajuanRanap'],
          'totalPengajuan' => $stats['totalPengajuan'],
          'PerbaikanRalan' => $stats['PerbaikanRalan'],
          'PerbaikanRalan1' => $stats['PerbaikanRalan1'],
          'PerbaikanRanap' => $stats['PerbaikanRanap'],
          'PerbaikanRanap1' => $stats['PerbaikanRanap1'],
          'totalPerbaikan' => $stats['totalPerbaikan'],
          'rencanaRalan' => $stats['rencanaRalan'],
          'rencanaRanap' => $stats['rencanaRanap']
        ];
        \apcu_store($cache_key, $cache_data, 300); // Cache 5 menit
      }
    }

    $sub_modules = [
      ['name' => 'Index', 'url' => url([ADMIN, 'vedika', 'data']), 'icon' => 'code', 'desc' => 'Index Vedika'],
      ['name' => 'Lengkap', 'url' => url([ADMIN, 'vedika', 'lengkap']), 'icon' => 'code', 'desc' => 'Index Lengkap Vedika'],
      ['name' => 'Pengajuan', 'url' => url([ADMIN, 'vedika', 'pengajuan']), 'icon' => 'code', 'desc' => 'Index Pengajuan Vedika'],
      ['name' => 'Perbaikan', 'url' => url([ADMIN, 'vedika', 'perbaikan']), 'icon' => 'code', 'desc' => 'Index Perbaikan Vedika'],
      ['name' => 'IDR Codes', 'url' => url([ADMIN, 'vedika', 'idrcodes']), 'icon' => 'code', 'desc' => 'Index IDR Codes'],
      ['name' => 'INACBG Codes', 'url' => url([ADMIN, 'vedika', 'inacbgcodes']), 'icon' => 'code', 'desc' => 'Index INACBG Codes'],
      ['name' => 'Mapping Inacbgs', 'url' => url([ADMIN, 'vedika', 'mappinginacbgs']), 'icon' => 'code', 'desc' => 'Pengaturan Mapping Inacbgs'],
      ['name' => 'Bridging Eklaim', 'url' => url([ADMIN, 'vedika', 'bridgingeklaim']), 'icon' => 'code', 'desc' => 'Bridging Eklaim'],
      ['name' => 'Logs e-Klaim', 'url' => url([ADMIN, 'vedika', 'logseklaim']), 'icon' => 'code', 'desc' => 'Logs e-Klaim'],
      ['name' => 'User Vedika', 'url' => url([ADMIN, 'vedika', 'users']), 'icon' => 'code', 'desc' => 'User Vedika'],
      ['name' => 'Pengaturan', 'url' => url([ADMIN, 'vedika', 'settings']), 'icon' => 'code', 'desc' => 'Pengaturan Vedika'],
    ];
    return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules), 'stats' => htmlspecialchars_array($stats), 'periode' => htmlspecialchars_array($date)]);
  }

  public function Chart()
  {

      $query = $this->db('reg_periksa')
          ->select([
            'count'       => 'COUNT(DISTINCT kd_pj)',
            'tgl_registrasi'     => 'tgl_registrasi',
          ])
          ->where('tgl_registrasi', '>=', date('Y-m-01'))
          ->group('tgl_registrasi')
          ->desc('tgl_registrasi');


          $data = $query->toArray();

          $return = [
              'labels'  => [],
              'visits'  => [],
          ];

          foreach ($data as $value) {
              $return['labels'][] = $value['tgl_registrasi'];
              $return['visits'][] = $value['count'];
          }

      return $return;
  }

  public function anyIndex($type = 'ralan', $page = 1)
  {
    redirect(url([ADMIN, 'vedika', 'data']));
  }

  public function anyData($type = 'ralan', $page = 1)
  {
    if (isset($_POST['submit'])) {
      if (!$this->db('mlite_vedika')->where('nosep', $_POST['nosep'])->oneArray()) {
        $simpan_status = $this->db('mlite_vedika')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $_POST['no_rkm_medis'],
          'no_rawat' => $_POST['no_rawat'],
          'tgl_registrasi' => $_POST['tgl_registrasi'],
          'nosep' => $_POST['nosep'],
          'jenis' => $_POST['jnspelayanan'],
          'status' => $_POST['status'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      } else {
        $simpan_status = $this->db('mlite_vedika')
          ->where('nosep', $_POST['nosep'])
          ->save([
            'tanggal' => date('Y-m-d'),
            'status' => $_POST['status']
          ]);
      }
      if ($simpan_status) {
        $this->db('mlite_vedika_feedback')->save([
          'nosep' => $_POST['nosep'],
          'tanggal' => date('Y-m-d'),
          'catatan' => $_POST['status'].' - '.$_POST['catatan'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
    }

    if (isset($_POST['simpanberkas'])) {
      if (!empty($_FILES['files']['tmp_name'])) {
        $cekUpload = validateUploadedFile($_FILES['files'], ['jpg', 'jpeg', 'png', 'gif', 'pdf'], ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'], 5 * 1024 * 1024);
        if (isset($cekUpload['error'])) {
          echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
          exit();
        }
      }

      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = $_FILES['files']['tmp_name'];
        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $filePath = $image.'.jpg';
        }

        curl_setopt_array($curl, array(
          CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 45,
          CURLOPT_CONNECTTIMEOUT => 10,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);
        $curlError = curl_error($curl);

        curl_close($curl);
        $json = json_decode($response, true);
        if($json['status'] == 'Success') {
          echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
        } else {
          echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
        }

      } else {
        $dir    = $this->_uploads;
        $cntr   = 0;

        $image = $_FILES['files']['tmp_name'];

        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $image = $image.'.jpg';
        }

        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
          $imgName = time() . $cntr++;
          $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $img->save($imgPath);
          $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
          if ($query) {
            $this->notify('success', 'Simpan berkas digital perawatan sukses.');
          }
        }
      }
    }

    //DELETE BERKAS DIGITAL PERAWATAN
    if (isset($_POST['deleteberkas'])) {
      if ($berkasPerawatan = $this->db('berkas_digital_perawatan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('lokasi_file', $_POST['lokasi_file'])
        ->oneArray()
      ) {

        $lokasi_file = $berkasPerawatan['lokasi_file'];
        $no_rawat_file = $berkasPerawatan['no_rawat'];

        chdir('../../'); //directory di mlite/admin/, harus dirubah terlebih dahulu ke /www
        $fileLoc = getcwd() . '/webapps/berkasrawat/' . $lokasi_file;
        if (file_exists($fileLoc)) {
          unlink($fileLoc);
          $query = $this->db('berkas_digital_perawatan')->where('no_rawat', $no_rawat_file)->where('lokasi_file', $lokasi_file)->delete();

          if ($query) {
            $this->notify('success', 'Hapus berkas sukses');
          } else {
            $this->notify('failure', 'Hapus berkas gagal');
          }
        } else {
          $this->notify('failure', 'Hapus berkas gagal, File tidak ada');
        }
        chdir('mlite/admin/'); //mengembalikan directory ke mlite/admin/
      }
    }

    $this->_addHeaderFiles();
    $start_date = date('Y-m-d');
    if (isset($_GET['start_date']) && $_GET['start_date'] != '')
      $start_date = $_GET['start_date'];
    $end_date = date('Y-m-d');
    if (isset($_GET['end_date']) && $_GET['end_date'] != '')
      $end_date = $_GET['end_date'];
    $perpage = '10';
    $phrase = '';
    if (isset($_GET['s']))
      $phrase = $_GET['s'];

    $carabayar = str_replace(",","','", $this->settings->get('vedika.carabayar'));

    // pagination
    $totalRecords = $this->db()->pdo()->prepare("SELECT reg_periksa.no_rawat FROM reg_periksa, pasien, penjab WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND reg_periksa.tgl_registrasi BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ralan' AND reg_periksa.no_rawat NOT IN (SELECT no_rawat FROM mlite_vedika)");
    $params = [
        ':search1' => '%' . $phrase . '%',
        ':search2' => '%' . $phrase . '%',
        ':search3' => '%' . $phrase . '%',
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ];
    $totalRecords->execute($params);
    $totalRecords = $totalRecords->fetchAll();

    $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'data', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
    $this->assign['pagination'] = $pagination->nav('pagination', '5');
    $this->assign['totalRecords'] = $totalRecords;

    $offset = $pagination->offset();
    $query = $this->db()->pdo()->prepare("SELECT reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab FROM reg_periksa, pasien, dokter, poliklinik, penjab WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.kd_dokter = dokter.kd_dokter AND reg_periksa.kd_poli = poliklinik.kd_poli AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND reg_periksa.tgl_registrasi BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ralan' AND reg_periksa.no_rawat NOT IN (SELECT no_rawat FROM mlite_vedika) LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
    $query->execute($params);
    $rows = $query->fetchAll();

    if (isset($_GET['debug']) && $_GET['debug'] == 'yes') {
      $totalRecords = $this->db()->pdo()->prepare("SELECT reg_periksa.no_rawat FROM reg_periksa, pasien, penjab WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND reg_periksa.tgl_registrasi BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ralan'");
      $totalRecords->execute($params);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'data', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination', '5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab FROM reg_periksa, pasien, dokter, poliklinik, penjab WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.kd_dokter = dokter.kd_dokter AND reg_periksa.kd_poli = poliklinik.kd_poli AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND reg_periksa.tgl_registrasi BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ralan' LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute($params);
      $rows = $query->fetchAll();
    }

    if ($type == 'ranap') {
      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT reg_periksa.no_rawat FROM reg_periksa, pasien, penjab, kamar_inap WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.no_rawat = kamar_inap.no_rawat AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND kamar_inap.tgl_keluar BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ranap'");
      $totalRecords->execute($params);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'data', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination', '5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT reg_periksa.*, pasien.*, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, kamar_inap.tgl_keluar, kamar_inap.jam_keluar, kamar_inap.kd_kamar FROM reg_periksa, pasien, dokter, poliklinik, penjab, kamar_inap WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis AND reg_periksa.no_rawat = kamar_inap.no_rawat AND reg_periksa.kd_dokter = dokter.kd_dokter AND reg_periksa.kd_poli = poliklinik.kd_poli AND reg_periksa.kd_pj = penjab.kd_pj AND penjab.kd_pj IN ('$carabayar') AND (reg_periksa.no_rkm_medis LIKE :search1 OR reg_periksa.no_rawat LIKE :search2 OR pasien.nm_pasien LIKE :search3) AND kamar_inap.tgl_keluar BETWEEN :start_date AND :end_date AND reg_periksa.status_lanjut = 'Ranap' LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute($params);
      $rows = $query->fetchAll();
    }
    $this->assign['list'] = [];
    if (count($rows)) {
      foreach ($rows as $row) {
        $berkas_digital = $this->db('berkas_digital_perawatan')
          ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
          ->where('berkas_digital_perawatan.no_rawat', $row['no_rawat'])
          ->asc('master_berkas_digital.nama')
          ->toArray();

        $row = htmlspecialchars_array($row);
        $row['no_sep'] = $this->_getSEPInfo('no_sep', $row['no_rawat']);
        $row['no_peserta'] = $this->_getSEPInfo('no_kartu', $row['no_rawat']);
        $row['no_rujukan'] = $this->_getSEPInfo('no_rujukan', $row['no_rawat']);
        $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['nm_penyakit'] = $this->_getDiagnosa('nm_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['kode'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
        $row['deskripsi_panjang'] = $this->_getProsedur('deskripsi_panjang', $row['no_rawat'], $row['status_lanjut']);
        $row['berkas_digital'] = $berkas_digital;
        $row['formSepURL'] = url([ADMIN, 'vedika', 'formsepvclaim', '?no_rawat=' . $row['no_rawat']]);
        $row['pdfURL'] = url([ADMIN, 'vedika', 'pdf', $this->convertNorawat($row['no_rawat'])]);
        $row['setstatusURL']  = url([ADMIN, 'vedika', 'setstatus', $this->_getSEPInfo('no_sep', $row['no_rawat'])]);
        $row['status_pengajuan'] = $this->db('mlite_vedika')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('id')->limit(1)->toArray();
        $row['berkasPasien'] = url([ADMIN, 'vedika', 'berkaspasien', $this->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat'])]);
        $row['berkasPerawatan'] = url([ADMIN, 'vedika', 'berkasperawatan', $this->convertNorawat($row['no_rawat'])]);
        if ($row['status_lanjut'] == 'Ranap') {
          $_get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', $row['no_rawat'])->limit(1)->desc('tgl_keluar')->toArray();
          $row['tgl_registrasi'] = $_get_kamar_inap[0]['tgl_keluar'];
          $row['jam_reg'] = $_get_kamar_inap[0]['jam_keluar'];
          $get_kamar = $this->db('kamar')->where('kd_kamar', $_get_kamar_inap[0]['kd_kamar'])->oneArray();
          $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
          $row['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
          $row['nm_dokter'] = $this->db('dpjp_ranap')
            ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
            ->where('no_rawat', $row['no_rawat'])
            ->toArray();
        }
        $this->assign['list'][] = htmlspecialchars_array($row);
      }
    }

    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));

    $this->assign['searchUrl'] =  url([ADMIN, 'vedika', 'data', $type, $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ralanUrl'] =  url([ADMIN, 'vedika', 'data', 'ralan', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ranapUrl'] =  url([ADMIN, 'vedika', 'data', 'ranap', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    return $this->draw('index.html', ['tab' => $type, 'vedika' => $this->assign]);
  }

  public function anyLengkap($type = 'ralan', $page = 1)
  {
    if (isset($_POST['submit'])) {
      if (!$this->db('mlite_vedika')->where('nosep', $_POST['nosep'])->oneArray()) {
        $simpan_status = $this->db('mlite_vedika')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $_POST['no_rkm_medis'],
          'no_rawat' => $_POST['no_rawat'],
          'tgl_registrasi' => $_POST['tgl_registrasi'],
          'nosep' => $_POST['nosep'],
          'jenis' => $_POST['jnspelayanan'],
          'status' => $_POST['status'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      } else {
        $simpan_status = $this->db('mlite_vedika')
          ->where('nosep', $_POST['nosep'])
          ->save([
            'tanggal' => date('Y-m-d'),
            'status' => $_POST['status']
          ]);
      }
      if ($simpan_status) {
        $this->db('mlite_vedika_feedback')->save([
          'nosep' => $_POST['nosep'],
          'tanggal' => date('Y-m-d'),
          'catatan' => $_POST['status'].' - '.$_POST['catatan'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
    }

    if (isset($_POST['simpanberkas'])) {
      if (!empty($_FILES['files']['tmp_name'])) {
        $cekUpload = validateUploadedFile($_FILES['files'], ['jpg', 'jpeg', 'png', 'gif', 'pdf'], ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'], 5 * 1024 * 1024);
        if (isset($cekUpload['error'])) {
          echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
          exit();
        }
      }


      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = $_FILES['files']['tmp_name'];
        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $filePath = $image.'.jpg';
        }

        curl_setopt_array($curl, array(
          CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 45,
          CURLOPT_CONNECTTIMEOUT => 10,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);
        $curlError = curl_error($curl);

        curl_close($curl);
        $json = json_decode($response, true);
        if($json['status'] == 'Success') {
          echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
        } else {
          echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
        }

      } else {      
        $dir    = $this->_uploads;
        $cntr   = 0;

        $image = $_FILES['files']['tmp_name'];

        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $image = $image.'.jpg';
        }

        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
          $imgName = time() . $cntr++;
          $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $img->save($imgPath);
          $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
          if ($query) {
            $this->notify('success', 'Simpan berkar digital perawatan sukses.');
          }
        }
      }
    }

    //DELETE BERKAS DIGITAL PERAWATAN
    if (isset($_POST['deleteberkas'])) {
      if ($berkasPerawatan = $this->db('berkas_digital_perawatan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('lokasi_file', $_POST['lokasi_file'])
        ->oneArray()
      ) {

        $lokasi_file = $berkasPerawatan['lokasi_file'];
        $no_rawat_file = $berkasPerawatan['no_rawat'];

        chdir('../../'); //directory di mlite/admin/, harus dirubah terlebih dahulu ke /www
        $fileLoc = getcwd() . '/webapps/berkasrawat/' . $lokasi_file;
        if (file_exists($fileLoc)) {
          unlink($fileLoc);
          $query = $this->db('berkas_digital_perawatan')->where('no_rawat', $no_rawat_file)->where('lokasi_file', $lokasi_file)->delete();

          if ($query) {
            $this->notify('success', 'Hapus berkas sukses');
          } else {
            $this->notify('failure', 'Hapus berkas gagal');
          }
        } else {
          $this->notify('failure', 'Hapus berkas gagal, File tidak ada');
        }
        chdir('mlite/admin/'); //mengembalikan directory ke mlite/admin/
      }
    }

    $this->_addHeaderFiles();
    $start_date = date('Y-m-d');
    if (isset($_GET['start_date']) && $_GET['start_date'] != '')
      $start_date = $_GET['start_date'];
    $end_date = date('Y-m-d');
    if (isset($_GET['end_date']) && $_GET['end_date'] != '')
      $end_date = $_GET['end_date'];
    $perpage = '10';
    $phrase = '';
    if (isset($_GET['s']))
      $phrase = $_GET['s'];

    // pagination
    $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Lengkap' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date");
    $params = [
        ':search1' => '%' . $phrase . '%',
        ':search2' => '%' . $phrase . '%',
        ':search3' => '%' . $phrase . '%',
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ];
    $totalRecords->execute($params);
    $totalRecords = $totalRecords->fetchAll();

    $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'lengkap', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
    $this->assign['pagination'] = $pagination->nav('pagination', '5');
    $this->assign['totalRecords'] = $totalRecords;

    $offset = $pagination->offset();
    $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Lengkap' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date ORDER BY nosep ASC LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
    $query->execute($params);
    $rows = $query->fetchAll();

    if ($type == 'ranap') {
      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Lengkap' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND no_rawat IN (SELECT no_rawat FROM kamar_inap WHERE tgl_keluar BETWEEN :start_date AND :end_date)");
      $totalRecords->execute($params);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'lengkap', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination', '5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Lengkap' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND no_rawat IN (SELECT no_rawat FROM kamar_inap WHERE tgl_keluar BETWEEN :start_date AND :end_date) order by mlite_vedika.nosep LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute($params);
      $rows = $query->fetchAll();
    }
    $this->assign['list'] = [];
    if (count($rows)) {
      foreach ($rows as $row) {
        $berkas_digital = $this->db('berkas_digital_perawatan')
          ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
          ->where('berkas_digital_perawatan.no_rawat', $row['no_rawat'])
          ->asc('master_berkas_digital.nama')
          ->toArray();

        $row = htmlspecialchars_array($row);
        $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
        $row['almt_pj'] = $this->core->getPasienInfo('alamat', $row['no_rkm_medis']);
        $row['jk'] = $this->core->getPasienInfo('jk', $row['no_rkm_medis']);
        $row['umur'] = $this->core->getRegPeriksaInfo('umurdaftar', $row['no_rawat']);
        $row['sttsumur'] = $this->core->getRegPeriksaInfo('sttsumur', $row['no_rawat']);
        $row['tgl_registrasi'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
        $row['status_lanjut'] = $this->core->getRegPeriksaInfo('status_lanjut', $row['no_rawat']);
        $row['png_jawab'] = $this->core->getPenjabInfo('png_jawab', $this->core->getRegPeriksaInfo('kd_pj', $row['no_rawat']));
        $row['jam_reg'] = $this->core->getRegPeriksaInfo('jam_reg', $row['no_rawat']);
        $row['nm_dokter'] = $this->core->getDokterInfo('nm_dokter', $this->core->getRegPeriksaInfo('kd_dokter', $row['no_rawat']));
        $row['nm_poli'] = $this->core->getPoliklinikInfo('nm_poli', $this->core->getRegPeriksaInfo('kd_poli', $row['no_rawat']));
        $row['no_sep'] = $this->_getSEPInfo('no_sep', $row['no_rawat']);
        $row['no_peserta'] = $this->_getSEPInfo('no_kartu', $row['no_rawat']);
        $row['no_rujukan'] = $this->_getSEPInfo('no_rujukan', $row['no_rawat']);
        $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['nm_penyakit'] = $this->_getDiagnosa('nm_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['kode'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
        $row['deskripsi_panjang'] = $this->_getProsedur('deskripsi_panjang', $row['no_rawat'], $row['status_lanjut']);
        $row['berkas_digital'] = $berkas_digital;
        $row['formSepURL'] = url([ADMIN, 'vedika', 'formsepvclaim', '?no_rawat=' . $row['no_rawat']]);
        $row['pdfURL'] = url([ADMIN, 'vedika', 'pdf', $this->convertNorawat($row['no_rawat'])]);
        $row['setstatusURL']  = url([ADMIN, 'vedika', 'setstatus', $this->_getSEPInfo('no_sep', $row['no_rawat'])]);
        $row['status_lengkap'] = $this->db('mlite_vedika')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('id')->limit(1)->toArray();
        $row['berkasPasien'] = url([ADMIN, 'vedika', 'berkaspasien', $this->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat'])]);
        $row['berkasPerawatan'] = url([ADMIN, 'vedika', 'berkasperawatan', $this->convertNorawat($row['no_rawat'])]);
        $row['pegawai'] = $this->db('mlite_vedika_feedback')->join('pegawai','pegawai.nik=mlite_vedika_feedback.username')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('mlite_vedika_feedback.id')->limit(1)->toArray();
        $row['mlite_bpjs_emr_logs'] = $this->db('mlite_bpjs_emr_logs')->where('no_rawat', $row['no_rawat'])->where('no_sep', $row['no_sep'])->oneArray();
        //$row['pegawai'] = $this->core->getPegawaiInfo('nama', $row['username']);
        if ($row['status_lanjut'] == 'Ranap') {
          $_get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', $row['no_rawat'])->limit(1)->desc('tgl_keluar')->toArray();
          $row['tgl_registrasi'] = $_get_kamar_inap[0]['tgl_keluar'];
          $row['jam_reg'] = $_get_kamar_inap[0]['jam_keluar'];
          $get_kamar = $this->db('kamar')->where('kd_kamar', $_get_kamar_inap[0]['kd_kamar'])->oneArray();
          $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
          $row['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
          $row['nm_dokter'] = $this->db('dpjp_ranap')
            ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
            ->where('no_rawat', $row['no_rawat'])
            ->toArray();
        }
        $this->assign['list'][] = htmlspecialchars_array($row);
      }
    }

    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));

    $this->assign['searchUrl'] =  url([ADMIN, 'vedika', 'lengkap', $type, $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ralanUrl'] =  url([ADMIN, 'vedika', 'lengkap', 'ralan', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ranapUrl'] =  url([ADMIN, 'vedika', 'lengkap', 'ranap', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    return $this->draw('lengkap.html', ['tab' => $type, 'vedika' => htmlspecialchars_array($this->assign)]);
  }

  public function anyPengajuan($type = 'ralan', $page = 1)
  {
    if (isset($_POST['submit'])) {
      if (!$this->db('mlite_vedika')->where('nosep', $_POST['nosep'])->oneArray()) {
        $simpan_status = $this->db('mlite_vedika')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $_POST['no_rkm_medis'],
          'no_rawat' => $_POST['no_rawat'],
          'tgl_registrasi' => $_POST['tgl_registrasi'],
          'nosep' => $_POST['nosep'],
          'jenis' => $_POST['jnspelayanan'],
          'status' => $_POST['status'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      } else {
        $simpan_status = $this->db('mlite_vedika')
          ->where('nosep', $_POST['nosep'])
          ->save([
            'tanggal' => date('Y-m-d'),
            'status' => $_POST['status']
          ]);
      }
      if ($simpan_status) {
        $this->db('mlite_vedika_feedback')->save([
          'nosep' => $_POST['nosep'],
          'tanggal' => date('Y-m-d'),
          'catatan' => $_POST['status'].' - '.$_POST['catatan'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
    }

    if (isset($_POST['simpanberkas'])) {
      if (!empty($_FILES['files']['tmp_name'])) {
        $cekUpload = validateUploadedFile($_FILES['files'], ['jpg', 'jpeg', 'png', 'gif', 'pdf'], ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'], 5 * 1024 * 1024);
        if (isset($cekUpload['error'])) {
          echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
          exit();
        }
      }


      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = $_FILES['files']['tmp_name'];
        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $filePath = $image.'.jpg';
        }

        curl_setopt_array($curl, array(
          CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 45,
          CURLOPT_CONNECTTIMEOUT => 10,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);
        $curlError = curl_error($curl);

        curl_close($curl);
        $json = json_decode($response, true);
        if($json['status'] == 'Success') {
          echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
        } else {
          echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
        }

      } else {      
        $dir    = $this->_uploads;
        $cntr   = 0;

        $image = $_FILES['files']['tmp_name'];

        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $image = $image.'.jpg';
        }

        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
          $imgName = time() . $cntr++;
          $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $img->save($imgPath);
          $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
          if ($query) {
            $this->notify('success', 'Simpan berkar digital perawatan sukses.');
          }
        }
      }
    }

    //DELETE BERKAS DIGITAL PERAWATAN
    if (isset($_POST['deleteberkas'])) {
      if ($berkasPerawatan = $this->db('berkas_digital_perawatan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('lokasi_file', $_POST['lokasi_file'])
        ->oneArray()
      ) {

        $lokasi_file = $berkasPerawatan['lokasi_file'];
        $no_rawat_file = $berkasPerawatan['no_rawat'];

        chdir('../../'); //directory di mlite/admin/, harus dirubah terlebih dahulu ke /www
        $fileLoc = getcwd() . '/webapps/berkasrawat/' . $lokasi_file;
        if (file_exists($fileLoc)) {
          unlink($fileLoc);
          $query = $this->db('berkas_digital_perawatan')->where('no_rawat', $no_rawat_file)->where('lokasi_file', $lokasi_file)->delete();

          if ($query) {
            $this->notify('success', 'Hapus berkas sukses');
          } else {
            $this->notify('failure', 'Hapus berkas gagal');
          }
        } else {
          $this->notify('failure', 'Hapus berkas gagal, File tidak ada');
        }
        chdir('mlite/admin/'); //mengembalikan directory ke mlite/admin/
      }
    }

    $this->_addHeaderFiles();
    $start_date = date('Y-m-d');
    if (isset($_GET['start_date']) && $_GET['start_date'] != '')
      $start_date = $_GET['start_date'];
    $end_date = date('Y-m-d');
    if (isset($_GET['end_date']) && $_GET['end_date'] != '')
      $end_date = $_GET['end_date'];
    $perpage = '10';
    $phrase = '';
    if (isset($_GET['s']))
      $phrase = $_GET['s'];

    // pagination
    $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Pengajuan' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date");
    $params = [
        ':search1' => '%' . $phrase . '%',
        ':search2' => '%' . $phrase . '%',
        ':search3' => '%' . $phrase . '%',
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ];
    $totalRecords->execute($params);
    $totalRecords = $totalRecords->fetchAll();

    $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'pengajuan', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
    $this->assign['pagination'] = $pagination->nav('pagination', '5');
    $this->assign['totalRecords'] = $totalRecords;

    $offset = $pagination->offset();
    $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Pengajuan' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date ORDER BY nosep LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
    $query->execute($params);
    $rows = $query->fetchAll();

    if ($type == 'ranap') {
      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Pengajuan' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND no_rawat IN (SELECT no_rawat FROM kamar_inap WHERE tgl_keluar BETWEEN :start_date AND :end_date)");
      $totalRecords->execute($params);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'pengajuan', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination', '5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Pengajuan' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND no_rawat IN (SELECT no_rawat FROM kamar_inap WHERE tgl_keluar BETWEEN :start_date AND :end_date) order by mlite_vedika.nosep LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute($params);
      $rows = $query->fetchAll();
    }
    $this->assign['list'] = [];
    if (count($rows)) {
      foreach ($rows as $row) {
        $berkas_digital = $this->db('berkas_digital_perawatan')
          ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
          ->where('berkas_digital_perawatan.no_rawat', $row['no_rawat'])
          ->asc('master_berkas_digital.nama')
          ->toArray();
        $row = htmlspecialchars_array($row);
        $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
        $row['almt_pj'] = $this->core->getPasienInfo('alamat', $row['no_rkm_medis']);
        $row['jk'] = $this->core->getPasienInfo('jk', $row['no_rkm_medis']);
        $row['umur'] = $this->core->getRegPeriksaInfo('umurdaftar', $row['no_rawat']);
        $row['sttsumur'] = $this->core->getRegPeriksaInfo('sttsumur', $row['no_rawat']);
        $row['tgl_registrasi'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
        $row['status_lanjut'] = $this->core->getRegPeriksaInfo('status_lanjut', $row['no_rawat']);
        $row['png_jawab'] = $this->core->getPenjabInfo('png_jawab', $this->core->getRegPeriksaInfo('kd_pj', $row['no_rawat']));
        $row['jam_reg'] = $this->core->getRegPeriksaInfo('jam_reg', $row['no_rawat']);
        $row['nm_dokter'] = $this->core->getDokterInfo('nm_dokter', $this->core->getRegPeriksaInfo('kd_dokter', $row['no_rawat']));
        $row['nm_poli'] = $this->core->getPoliklinikInfo('nm_poli', $this->core->getRegPeriksaInfo('kd_poli', $row['no_rawat']));
        $row['no_sep'] = $this->_getSEPInfo('no_sep', $row['no_rawat']);
        $row['no_peserta'] = $this->_getSEPInfo('no_kartu', $row['no_rawat']);
        $row['no_rujukan'] = $this->_getSEPInfo('no_rujukan', $row['no_rawat']);
        $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['nm_penyakit'] = $this->_getDiagnosa('nm_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['kode'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
        $row['deskripsi_panjang'] = $this->_getProsedur('deskripsi_panjang', $row['no_rawat'], $row['status_lanjut']);
        $row['berkas_digital'] = $berkas_digital;
        $row['formSepURL'] = url([ADMIN, 'vedika', 'formsepvclaim', '?no_rawat=' . $row['no_rawat']]);
        $row['pdfURL'] = url([ADMIN, 'vedika', 'pdf', $this->convertNorawat($row['no_rawat'])]);
        $row['setstatusURL']  = url([ADMIN, 'vedika', 'setstatus', $this->_getSEPInfo('no_sep', $row['no_rawat'])]);
        $row['status_pengajuan'] = $this->db('mlite_vedika')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('id')->limit(1)->toArray();
        $row['berkasPasien'] = url([ADMIN, 'vedika', 'berkaspasien', $this->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat'])]);
        $row['berkasPerawatan'] = url([ADMIN, 'vedika', 'berkasperawatan', $this->convertNorawat($row['no_rawat'])]);
        $row['pegawai'] = $this->db('mlite_vedika_feedback')->join('pegawai','pegawai.nik=mlite_vedika_feedback.username')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('mlite_vedika_feedback.id')->limit(1)->toArray();
        //$row['pegawai'] = $this->core->getPegawaiInfo('nama', $row['username']);
        if ($type == 'ranap') {
          $_get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', $row['no_rawat'])->limit(1)->desc('tgl_keluar')->toArray();
          $row['tgl_registrasi'] = $_get_kamar_inap[0]['tgl_keluar'];
          $row['jam_reg'] = $_get_kamar_inap[0]['jam_keluar'];
          $get_kamar = $this->db('kamar')->where('kd_kamar', $_get_kamar_inap[0]['kd_kamar'])->oneArray();
          $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
          $row['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
          $row['nm_dokter'] = $this->db('dpjp_ranap')
            ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
            ->where('no_rawat', $row['no_rawat'])
            ->toArray();
        }
        $this->assign['list'][] = htmlspecialchars_array($row);
      }
    }

    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));

    $this->assign['searchUrl'] =  url([ADMIN, 'vedika', 'pengajuan', $type, $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ralanUrl'] =  url([ADMIN, 'vedika', 'pengajuan', 'ralan', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ranapUrl'] =  url([ADMIN, 'vedika', 'pengajuan', 'ranap', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    return $this->draw('pengajuan.html', ['tab' => $type, 'vedika' => htmlspecialchars_array($this->assign)]);
  }

  public function getLengkapExcel()
  {
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
    $rows = $this->db('mlite_vedika')->where('status', 'Lengkap')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->toArray();
    if(isset($_GET['jenis']) && $_GET['jenis'] == 1) {
      $rows = $this->db('mlite_vedika')->where('status', 'Lengkap')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 1)->toArray();
    }
    if(isset($_GET['jenis']) && $_GET['jenis'] == 2) {
      $rows = $this->db('mlite_vedika')->where('status', 'Lengkap')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 2)->toArray();
    }
    $i = 1;
    foreach ($rows as $row) {
      $row['status_lanjut'] = 'Ralan';
      if($row['jenis'] == 1) {
        $row['status_lanjut'] = 'Ranap';
      }
      $row['no'] = $i++;
      $row['tgl_masuk'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      $row['tgl_keluar'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      if($row['jenis'] == 1) {
        $row['tgl_masuk'] = $this->core->getKamarInapInfo('tgl_masuk', $row['no_rawat']);
        $row['tgl_keluar'] = $this->core->getKamarInapInfo('tgl_keluar', $row['no_rawat']);
      }
      $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
      $row['no_peserta'] = $this->core->getPasienInfo('no_peserta', $row['no_rkm_medis']);
      $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
      $row['kd_prosedur'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
      $get_feedback_bpjs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username', 'bpjs')->oneArray();
      $row['konfirmasi_bpjs'] = $get_feedback_bpjs['catatan'];
      $get_feedback_rs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username','!=','bpjs')->oneArray();
      $row['konfirmasi_rs'] = $get_feedback_rs['catatan'];
      $display[] = $row;
    }

    $this->tpl->set('display', $display);

    echo $this->tpl->draw(MODULES . '/vedika/view/admin/lengkap_excel.html', true);
    exit();
  }

  public function getPengajuanExcel()
  {
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
    $rows = $this->db('mlite_vedika')->where('status', 'Pengajuan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->toArray();
    if(isset($_GET['jenis']) && $_GET['jenis'] == 1) {
      $rows = $this->db('mlite_vedika')->where('status', 'Pengajuan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 1)->toArray();
    }
    if(isset($_GET['jenis']) && $_GET['jenis'] == 2) {
      $rows = $this->db('mlite_vedika')->where('status', 'Pengajuan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 2)->toArray();
    }
    $i = 1;
    foreach ($rows as $row) {
      $row['status_lanjut'] = 'Ralan';
      if($row['jenis'] == 1) {
        $row['status_lanjut'] = 'Ranap';
      }
      $row['no'] = $i++;
      $row['tgl_masuk'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      $row['tgl_keluar'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      if($row['jenis'] == 1) {
        $row['tgl_masuk'] = $this->core->getKamarInapInfo('tgl_masuk', $row['no_rawat']);
        $row['tgl_keluar'] = $this->core->getKamarInapInfo('tgl_keluar', $row['no_rawat']);
      }
      $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
      $row['no_peserta'] = $this->core->getPasienInfo('no_peserta', $row['no_rkm_medis']);
      $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
      $row['kd_prosedur'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
      $get_feedback_bpjs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username', 'bpjs')->oneArray();
      $row['konfirmasi_bpjs'] = $get_feedback_bpjs['catatan'];
      $get_feedback_rs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username','!=','bpjs')->oneArray();
      $row['konfirmasi_rs'] = $get_feedback_rs['catatan'];
      $display[] = $row;
    }

    $this->tpl->set('display', $display);

    echo $this->tpl->draw(MODULES . '/vedika/view/admin/pengajuan_excel.html', true);
    exit();
  }

  public function getPerbaikanExcel()
  {
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
    $rows = $this->db('mlite_vedika')->where('status', 'Perbaikan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->toArray();
    if(isset($_GET['jenis']) && $_GET['jenis'] == 1) {
      $rows = $this->db('mlite_vedika')->where('status', 'Perbaikan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 1)->toArray();
    }
    if(isset($_GET['jenis']) && $_GET['jenis'] == 2) {
      $rows = $this->db('mlite_vedika')->where('status', 'Perbaikan')->where('tgl_registrasi','>=',$start_date)->where('tgl_registrasi','<=', $end_date)->where('jenis', 2)->toArray();
    }
    $i = 1;
    foreach ($rows as $row) {
      $row['status_lanjut'] = 'Ralan';
      if($row['jenis'] == 1) {
        $row['status_lanjut'] = 'Ranap';
      }
      $row['no'] = $i++;
      $row['tgl_masuk'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      $row['tgl_keluar'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
      if($row['jenis'] == 1) {
        $row['tgl_masuk'] = $this->core->getKamarInapInfo('tgl_masuk', $row['no_rawat']);
        $row['tgl_keluar'] = $this->core->getKamarInapInfo('tgl_keluar', $row['no_rawat']);
      }
      $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
      $row['no_peserta'] = $this->core->getPasienInfo('no_peserta', $row['no_rkm_medis']);
      $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
      $row['kd_prosedur'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
      $get_feedback_bpjs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username', 'bpjs')->oneArray();
      $row['konfirmasi_bpjs'] = $get_feedback_bpjs['catatan'];
      $get_feedback_rs = $this->db('mlite_vedika_feedback')->where('nosep', $row['nosep'])->where('username','!=','bpjs')->oneArray();
      $row['konfirmasi_rs'] = $get_feedback_rs['catatan'];
      $display[] = $row;
    }

    $this->tpl->set('display', $display);

    echo $this->tpl->draw(MODULES . '/vedika/view/admin/perbaikan_excel.html', true);
    exit();
  }

  public function anyPerbaikan($type = 'ralan', $page = 1)
  {
    if (isset($_POST['submit'])) {
      if (!$this->db('mlite_vedika')->where('nosep', $_POST['nosep'])->oneArray()) {
        $simpan_status = $this->db('mlite_vedika')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $_POST['no_rkm_medis'],
          'no_rawat' => $_POST['no_rawat'],
          'tgl_registrasi' => $_POST['tgl_registrasi'],
          'nosep' => $_POST['nosep'],
          'jenis' => $_POST['jnspelayanan'],
          'status' => $_POST['status'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      } else {
        $simpan_status = $this->db('mlite_vedika')
          ->where('nosep', $_POST['nosep'])
          ->save([
            'tanggal' => date('Y-m-d'),
            'status' => $_POST['status']
          ]);
      }
      if ($simpan_status) {
        $this->db('mlite_vedika_feedback')->save([
          'nosep' => $_POST['nosep'],
          'tanggal' => date('Y-m-d'),
          'catatan' => $_POST['status'].' - '.$_POST['catatan'],
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
    }

    if (isset($_POST['simpanberkas'])) {
      if (!empty($_FILES['files']['tmp_name'])) {
        $cekUpload = validateUploadedFile($_FILES['files'], ['jpg', 'jpeg', 'png', 'gif', 'pdf'], ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'], 5 * 1024 * 1024);
        if (isset($cekUpload['error'])) {
          echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
          exit();
        }
      }


      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = $_FILES['files']['tmp_name'];
        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $filePath = $image.'.jpg';
        }

        curl_setopt_array($curl, array(
          CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 45,
          CURLOPT_CONNECTTIMEOUT => 10,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);
        $curlError = curl_error($curl);

        curl_close($curl);
        $json = json_decode($response, true);
        if($json['status'] == 'Success') {
          echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
        } else {
          echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
        }

      } else {      
        $dir    = $this->_uploads;
        $cntr   = 0;

        $image = $_FILES['files']['tmp_name'];

        $file_type = $_FILES['files']['type'];
        if($file_type=='application/pdf'){
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);
          $image = $image.'.jpg';
        }

        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
          $imgName = time() . $cntr++;
          $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
          $img->save($imgPath);
          $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
          if ($query) {
            $this->notify('success', 'Simpan berkar digital perawatan sukses.');
          }
        }
      }
    }

    //DELETE BERKAS DIGITAL PERAWATAN
    if (isset($_POST['deleteberkas'])) {
      if ($berkasPerawatan = $this->db('berkas_digital_perawatan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('lokasi_file', $_POST['lokasi_file'])
        ->oneArray()
      ) {

        $lokasi_file = $berkasPerawatan['lokasi_file'];
        $no_rawat_file = $berkasPerawatan['no_rawat'];

        chdir('../../'); //directory di mlite/admin/, harus dirubah terlebih dahulu ke /www
        $fileLoc = getcwd() . '/webapps/berkasrawat/' . $lokasi_file;
        if (file_exists($fileLoc)) {
          unlink($fileLoc);
          $query = $this->db('berkas_digital_perawatan')->where('no_rawat', $no_rawat_file)->where('lokasi_file', $lokasi_file)->delete();

          if ($query) {
            $this->notify('success', 'Hapus berkas sukses');
          } else {
            $this->notify('failure', 'Hapus berkas gagal');
          }
        } else {
          $this->notify('failure', 'Hapus berkas gagal, File tidak ada');
        }
        chdir('mlite/admin/'); //mengembalikan directory ke mlite/admin/
      }
    }

    $this->_addHeaderFiles();
    $start_date = date('Y-m-d');
    if (isset($_GET['start_date']) && $_GET['start_date'] != '')
      $start_date = $_GET['start_date'];
    $end_date = date('Y-m-d');
    if (isset($_GET['end_date']) && $_GET['end_date'] != '')
      $end_date = $_GET['end_date'];
    $perpage = '10';
    $phrase = '';
    if (isset($_GET['s']))
      $phrase = $_GET['s'];

    // pagination
    $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Perbaiki' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date");
    $params = [
        ':search1' => '%' . $phrase . '%',
        ':search2' => '%' . $phrase . '%',
        ':search3' => '%' . $phrase . '%',
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ];
    $totalRecords->execute($params);
    $totalRecords = $totalRecords->fetchAll();

    $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'perbaikan', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
    $this->assign['pagination'] = $pagination->nav('pagination', '5');
    $this->assign['totalRecords'] = $totalRecords;

    $offset = $pagination->offset();
    $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Perbaiki' AND jenis = '2' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
    $query->execute($params);
    $rows = $query->fetchAll();

    if ($type == 'ranap') {
      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT no_rawat FROM mlite_vedika WHERE status = 'Perbaiki' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date");
      $totalRecords->execute($params);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'vedika', 'data', $type, '%d?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination', '5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT * FROM mlite_vedika WHERE status = 'Perbaiki' AND jenis = '1' AND (no_rkm_medis LIKE :search1 OR no_rawat LIKE :search2 OR nosep LIKE :search3) AND tgl_registrasi BETWEEN :start_date AND :end_date LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute($params);
      $rows = $query->fetchAll();
    }
    $this->assign['list'] = [];
    if (count($rows)) {
      foreach ($rows as $row) {
        $berkas_digital = $this->db('berkas_digital_perawatan')
          ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
          ->where('berkas_digital_perawatan.no_rawat', $row['no_rawat'])
          ->asc('master_berkas_digital.nama')
          ->toArray();
        $row = htmlspecialchars_array($row);
        $row['nm_pasien'] = $this->core->getPasienInfo('nm_pasien', $row['no_rkm_medis']);
        $row['almt_pj'] = $this->core->getPasienInfo('alamat', $row['no_rkm_medis']);
        $row['jk'] = $this->core->getPasienInfo('jk', $row['no_rkm_medis']);
        $row['umur'] = $this->core->getRegPeriksaInfo('umurdaftar', $row['no_rawat']);
        $row['sttsumur'] = $this->core->getRegPeriksaInfo('sttsumur', $row['no_rawat']);
        $row['tgl_registrasi'] = $this->core->getRegPeriksaInfo('tgl_registrasi', $row['no_rawat']);
        $row['status_lanjut'] = $this->core->getRegPeriksaInfo('status_lanjut', $row['no_rawat']);
        $row['png_jawab'] = $this->core->getPenjabInfo('png_jawab', $this->core->getRegPeriksaInfo('kd_pj', $row['no_rawat']));
        $row['jam_reg'] = $this->core->getRegPeriksaInfo('jam_reg', $row['no_rawat']);
        $row['nm_dokter'] = $this->core->getDokterInfo('nm_dokter', $this->core->getRegPeriksaInfo('kd_dokter', $row['no_rawat']));
        $row['nm_poli'] = $this->core->getPoliklinikInfo('nm_poli', $this->core->getRegPeriksaInfo('kd_poli', $row['no_rawat']));
        $row['no_sep'] = $this->_getSEPInfo('no_sep', $row['no_rawat']);
        $row['no_peserta'] = $this->_getSEPInfo('no_kartu', $row['no_rawat']);
        $row['no_rujukan'] = $this->_getSEPInfo('no_rujukan', $row['no_rawat']);
        $row['kd_penyakit'] = $this->_getDiagnosa('kd_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['nm_penyakit'] = $this->_getDiagnosa('nm_penyakit', $row['no_rawat'], $row['status_lanjut']);
        $row['kode'] = $this->_getProsedur('kode', $row['no_rawat'], $row['status_lanjut']);
        $row['deskripsi_panjang'] = $this->_getProsedur('deskripsi_panjang', $row['no_rawat'], $row['status_lanjut']);
        $row['berkas_digital'] = $berkas_digital;
        $row['formSepURL'] = url([ADMIN, 'vedika', 'formsepvclaim', '?no_rawat=' . $row['no_rawat']]);
        $row['pdfURL'] = url([ADMIN, 'vedika', 'pdf', $this->convertNorawat($row['no_rawat'])]);
        $row['setstatusURL']  = url([ADMIN, 'vedika', 'setstatus', $this->_getSEPInfo('no_sep', $row['no_rawat'])]);
        $row['status_pengajuan'] = $this->db('mlite_vedika')->where('nosep', $this->_getSEPInfo('no_sep', $row['no_rawat']))->desc('id')->limit(1)->toArray();
        $row['berkasPasien'] = url([ADMIN, 'vedika', 'berkaspasien', $this->getRegPeriksaInfo('no_rkm_medis', $row['no_rawat'])]);
        $row['berkasPerawatan'] = url([ADMIN, 'vedika', 'berkasperawatan', $this->convertNorawat($row['no_rawat'])]);
        if ($type == 'ranap') {
          $row['tgl_registrasi'] = $this->core->getKamarInapInfo('tgl_keluar', $row['no_rawat']);
          $row['jam_reg'] = $this->core->getKamarInapInfo('jam_keluar', $row['no_rawat']);
          $get_kamar = $this->db('kamar')->where('kd_kamar', $this->core->getKamarInapInfo('kd_kamar', $row['no_rawat']))->oneArray();
          $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
          $row['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
        }
        $this->assign['list'][] = htmlspecialchars_array($row);
      }
    }

    $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
    $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));

    $this->assign['searchUrl'] =  url([ADMIN, 'vedika', 'perbaikan', $type, $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ralanUrl'] =  url([ADMIN, 'vedika', 'perbaikan', 'ralan', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    $this->assign['ranapUrl'] =  url([ADMIN, 'vedika', 'perbaikan', 'ranap', $page . '?s=' . $phrase . '&start_date=' . $start_date . '&end_date=' . $end_date]);
    return $this->draw('perbaikan.html', ['tab' => $type, 'vedika' => htmlspecialchars_array($this->assign)]);
  }

  public function getFormSEPVClaim()
  {
    $this->tpl->set('poliklinik', $this->db('poliklinik')->where('status', '1')->toArray());
    $this->tpl->set('dokter', $this->db('dokter')->where('status', '1')->toArray());
    echo $this->tpl->draw(MODULES . '/vedika/view/admin/form.sepvclaim.html', true);
    exit();
  }

  public function getHapus($no_sep)
  {
    $query = $this->db('bridging_sep')->where('no_sep', $no_sep)->delete();
    if ($query) {
      $this->db('bpjs_prb')->where('no_sep', $no_sep)->delete();
    }
    echo 'No SEP ' . $no_sep . ' telah dihapus.!!';
    exit();
  }

  public function getHapusBerkas($no_rawat, $nama_file)
  {
    $berkasPerawatan = $this->db('berkas_digital_perawatan')->where('no_rawat', revertNorawat($no_rawat))->like('lokasi_file', '%'.$nama_file.'%')->oneArray();
    if ($berkasPerawatan) {
      $lokasi_file = $berkasPerawatan['lokasi_file'];
      $fileLoc = WEBAPPS_PATH . '/berkasrawat/' . $lokasi_file;
      if (file_exists($fileLoc)) {
        // hapus file fisik bersama catatan DB
        if (!@unlink($fileLoc)) {
          echo 'Hapus berkas gagal, file pada server tidak dapat dihapus.';
          exit();
        }
      }
      // hapus catatan DB walau file fisik sudah tidak ada, agar baris tak jadi orphan
      $query = $this->db('berkas_digital_perawatan')->where('no_rawat', $berkasPerawatan['no_rawat'])->where('lokasi_file', $lokasi_file)->delete();
      if ($query) {
        echo 'Hapus berkas sukses';
      } else {
        echo 'Hapus berkas gagal';
      }
    } else {
      echo 'Hapus berkas gagal, tidak ada data perawatan.';
    }
    exit();
  }

  public function postSaveSEP()
  {
    $date = date('Y-m-d');
    date_default_timezone_set('UTC');
    $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
    $key = $this->consid . $this->secretkey . $tStamp;

    header('Content-type: text/html');
    $url = $this->settings->get('settings.BpjsApiUrl') . 'SEP/' . $_POST['no_sep'];
    $consid = $this->settings->get('settings.BpjsConsID');
    $secretkey = $this->settings->get('settings.BpjsSecretKey');
    $userkey = $this->settings->get('settings.BpjsUserKey');
    $output = BpjsService::get($url, NULL, $consid, $secretkey, $userkey, $tStamp);
    $data = json_decode($output, true);
    // print_r($output);
    $code = $data['metaData']['code'];
    $message = $data['metaData']['message'];
    $stringDecrypt = stringDecrypt($key, $data['response']);
    $decompress = '""';
    if (!empty($stringDecrypt)) {
      $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
    }
    if ($data != null) {
      $data = '{
          "metaData": {
            "code": "' . $code . '",
            "message": "' . $message . '"
          },
          "response": ' . $decompress . '}';
      $data = json_decode($data, true);
    } else {
      $data = '{
          "metaData": {
            "code": "5000",
            "message": "ERROR"
          },
          "response": "ADA KESALAHAN ATAU SAMBUNGAN KE SERVER BPJS TERPUTUS."}';
      $data = json_decode($data, true);
    }

    $jenis_pelayanan = '2';
    if ($data['response']['jnsPelayanan'] == 'Rawat Inap') {
      $jenis_pelayanan = '1';
    }
    // echo json_encode(htmlspecialchars_array($data));
    $data_rujukan = [];
    $no_telp = "00000000";
    if ($data['response']['noRujukan'] == "") {
      $data_rujukan['response']['rujukan']['tglKunjungan'] = $_POST['tgl_kunjungan'];
      $data_rujukan['response']['rujukan']['provPerujuk']['kode'] = $this->settings->get('settings.ppk_bpjs');
      $data_rujukan['response']['rujukan']['provPerujuk']['nama'] = $this->settings->get('settings.nama_instansi');
      $data_rujukan['response']['rujukan']['diagnosa']['kode'] = $_POST['kd_diagnosa'];
      $data_rujukan['response']['rujukan']['diagnosa']['nama'] = $data['response']['diagnosa'];
      $data_rujukan['response']['rujukan']['pelayanan']['kode'] = $jenis_pelayanan;
    } else {
      $url_rujukan = $this->settings->get('settings.BpjsApiUrl') . 'Rujukan/' . $data['response']['noRujukan'];
      if ($_POST['asal_rujukan'] == 2) {
        $url_rujukan = $this->settings->get('settings.BpjsApiUrl') . 'Rujukan/RS/' . $data['response']['noRujukan'];
      }
      $rujukan = BpjsService::get($url_rujukan, NULL, $consid, $secretkey, $userkey, $tStamp);
      $data_rujukan = json_decode($rujukan, true);
      // print_r($rujukan);

      $code = $data_rujukan['metaData']['code'];
      $message = $data_rujukan['metaData']['message'];
      $stringDecrypt = stringDecrypt($key, $data_rujukan['response']);
      $decompress = '""';
      if (!empty($stringDecrypt)) {
        $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
      }
      if ($data_rujukan != null) {
        $data_rujukan = '{
            "metaData": {
              "code": "' . $code . '",
              "message": "' . $message . '"
            },
            "response": ' . $decompress . '}';
        $data_rujukan = json_decode($data_rujukan, true);
      } else {
        $data_rujukan = '{
            "metaData": {
              "code": "5000",
              "message": "ERROR"
            },
            "response": "ADA KESALAHAN ATAU SAMBUNGAN KE SERVER BPJS TERPUTUS."}';
        $data_rujukan = json_decode($data_rujukan, true);
      }

      // echo json_encode($data_rujukan);
      $no_telp = $data_rujukan['response']['rujukan']['peserta']['mr']['noTelepon'];
      if (empty($data_rujukan['response']['rujukan']['peserta']['mr']['noTelepon'])) {
        $no_telp = '00000000';
      }

      if ($data_rujukan['metaData']['code'] == 201) {
        $data_rujukan['response']['rujukan']['tglKunjungan'] = $_POST['tgl_kunjungan'];
        $data_rujukan['response']['rujukan']['provPerujuk']['kode'] = $this->settings->get('settings.ppk_bpjs');
        $data_rujukan['response']['rujukan']['provPerujuk']['nama'] = $this->settings->get('settings.nama_instansi');
        $data_rujukan['response']['rujukan']['diagnosa']['kode'] = $_POST['kd_diagnosa'];
        $data_rujukan['response']['rujukan']['diagnosa']['nama'] = $data['response']['diagnosa'];
        $data_rujukan['response']['rujukan']['pelayanan']['kode'] = $jenis_pelayanan;
      } else if ($data_rujukan['metaData']['code'] == 202) {
        $data_rujukan['response']['rujukan']['tglKunjungan'] = $_POST['tgl_kunjungan'];
        $data_rujukan['response']['rujukan']['provPerujuk']['kode'] = $this->settings->get('settings.ppk_bpjs');
        $data_rujukan['response']['rujukan']['provPerujuk']['nama'] = $this->settings->get('settings.nama_instansi');
        $data_rujukan['response']['rujukan']['diagnosa']['kode'] = $_POST['kd_diagnosa'];
        $data_rujukan['response']['rujukan']['diagnosa']['nama'] = $data['response']['diagnosa'];
        $data_rujukan['response']['rujukan']['pelayanan']['kode'] = $jenis_pelayanan;
      }
    }

    if($data['response']['dpjp']['kdDPJP'] =='0')
    {
	    $data['response']['dpjp']['kdDPJP'] = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $_POST['kd_dokter'])->oneArray()['kd_dokter_bpjs'];
      $data['response']['dpjp']['nmDPJP'] = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $_POST['kd_dokter'])->oneArray()['nm_dokter_bpjs'];
    }

    if ($data['metaData']['code'] == 200) {
      $insert = $this->db('bridging_sep')->save([
        'no_sep' => $data['response']['noSep'],
        'no_rawat' => $_POST['no_rawat'],
        'tglsep' => $data['response']['tglSep'],
        'tglrujukan' => $data_rujukan['response']['rujukan']['tglKunjungan'],
        'no_rujukan' => $data['response']['noRujukan'],
        'kdppkrujukan' => $data_rujukan['response']['rujukan']['provPerujuk']['kode'],
        'nmppkrujukan' => $data_rujukan['response']['rujukan']['provPerujuk']['nama'],
        'kdppkpelayanan' => $this->settings->get('settings.ppk_bpjs'),
        'nmppkpelayanan' => $this->settings->get('settings.nama_instansi'),
        'jnspelayanan' => $jenis_pelayanan,
        'catatan' => $data['response']['catatan'],
        'diagawal' => $data_rujukan['response']['rujukan']['diagnosa']['kode'],
        'nmdiagnosaawal' => $data_rujukan['response']['rujukan']['diagnosa']['nama'],
        'kdpolitujuan' => $this->db('maping_poli_bpjs')->where('kd_poli_rs', $_POST['kd_poli'])->oneArray()['kd_poli_bpjs'],
        'nmpolitujuan' => $this->db('maping_poli_bpjs')->where('kd_poli_rs', $_POST['kd_poli'])->oneArray()['nm_poli_bpjs'],
        'klsrawat' =>  $data['response']['klsRawat']['klsRawatHak'],
        'klsnaik' => $data['response']['klsRawat']['klsRawatNaik'] == null ? "" : $data['response']['klsRawat']['klsRawatNaik'],
        'pembiayaan' => $data['response']['klsRawat']['pembiayaan']  == null ? "" : $data['response']['klsRawat']['pembiayaan'],
        'pjnaikkelas' => $data['response']['klsRawat']['penanggungJawab']  == null ? "" : $data['response']['klsRawat']['penanggungJawab'],
        'lakalantas' => '0',
        'user' => $this->core->getUserInfo('username', null, true),
        'nomr' => $this->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']),
        'nama_pasien' => $data['response']['peserta']['nama'],
        'tanggal_lahir' => $data['response']['peserta']['tglLahir'],
        'peserta' => $data['response']['peserta']['jnsPeserta'],
        'jkel' => $data['response']['peserta']['kelamin'],
        'no_kartu' => $data['response']['peserta']['noKartu'],
        'tglpulang' => '0000-00-00 00:00:00',
        'asal_rujukan' => $_POST['asal_rujukan'],
        'eksekutif' => $data['response']['poliEksekutif'],
        'cob' => '0',
        'notelep' => $no_telp,
        'katarak' => '0',
        'tglkkl' => '0000-00-00',
        'keterangankkl' => '-',
        'suplesi' => '0',
        'no_sep_suplesi' => '-',
        'kdprop' => '-',
        'nmprop' => '-',
        'kdkab' => '-',
        'nmkab' => '-',
        'kdkec' => '-',
        'nmkec' => '-',
        'noskdp' => '0',
        'kddpjp' => $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $_POST['kd_dokter'])->oneArray()['kd_dokter_bpjs'],
        'nmdpdjp' => $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $_POST['kd_dokter'])->oneArray()['nm_dokter_bpjs'],
        'tujuankunjungan' => '0',
        'flagprosedur' => '',
        'penunjang' => '',
        'asesmenpelayanan' => '',
        'kddpjplayanan' => $data['response']['dpjp']['kdDPJP'],
        'nmdpjplayanan' => $data['response']['dpjp']['nmDPJP']
      ]);
    }
    // print_r($insert);
    if ($insert) {
      $this->db('bpjs_prb')->save(['no_sep' => $data['response']['noSep'], 'prb' => $data_rujukan['response']['rujukan']['peserta']['informasi']['prolanisPRB']]);
      $this->notify('success', 'Simpan sukes');
    } else {
      $this->notify('failure', 'Simpan gagal');
      // redirect(url([ADMIN, 'vedika', 'data']));
    }
  }

  public function getPdfData($id)
  {
    $berkas_digital = $this->db('berkas_digital_perawatan')
      ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
      ->where('berkas_digital_perawatan.no_rawat', $this->revertNorawat($id))
      ->asc('master_berkas_digital.nama')
      ->toArray();

    $allowedImgExt = ['jpg','jpeg','png','gif','bmp','webp'];
    $berkas_digital = array_values(array_filter($berkas_digital, function($b) use ($allowedImgExt) {
        $lf = (string)($b['lokasi_file'] ?? '');
        if ($lf === '') return false;
        $ext = strtolower(pathinfo($lf, PATHINFO_EXTENSION));
        return in_array($ext, $allowedImgExt, true);
    }));

    $no_rawat = $this->revertNorawat($id);

    $rows = [];
    $total = '';

    $data['total'] = $total;

    $instansi['logo'] = $this->settings->get('settings.logo');
    $instansi['nama_instansi'] = $this->settings->get('settings.nama_instansi');
    $instansi['alamat'] = $this->settings->get('settings.alamat');
    $instansi['kota'] = $this->settings->get('settings.kota');
    $instansi['propinsi'] = $this->settings->get('settings.propinsi');
    $instansi['nomor_telepon'] = $this->settings->get('settings.nomor_telepon');
    $instansi['email'] = $this->settings->get('settings.email');

    $data['billing'] = $rows;

    /* Menggunakan billing bawaan mLITE */

    if($this->settings->get('vedika.billing') == 'mlite') {
        $settings = $this->settings('settings');
        $data['settings'] = $this->tpl->noParse_array(htmlspecialchars_array($settings));

       $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
       if($reg_periksa['status_lanjut'] == 'Ralan') {
          $result_detail['billing'] = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->like('kd_billing', 'RJ%')->desc('id_billing')->oneArray();
          $result_detail['fullname'] = isset($result_detail['billing']['id_user']) ? $this->core->getUserInfo('fullname', $result_detail['billing']['id_user'], true) : '';

          $result_detail['poliklinik'] = $this->db('poliklinik')
            ->join('reg_periksa', 'reg_periksa.kd_poli = poliklinik.kd_poli')
            ->where('reg_periksa.no_rawat', $no_rawat)
            ->oneArray();

          $result_detail['rawat_jl_dr'] = $this->db('rawat_jl_dr')
            ->select('jns_perawatan.nm_perawatan')
            ->select(['biaya_rawat' => 'AVG(rawat_jl_dr.biaya_rawat)'])
            ->select(['jml' => 'COUNT(rawat_jl_dr.kd_jenis_prw)'])
            ->select(['total_biaya_rawat_dr' => 'SUM(rawat_jl_dr.biaya_rawat)'])
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_dr.kd_jenis_prw')
            ->where('rawat_jl_dr.no_rawat', $no_rawat)
            ->group('jns_perawatan.nm_perawatan')
            ->toArray();

          $total_rawat_jl_dr = 0;
          foreach ($result_detail['rawat_jl_dr'] as $row) {
            $total_rawat_jl_dr += $row['total_biaya_rawat_dr'];
          }

          $result_detail['rawat_jl_pr'] = $this->db('rawat_jl_pr')
            ->select('jns_perawatan.nm_perawatan')
            ->select(['biaya_rawat' => 'AVG(rawat_jl_pr.biaya_rawat)'])
            ->select(['jml' => 'COUNT(rawat_jl_pr.kd_jenis_prw)'])
            ->select(['total_biaya_rawat_pr' => 'SUM(rawat_jl_pr.biaya_rawat)'])
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_pr.kd_jenis_prw')
            ->where('rawat_jl_pr.no_rawat', $no_rawat)
            ->group('jns_perawatan.nm_perawatan')
            ->toArray();

          $total_rawat_jl_pr = 0;
          foreach ($result_detail['rawat_jl_pr'] as $row) {
            $total_rawat_jl_pr += $row['total_biaya_rawat_pr'];
          }

          $result_detail['rawat_jl_drpr'] = $this->db('rawat_jl_drpr')
            ->select('jns_perawatan.nm_perawatan')
            ->select(['biaya_rawat' => 'AVG(rawat_jl_drpr.biaya_rawat)'])
            ->select(['jml' => 'COUNT(rawat_jl_drpr.kd_jenis_prw)'])
            ->select(['total_biaya_rawat_drpr' => 'SUM(rawat_jl_drpr.biaya_rawat)'])
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_drpr.kd_jenis_prw')
            ->where('rawat_jl_drpr.no_rawat', $no_rawat)
            ->group('jns_perawatan.nm_perawatan')
            ->toArray();

          $total_rawat_jl_drpr = 0;
          foreach ($result_detail['rawat_jl_drpr'] as $row) {
            $total_rawat_jl_drpr += $row['total_biaya_rawat_drpr'];
          }

          $result_detail['detail_pemberian_obat'] = $this->db('detail_pemberian_obat')
            ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
            ->where('no_rawat', $no_rawat)
            ->where('detail_pemberian_obat.status', 'Ralan')
            ->toArray();

          $total_detail_pemberian_obat = 0;
          foreach ($result_detail['detail_pemberian_obat'] as $row) {
            $total_detail_pemberian_obat += $row['total'];
          }

          $result_detail['periksa_lab'] = $this->db('periksa_lab')
            ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)
            ->where('periksa_lab.status', 'Ralan')
            ->toArray();

          $total_periksa_lab = 0;
          foreach ($result_detail['periksa_lab'] as $row) {
            $total_periksa_lab += $row['biaya'];
          }

          $result_detail['periksa_radiologi'] = $this->db('periksa_radiologi')
            ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)
            ->where('periksa_radiologi.status', 'Ralan')
            ->toArray();

          $total_periksa_radiologi = 0;
          foreach ($result_detail['periksa_radiologi'] as $row) {
            $total_periksa_radiologi += $row['biaya'];
          }

          $jumlah_total_operasi = 0;
          $operasis = $this->db('operasi')->join('paket_operasi', 'paket_operasi.kode_paket=operasi.kode_paket')->where('no_rawat', $no_rawat)->where('operasi.status', 'Ralan')->toArray();
          $result_detail['operasi'] = [];
          foreach ($operasis as $operasi) {
            $operasi['jumlah'] = $operasi['biayaoperator1']+$operasi['biayaoperator2']+$operasi['biayaoperator3']+$operasi['biayaasisten_operator1']+$operasi['biayaasisten_operator2']+$operasi['biayadokter_anak']+$operasi['biayaperawaat_resusitas']+$operasi['biayadokter_anestesi']+$operasi['biayaasisten_anestesi']+$operasi['biayabidan']+$operasi['biayaperawat_luar'];
            $jumlah_total_operasi += $operasi['jumlah'];
            $result_detail['operasi'][] = $operasi;
          }
          $jumlah_total_obat_operasi = 0;
          $obat_operasis = $this->db('beri_obat_operasi')->join('obatbhp_ok', 'obatbhp_ok.kd_obat=beri_obat_operasi.kd_obat')->where('no_rawat', $no_rawat)->toArray();
          $result_detail['obat_operasi'] = [];
          foreach ($obat_operasis as $obat_operasi) {
            $obat_operasi['harga'] = $obat_operasi['hargasatuan'] * $obat_operasi['jumlah'];
            $jumlah_total_obat_operasi += $obat_operasi['harga'];
            $result_detail['obat_operasi'][] = $obat_operasi;
          }

          $result_detail['resep_pulang'] = $this->db('resep_pulang')
            ->join('databarang', 'databarang.kode_brng=resep_pulang.kode_brng')
            ->where('resep_pulang.no_rawat', $no_rawat)
            ->toArray();

          $result_detail['tambahan_biaya'] = $this->db('tambahan_biaya')
            ->where('no_rawat', $no_rawat)
            ->toArray();

       } else {

         $result_detail['billing'] = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->like('kd_billing', 'RI%')->desc('id_billing')->oneArray();
         $result_detail['fullname'] = isset($result_detail['billing']['id_user']) ? $this->core->getUserInfo('fullname', $result_detail['billing']['id_user'], true) : '';

         $result_detail['kamar_inap'] = $this->db('kamar_inap')
           ->join('reg_periksa', 'reg_periksa.no_rawat = kamar_inap.no_rawat')
           ->where('reg_periksa.no_rawat', $no_rawat)
           ->oneArray();

         $result_detail['rawat_inap_dr'] = $this->db('rawat_inap_dr')
           ->select('jns_perawatan_inap.nm_perawatan')
           ->select(['biaya_rawat' => 'AVG(rawat_inap_dr.biaya_rawat)'])
           ->select(['jml' => 'COUNT(rawat_inap_dr.kd_jenis_prw)'])
           ->select(['total_biaya_rawat_dr' => 'SUM(rawat_inap_dr.biaya_rawat)'])
           ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw = rawat_inap_dr.kd_jenis_prw')
           ->where('rawat_inap_dr.no_rawat', $no_rawat)
           ->group('jns_perawatan_inap.nm_perawatan')
           ->toArray();

         $result_detail['rawat_inap_pr'] = $this->db('rawat_inap_pr')
           ->select('jns_perawatan_inap.nm_perawatan')
           ->select(['biaya_rawat' => 'AVG(rawat_inap_pr.biaya_rawat)'])
           ->select(['jml' => 'COUNT(rawat_inap_pr.kd_jenis_prw)'])
           ->select(['total_biaya_rawat_pr' => 'SUM(rawat_inap_pr.biaya_rawat)'])
           ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw = rawat_inap_pr.kd_jenis_prw')
           ->where('rawat_inap_pr.no_rawat', $no_rawat)
           ->group('jns_perawatan_inap.nm_perawatan')
           ->toArray();

         $result_detail['rawat_inap_drpr'] = $this->db('rawat_inap_drpr')
           ->select('jns_perawatan_inap.nm_perawatan')
           ->select(['biaya_rawat' => 'AVG(rawat_inap_drpr.biaya_rawat)'])
           ->select(['jml' => 'COUNT(rawat_inap_drpr.kd_jenis_prw)'])
           ->select(['total_biaya_rawat_drpr' => 'SUM(rawat_inap_drpr.biaya_rawat)'])
           ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw = rawat_inap_drpr.kd_jenis_prw')
           ->where('rawat_inap_drpr.no_rawat', $no_rawat)
           ->group('jns_perawatan_inap.nm_perawatan')
           ->toArray();

         $result_detail['detail_pemberian_obat'] = $this->db('detail_pemberian_obat')
           ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
           ->where('no_rawat', $no_rawat)
           ->where('detail_pemberian_obat.status', 'Ranap')
           ->toArray();

         $result_detail['periksa_lab'] = $this->db('periksa_lab')
           ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
           ->where('no_rawat', $no_rawat)
           ->where('periksa_lab.status', 'Ranap')
           ->toArray();

         $result_detail['periksa_radiologi'] = $this->db('periksa_radiologi')
           ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
           ->where('no_rawat', $no_rawat)
           ->where('periksa_radiologi.status', 'Ranap')
           ->toArray();

         $result_detail['tambahan_biaya'] = $this->db('tambahan_biaya')
           //->where('status', 'ranap')
           ->where('no_rawat', $no_rawat)
           ->toArray();

         $jumlah_total_operasi = 0;
         $operasis = $this->db('operasi')->join('paket_operasi', 'paket_operasi.kode_paket=operasi.kode_paket')->where('no_rawat', $no_rawat)->where('operasi.status', 'Ranap')->toArray();
         $result_detail['operasi'] = [];
         foreach ($operasis as $operasi) {
           $operasi['jumlah'] = $operasi['biayaoperator1']+$operasi['biayaoperator2']+$operasi['biayaoperator3']+$operasi['biayaasisten_operator1']+$operasi['biayaasisten_operator2']+$operasi['biayadokter_anak']+$operasi['biayaperawaat_resusitas']+$operasi['biayadokter_anestesi']+$operasi['biayaasisten_anestesi']+$operasi['biayabidan']+$operasi['biayaperawat_luar'];
           $jumlah_total_operasi += $operasi['jumlah'];
           $result_detail['operasi'][] = $operasi;
         }
         $jumlah_total_obat_operasi = 0;
         $obat_operasis = $this->db('beri_obat_operasi')->join('obatbhp_ok', 'obatbhp_ok.kd_obat=beri_obat_operasi.kd_obat')->where('no_rawat', $no_rawat)->toArray();
         $result_detail['obat_operasi'] = [];
         foreach ($obat_operasis as $obat_operasi) {
           $obat_operasi['harga'] = $obat_operasi['hargasatuan'] * $obat_operasi['jumlah'];
           $jumlah_total_obat_operasi += $obat_operasi['harga'];
           $result_detail['obat_operasi'][] = $obat_operasi;
         }

         $result_detail['resep_pulang'] = $this->db('resep_pulang')
           ->join('databarang', 'databarang.kode_brng=resep_pulang.kode_brng')
           ->where('resep_pulang.no_rawat', $no_rawat)
           ->toArray();

       }

       $data['billing'] = $result_detail;

    }

    /* End menggunakan billing bawaan mlITE */

    $data['instansi'] = $instansi;

    $print_sep = array();
    if (!empty($this->_getSEPInfo('no_sep', $no_rawat))) {
      $print_sep['bridging_sep'] = $this->db('bridging_sep')->where('no_sep', $this->_getSEPInfo('no_sep', $no_rawat))->oneArray();
      $print_sep['bpjs_prb'] = $this->db('bpjs_prb')->where('no_sep', $this->_getSEPInfo('no_sep', $no_rawat))->oneArray();
      $print_sep['batas_rujukan'] = '';
      if (!empty($print_sep['bridging_sep']['tglrujukan'])) {
          $print_sep['batas_rujukan'] = date('Y-m-d', strtotime($print_sep['bridging_sep']['tglrujukan'] . ' +85 days'));
      }
      switch ($print_sep['bridging_sep']['klsnaik']) {
        case '2':
          $print_sep['kelas_naik'] = 'Kelas VIP';
          break;
        case '3':
          $print_sep['kelas_naik'] = 'Kelas 1';
          break;
        case '4':
          $print_sep['kelas_naik'] = 'Kelas 2';
          break;

        default:
          $print_sep['kelas_naik'] = "";
          break;
      }
    }
    $print_sep['nama_instansi'] = $this->settings->get('settings.nama_instansi');
    $print_sep['logoURL'] = url(MODULES . '/vclaim/img/bpjslogo.png');
    $data['print_sep'] = $print_sep;

    $cek_spri = $this->db('bridging_surat_pri_bpjs')->where('no_rawat', $this->revertNorawat($id))->oneArray();
    $data['cek_spri'] = $cek_spri;

    $print_spri = array();
    if (!empty($this->_getSPRIInfo('no_surat', $no_rawat))) {
      $print_spri['bridging_surat_pri_bpjs'] = $this->db('bridging_surat_pri_bpjs')->where('no_surat', $this->_getSPRIInfo('no_surat', $no_rawat))->oneArray();
    }
    $print_spri['nama_instansi'] = $this->settings->get('settings.nama_instansi');
    $print_spri['logoURL'] = url(MODULES . '/vclaim/img/bpjslogo.png');
    $data['print_spri'] = $print_spri;

    $resume_pasien = $this->db('resume_pasien')
      ->join('dokter', 'dokter.kd_dokter = resume_pasien.kd_dokter')
      ->where('no_rawat', $this->revertNorawat($id))
      ->oneArray();
    if(!$this->db('resume_pasien')->where('no_rawat', $this->revertNorawat($id))->oneArray()) {
      $resume_pasien = $this->db('resume_pasien_ranap')
        ->join('dokter', 'dokter.kd_dokter = resume_pasien_ranap.kd_dokter')
        ->where('no_rawat', $this->revertNorawat($id))
        ->oneArray();
    }
    $data['resume_pasien'] = $resume_pasien;

    $pasien = $this->db('pasien')
      ->join('kecamatan', 'kecamatan.kd_kec = pasien.kd_kec')
      ->join('kabupaten', 'kabupaten.kd_kab = pasien.kd_kab')
      ->where('no_rkm_medis', $this->getRegPeriksaInfo('no_rkm_medis', $this->revertNorawat($id)))
      ->oneArray();
    $reg_periksa = $this->db('reg_periksa')
      ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
      ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
      ->join('penjab', 'penjab.kd_pj = reg_periksa.kd_pj')
      ->where('stts', '<>', 'Batal')
      ->where('no_rawat', $this->revertNorawat($id))
      ->oneArray();
    $rows_dpjp_ranap = $this->db('dpjp_ranap')
      ->join('dokter', 'dokter.kd_dokter = dpjp_ranap.kd_dokter')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $dpjp_i = 1;
    $dpjp_ranap = [];
    foreach ($rows_dpjp_ranap as $row) {
      $row['nomor'] = $dpjp_i++;
      $dpjp_ranap[] = $row;
    }
    $rujukan_internal = $this->db('mlite_rujukan_internal_poli')
      ->join('poliklinik', 'poliklinik.kd_poli = mlite_rujukan_internal_poli.kd_poli')
      ->join('dokter', 'dokter.kd_dokter = mlite_rujukan_internal_poli.kd_dokter')
      ->where('no_rawat', $this->revertNorawat($id))
      ->oneArray();
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $this->revertNorawat($id))
      ->where('diagnosa_pasien.status', 'Ralan')
      ->toArray();
    if($reg_periksa['status_lanjut'] == 'Ranap'){
      $diagnosa_pasien = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $this->revertNorawat($id))
        ->where('diagnosa_pasien.status', 'Ranap')
        ->toArray();
    }
    $prosedur_pasien = $this->db('prosedur_pasien')
      ->join('icd9', 'icd9.kode = prosedur_pasien.kode')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $pemeriksaan_ralan = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $this->revertNorawat($id))
      ->asc('tgl_perawatan')
      ->asc('jam_rawat')
      ->toArray();
    $pemeriksaan_ranap = $this->db('pemeriksaan_ranap')
      ->where('no_rawat', $this->revertNorawat($id))
      ->asc('tgl_perawatan')
      ->asc('jam_rawat')
      ->toArray();
    $rawat_jl_dr = $this->db('rawat_jl_dr')
      ->join('jns_perawatan', 'rawat_jl_dr.kd_jenis_prw=jns_perawatan.kd_jenis_prw')
      ->join('dokter', 'rawat_jl_dr.kd_dokter=dokter.kd_dokter')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $rawat_jl_pr = $this->db('rawat_jl_pr')
      ->join('jns_perawatan', 'rawat_jl_pr.kd_jenis_prw=jns_perawatan.kd_jenis_prw')
      ->join('petugas', 'rawat_jl_pr.nip=petugas.nip')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $rawat_jl_drpr = $this->db('rawat_jl_drpr')
      ->join('jns_perawatan', 'rawat_jl_drpr.kd_jenis_prw=jns_perawatan.kd_jenis_prw')
      ->join('dokter', 'rawat_jl_drpr.kd_dokter=dokter.kd_dokter')
      ->join('petugas', 'rawat_jl_drpr.nip=petugas.nip')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $rawat_inap_dr = $this->db('rawat_inap_dr')
      ->join('jns_perawatan_inap', 'rawat_inap_dr.kd_jenis_prw=jns_perawatan_inap.kd_jenis_prw')
      ->join('dokter', 'rawat_inap_dr.kd_dokter=dokter.kd_dokter')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $rawat_inap_pr = $this->db('rawat_inap_pr')
      ->join('jns_perawatan_inap', 'rawat_inap_pr.kd_jenis_prw=jns_perawatan_inap.kd_jenis_prw')
      ->join('petugas', 'rawat_inap_pr.nip=petugas.nip')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $rawat_inap_drpr = $this->db('rawat_inap_drpr')
      ->join('jns_perawatan_inap', 'rawat_inap_drpr.kd_jenis_prw=jns_perawatan_inap.kd_jenis_prw')
      ->join('dokter', 'rawat_inap_drpr.kd_dokter=dokter.kd_dokter')
      ->join('petugas', 'rawat_inap_drpr.nip=petugas.nip')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $kamar_inap = $this->db('kamar_inap')
      ->join('kamar', 'kamar_inap.kd_kamar=kamar.kd_kamar')
      ->join('bangsal', 'kamar.kd_bangsal=bangsal.kd_bangsal')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $operasi = $this->db('operasi')
      ->join('paket_operasi', 'operasi.kode_paket=paket_operasi.kode_paket')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $tindakan_radiologi = $this->db('periksa_radiologi')
      ->join('jns_perawatan_radiologi', 'periksa_radiologi.kd_jenis_prw=jns_perawatan_radiologi.kd_jenis_prw')
      ->join('dokter', 'periksa_radiologi.kd_dokter=dokter.kd_dokter')
      ->join('petugas', 'periksa_radiologi.nip=petugas.nip')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $hasil_radiologi = $this->db('hasil_radiologi')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $pemeriksaan_laboratorium = [];
    $rows_pemeriksaan_laboratorium = $this->db('periksa_lab')
      ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    foreach ($rows_pemeriksaan_laboratorium as $value) {
      $value['detail_periksa_lab'] = $this->db('detail_periksa_lab')
        ->join('template_laboratorium', 'template_laboratorium.id_template=detail_periksa_lab.id_template')
        ->where('detail_periksa_lab.no_rawat', $value['no_rawat'])
        ->where('detail_periksa_lab.kd_jenis_prw', $value['kd_jenis_prw'])
        ->toArray();
      $pemeriksaan_laboratorium[] = $value;
    }
    $pemberian_obat = $this->db('detail_pemberian_obat')
      ->join('databarang', 'detail_pemberian_obat.kode_brng=databarang.kode_brng')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $obat_operasi = $this->db('beri_obat_operasi')
      ->join('obatbhp_ok', 'beri_obat_operasi.kd_obat=obatbhp_ok.kd_obat')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $resep_pulang = $this->db('resep_pulang')
      ->join('databarang', 'resep_pulang.kode_brng=databarang.kode_brng')
      ->where('no_rawat', $this->revertNorawat($id))
      ->toArray();
    $laporan_operasi = $this->db('laporan_operasi')
      ->where('no_rawat', $this->revertNorawat($id))
      ->oneArray();

    $data['pasien'] = $pasien;
    $data['reg_periksa'] = $reg_periksa;
    //$data['rujukan_internal'] = $rujukan_internal;
    $data['dpjp_ranap'] = $dpjp_ranap;
    $data['diagnosa_pasien'] = $diagnosa_pasien;
    $data['prosedur_pasien'] = $prosedur_pasien;
    $data['pemeriksaan_ralan'] = $pemeriksaan_ralan;
    $data['pemeriksaan_ranap'] = $pemeriksaan_ranap;
    $data['rawat_jl_dr'] = $rawat_jl_dr;
    $data['rawat_jl_pr'] = $rawat_jl_pr;
    $data['rawat_jl_drpr'] = $rawat_jl_drpr;
    $data['rawat_inap_dr'] = $rawat_inap_dr;
    $data['rawat_inap_pr'] = $rawat_inap_pr;
    $data['rawat_inap_drpr'] = $rawat_inap_drpr;
    $data['kamar_inap'] = $kamar_inap;
    $data['operasi'] = $operasi;
    $data['tindakan_radiologi'] = $tindakan_radiologi;
    $data['hasil_radiologi'] = $hasil_radiologi;
    //$data['saran_rad'] = $saran_rad;
    $data['pemeriksaan_laboratorium'] = $pemeriksaan_laboratorium;
    $data['pemberian_obat'] = $pemberian_obat;
    $data['obat_operasi'] = $obat_operasi;
    $data['resep_pulang'] = $resep_pulang;
    $data['laporan_operasi'] = $laporan_operasi;

    $data['berkas_digital'] = $berkas_digital;
    $data['hasil_radiologi'] = $this->db('hasil_radiologi')->where('no_rawat', $this->revertNorawat($id))->toArray();
    $data['gambar_radiologi'] = $this->db('gambar_radiologi')->where('no_rawat', $this->revertNorawat($id))->toArray();
    $data['vedika'] = htmlspecialchars_array($this->settings('vedika'));
    $data['pengaturan_billing'] = $this->settings->get('vedika.billing');
    return $data;
  }

  public function getPDF($id)
  {
    $data = $this->getPdfData($id);
    foreach ($data as $key => $value) {
      $this->tpl->set($key, $value);
    }
    echo $this->tpl->draw(MODULES . '/vedika/view/admin/pdf.html', true);
    exit();
  }

  public function getSetStatus($id)
  {
    $set_status = $this->db('bridging_sep')->where('no_sep', $id)->oneArray();
    $vedika = $this->db('mlite_vedika')->join('mlite_vedika_feedback','mlite_vedika_feedback.nosep=mlite_vedika.nosep')->where('mlite_vedika.nosep', $id)->asc('mlite_vedika.id')->toArray();
    $this->tpl->set('logo', $this->settings->get('settings.logo'));
    $this->tpl->set('nama_instansi', $this->settings->get('settings.nama_instansi'));
    $this->tpl->set('set_status', $set_status);
    $this->tpl->set('vedika', $vedika);
    echo $this->tpl->draw(MODULES . '/vedika/view/admin/setstatus.html', true);
    exit();
  }

  public function getBerkasPasien()
  {
    echo $this->tpl->draw(MODULES . '/vedika/view/admin/berkaspasien.html', true);
    exit();
  }

  public function anyBerkasPerawatan($no_rawat)
  {
    $row_berkasdig = $this->db('berkas_digital_perawatan')
      ->join('master_berkas_digital', 'master_berkas_digital.kode=berkas_digital_perawatan.kode')
      ->where('berkas_digital_perawatan.no_rawat', revertNorawat($no_rawat))
      ->toArray();

    $this->assign['master_berkas_digital'] = $this->db('master_berkas_digital')->toArray();
    $this->assign['berkas_digital'] = $row_berkasdig;

    $this->assign['no_rawat'] = revertNorawat($no_rawat);
    $this->assign['user_role'] = $this->core->getUserInfo('role');
    $this->tpl->set('berkasperawatan', $this->assign);

    echo $this->tpl->draw(MODULES . '/vedika/view/admin/berkasperawatan.html', true);
    exit();
  }

  public function postSaveBerkasDigital()
  {
    $cekUpload = validateUploadedFile(
      $_FILES['files'] ?? [],
      ['jpg', 'jpeg', 'png', 'gif', 'pdf'],
      ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'],
      5 * 1024 * 1024 // maks 5MB per berkas klaim
    );
    if (isset($cekUpload['error'])) {
      echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      exit();
    }

    if(MULTI_APP) {

      $curl = curl_init();
      $filePath = $_FILES['files']['tmp_name'];

      curl_setopt_array($curl, array(
        CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode']),
        CURLOPT_HTTPHEADER => array(),
      ));

      $response = curl_exec($curl);
      $curlError = curl_error($curl);

      curl_close($curl);
      $json = json_decode($response, true);
      if($json['status'] == 'Success') {
        echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
      } else {
        echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
      }

    } else {    
      $dir    = $this->_uploads;
      $cntr   = 0;

      $image = $_FILES['files']['tmp_name'];
      $img = new \Systems\Lib\Image();
      $id = convertNorawat($_POST['no_rawat']);
      if ($img->load($image)) {
        $imgName = time() . $cntr++;
        $imgPath = $dir . '/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
        $lokasi_file = 'pages/upload/' . $id . '_' . $imgName . '.' . $img->getInfos('type');
        $img->save($imgPath);
        $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
        if ($query) {
          echo '<br><img src="' . WEBAPPS_URL . '/berkasrawat/' . $lokasi_file . '" width="150" />';
        }
      }
    }
    exit();
  }

  public function postSaveStatus()
  {
    redirect(url([ADMIN, 'vedika', 'data']));
    //redirect(parseURL());
  }

  private function _getSEPInfo($field, $no_rawat)
  {
    $row = $this->db('bridging_sep')->where('no_rawat', $no_rawat)->oneArray();
    if(!$row) {
      $row[$field] = '';
    }
    return $row[$field];
  }

  private function _getSPRIInfo($field, $no_rawat)
  {
    $row = $this->db('bridging_surat_pri_bpjs')->where('no_rawat', $no_rawat)->oneArray();
    if(!$row) {
      $row[$field] = '';
    }
    return $row[$field];
  }

  private function _getDiagnosa($field, $no_rawat, $status_lanjut)
  {
    $row = $this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')->where('diagnosa_pasien.no_rawat', $no_rawat)->where('diagnosa_pasien.prioritas', 1)->where('diagnosa_pasien.status', $status_lanjut)->oneArray();
    if(!$row) {
      $row[$field] = '';
    }
    return $row[$field];
  }

  public function getSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'vedika', 'formsepvclaim']));
    }
    $this->_addHeaderFiles();
    $this->assign['title'] = 'Pengaturan Modul Vedika';
    $this->assign['vedika'] = htmlspecialchars_array($this->settings('vedika'));
    $this->assign['penjab'] = $this->_getPenjab($this->settings->get('vedika.carabayar'));
    $this->assign['master_berkas_digital'] = $this->db('master_berkas_digital')->toArray();
    return $this->draw('settings.html', ['settings' => htmlspecialchars_array($this->assign)]);
  }

  public function postSaveSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'vedika', 'formsepvclaim']));
    }
    $_POST['vedika']['carabayar'] = implode(',', $_POST['vedika']['carabayar']);
    foreach ($_POST['vedika'] as $key => $val) {
      $this->settings('vedika', $key, $val);
    }
    $this->notify('success', 'Pengaturan telah disimpan');
    redirect(url([ADMIN, 'vedika', 'settings']));
  }

  public function getMappingInacbgs()
  {
    $this->_addHeaderFiles();
    $this->assign['title'] = 'Pengaturan Mapping Inacbgs';
    $this->assign['vedika'] = htmlspecialchars_array($this->settings('vedika'));
    $this->assign['penjab'] = $this->_getPenjab($this->settings->get('vedika.carabayar'));
    $this->assign['kategori_perawatan'] = $this->db('kategori_perawatan')->toArray();
    return $this->draw('mapping.inacbgs.html', ['settings' => htmlspecialchars_array($this->assign)]);
  }

  public function postSaveMappingInacbgs()
  {
    foreach ($_POST['vedika'] as $key => $val) {
      $this->settings('vedika', $key, $val);
    }
    $this->notify('success', 'Pengaturan telah disimpan');
    redirect(url([ADMIN, 'vedika', 'mappinginacbgs']));
  }

  public function getBridgingEklaim()
  {
    $this->_addHeaderFiles();
    $this->assign['title'] = 'Pengaturan Modul Vedika';
    $this->assign['vedika'] = htmlspecialchars_array($this->settings('vedika'));
    return $this->draw('bridging.eklaim.html', ['settings' => htmlspecialchars_array($this->assign)]);
  }

  public function postSaveBridgingEklaim()
  {
    foreach ($_POST['vedika'] as $key => $val) {
      $this->settings('vedika', $key, $val);
    }
    $this->notify('success', 'Pengaturan telah disimpan');
    redirect(url([ADMIN, 'vedika', 'bridgingeklaim']));
  }

  // Slug navigasi 'uservedika' dipetakan ke getUservedika(), datanya sama dengan getUsers().
  public function getUservedika()
  {
    return $this->getUsers();
  }

  public function getUsers()
  {
    $rows = $this->db('mlite_users_vedika')->toArray();
    foreach ($rows as &$row) {
        $row['editURL'] = url([ADMIN, 'vedika', 'useredit', $row['id']]);
        $row['delURL']  = url([ADMIN, 'vedika', 'userdelete', $row['id']]);
    }
    return $this->draw('users.html', ['users' => htmlspecialchars_array($rows)]);
  }

  public function getUserAdd()
  {
    $this->assign['form'] = ['username' => '', 'fullname' => '', 'password' => ''];
    return $this->draw('user.form.html', ['users' => htmlspecialchars_array($this->assign)]);
  }

  public function getUserEdit($id)
  {
    $this->assign['form'] = $this->db('mlite_users_vedika')->where('id', $id)->oneArray();
    return $this->draw('user.form.html', ['users' => htmlspecialchars_array($this->assign)]);
  }

  public function postUserSave($id = null)
  {
    if (!$id) {    // new
      $query = $this->db('mlite_users_vedika')
      ->save([
        'username' => $_POST['username'],
        'fullname' => $_POST['fullname'],
        'password' => $_POST['password']
      ]);
    } else {        // edit
      $query = $this->db('mlite_users_vedika')
      ->where('id', $id)
      ->save([
        'username' => $_POST['username'],
        'fullname' => $_POST['fullname'],
        'password' => $_POST['password']
      ]);
    }

    if ($query) {
        $this->notify('success', 'Pengguna berhasil disimpan.');
    } else {
        $this->notify('failure', 'Gagak menyimpan pengguna.');
    }

    redirect(url([ADMIN, 'vedika', 'users']));
  }

  public function getUserDelete($id)
  {
    if ($this->db('mlite_users_vedika')->delete($id)) {
        $this->notify('success', 'Pengguna berhasil dihapus.');
    } else {
        $this->notify('failure', 'Tak dapat menghapus pengguna.');
    }
    redirect(url([ADMIN, 'vedika', 'users']));
  }

  public function getPegawaiInfo($field, $nik)
  {
    $row = $this->db('pegawai')->where('nik', $nik)->oneArray();
    if(!$row) {
      $row[$field] = '';
    }
    return $row[$field];
  }

  public function getPasienInfo($field, $no_rkm_medis)
  {
    $row = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
    if(!$row) {
      $row[$field] = '';
    }
    return $row[$field];
  }

  private function _getProsedur($field, $no_rawat, $status_lanjut)
  {
      $row = $this->db('prosedur_pasien')->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', $no_rawat)->where('prosedur_pasien.prioritas', 1)->where('prosedur_pasien.status', $status_lanjut)->oneArray();
      if(!$row) {
        $row[$field] = '';
      }
      return $row[$field];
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

  public function getRegPeriksaInfo($field, $no_rawat)
  {
    $row = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
    return $row[$field];
  }

  public function convertNorawat($text)
  {
    setlocale(LC_ALL, 'en_EN');
    $text = str_replace('/', '', trim($text));
    return $text;
  }

  public function revertNorawat($text)
  {
    setlocale(LC_ALL, 'en_EN');
    $tahun = substr($text, 0, 4);
    $bulan = substr($text, 4, 2);
    $tanggal = substr($text, 6, 2);
    $nomor = substr($text, 8, 6);
    $result = $tahun . '/' . $bulan . '/' . $tanggal . '/' . $nomor;
    return $result;
  }

  public function getResume($status_lanjut, $no_rawat)
  {
    if($status_lanjut == 'Ralan') {
      echo $this->draw('form.resume.html', [
        'status_lanjut' => $status_lanjut,
        'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'diagnosa' => htmlspecialchars_array($this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('diagnosa_pasien.status', 'Ralan')->oneArray()),
        'prosedur' => htmlspecialchars_array($this->db('prosedur_pasien')->join('icd9', 'icd9.kode=prosedur_pasien.kode')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('status', 'Ralan')->oneArray()),
        'resume_pasien' => htmlspecialchars_array($this->db('resume_pasien')->where('no_rawat', revertNoRawat($no_rawat))->oneArray())
      ]);
    }
    if($status_lanjut == 'Ranap') {
      echo $this->draw('form.resume.ranap.html', [
        'status_lanjut' => $status_lanjut,
        'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'kamar_inap' => htmlspecialchars_array($this->db('kamar_inap')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'diagnosa_utama' => htmlspecialchars_array($this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('diagnosa_pasien.status', 'Ranap')->oneArray()),
        'prosedur_utama' => htmlspecialchars_array($this->db('prosedur_pasien')->join('icd9', 'icd9.kode=prosedur_pasien.kode')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('status', 'Ranap')->oneArray()),
        'resume_pasien' => htmlspecialchars_array($this->db('resume_pasien_ranap')->where('no_rawat', revertNoRawat($no_rawat))->oneArray())
      ]);
    }
    exit();
  }

  public function postSaveResume()
  {

    if($this->db('resume_pasien')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {
      $this->db('resume_pasien')
        ->where('no_rawat', $_POST['no_rawat'])
        ->save([
        'kd_dokter'  => $this->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
        'keluhan_utama' => '-',
        'jalannya_penyakit' => '-',
        'pemeriksaan_penunjang' => '-',
        'hasil_laborat' => '-',
        'diagnosa_utama' => $_POST['diagnosa_utama'],
        'kd_diagnosa_utama' => '-',
        'diagnosa_sekunder' => '-',
        'kd_diagnosa_sekunder' => '-',
        'diagnosa_sekunder2' => '-',
        'kd_diagnosa_sekunder2' => '-',
        'diagnosa_sekunder3' => '-',
        'kd_diagnosa_sekunder3' => '-',
        'diagnosa_sekunder4' => '-',
        'kd_diagnosa_sekunder4' => '-',
        'prosedur_utama' => $_POST['prosedur_utama'],
        'kd_prosedur_utama' => '-',
        'prosedur_sekunder' => '-',
        'kd_prosedur_sekunder' => '-',
        'prosedur_sekunder2' => '-',
        'kd_prosedur_sekunder2' => '-',
        'prosedur_sekunder3' => '-',
        'kd_prosedur_sekunder3' => '-',
        'kondisi_pulang'  => $_POST['kondisi_pulang'],
        'obat_pulang' => '-'
      ]);
    } else {
      $this->db('resume_pasien')->save([
        'no_rawat' => $_POST['no_rawat'],
        'kd_dokter'  => $this->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
        'keluhan_utama' => '-',
        'jalannya_penyakit' => '-',
        'pemeriksaan_penunjang' => '-',
        'hasil_laborat' => '-',
        'diagnosa_utama' => $_POST['diagnosa_utama'],
        'kd_diagnosa_utama' => '-',
        'diagnosa_sekunder' => '-',
        'kd_diagnosa_sekunder' => '-',
        'diagnosa_sekunder2' => '-',
        'kd_diagnosa_sekunder2' => '-',
        'diagnosa_sekunder3' => '-',
        'kd_diagnosa_sekunder3' => '-',
        'diagnosa_sekunder4' => '-',
        'kd_diagnosa_sekunder4' => '-',
        'prosedur_utama' => $_POST['prosedur_utama'],
        'kd_prosedur_utama' => '-',
        'prosedur_sekunder' => '-',
        'kd_prosedur_sekunder' => '-',
        'prosedur_sekunder2' => '-',
        'kd_prosedur_sekunder2' => '-',
        'prosedur_sekunder3' => '-',
        'kd_prosedur_sekunder3' => '-',
        'kondisi_pulang'  => $_POST['kondisi_pulang'],
        'obat_pulang' => '-'
      ]);
    }
    exit();
  }

  public function postSaveResumeRanap()
  {

    if($this->db('resume_pasien')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {
      $this->db('resume_pasien')
        ->where('no_rawat', $_POST['no_rawat'])
        ->save([
        'kd_dokter'  => $this->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
        'keluhan_utama' => '-',
        'jalannya_penyakit' => '-',
        'pemeriksaan_penunjang' => '-',
        'hasil_laborat' => '-',
        'diagnosa_utama' => $_POST['diagnosa_utama'],
        'kd_diagnosa_utama' => '-',
        'diagnosa_sekunder' => '-',
        'kd_diagnosa_sekunder' => '-',
        'diagnosa_sekunder2' => '-',
        'kd_diagnosa_sekunder2' => '-',
        'diagnosa_sekunder3' => '-',
        'kd_diagnosa_sekunder3' => '-',
        'diagnosa_sekunder4' => '-',
        'kd_diagnosa_sekunder4' => '-',
        'prosedur_utama' => $_POST['prosedur_utama'],
        'kd_prosedur_utama' => '-',
        'prosedur_sekunder' => '-',
        'kd_prosedur_sekunder' => '-',
        'prosedur_sekunder2' => '-',
        'kd_prosedur_sekunder2' => '-',
        'prosedur_sekunder3' => '-',
        'kd_prosedur_sekunder3' => '-',
        'kondisi_pulang'  => $_POST['kondisi_pulang'],
        'obat_pulang' => '-'
      ]);
    } else {
      $this->db('resume_pasien')->save([
        'no_rawat' => $_POST['no_rawat'],
        'kd_dokter'  => $this->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
        'keluhan_utama' => '-',
        'jalannya_penyakit' => '-',
        'pemeriksaan_penunjang' => '-',
        'hasil_laborat' => '-',
        'diagnosa_utama' => $_POST['diagnosa_utama'],
        'kd_diagnosa_utama' => '-',
        'diagnosa_sekunder' => '-',
        'kd_diagnosa_sekunder' => '-',
        'diagnosa_sekunder2' => '-',
        'kd_diagnosa_sekunder2' => '-',
        'diagnosa_sekunder3' => '-',
        'kd_diagnosa_sekunder3' => '-',
        'diagnosa_sekunder4' => '-',
        'kd_diagnosa_sekunder4' => '-',
        'prosedur_utama' => $_POST['prosedur_utama'],
        'kd_prosedur_utama' => '-',
        'prosedur_sekunder' => '-',
        'kd_prosedur_sekunder' => '-',
        'prosedur_sekunder2' => '-',
        'kd_prosedur_sekunder2' => '-',
        'prosedur_sekunder3' => '-',
        'kd_prosedur_sekunder3' => '-',
        'kondisi_pulang'  => $_POST['kondisi_pulang'],
        'obat_pulang' => '-'
      ]);
    }
    exit();
  }

  public function getDisplayResume($no_rawat)
  {
    $resume_pasien = $this->db('resume_pasien')->where('no_rawat', revertNoRawat($no_rawat))->oneArray();
    echo $this->draw('display.resume.html', ['resume_pasien' => htmlspecialchars_array($resume_pasien)]);
    exit();
  }

  public function postSaveICD10()
  {
    $_POST['status_penyakit'] = 'Baru';
    unset($_POST['nama']);
    $this->db('diagnosa_pasien')->save($_POST);
    exit();
  }  

  public function postICD10()
  {

    if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('penyakit')
            ->like('kd_penyakit', $key)
            ->orLike('nm_penyakit', $key)
            ->asc('kd_penyakit')
            ->limit(10)
            ->toArray();

        if(count($rows)){
            foreach ($rows as $row) {
                $code = $row["kd_penyakit"];
                $name = $row["nm_penyakit"];

                $output .= '<li class="list-group-item link-class" '
                    . 'data-code="'.htmlspecialchars($code, ENT_QUOTES).'" '
                    . 'data-name="'.htmlspecialchars($name, ENT_QUOTES).'" '
                    . 'data-display-code="'.htmlspecialchars($code, ENT_QUOTES).'" '
                    . 'data-display-name="'.htmlspecialchars($name, ENT_QUOTES).'">'
                    . '<div class="selectator_option_title">'
                    . htmlspecialchars($code, ENT_QUOTES)
                    . '</div>'
                    . '<div class="selectator_option_subtitle">'
                    . htmlspecialchars($name, ENT_QUOTES)
                    . '</div>'
                    . '</li>';
            }
        } else {
            $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
        }
        echo $output;
    }

    exit();

  }

  public function postSaveICD9()
  {
    unset($_POST['nama']);
    $this->db('prosedur_pasien')->save($_POST);
    exit();
  }

  public function postICD9()
  {

    if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";

        $rows = $this->db('icd9')
            ->like('kode', $key)
            ->orLike('deskripsi_panjang', $key)
            ->asc('kode')
            ->limit(10)
            ->toArray();

        if(count($rows)){
            foreach ($rows as $row) {
                $code = $row["kode"];
                $name = $row["deskripsi_panjang"];

                $output .= '<li class="list-group-item link-class" '
                    . 'data-code="'.htmlspecialchars($code, ENT_QUOTES).'" '
                    . 'data-name="'.htmlspecialchars($name, ENT_QUOTES).'" '
                    . 'data-display-code="'.htmlspecialchars($code, ENT_QUOTES).'" '
                    . 'data-display-name="'.htmlspecialchars($name, ENT_QUOTES).'">'
                    . '<div class="selectator_option_title">'
                    . htmlspecialchars($code, ENT_QUOTES)
                    . '</div>'
                    . '<div class="selectator_option_subtitle">'
                    . htmlspecialchars($name, ENT_QUOTES)
                    . '</div>'
                    . '</li>';
            }
        } else {
            $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
        }

        echo $output;
    }

    exit();

  }

  public function getUbahDiagnosa($status_lanjut, $no_rawat)
  {
    $diagnosa_pasien = $this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')->where('diagnosa_pasien.no_rawat', revertNoRawat($no_rawat))->where('diagnosa_pasien.status', $status_lanjut)->asc('prioritas')->toArray();
    echo $this->draw('ubah.diagnosa.html', ['no_rawat' => htmlspecialchars_array(revertNoRawat($no_rawat)), 'diagnosa_pasien' => htmlspecialchars_array($diagnosa_pasien), 'status_lanjut' => htmlspecialchars_array($status_lanjut)]);
    exit();
  }

  public function getDisplayDiagnosa($status_lanjut, $no_rawat)
  {
    $diagnosa_pasien = $this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')->where('diagnosa_pasien.no_rawat', revertNoRawat($no_rawat))->where('diagnosa_pasien.status', $status_lanjut)->asc('prioritas')->toArray();
    echo $this->draw('display.diagnosa.html', ['no_rawat' => revertNoRawat($no_rawat), 'diagnosa_pasien' => htmlspecialchars_array($diagnosa_pasien), 'status_lanjut' => $status_lanjut]);
    exit();
  }

  public function postHapusDiagnosa()
  {
    $query = $this->db('diagnosa_pasien')->where('no_rawat', $_POST['no_rawat'])->where('kd_penyakit', $_POST['kd_penyakit'])->where('prioritas', $_POST['prioritas'])->delete();
    //echo 'Hapus';
    exit();
  }

  public function getUbahProsedur($status_lanjut, $no_rawat)
  {
    $prosedur_pasien = $this->db('prosedur_pasien')->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', revertNoRawat($no_rawat))->where('prosedur_pasien.status', $status_lanjut)->asc('prioritas')->toArray();
    echo $this->draw('ubah.prosedur.html', ['no_rawat' => htmlspecialchars_array(revertNoRawat($no_rawat)), 'prosedur_pasien' => htmlspecialchars_array($prosedur_pasien), 'status_lanjut' => htmlspecialchars_array($status_lanjut)]);
    exit();
  }

  public function getDisplayProsedur($status_lanjut, $no_rawat)
  {
    $prosedur_pasien = $this->db('prosedur_pasien')->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', revertNoRawat($no_rawat))->where('prosedur_pasien.status', $status_lanjut)->asc('prioritas')->toArray();
    echo $this->draw('display.prosedur.html', ['no_rawat' => revertNoRawat($no_rawat), 'prosedur_pasien' => htmlspecialchars_array($prosedur_pasien), 'status_lanjut' => $status_lanjut]);
    exit();
  }

  public function postHapusProsedur()
  {
    $query = $this->db('prosedur_pasien')->where('no_rawat', $_POST['no_rawat'])->where('kode', $_POST['kode'])->where('prioritas', $_POST['prioritas'])->delete();
    //echo 'Hapus';
    exit();
  }

  public function getBridgingInacbgs($no_rawat)
  {
    $reg_periksa = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
      ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->oneArray();
    $pemeriksaan = $this->db('pemeriksaan_ralan')->where('no_rawat', $reg_periksa['no_rawat'])->limit(1)->desc('tgl_perawatan')->desc('jam_rawat')->toArray();
    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $pemeriksaan = $this->db('pemeriksaan_ranap')->where('no_rawat', $reg_periksa['no_rawat'])->limit(1)->desc('tgl_perawatan')->desc('jam_rawat')->toArray();
    }
    $reg_periksa['sistole'] = strtok($pemeriksaan[0]['tensi'], '/');
    $reg_periksa['diastole'] = substr($pemeriksaan[0]['tensi'], strpos($pemeriksaan[0]['tensi'], '/') + 1);
    $reg_periksa['no_sep'] = $this->_getSEPInfo('no_sep', revertNoRawat($no_rawat));
    $reg_periksa['kelas_rawat'] = $this->_getSEPInfo('klsrawat', revertNoRawat($no_rawat));
    $reg_periksa['stts_pulang'] = '';
    $reg_periksa['tgl_keluar'] = $reg_periksa['tgl_registrasi'];
    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $_get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', revertNoRawat($no_rawat))->limit(1)->desc('tgl_keluar')->toArray();
      $reg_periksa['tgl_keluar'] = $_get_kamar_inap[0]['tgl_keluar'].' '.$_get_kamar_inap[0]['jam_keluar'];
      $reg_periksa['stts_pulang'] = $_get_kamar_inap[0]['stts_pulang'];
      $get_kamar = $this->db('kamar')->where('kd_kamar', $_get_kamar_inap[0]['kd_kamar'])->oneArray();
      $get_bangsal = $this->db('bangsal')->where('kd_bangsal', $get_kamar['kd_bangsal'])->oneArray();
      $reg_periksa['nm_poli'] = $get_bangsal['nm_bangsal'].'/'.$get_kamar['kd_kamar'];
      $reg_periksa['nm_dokter'] = $this->db('dpjp_ranap')
        ->join('dokter', 'dokter.kd_dokter=dpjp_ranap.kd_dokter')
        ->where('no_rawat', revertNoRawat($no_rawat))
        ->toArray();
    }

    $row_diagnosa = $this->db('diagnosa_pasien')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->asc('prioritas')
      ->toArray();
    $a_diagnosa=1;
    $penyakit = '';
    foreach ($row_diagnosa as $row) {
      if($a_diagnosa==1){
          $penyakit=$row["kd_penyakit"];
      }else{
          $penyakit=$penyakit."#".$row["kd_penyakit"];
      }
      $a_diagnosa++;
    }

    $row_prosedur = $this->db('prosedur_pasien')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->asc('prioritas')
      ->toArray();
    $prosedur= '';
    $a_prosedur=1;
    foreach ($row_prosedur as $row) {
      if($a_prosedur==1){
          $prosedur=$row["kode"];
      }else{
          $prosedur=$prosedur."#".$row["kode"];
      }
      $a_prosedur++;
    }

    /* Prosedur non bedah ralan */
    $biaya_non_bedah_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_non_bedah_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_non_bedah_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End prosedur non bedah ralan */

    /* Prosedur non bedah ranap */
    $biaya_non_bedah_dr_ranap = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_non_bedah_pr_ranap = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_non_bedah_drpr_ranap = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_non_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End prosedur non bedah ranap */

    $total_biaya_non_bedah = 0;
    foreach (array_merge($biaya_non_bedah_dr, $biaya_non_bedah_pr, $biaya_non_bedah_drpr, $biaya_non_bedah_dr_ranap, $biaya_non_bedah_pr_ranap, $biaya_non_bedah_drpr_ranap) as $row) {
      $total_biaya_non_bedah += $row['biaya_rawat'];
    }

    /* Prosedur bedah ralan */
    $biaya_bedah_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_bedah_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_bedah_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    /* End prosedur bedah ralan */

    /* Prosedur bedah ranap */
    $biaya_bedah_dr_ranap = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan_inap.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_bedah_pr_ranap = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan_inap.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_bedah_drpr_ranap = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan_inap', 'jns_perawatan_inap.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan_inap.kd_kategori', $this->settings->get('vedika.inacbgs_prosedur_bedah'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End prosedur bedah ranap */

    /* Start biaya operasi */
    $biaya_operasi = $this->db('operasi')
      ->select(['biaya_rawat' => 'SUM(biayaoperator1 + biayaoperator2 + biayaoperator3 + biayaasisten_operator1 + biayaasisten_operator2 + biayadokter_anak + biayaperawaat_resusitas + biayadokter_anestesi + biayaasisten_anestesi + biayabidan + biayaperawat_luar)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->where('status', 'Ralan')
      ->toArray();

    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $biaya_operasi = $this->db('operasi')
        ->select(['biaya_rawat' => 'SUM(biayaoperator1 + biayaoperator2 + biayaoperator3 + biayaasisten_operator1 + biayaasisten_operator2 + biayadokter_anak + biayaperawaat_resusitas + biayadokter_anestesi + biayaasisten_anestesi + biayabidan + biayaperawat_luar)'])
        ->where('no_rawat', revertNoRawat($no_rawat))
        ->where('status', 'Ranap')
        ->toArray();
    }
    /* End biaya operasi */

    $total_biaya_bedah = 0;
    foreach (array_merge($biaya_bedah_dr, $biaya_bedah_pr, $biaya_bedah_drpr, $biaya_bedah_dr_ranap, $biaya_bedah_pr_ranap, $biaya_bedah_drpr_ranap, $biaya_operasi) as $row) {
      $total_biaya_bedah += $row['biaya_rawat'];
    }

    /* Biaya Konsultasi */
    $biaya_poliklinik = $this->db('reg_periksa')
      ->select(['biaya_rawat' => 'SUM(registrasi)'])
      ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_konsultasi_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_konsultasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_konsultasi_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_konsultasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_konsultasi_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_konsultasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Konsultasi */

    $total_biaya_konsultasi = 0;
    foreach (array_merge($biaya_poliklinik, $biaya_konsultasi_dr, $biaya_konsultasi_pr, $biaya_konsultasi_drpr) as $row) {
      $total_biaya_konsultasi += $row['biaya_rawat'];
    }

    /* Biaya Tenaga Ahli */
    $biaya_tenaga_ahli_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_tenaga_ahli'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_tenaga_ahli_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_tenaga_ahli'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_tenaga_ahli_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_tenaga_ahli'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Tenaga Ahli */

    $total_biaya_tenaga_ahli = 0;
    foreach (array_merge($biaya_tenaga_ahli_dr, $biaya_tenaga_ahli_pr, $biaya_tenaga_ahli_drpr) as $row) {
      $total_biaya_tenaga_ahli += $row['biaya_rawat'];
    }

    /* Biaya Keperawatan */
    $biaya_keperawatan_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(tarif_tindakanpr)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_keperawatan_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(tarif_tindakanpr)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_keperawatan_inap_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(tarif_tindakanpr)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_keperawatan_inap_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(tarif_tindakanpr)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Keperawatan */

    $total_biaya_keperawatan = 0;
    foreach (array_merge($biaya_keperawatan_jl_pr, $biaya_keperawatan_jl_drpr, $biaya_keperawatan_inap_pr, $biaya_keperawatan_inap_drpr) as $row) {
      $total_biaya_keperawatan += $row['biaya_rawat'];
    }

    /* Biaya Penunjang */
    $biaya_penunjang_jl_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_penunjang_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_penunjang_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_penunjang_inap_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_penunjang_inap_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_penunjang_inap_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(menejemen)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Penunjang */

    $total_biaya_penunjang = 0;
    foreach (array_merge($biaya_penunjang_jl_dr, $biaya_penunjang_jl_pr, $biaya_penunjang_jl_drpr, $biaya_penunjang_inap_dr, $biaya_penunjang_inap_pr, $biaya_penunjang_inap_drpr) as $row) {
      $total_biaya_penunjang += $row['biaya_rawat'];
    }

    $total_biaya_radiologi = 0;
    $rows_periksa_radiologi = $this->db('periksa_radiologi')
    ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
    ->where('no_rawat', revertNoRawat($no_rawat))
    ->where('periksa_radiologi.status', 'Ralan')
    ->toArray();

    foreach ($rows_periksa_radiologi as $row) {
      $total_biaya_radiologi += $row['biaya'];
    }

    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $rows_periksa_radiologi = $this->db('periksa_radiologi')
      ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->where('periksa_radiologi.status', 'Ranap')
      ->toArray();

      foreach ($rows_periksa_radiologi as $row) {
        $total_biaya_radiologi += $row['biaya'];
      }
    }

    $total_biaya_laboratorium = 0;

    $rows_periksa_lab = $this->db('periksa_lab')
    ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
    ->where('no_rawat', revertNoRawat($no_rawat))
    ->where('periksa_lab.status', 'Ralan')
    ->toArray();

    foreach ($rows_periksa_lab as $row) {
      $total_biaya_laboratorium += $row['biaya'];
    }

    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $rows_periksa_lab = $this->db('periksa_lab')
      ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->where('periksa_lab.status', 'Ranap')
      ->toArray();
      foreach ($rows_periksa_lab as $row) {
        $total_biaya_laboratorium += $row['biaya'];
      }
    }

    $total_biaya_pelayanan_darah = 0;

    /* Biaya Rehabilitasi */

    $biaya_rehabilitasi_jl_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rehabilitasi_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rehabilitasi_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_jl_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rehabilitasi_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rehabilitasi_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rehabilitasi_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rehabilitasi'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Rehabilitasi */

    $total_biaya_rehabilitasi = 0;
    foreach (array_merge($biaya_rehabilitasi_jl_dr, $biaya_rehabilitasi_jl_pr, $biaya_rehabilitasi_jl_drpr,$biaya_rehabilitasi_dr, $biaya_rehabilitasi_pr, $biaya_rehabilitasi_drpr) as $row) {
      $total_biaya_rehabilitasi += $row['biaya_rawat'];
    }

    $total_biaya_kamar = 0;
    if($reg_periksa['status_lanjut'] == 'Ralan') {
      $total_biaya_kamar = $reg_periksa['biaya_reg'];
    }
    $subtotal_biaya_kamar = '0';
    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $__get_kamar_inap = $this->db('kamar_inap')->where('no_rawat', revertNoRawat($no_rawat))->limit(1)->desc('tgl_keluar')->toArray();
      foreach ($__get_kamar_inap as $row) {
        $subtotal_biaya_kamar += $row['ttl_biaya'];
        $total_biaya_kamar = $subtotal_biaya_kamar + $reg_periksa['biaya_reg'];
      }

    }

    /* Biaya Rawat Intensif */
    $biaya_rawat_intensif_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_dr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rawat_intensif'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rawat_intensif_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_pr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rawat_intensif'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();

    $biaya_rawat_intensif_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(biaya_rawat)'])
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw=rawat_inap_drpr.kd_jenis_prw')
      ->where('jns_perawatan.kd_kategori', $this->settings->get('vedika.inacbgs_rawat_intensif'))
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Rawat Intensif */

    $total_biaya_rawat_intensif = 0;
    foreach (array_merge($biaya_rawat_intensif_dr, $biaya_rawat_intensif_pr, $biaya_rawat_intensif_drpr) as $row) {
      $total_biaya_rawat_intensif += $row['biaya_rawat'];
    }

    $sub_total_biaya_obat = 0;

    $rows_pemberian_obat = $this->db('detail_pemberian_obat')
    ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
    ->where('detail_pemberian_obat.no_rawat', revertNoRawat($no_rawat))
    ->where('detail_pemberian_obat.status', 'Ralan')
    ->toArray();

    foreach ($rows_pemberian_obat as $row) {
      $sub_total_biaya_obat += floatval($row['total']);
    }

    if($reg_periksa['status_lanjut'] == 'Ranap') {
      $rows_pemberian_obat = $this->db('detail_pemberian_obat')
      ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
      ->where('detail_pemberian_obat.no_rawat', revertNoRawat($no_rawat))
      //->where('detail_pemberian_obat.status', 'Ranap')
      ->toArray();

      foreach ($rows_pemberian_obat as $row) {
        $sub_total_biaya_obat += floatval($row['total']);
      }
    }


    $jumlah_total_obat_operasi = 0;
    $obat_operasis = $this->db('beri_obat_operasi')->where('no_rawat', revertNoRawat($no_rawat))->toArray();
    foreach ($obat_operasis as $obat_operasi) {
      $obat_operasi['harga'] = $obat_operasi['hargasatuan'] * $obat_operasi['jumlah'];
      $jumlah_total_obat_operasi += $obat_operasi['harga'];
    }

    $total_biaya_obat = $sub_total_biaya_obat + $jumlah_total_obat_operasi;

    $total_biaya_obat_kronis = 0;
    $total_biaya_obat_kemoterapi = 0;

    /* Biaya Alkes */
    $biaya_alkes_jl_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_alkes_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_alkes_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_alkes_inap_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_alkes_inap_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_alkes_inap_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(material)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya Alkes */

    $total_biaya_alkes = 0;
    foreach (array_merge($biaya_alkes_jl_dr, $biaya_alkes_jl_pr, $biaya_alkes_jl_drpr, $biaya_alkes_inap_dr, $biaya_alkes_inap_pr, $biaya_alkes_inap_drpr) as $row) {
      $total_biaya_alkes += $row['biaya_rawat'];
    }

    /* Biaya BMHP */
    $biaya_bmhp_jl_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_bmhp_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_bmhp_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_bmhp_inap_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_bmhp_inap_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_bmhp_inap_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(bhp)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya BMHP */

    $total_biaya_bmhp = 0;
    foreach (array_merge($biaya_bmhp_jl_dr, $biaya_bmhp_jl_pr, $biaya_bmhp_jl_drpr, $biaya_bmhp_inap_dr, $biaya_bmhp_inap_pr, $biaya_bmhp_inap_drpr) as $row) {
      $total_biaya_bmhp += $row['biaya_rawat'];
    }

    /* Biaya KSO */
    $biaya_sewa_alat_jl_dr = $this->db('rawat_jl_dr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_sewa_alat_jl_pr = $this->db('rawat_jl_pr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_sewa_alat_jl_drpr = $this->db('rawat_jl_drpr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_sewa_alat_inap_dr = $this->db('rawat_inap_dr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_sewa_alat_inap_pr = $this->db('rawat_inap_pr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    $biaya_sewa_alat_inap_drpr = $this->db('rawat_inap_drpr')
      ->select(['biaya_rawat' => 'SUM(kso)'])
      ->where('no_rawat', revertNoRawat($no_rawat))
      ->toArray();
    /* End Biaya KSO */

    $total_biaya_sewa_alat = 0;
    foreach (array_merge($biaya_sewa_alat_jl_dr, $biaya_sewa_alat_jl_pr, $biaya_sewa_alat_jl_drpr, $biaya_sewa_alat_inap_dr, $biaya_sewa_alat_inap_pr, $biaya_sewa_alat_inap_drpr) as $row) {
      $total_biaya_sewa_alat += $row['biaya_rawat'];
    }

    /* Yang belum
    ======================
    pelayanan_darah, --> UTD atau by kategori pelayanan darah

    obat_kronis, --> resep dokter by kategori obat
    obat_kemoterapi, --> resep dokter by kategori obat
    ======================
    */

    $total_biaya_tarif_poli_eks = 0;
    $total_biaya_add_payment_pct = 0;

    //$piutang_pasien = $this->db('piutang_pasien')->where('no_rawat', revertNoRawat($no_rawat))->oneArray();
    //$total_biaya_kamar = $piutang_pasien['totalpiutang'] - $total_biaya_non_bedah - $total_biaya_bedah - $total_biaya_konsultasi - $total_biaya_keperawatan - $total_biaya_penunjang - $total_biaya_radiologi - $total_biaya_laboratorium - $total_biaya_pelayanan_darah - $total_biaya_rehabilitasi - $total_biaya_rawat_intensif - $total_biaya_obat - $total_biaya_obat_kronis - $total_biaya_obat_kemoterapi - $total_biaya_alkes - $total_biaya_bmhp - $total_biaya_sewa_alat - $total_biaya_tarif_poli_eks - $total_biaya_add_payment_pct;

    $request ='{
                     "metadata": {
                         "method":"get_claim_data"
                     },
                     "data": {
                         "nomor_sep":"'.$this->_getSEPInfo('no_sep', revertNoRawat($no_rawat)).'"
                     }
                }';

    $msg = $this->Request($request);
    $get_claim_data = [];
    if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
      $get_claim_data = $msg;
      //echo json_encode(htmlspecialchars_array($msg), true);
    }

    $adl = [];
    for($i=12; $i<=60; $i++){
       $adl[] = $i;
    }
    //echo json_encode($adl, true);
    $hide_input_data = false;
    if ($get_claim_data && ($get_claim_data['response']['data']['grouper']['response_idrg']['status_cd'] ?? '') == 'final') {
      $hide_input_data = true;
    }
    echo $this->draw('inacbgs.html', [
      'reg_periksa' => htmlspecialchars_array($reg_periksa),
      'biaya_non_bedah' => htmlspecialchars_array($total_biaya_non_bedah),
      'biaya_bedah' => htmlspecialchars_array($total_biaya_bedah),
      'biaya_konsultasi' => htmlspecialchars_array($total_biaya_konsultasi),
      'biaya_tenaga_ahli' => htmlspecialchars_array($total_biaya_tenaga_ahli),
      'biaya_keperawatan' => htmlspecialchars_array($total_biaya_keperawatan),
      'biaya_penunjang' => htmlspecialchars_array($total_biaya_penunjang),
      'biaya_radiologi' => htmlspecialchars_array($total_biaya_radiologi),
      'biaya_laboratorium' => htmlspecialchars_array($total_biaya_laboratorium),
      'biaya_pelayanan_darah' => htmlspecialchars_array($total_biaya_pelayanan_darah),
      'biaya_rehabilitasi' => htmlspecialchars_array($total_biaya_rehabilitasi),
      'biaya_kamar' => htmlspecialchars_array($total_biaya_kamar),
      'biaya_rawat_intensif' => htmlspecialchars_array($total_biaya_rawat_intensif),
      'biaya_obat' => htmlspecialchars_array($total_biaya_obat),
      'biaya_obat_kronis' => htmlspecialchars_array($total_biaya_obat_kronis),
      'biaya_obat_kemoterapi' => htmlspecialchars_array($total_biaya_obat_kemoterapi),
      'biaya_alkes' => htmlspecialchars_array($total_biaya_alkes),
      'biaya_bmhp' => htmlspecialchars_array($total_biaya_bmhp),
      'biaya_sewa_alat' => htmlspecialchars_array($total_biaya_sewa_alat),
      'biaya_tarif_poli_eks' => htmlspecialchars_array($total_biaya_tarif_poli_eks),
      'biaya_add_payment_pct' => htmlspecialchars_array($total_biaya_add_payment_pct),
      'get_claim_data' => htmlspecialchars_array($get_claim_data),
      'penyakit' => htmlspecialchars_array($penyakit),
      'prosedur' => htmlspecialchars_array($prosedur),
      'adl' => htmlspecialchars_array($adl),
      'hide_input_data' => htmlspecialchars_array($hide_input_data)
    ]);
    exit();
  }

  public function postKirimInacbgs()
  {
    $_POST['jk'] = $this->core->getPasienInfo('jk', $_POST['no_rkm_medis']);;
    $_POST['tgl_lahir'] = $this->core->getPasienInfo('tgl_lahir', $_POST['no_rkm_medis']);;
    $no_rkm_medis      = $this->validTeks(trim($_POST['no_rkm_medis'] ?? ''));
    $norawat           = $this->validTeks(trim($_POST['no_rawat'] ?? ''));
    $tgl_registrasi    = $this->validTeks(trim($_POST['tgl_registrasi'] ?? ''));
    $nosep             = $this->validTeks(trim($_POST['nosep'] ?? ''));
    $nokartu           = $this->validTeks(trim($_POST['nokartu'] ?? ''));
    $nm_pasien         = $this->validTeks(trim($_POST['nm_pasien'] ?? ''));
    $keluar            = $this->validTeks(trim($_POST['keluar'] ?? ''));
    $cara_masuk        = $this->validTeks(trim($_POST['cara_masuk'] ?? ''));
    $kelas_rawat       = $this->validTeks(trim($_POST['kelas_rawat'] ?? ''));
    $adl_sub_acute     = $this->validTeks(trim($_POST['adl_sub_acute'] ?? ''));
    $adl_chronic       = $this->validTeks(trim($_POST['adl_chronic'] ?? ''));
    $icu_indikator     = $this->validTeks(trim($_POST['icu_indikator'] ?? ''));
    $icu_los           = $this->validTeks(trim($_POST['icu_los'] ?? ''));
    $ventilator_hour   = $this->validTeks(trim($_POST['ventilator_hour'] ?? ''));
    $use_ind           = $this->validTeks(trim($_POST['use_ind'] ?? ''));
    $start_dttm        = $this->validTeks(trim($_POST['start_dttm'] ?? ''));
    $stop_dttm         = $this->validTeks(trim($_POST['stop_dttm'] ?? ''));
    $ventilator_hour   = $this->validTeks(trim($_POST['ventilator_hour'] ?? ''));
    $upgrade_class_ind = $this->validTeks(trim($_POST['upgrade_class_ind'] ?? ''));
    $upgrade_class_class = $this->validTeks(trim($_POST['upgrade_class_class'] ?? ''));
    $upgrade_class_los = $this->validTeks(trim($_POST['upgrade_class_los'] ?? ''));
    $upgrade_class_payor = $this->validTeks(trim($_POST['upgrade_class_payor'] ?? ''));
    $add_payment_pct   = $this->validTeks(trim($_POST['add_payment_pct'] ?? ''));
    $birth_weight      = $this->validTeks(trim($_POST['birth_weight'] ?? ''));
    $discharge_status  = $this->validTeks(trim($_POST['discharge_status'] ?? ''));
    $diagnosa          = $this->validTeks(trim($_POST['diagnosa'] ?? ''));
    $procedure         = $this->validTeks(trim($_POST['procedure'] ?? ''));
    $diagnosainacbg    = $this->validTeks(trim($_POST['diagnosa'] ?? ''));
    $procedureinacbg   = $this->validTeks(trim($_POST['procedure'] ?? ''));
    $prosedur_non_bedah = $this->validTeks(trim($_POST['prosedur_non_bedah'] ?? ''));
    $prosedur_bedah    = $this->validTeks(trim($_POST['prosedur_bedah'] ?? ''));
    $konsultasi        = $this->validTeks(trim($_POST['konsultasi'] ?? ''));
    $tenaga_ahli       = $this->validTeks(trim($_POST['tenaga_ahli'] ?? ''));
    $keperawatan       = $this->validTeks(trim($_POST['keperawatan'] ?? ''));
    $penunjang         = $this->validTeks(trim($_POST['penunjang'] ?? ''));
    $radiologi         = $this->validTeks(trim($_POST['radiologi'] ?? ''));
    $laboratorium      = $this->validTeks(trim($_POST['laboratorium'] ?? ''));
    $pelayanan_darah   = $this->validTeks(trim($_POST['pelayanan_darah'] ?? ''));
    $rehabilitasi      = $this->validTeks(trim($_POST['rehabilitasi'] ?? ''));
    $kamar             = $this->validTeks(trim($_POST['kamar'] ?? ''));
    $rawat_intensif    = $this->validTeks(trim($_POST['rawat_intensif'] ?? ''));
    $obat              = $this->validTeks(trim($_POST['obat'] ?? ''));
    $obat_kronis       = $this->validTeks(trim($_POST['obat_kronis'] ?? ''));
    $obat_kemoterapi   = $this->validTeks(trim($_POST['obat_kemoterapi'] ?? ''));
    $alkes             = $this->validTeks(trim($_POST['alkes'] ?? ''));
    $bmhp              = $this->validTeks(trim($_POST['bmhp'] ?? ''));
    $sewa_alat         = $this->validTeks(trim($_POST['sewa_alat'] ?? ''));
    $pemulasaraan_jenazah = $this->validTeks(trim($_POST['pemulasaraan_jenazah'] ?? ''));
    $kantong_jenazah   = $this->validTeks(trim($_POST['kantong_jenazah'] ?? ''));
    $peti_jenazah      = $this->validTeks(trim($_POST['peti_jenazah'] ?? ''));
    $plastik_erat      = $this->validTeks(trim($_POST['plastik_erat'] ?? ''));
    $desinfektan_jenazah = $this->validTeks(trim($_POST['desinfektan_jenazah'] ?? ''));
    $mobil_jenazah     = $this->validTeks(trim($_POST['mobil_jenazah'] ?? ''));
    $desinfektan_mobil_jenazah = $this->validTeks(trim($_POST['desinfektan_mobil_jenazah'] ?? ''));
    $covid19_status_cd = $this->validTeks(trim($_POST['covid19_status_cd'] ?? ''));
    $nomor_kartu_t     = $this->validTeks(trim($_POST['nomor_kartu_t'] ?? ''));
    $episodes          = $this->validTeks(trim($_POST['episodes'] ?? ''));
    $covid19_cc_ind    = $this->validTeks(trim($_POST['covid19_cc_ind'] ?? ''));
    $covid19_rs_darurat_ind = $this->validTeks(trim($_POST['covid19_rs_darurat_ind'] ?? ''));
    $covid19_co_insidense_ind = $this->validTeks(trim($_POST['covid19_co_insidense_ind'] ?? ''));
    $terapi_konvalesen = $this->validTeks(trim($_POST['terapi_konvalesen'] ?? ''));
    $akses_naat        = $this->validTeks(trim($_POST['akses_naat'] ?? ''));
    $isoman_ind        = $this->validTeks(trim($_POST['isoman_ind'] ?? ''));
    $sistole = $this->validTeks(trim($_POST['sistole'] ?? ''));
    $diastole = $this->validTeks(trim($_POST['diastole'] ?? ''));
    $dializer_single_use = $this->validTeks(trim($_POST['dializer_single_use']));
    $kantong_darah     = $this->validTeks(trim($_POST['kantong_darah']));
    $usia_kehamilan     = $this->validTeks(trim($_POST['usia_kehamilan']));
    $onset_kontraksi     = $this->validTeks(trim($_POST['onset_kontraksi']));
    $delivery_method     = $this->validTeks(trim($_POST['delivery_method']));
    $delivery_dttm     = $this->validTeks(trim($_POST['delivery_dttm']));
    $letak_janin     = $this->validTeks(trim($_POST['letak_janin']));
    $kondisi     = $this->validTeks(trim($_POST['kondisi']));
    $use_manual     = $this->validTeks(trim($_POST['use_manual']));
    $use_forcep     = $this->validTeks(trim($_POST['use_forcep']));
    $use_vacuum     = $this->validTeks(trim($_POST['use_vacuum']));
    $appearance_1     = $this->validTeks(trim(isset_or($_POST['appearance_1'],'')));
    $pulse_1     = $this->validTeks(trim(isset_or($_POST['pulse_1'],'')));
    $grimace_1     = $this->validTeks(trim(isset_or($_POST['grimace_1'],'')));
    $activity_1     = $this->validTeks(trim(isset_or($_POST['activity_1'],'')));
    $respiration_1     = $this->validTeks(trim(isset_or($_POST['respiration_1'],'')));
    $appearance_5     = $this->validTeks(trim(isset_or($_POST['appearance_5'],'')));
    $pulse_5     = $this->validTeks(trim(isset_or($_POST['pulse_5'],'')));
    $grimace_5     = $this->validTeks(trim(isset_or($_POST['grimace_5'],'')));
    $activity_5     = $this->validTeks(trim(isset_or($_POST['activity_5'],'')));
    $respiration_5     = $this->validTeks(trim(isset_or($_POST['respiration_5'],'')));
    $tarif_poli_eks    = $this->validTeks(trim(isset_or($_POST['tarif_poli_eks'],'')));
    $nama_dokter       = $this->validTeks(trim(isset_or($_POST['nama_dokter'],'')));
    $jk                = $this->validTeks(trim(isset_or($_POST['jk'],'')));
    $tgl_lahir         = $this->validTeks(trim(isset_or($_POST['tgl_lahir'],'')));
    $lengkap           = $this->validTeks(trim(isset_or($_POST['lengkap'],'')));


    $jnsrawat = "2";
    $kd_poli = $_POST['kd_poli'] ?? '';
    if ($kd_poli === "IGDK") {
        $jnsrawat = "3";
    }
    if ($this->getRegPeriksaInfo('status_lanjut', $norawat) == "Ranap") {
        $jnsrawat = "1";
    }

    $gender = "";
    if($jk=="L"){
        $gender="1";
    }else{
        $gender="2";
    }


    $this->BuatKlaimBaru2($nokartu,$nosep,$no_rkm_medis,$nm_pasien,$tgl_lahir, $gender,$norawat);
    $this->EditUlangKlaim($nosep);
    $this->UpdateDataKlaim2($nosep,$nokartu,$tgl_registrasi,$keluar,$cara_masuk,$jnsrawat,$kelas_rawat,$adl_sub_acute,
        $adl_chronic,$icu_indikator,$icu_los,$ventilator_hour,$use_ind,$start_dttm,$stop_dttm,$upgrade_class_ind,$upgrade_class_class,
        $upgrade_class_los,$upgrade_class_payor,$add_payment_pct,$birth_weight,$discharge_status,$diagnosa,$procedure,$diagnosainacbg,$procedureinacbg,
        $tarif_poli_eks,$nama_dokter,$this->settings->get('vedika.eklaim_kelasrs'),$this->settings->get('vedika.eklaim_payor_id'),$this->settings->get('vedika.eklaim_payor_cd'),$this->settings->get('vedika.eklaim_cob_cd'),$this->core->getPegawaiInfo('no_ktp', $this->core->getUserInfo('username', null, true)),
        $prosedur_non_bedah,$prosedur_bedah,$konsultasi,$tenaga_ahli,$keperawatan,$penunjang,
        $radiologi,$laboratorium,$pelayanan_darah,$rehabilitasi,$kamar,$rawat_intensif,$obat,
        $obat_kronis,$obat_kemoterapi,$alkes,$bmhp,$sewa_alat,
        $pemulasaraan_jenazah,$kantong_jenazah,$peti_jenazah,$plastik_erat,$desinfektan_jenazah,$mobil_jenazah,$desinfektan_mobil_jenazah,
        $covid19_status_cd,$nomor_kartu_t,$episodes,$covid19_cc_ind,$covid19_rs_darurat_ind,$covid19_co_insidense_ind,
        $terapi_konvalesen,$akses_naat,$isoman_ind,$sistole,$diastole,$dializer_single_use,$kantong_darah,$usia_kehamilan,$onset_kontraksi,$delivery_method,$delivery_dttm,$letak_janin,$kondisi,$use_manual,$use_forcep,$use_vacuum,
        $appearance_1,$pulse_1,$grimace_1,$activity_1,$respiration_1,$appearance_5,$pulse_5,$grimace_5,$activity_5,$respiration_5,$lengkap);

    exit();
  }

  public function getBridgingIdrg($nosep, $no_rawat,$is_final='0')
  {

    $reg_periksa = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
      ->join('bridging_sep', 'bridging_sep.no_rawat=reg_periksa.no_rawat')
      ->where('reg_periksa.no_rawat', revertNoRawat($no_rawat))
      ->oneArray();
    
      $request ='{
                      "metadata":{
                          "method":"new_claim"
                      },
                      "data":{
                          "nomor_kartu":"'.$reg_periksa['no_peserta'].'",
                          "nomor_sep":"'.$nosep.'",
                          "nomor_rm":"'.$reg_periksa['no_rkm_medis'].'",
                          "nama_pasien":"'.$reg_periksa['nm_pasien'].'",
                          "tgl_lahir":"'.$reg_periksa['tgl_lahir'].'",
                          "gender":"'.$reg_periksa['jk'].'"
                      }
                  }';
    $msg= $this->Request($request);
    // echo json_encode($reg_periksa);
    $this->db('mlite_eklaim_logs')->save([
        'nomor_sep' => $nosep,
        'method' => "new_claim", 
        'request_data' => $request,
        'response_data' => json_encode($msg), 
        'created_at' => date('Y-m-d H:i:s'),
        'username' => $this->core->getUserInfo('username')
    ]);
    echo $this->draw('idrg.html', [
      'reg_periksa' => htmlspecialchars_array($reg_periksa),
      'noRawat' => htmlspecialchars_array(revertNoRawat($no_rawat)), 
      'msg' => htmlspecialchars_array(json_encode($msg)),
      'is_final' => htmlspecialchars_array($is_final)
    ]);
    exit();
  }

  public function getSearchIDRGCodes()
  {
    // Enable error reporting for debugging
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');

    try {        
        $system = $_GET['system'] ?? '';
        $search = $_GET['search'] ?? '';
        $limit = (int)($_GET['limit'] ?? 20);
        
        // Validate limit
        if ($limit <= 0) $limit = 20;
        if ($limit > 100) $limit = 100;
        
        // Debug log
        error_log("Search API called with: system='" . $system . "', search='" . $search . "', limit=$limit");
        
        $sql = "SELECT id, code, code2, description, `system`, validcode, accpdx, asterisk, im 
                FROM mlite_idr_codes 
                WHERE 1 = 1";
        
        $params = [];
        
        if (!empty($system)) {
            $sql .= " AND `system` = ?";
            $params[] = trim($system);
        }
        
        if (!empty($search)) {
            $sql .= " AND (code LIKE ? OR code2 LIKE ? OR description LIKE ?)";
            $searchTerm = "%" . trim($search) . "%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " ORDER BY code ASC LIMIT " . $limit;
        
        // Debug log
        error_log("SQL Query: $sql");
        error_log("Parameters: " . json_encode($params));
        error_log("Limit value: $limit (type: " . gettype($limit) . ")");
        
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
        
        error_log("Query executed successfully. Found " . count($results) . " results");
        error_log("Final SQL: $sql");
        
        $response = [
            'success' => true,
            'data' => $results,
            'count' => count($results)
        ];
        
        echo json_encode(htmlspecialchars_array($response));
        
    } catch(\PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $e->getMessage()
        ]);
    } catch(\Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'General error: ' . $e->getMessage()
        ]);
    }
    exit();
  }

  public function getCariICD10()
  {

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');

    try {
                
        $search = $_GET['search'] ?? '';
        $limit = (int)($_GET['limit'] ?? 20);
        
        // Validate limit
        if ($limit <= 0) $limit = 20;
        if ($limit > 100) $limit = 100;
        
        // Debug log
        error_log("Search API called with: search='" . $search . "', limit=$limit");
        
        $sql = "SELECT * FROM penyakit
                WHERE 1 = 1";
        
        $params = [];
        
        if (!empty($search)) {
            $sql .= " AND (kd_penyakit LIKE ? OR nm_penyakit LIKE ? OR keterangan LIKE ?)";
            $searchTerm = "%" . trim($search) . "%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " ORDER BY kd_penyakit ASC LIMIT " . $limit;
        
        // Debug log
        error_log("SQL Query: $sql");
        error_log("Parameters: " . json_encode($params));
        error_log("Limit value: $limit (type: " . gettype($limit) . ")");
        
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
        
        error_log("Query executed successfully. Found " . count($results) . " results");
        error_log("Final SQL: $sql");
        
        $response = [
            'success' => true,
            'data' => $results,
            'count' => count($results)
        ];
        
        echo json_encode(htmlspecialchars_array($response));
        
    } catch(\PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $e->getMessage()
        ]);
    } catch(\Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'General error: ' . $e->getMessage()
        ]);
    }

    exit();
    
  }

  public function getCariICD9()
  {

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');

    try {
                
        $search = $_GET['search'] ?? '';
        $limit = (int)($_GET['limit'] ?? 20);
        
        // Validate limit
        if ($limit <= 0) $limit = 20;
        if ($limit > 100) $limit = 100;
        
        // Debug log
        error_log("Search API called with: search='" . $search . "', limit=$limit");
        
        $sql = "SELECT * FROM icd9
                WHERE 1 = 1";
        
        $params = [];
        
        if (!empty($search)) {
            $sql .= " AND (kode LIKE ? OR deskripsi_panjang LIKE ?)";
            $searchTerm = "%" . trim($search) . "%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " ORDER BY kode ASC LIMIT " . $limit;
        
        // Debug log
        error_log("SQL Query: $sql");
        error_log("Parameters: " . json_encode($params));
        error_log("Limit value: $limit (type: " . gettype($limit) . ")");
        
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
        
        error_log("Query executed successfully. Found " . count($results) . " results");
        error_log("Final SQL: $sql");
        
        $response = [
            'success' => true,
            'data' => $results,
            'count' => count($results)
        ];
        
        echo json_encode(htmlspecialchars_array($response));
        
    } catch(\PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $e->getMessage()
        ]);
    } catch(\Exception $e) {
        error_log("General error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'error' => 'General error: ' . $e->getMessage()
        ]);
    }

    exit();
    
  }  

  public function getGetDiagnosis()
  {
    $no_rawat = $_GET['no_rawat'] ?? '';
    $diagnosis = $this->db('diagnosa_pasien')
      ->join('penyakit', 'diagnosa_pasien.kd_penyakit = penyakit.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->toArray();
    echo json_encode(htmlspecialchars_array($diagnosis));
    exit();
  }

  public function getGetProcedure()
  {
    $no_rawat = $_GET['no_rawat'] ?? '';
    $procedure = $this->db('prosedur_pasien')
      ->join('icd9', 'prosedur_pasien.kode = icd9.kode')
      ->where('no_rawat', $no_rawat)
      ->toArray();
    echo json_encode(htmlspecialchars_array($procedure));
    exit();
  }

  public function postKirimDataCenter()
  {
    if (!empty($_FILES['files']['tmp_name'])) {
      $cekUpload = validateUploadedFile($_FILES['files'], ['jpg', 'jpeg', 'png', 'gif', 'pdf'], ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'], 5 * 1024 * 1024);
      if (isset($cekUpload['error'])) {
        echo htmlspecialchars($cekUpload['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        exit();
      }
    }
    $nosep = $_POST['nosep'];
    $this->KirimKlaimIndividualKeDC($nosep);
    $cntr   = 0;
    $imgTime = time() . $cntr++;
    $bridging_sep = $this->db('bridging_sep')->where('no_sep', $nosep)->oneArray();
    $no_rawat = convertNorawat($bridging_sep['no_rawat']);
    $berkas_digital_perawatan = $this->db('berkas_digital_perawatan')->where('no_rawat', $bridging_sep['no_rawat'])->where('kode', $this->settings->get('vedika.individual'))->oneArray();
    if(!$berkas_digital_perawatan) {

      if(MULTI_APP) {

          $curl = curl_init();
          $filePath = $_FILES['files']['tmp_name'];
          $file_type = $_FILES['files']['type'];
          if($file_type=='application/pdf'){
            $imagick = new \Imagick();
            $imagick->readImage($image);
            $imagick->writeImages($image.'.jpg', false);
            $filePath = $image.'.jpg';
          }

          curl_setopt_array($curl, array(
            CURLOPT_URL => substr(rtrim(WEBAPPS_URL, '/'), 0, strrpos(rtrim(WEBAPPS_URL, '/'), '/')).'/api/berkasdigital',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => $bridging_sep['no_rawat'], 'kode' => $this->settings->get('vedika.individual')),
            CURLOPT_HTTPHEADER => array(),
          ));

          $response = curl_exec($curl);
          $curlError = curl_error($curl);

          curl_close($curl);
          $json = json_decode($response, true);
          if($json['status'] == 'Success') {
            echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$json['msg'].'" width="150" />';
          } else {
            echo 'Gagal menambahkan gambar' . ($curlError !== '' ? ' (Transport: ' . $curlError . ')' : '');
          }

      } else {

          $request ='{
                          "metadata": {
                              "method":"claim_print"
                          },
                          "data": {
                              "nomor_sep":"'.$nosep.'"
                          }
                     }';

          $msg = $this->Request($request);
          if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
              $pdf = base64_decode($msg['data']);
              file_put_contents(WEBAPPS_PATH.'/berkasrawat/pages/upload/'.$no_rawat.'_'.$imgTime,$pdf);
          } else {
            echo json_encode(htmlspecialchars_array($msg), true);
          }

          $image = WEBAPPS_PATH.'/berkasrawat/pages/upload/' . $no_rawat . '_' . $imgTime;
          $imagick = new \Imagick();
          $imagick->readImage($image);
          $imagick->writeImages($image.'.jpg', false);

          $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $bridging_sep['no_rawat'], 'kode' => $this->settings->get('vedika.individual'), 'lokasi_file' => 'pages/upload/' . $no_rawat . '_' . $imgTime . '.jpg']);
          if($query) {
            $simpan_status = $this->db('mlite_vedika')
              ->where('nosep', $nosep)
              ->save([
                'tanggal' => date('Y-m-d'),
                'status' => 'Pengajuan'
              ]);
            if ($simpan_status) {
              $this->db('mlite_vedika_feedback')->save([
                'nosep' => $nosep,
                'tanggal' => date('Y-m-d'),
                'catatan' => 'Pengajuan - Kirim ke Data Center',
                'username' => $this->core->getUserInfo('username', null, true)
              ]);
            }

          }
          unlink($image);
      }

    }

    exit();
  }


  public function getKlaimPDF($nosep)
  {
    $request ='{
                    "metadata": {
                        "method":"claim_print"
                    },
                    "data": {
                        "nomor_sep":"'.$nosep.'"
                    }
               }';

    $msg = $this->Request($request);
    if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
        // variable data adalah base64 dari file pdf
        $pdf = base64_decode($msg['data']);
        // atau untuk ditampilkan dengan perintah:
        header("Content-type:application/pdf");
        ob_clean();
        flush();
        echo $pdf;
    }

    exit();
  }

  private function Request($request){
      $json = $this->mc_encrypt ($request, $this->settings->get('vedika.eklaim_key'));
      $header = array("Content-Type: application/x-www-form-urlencoded");
      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $this->settings->get('vedika.eklaim_url'));
      curl_setopt($ch, CURLOPT_HEADER, 0);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
      curl_setopt($ch, CURLOPT_HTTPHEADER,$header);
      curl_setopt($ch, CURLOPT_POST, 1);
      curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
      $response = curl_exec($ch);
      $first = strpos($response, "\n")+1;
      $last = strrpos($response, "\n")-1;
      $hasilresponse = substr($response,$first,strlen($response) - $first - $last);
      $hasildecrypt = $this->mc_decrypt($hasilresponse, $this->settings->get('vedika.eklaim_key'));
      //echo $hasildecrypt;
      $msg = json_decode($hasildecrypt,true);
      return $msg;
  }

  private function mc_encrypt($data, $strkey) {
      $key = hex2bin($strkey);
      if (mb_strlen($key, "8bit") !== 32) {
              throw new \Exception("Needs a 256-bit key!");
      }

      $iv_size = openssl_cipher_iv_length("aes-256-cbc");
      $iv = openssl_random_pseudo_bytes($iv_size);
      $encrypted = openssl_encrypt($data,"aes-256-cbc",$key,OPENSSL_RAW_DATA,$iv );
      $signature = mb_substr(hash_hmac("sha256",$encrypted,$key,true),0,10,"8bit");
      $encoded = chunk_split(base64_encode($signature.$iv.$encrypted));
      return $encoded;
  }

  private function mc_decrypt($str, $strkey){
      $key = hex2bin($strkey);
      if (mb_strlen($key, "8bit") !== 32) {
          throw new \Exception("Needs a 256-bit key!");
      }

      $iv_size = openssl_cipher_iv_length("aes-256-cbc");
      $decoded = base64_decode($str);
      $signature = mb_substr($decoded,0,10,"8bit");
      $iv = mb_substr($decoded,10,$iv_size,"8bit");
      $encrypted = mb_substr($decoded,$iv_size+10,NULL,"8bit");
      $calc_signature = mb_substr(hash_hmac("sha256",$encrypted,$key,true),0,10,"8bit");
      if(!$this->mc_compare($signature,$calc_signature)) {
          return "SIGNATURE_NOT_MATCH";
      }

      $decrypted = openssl_decrypt($encrypted,"aes-256-cbc",$key,OPENSSL_RAW_DATA,$iv);
      return $decrypted;
  }

  private function mc_compare($a, $b) {
      if (strlen($a) !== strlen($b)) {
          return false;
      }

      $result = 0;

      for($i = 0; $i < strlen($a); $i ++) {
          $result |= ord($a[$i]) ^ ord($b[$i]);
      }

      return $result == 0;
  }

  private function validTeks($data){
      $save=str_replace("'","",$data);
      $save=str_replace("\\","",$save);
      $save=str_replace(";","",$save);
      $save=str_replace("`","",$save);
      $save=str_replace("--","",$save);
      $save=str_replace("/*","",$save);
      $save=str_replace("*/","",$save);
      //$save=str_replace("#","",$save);
      return $save;
  }

  private function BuatKlaimBaru2($nomor_kartu,$nomor_sep,$nomor_rm,$nama_pasien,$tgl_lahir,$gender,$norawat){
      $request ='{
                      "metadata":{
                          "method":"new_claim"
                      },
                      "data":{
                          "nomor_kartu":"'.$nomor_kartu.'",
                          "nomor_sep":"'.$nomor_sep.'",
                          "nomor_rm":"'.$nomor_rm.'",
                          "nama_pasien":"'.$nama_pasien.'",
                          "tgl_lahir":"'.$tgl_lahir.'",
                          "gender":"'.$gender.'"
                      }
                  }';
      $msg= $this->Request($request);
      if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
          //InsertData2("inacbg_klaim_baru2","'".$norawat."','".$nomor_sep."','".$msg['response']['patient_id']."','".$msg['response']['admission_id']."','".$msg['response']['hospital_admission_id']."'");
      }
      return $msg && isset($msg['metadata']['message']) ? $msg['metadata']['message'] : 'Error';
  }

  public function postReeditClaim(){
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"reedit_claim"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "reedit_claim", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postIdrgGrouperReedit(){
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"idrg_grouper_reedit"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "idrg_grouper_reedit", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postInacbgGrouperReedit(){
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"idrg_grouper_reedit"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "inacbg_grouper_reedit", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }
  
  private function EditUlangKlaim($nomor_sep){
      $request ='{
                      "metadata": {
                          "method":"reedit_claim"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                 }';
      $msg= $this->Request($request);
      $request ='{
                      "metadata": {
                          "method":"idrg_grouper_reedit"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);
      
      $request ='{
                      "metadata": {
                          "method":"inacbg_grouper_reedit"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);

  }

  private function UpdateDataKlaim2($nomor_sep,$nomor_kartu,$tgl_masuk,$tgl_pulang,$cara_masuk,$jenis_rawat,$kelas_rawat,$adl_sub_acute,
                          $adl_chronic,$icu_indikator,$icu_los,$ventilator_hour,$use_ind,$start_dttm,$stop_dttm,$upgrade_class_ind,$upgrade_class_class,
                          $upgrade_class_los,$upgrade_class_payor,$add_payment_pct,$birth_weight,$discharge_status,$diagnosa,$procedure,$diagnosainacbg,$procedureinacbg,
                          $tarif_poli_eks,$nama_dokter,$kode_tarif,$payor_id,$payor_cd,$cob_cd,$coder_nik,
                          $prosedur_non_bedah,$prosedur_bedah,$konsultasi,$tenaga_ahli,$keperawatan,$penunjang,
                          $radiologi,$laboratorium,$pelayanan_darah,$rehabilitasi,$kamar,$rawat_intensif,$obat,
                          $obat_kronis,$obat_kemoterapi,$alkes,$bmhp,$sewa_alat,
                          $pemulasaraan_jenazah,$kantong_jenazah,$peti_jenazah,$plastik_erat,$desinfektan_jenazah,$mobil_jenazah,$desinfektan_mobil_jenazah,
                          $covid19_status_cd,$nomor_kartu_t,$episodes,$covid19_cc_ind,$covid19_rs_darurat_ind,$covid19_co_insidense_ind,
                          $terapi_konvalesen,$akses_naat,$isoman_ind,$sistole,$diastole,$dializer_single_use,$kantong_darah,$usia_kehamilan,$onset_kontraksi,$delivery_method,$delivery_dttm,$letak_janin,$kondisi,$use_manual,$use_forcep,$use_vacuum,
                          $appearance_1,$pulse_1,$grimace_1,$activity_1,$respiration_1,$appearance_5,$pulse_5,$grimace_5,$activity_5,$respiration_5,$lengkap){
      $request ='{
                      "metadata": {
                          "method": "set_claim_data",
                          "nomor_sep": "'.$nomor_sep.'"
                      },
                      "data": {
                          "nomor_sep": "'.$nomor_sep.'",
                          "nomor_kartu": "'.$nomor_kartu.'",
                          "tgl_masuk": "'.$tgl_masuk.' 00:00:01",
                          "tgl_pulang": "'.$tgl_pulang.' 23:59:59",
                          "cara_masuk": "'.$cara_masuk.'",
                          "jenis_rawat": "'.$jenis_rawat.'",
                          "kelas_rawat": "'.$kelas_rawat.'",
                          "adl_sub_acute": "'.$adl_sub_acute.'",
                          "adl_chronic": "'.$adl_chronic.'",
                          "icu_indikator": "'.$icu_indikator.'",
                          "icu_los": "'.$icu_los.'",
                          "ventilator_hour": "'.$ventilator_hour.'",
                          "ventilator": {
                              "use_ind": "'.$use_ind.'",
                              "start_dttm": "'.$start_dttm.'",
                              "stop_dttm": "'.$stop_dttm.'"
                          },
                          "upgrade_class_ind": "'.$upgrade_class_ind.'",
                          "upgrade_class_class": "'.$upgrade_class_class.'",
                          "upgrade_class_los": "'.$upgrade_class_los.'",
                          "upgrade_class_payor": "'.$upgrade_class_payor.'",
                          "add_payment_pct": "'.$add_payment_pct.'",
                          "birth_weight": "'.$birth_weight.'",
                          "sistole": '.intval($sistole).',
                          "diastole": '.intval($diastole).',
                          "discharge_status": "'.$discharge_status.'",
                          "tarif_rs": {
                              "prosedur_non_bedah": "'.$prosedur_non_bedah.'",
                              "prosedur_bedah": "'.$prosedur_bedah.'",
                              "konsultasi": "'.$konsultasi.'",
                              "tenaga_ahli": "'.$tenaga_ahli.'",
                              "keperawatan": "'.$keperawatan.'",
                              "penunjang": "'.$penunjang.'",
                              "radiologi": "'.$radiologi.'",
                              "laboratorium": "'.$laboratorium.'",
                              "pelayanan_darah": "'.$pelayanan_darah.'",
                              "rehabilitasi": "'.$rehabilitasi.'",
                              "kamar": "'.$kamar.'",
                              "rawat_intensif": "'.$rawat_intensif.'",
                              "obat": "'.$obat.'",
                              "obat_kronis": "'.$obat_kronis.'",
                              "obat_kemoterapi": "'.$obat_kemoterapi.'",
                              "alkes": "'.$alkes.'",
                              "bmhp": "'.$bmhp.'",
                              "sewa_alat": "'.$sewa_alat.'"
                           },
                           "pemulasaraan_jenazah": "'.$pemulasaraan_jenazah.'",
                           "kantong_jenazah": "'.$kantong_jenazah.'",
                           "peti_jenazah": "'.$peti_jenazah.'",
                           "plastik_erat": "'.$plastik_erat.'",
                           "desinfektan_jenazah": "'.$desinfektan_jenazah.'",
                           "mobil_jenazah": "'.$mobil_jenazah.'",
                           "desinfektan_mobil_jenazah": "'.$desinfektan_mobil_jenazah.'",
                           "covid19_status_cd": "'.$covid19_status_cd.'",
                           "nomor_kartu_t": "'.$nomor_kartu_t.'",
                           "episodes": "'.$episodes.'",
                           "covid19_cc_ind": "'.$covid19_cc_ind.'",
                           "covid19_rs_darurat_ind": "'.$covid19_rs_darurat_ind.'",
                           "covid19_co_insidense_ind": "'.$covid19_co_insidense_ind.'",
                           "covid19_penunjang_pengurang": {
                              "lab_asam_laktat" : "0",
                              "lab_procalcitonin" : "0",
                              "lab_crp" : "0",
                              "lab_kultur" : "0",
                              "lab_d_dimer" : "0",
                              "lab_pt" : "0",
                              "lab_aptt" : "0",
                              "lab_waktu_pendarahan" : "0",
                              "lab_anti_hiv" : "0",
                              "lab_analisa_gas" : "0",
                              "lab_albumin" : "0",
                              "rad_thorax_ap_pa" : "0"
                           },
                           "terapi_konvalesen": "'.$terapi_konvalesen.'",
                           "akses_naat": "'.$akses_naat.'",
                           "isoman_ind": "'.$isoman_ind.'",
                           "bayi_lahir_status_cd": 1,
                           "dializer_single_use": "'.$dializer_single_use.'",
                           "kantong_darah": '.intval($kantong_darah).',
                           "apgar": {
                               "menit_1": {
                                   "appearance": '.intval($appearance_1).',
                                   "pulse": '.intval($pulse_1).',
                                   "grimace": '.intval($grimace_1).',
                                   "activity": '.intval($activity_1).',
                                   "respiration": '.intval($respiration_1).'
                               },
                               "menit_5": {
                                   "appearance": '.intval($appearance_5).',
                                   "pulse": '.intval($pulse_5).',
                                   "grimace": '.intval($grimace_5).',
                                   "activity": '.intval($activity_5).',
                                   "respiration": '.intval($respiration_5).'
                               }
                           },
                           "persalinan": {
                               "usia_kehamilan": "'.$usia_kehamilan.'",
                               "gravida": "1",
                               "partus": "1",
                               "abortus": "0",
                               "onset_kontraksi": "'.$onset_kontraksi.'",
                               "delivery": [
                                   {
                                       "delivery_sequence": "1",
                                       "delivery_method": "'.$delivery_method.'",
                                       "delivery_dttm": "'.$delivery_dttm.'",
                                       "letak_janin": "'.$letak_janin.'",
                                       "kondisi": "'.$kondisi.'",
                                       "use_manual": "'.$use_manual.'",
                                       "use_forcep": "'.$use_forcep.'",
                                       "use_vacuum": "'.$use_vacuum.'", 
                                       "shk_spesimen_ambil": "tidak", 
                                       "shk_lokasi": "", 
                                       "shk_alasan": "tidak-dapat", 
                                       "shk_spesimen_dttm": ""
                                   }
                               ]
                           },
                          "tarif_poli_eks": "'.$tarif_poli_eks.'",
                          "nama_dokter": "'.$nama_dokter.'",
                          "kode_tarif": "'.$kode_tarif.'",
                          "payor_id": "'.$payor_id.'",
                          "payor_cd": "'.$payor_cd.'",
                          "cob_cd": "'.$cob_cd.'",
                          "coder_nik": "'.$coder_nik.'"
                      }
                 }';
      // echo "Data : ".$request;
      $msg= $this->Request($request);
      if($this->db('mlite_eklaim_logs')->where('nomor_sep', $nomor_sep)->toArray() > 0){
        $this->db('mlite_eklaim_logs')->where('nomor_sep', $nomor_sep)->update('status', 0);
      } 
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "set_claim_data", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'status' => 1, 
          'username' => $this->core->getUserInfo('username')
      ]);
      // if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
      if($msg['metadata']['message']=="Ok"){
          //echo 'Sukses';
          //Hapus2("inacbg_data_terkirim2", "no_sep='".$nomor_sep."'");
          //InsertData2("inacbg_data_terkirim2","'".$nomor_sep."','".$coder_nik."'");
          $this->SetDiagnosaDRG($nomor_sep, $diagnosa);
          $this->SetProsedurDRG($nomor_sep, $procedure);
          if($lengkap=="ya"){
              if($this->GroupingDRG($nomor_sep)=="Ok"){
                  if($this->finalIdrg($nomor_sep)=="Ok"){
                      $this->InacBGToDRG($nomor_sep,$diagnosainacbg,$procedureinacbg);
                      $this->GroupingStage12($nomor_sep,$coder_nik);
                  }
              }
          } else {
            $this->GroupingDRG($nomor_sep);
          }
      } else {
        echo json_encode(htmlspecialchars_array($msg));
      }
  }

  private function SetDiagnosaDRG($nomorsep,$diagnosa){	
      if($diagnosa!=""){
          $request ='{
                          "metadata": {
                              "method": "idrg_diagnosa_set",
                              "nomor_sep": "'.$nomorsep.'"
                          },
                          "data": {
                              "diagnosa": "#"
                          }
                      }';
          $msg= $this->Request($request);
          $request ='{
                          "metadata": {
                              "method": "idrg_diagnosa_set",
                              "nomor_sep": "'.$nomorsep.'"
                          },
                          "data": {
                              "diagnosa": "'.$diagnosa.'"
                          }
                      }';
          $msg= $this->Request($request);
          $this->db('mlite_eklaim_logs')->save([
              'nomor_sep' => $nomorsep,
              'method' => "idrg_diagnosa_set", 
              'request_data' => $request,
              'response_data' => json_encode($msg), 
              'created_at' => date('Y-m-d H:i:s'),
              'username' => $this->core->getUserInfo('username')
          ]);
      }
  }
  
  private function SetProsedurDRG($nomorsep,$prosedur){	
      if($prosedur!=""){
          $request ='{
                          "metadata": {
                              "method": "idrg_procedure_set",
                              "nomor_sep": "'.$nomorsep.'"
                          },
                          "data": {
                              "procedure": "#"
                          }
                      }';
          $msg= $this->Request($request);
          $request ='{
                          "metadata": {
                              "method": "idrg_procedure_set",
                              "nomor_sep": "'.$nomorsep.'"
                          },
                          "data": {
                              "procedure": "'.$prosedur.'"
                          }
                      }';
          $msg= $this->Request($request);
          $this->db('mlite_eklaim_logs')->save([
              'nomor_sep' => $nomorsep,
              'method' => "idrg_procedure_set", 
              'request_data' => $request,
              'response_data' => json_encode($msg), 
              'created_at' => date('Y-m-d H:i:s'),
              'username' => $this->core->getUserInfo('username')
          ]);
      }
  }

  public function postGroupingDRG()
  {
      $nomor_sep = $_POST['nomor_sep'];
      $special_cmg = $_POST['special_cmg'] ?? '';
      echo $this->GroupingDRG($nomor_sep, $special_cmg);
      exit();
  }

  private function GroupingDRG($nomor_sep, $special_cmg = ''){	
      $stage = ($special_cmg == '') ? "1" : "2";
      $request ='{
                      "metadata": {
                          "method":"grouper",
                          "stage":"'.$stage.'",
                          "grouper":"idrg"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"';
      if ($special_cmg != '') {
          $request .= ', "special_cmg":"'.$special_cmg.'"';
      }
      $request .= '
                      }
                  }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "grouper_idrg_stage_".$stage, 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      // echo "\n<br>Respon Grouping DRG : ".$msg['metadata']['message'];
      echo json_encode(htmlspecialchars_array($msg));
      $pesan="Gagal";
      if($msg['metadata']['message']=="Ok"){
          $pesan=$msg['metadata']['message'];
      }
      return $pesan;
  }

  public function postFInalIdrg()
  {
    $nomor_sep = isset_or($_POST['nosep']);
    $this->finalIdrg($nomor_sep);
    exit();
  }

  private function finalIdrg($nomor_sep)
  {
      $request ='{
                      "metadata": {
                          "method":"idrg_grouper_final"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);
      // echo "\n<br>Respon Final DRG : ".$msg['metadata']['message'];
      echo json_encode(htmlspecialchars_array($msg));
      $pesan="Gagal";
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "idrg_grouper_final", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      if($msg['metadata']['message']=="Ok"){
          $pesan=$msg['metadata']['message'];
      }
      return $pesan;
  }

  public function postInacBGToDRG()
  {
    $nomor_sep = isset_or($_POST['nosep']);
    $request ='{
                "metadata": {
                    "method": "idrg_to_inacbg_import"
                },
                "data": {
                    "nomor_sep": "'.$nomor_sep.'"
                }
            }';
    $msg= $this->Request($request);
    if($msg['metadata']['message']=="Ok"){
      $this->db('mlite_eklaim_logs')->save([
        'nomor_sep' => $nomor_sep,
        'method' => "idrg_to_inacbg_import", 
        'request_data' => $request,
        'response_data' => json_encode($msg), 
        'created_at' => date('Y-m-d H:i:s'),
        'username' => $this->core->getUserInfo('username')
      ]);
    }
    echo json_encode(htmlspecialchars_array($msg));
    exit();
  }

  public function postInacbgDiagnosa()
  {
    $nomor_sep = isset_or($_POST['nomor_sep'], '');
    $diagnosa = isset_or($_POST['diagnosa'], '');
    $request ='{
                    "metadata": {
                        "method": "inacbg_diagnosa_set",
                        "nomor_sep": "'.$nomor_sep.'"
                    },
                    "data": {
                        "diagnosa": "#"
                    }
                }';
    $msg= $this->Request($request);
    $request ='{
                    "metadata": {
                        "method": "inacbg_diagnosa_set",
                        "nomor_sep": "'.$nomor_sep.'"
                    },
                    "data": {
                        "diagnosa": "'.$diagnosa.'"
                    }
                }';

    $msg= $this->Request($request);
    if($msg['metadata']['message']=="Ok"){
      $this->db('mlite_eklaim_logs')->save([
        'nomor_sep' => $nomor_sep,
        'method' => "inacbg_diagnosa_set", 
        'request_data' => $request,
        'response_data' => json_encode($msg), 
        'created_at' => date('Y-m-d H:i:s'),
        'username' => $this->core->getUserInfo('username')
      ]);
    }
    echo json_encode(htmlspecialchars_array($msg));
    exit();
  }

  public function postInacbgProsedur()
  {
    $nomor_sep = isset_or($_POST['nomor_sep']);
    $prosedur = isset_or($_POST['prosedur']);
    $request ='{
                    "metadata": {
                        "method": "inacbg_procedure_set",
                        "nomor_sep": "'.$nomor_sep.'"
                    },
                    "data": {
                        "procedure": "#"
                    }
                }';
    $msg= $this->Request($request);
    $request ='{
                    "metadata": {
                        "method": "inacbg_procedure_set",
                        "nomor_sep": "'.$nomor_sep.'"
                    },
                    "data": {
                        "procedure": "'.$prosedur.'"
                    }
                }';

    $msg= $this->Request($request);
    if($msg['metadata']['message']=="Ok"){
      $this->db('mlite_eklaim_logs')->save([
        'nomor_sep' => $nomor_sep,
        'method' => "inacbg_procedure_set", 
        'request_data' => $request,
        'response_data' => json_encode($msg), 
        'created_at' => date('Y-m-d H:i:s'),
        'username' => $this->core->getUserInfo('username')
      ]);
    }
    echo json_encode(htmlspecialchars_array($msg));
    exit();
  }   

  public function postCheckInacbgCodes()
  {
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');

    // Handle preflight request
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }

    try {
        // Get input data
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new \Exception('Invalid JSON input');
        }
        
        $codes = $input['codes'] ?? [];
        
        if (empty($codes) || !is_array($codes)) {
            throw new \Exception('Codes array is required');
        }
        
        // Create placeholders for IN clause
        $placeholders = str_repeat('?,', count($codes) - 1) . '?';
        
        // Query untuk mendapatkan kode yang ada di database
        $sql = "SELECT id, CODE FROM mlite_inacbg_codes WHERE CODE IN ($placeholders)";
        
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($codes);
        $existingCodes = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        // Create array of existing codes
        $existingCodeList = array_column($existingCodes, 'CODE');
        
        // Determine which codes are valid and which are not
        $result = [];
        foreach ($codes as $code) {
            $result[$code] = in_array($code, $existingCodeList);
        }
        
        echo json_encode([
            'success' => true,
            'data' => htmlspecialchars_array($result),
            'message' => 'INACBG codes checked successfully'
        ]);
        
    } catch (\Exception $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }    
    exit();    
  }

  public function postGetIdrCodesByCodes()
  {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    $codes = $input['codes'] ?? [];
    
    if (empty($codes)) { 
        echo json_encode(['success' => true, 'data' => []]); 
        exit(); 
    }
    
    $placeholders = str_repeat('?,', count($codes) - 1) . '?';
    $sql = "SELECT id, code, code2, description, `system`, validcode, accpdx, asterisk, im 
            FROM mlite_idr_codes 
            WHERE code IN ($placeholders) OR code2 IN ($placeholders)";
    
    // Duplicate codes for both IN clauses
    $allParams = array_merge($codes, $codes);
    
    $stmt = $this->db()->pdo()->prepare($sql);
    $stmt->execute($allParams);
    $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true, 
        'data' => htmlspecialchars_array($results)
    ]);
    exit();
  }

  private function InacbgToDRG($nomor_sep,$diagnosainacbg,$procedureinacbg){	
      $request ='{
                  "metadata": {
                      "method": "idrg_to_inacbg_import"
                  },
                  "data": {
                      "nomor_sep": "'.$nomor_sep.'"
                  }
              }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "idrg_to_inacbg_import", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo "\n<br>Respon Import DRG To CBG : ".$msg['metadata']['message'];
      if($msg['metadata']['message']=="Ok"){
          if($diagnosainacbg!=""){
              $request ='{
                              "metadata": {
                                  "method": "inacbg_diagnosa_set",
                                  "nomor_sep": "'.$nomor_sep.'"
                              },
                              "data": {
                                  "diagnosa": "#"
                              }
                          }';
              $msg= $this->Request($request);
              $request ='{
                              "metadata": {
                                  "method": "inacbg_diagnosa_set",
                                  "nomor_sep": "'.$nomor_sep.'"
                              },
                              "data": {
                                  "diagnosa": "'.$diagnosainacbg.'"
                              }
                          }';
              $msg= $this->Request($request);
              $this->db('mlite_eklaim_logs')->save([
                  'nomor_sep' => $nomor_sep,
                  'method' => "inacbg_diagnosa_set", 
                  'request_data' => $request,
                  'response_data' => json_encode($msg), 
                  'created_at' => date('Y-m-d H:i:s'),
                  'username' => $this->core->getUserInfo('username')
              ]);
              echo "\n<br>Respon Set Diagnosa CBG : ".$msg['metadata']['message'];
          }
              
          if($procedureinacbg!=""){
              $request ='{
                              "metadata": {
                                  "method": "inacbg_procedure_set",
                                  "nomor_sep": "'.$nomor_sep.'"
                              },
                              "data": {
                                  "procedure": "#"
                              }
                          }';
              $msg= $this->Request($request);
              $request ='{
                              "metadata": {
                                  "method": "inacbg_procedure_set",
                                  "nomor_sep": "'.$nomor_sep.'"
                              },
                              "data": {
                                  "procedure": "'.$procedureinacbg.'"
                              }
                          }';
              $msg= $this->Request($request);
              $this->db('mlite_eklaim_logs')->save([
                  'nomor_sep' => $nomor_sep,
                  'method' => "inacbg_procedure_set", 
                  'request_data' => $request,
                  'response_data' => json_encode($msg), 
                  'created_at' => date('Y-m-d H:i:s'),
                  'username' => $this->core->getUserInfo('username')
              ]);
              echo "\n<br>Respon set Procedure INACBG : ".$msg['metadata']['message'];
          }
      }
  }

  public function postGroupingStage1(){
      $nomor_sep = $_POST['nomor_sep'];
      $coder_nik = $this->core->getPegawaiInfo('no_ktp', $this->core->getUserInfo('username', null, true));
      // $this->GroupingStage12($nomor_sep,$coder_nik);
      $request ='{
                      "metadata": {
                          "method":"grouper",
                          "stage":"1", 
                          "grouper": "inacbg"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                 }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "grouper_inacbg_1", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }


  public function postPerformInacbgStage2(){
      $nomor_sep = $_POST['nomor_sep'];
      $special_cmg = $_POST['special_cmg'];
      // $this->GroupingStage12($nomor_sep,$coder_nik);
      $request ='{
                      "metadata": {
                          "method":"grouper",
                          "stage":"2", 
                          "grouper": "inacbg"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'",
                          "special_cmg":"'.$special_cmg.'"
                      }
                 }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "grouper_inacbg_2", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }  
  
  public function postPerformFinalInacbg(){
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"inacbg_grouper_final"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "inacbg_grouper_final", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postPerformInacbgreEdit(){
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"inacbg_grouper_reedit"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "inacbg_grouper_reedit", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postPerformFinalClaim(){
      $nomor_sep = $_POST['nomor_sep'];
      $coder_nik = $this->core->getPegawaiInfo('no_ktp', $this->core->getUserInfo('username', null, true));
      $request ='{
                      "metadata": {
                          "method":"claim_final"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'", 
                          "coder_nik":"'.$coder_nik.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "claim_final", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postPerformKirimKlaimOnline()
  {
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"send_claim_individual"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "send_claim_individual", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  public function postPerformEditUlangKlaim()
  {
      $nomor_sep = $_POST['nomor_sep'];
      $request ='{
                      "metadata": {
                          "method":"reedit_claim"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "reedit_claim", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo json_encode(htmlspecialchars_array($msg));
      exit();
  }

  private function GroupingStage12($nomor_sep,$coder_nik){
      $request ='{
                      "metadata": {
                          "method":"grouper",
                          "stage":"1", 
                          "grouper": "inacbg"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                 }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "grouper_inacbg_1", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo "\n<br>Respon Grouping DRG : ".$msg['metadata']['message'];
      if($msg['metadata']['message']=="Ok"){
        $topup = isset_or($msg['special_cmg_option'],'');
        if($topup!=''){
          $temp_grouper="";
          $i = 0;
          foreach ($topup as $data) {
            if($i==0){
              $temp_grouper.=$data['code'];
            }else{
              $temp_grouper.='#'.$data['code'];
            }
            $i+=1;
          }
          $request2 ='{
            "metadata": {
                "method":"grouper",
                "stage":"2", 
                "grouper": "inacbg"
            },
            "data": {
                "nomor_sep":"'.$nomor_sep.'",
                "special_cmg":"'.$temp_grouper.'"
            }
          }';
          $msg2= $this->Request($request2);
          $this->db('mlite_eklaim_logs')->save([
              'nomor_sep' => $nomor_sep,
              'method' => "grouper_inacbg_2", 
              'request_data' => $request2,
              'response_data' => json_encode($msg2), 
              'created_at' => date('Y-m-d H:i:s'),
              'username' => $this->core->getUserInfo('username')
          ]);
          if($msg2 && isset($msg2['metadata']['message']) && $msg2['metadata']['message']=="Ok"){
            $this->FinalisasiKlaim($nomor_sep,$coder_nik);
          }
        }else if($topup==''){
          $this->FinalisasiKlaim($nomor_sep,$coder_nik);
        }
      }
  }

  private function FinalisasiKlaim($nomor_sep,$coder_nik){
      $request ='{
                      "metadata": {
                          "method":"inacbg_grouper_final"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                  }';
      $msg= $this->Request($request);    
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "inacbg_grouper_final", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      $request ='{
                      "metadata": {
                          "method":"claim_final"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'",
                          "coder_nik": "'.$coder_nik.'"
                      }
                 }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "claim_final", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      if($msg && isset($msg['metadata']['message']) && $msg['metadata']['message']=="Ok"){
          //KirimKlaimIndividualKeDC($nomor_sep);
      }
  }

  private function KirimKlaimIndividualKeDC($nomor_sep){
      $request ='{
                      "metadata": {
                          "method":"send_claim_individual"
                      },
                      "data": {
                          "nomor_sep":"'.$nomor_sep.'"
                      }
                 }';
      $msg= $this->Request($request);
      $this->db('mlite_eklaim_logs')->save([
          'nomor_sep' => $nomor_sep,
          'method' => "send_claim_individual", 
          'request_data' => $request,
          'response_data' => json_encode($msg), 
          'created_at' => date('Y-m-d H:i:s'),
          'username' => $this->core->getUserInfo('username')
      ]);
      echo ($msg && isset($msg['metadata']['message'])) ? $msg['metadata']['message'] : 'Error';
  }

  public function anySavePrioritas()
  {
    $this->db('diagnosa_pasien')
      ->where('no_rawat', $_REQUEST['no_rawat'])
      ->where('kd_penyakit', $_REQUEST['kd_penyakit'])
      ->where('status', $_REQUEST['status'])
      ->save([
        'prioritas' => $_REQUEST['prioritas']
      ]);

    exit();
  }

  public function getJavascript()
  {
    header('Content-type: text/javascript');
    echo $this->draw(MODULES . '/vedika/js/admin/scripts.js');
    exit();
  }

  public function getCss()
  {
    header('Content-type: text/css');
    echo $this->draw(MODULES . '/vedika/css/admin/styles.css');
    exit();
  }

  private function _addHeaderFiles()
  {
    // CSS
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));

    // JS
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'), 'footer');
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'), 'footer');
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));

    // MODULE SCRIPTS
    $this->core->addCSS(url([ADMIN, 'vedika', 'css']));
    $this->core->addJS(url([ADMIN, 'vedika', 'javascript']), 'footer');
  }

  public function getLogseklaim($page = 1)
  {
    $this->_addHeaderFiles();

    $start = isset($_GET['start_date']) && $_GET['start_date'] ? $_GET['start_date'] : date('Y-m-d');
    $end = isset($_GET['end_date']) && $_GET['end_date'] ? $_GET['end_date'] : date('Y-m-d');
    $phrase = isset($_GET['s']) ? trim($_GET['s']) : '';

    $page = isset($_GET['page']) ? (int)$_GET['page'] : (int)$page;
    $limit = 10;

    $countQuery = $this->db('mlite_eklaim_logs')
      ->leftJoin('mlite_users', 'mlite_users.username = mlite_eklaim_logs.username')
      ->where('mlite_eklaim_logs.created_at', '>=', $start.' 00:00:00')
      ->where('mlite_eklaim_logs.created_at', '<=', $end.' 23:59:59');

    if ($phrase !== '') {
      $like = '%'.$phrase.'%';
      $countQuery = $countQuery
        ->like('mlite_eklaim_logs.nomor_sep', $like)
        ->orLike('mlite_eklaim_logs.username', $like)
        ->orLike('mlite_users.fullname', $like);
    }

    $totalRecords = $countQuery->select(['count' => 'COUNT(*)'])->oneArray();
    $total = isset($totalRecords['count']) ? (int)$totalRecords['count'] : 0;

    $pagination = new \Systems\Lib\Pagination($page, $total, $limit, url([ADMIN, 'vedika', 'logseklaim', '%d?start_date='.$start.'&end_date='.$end.'&s='.urlencode($phrase)]));
    $offset = $pagination->offset();

    $query = $this->db('mlite_eklaim_logs')
      ->leftJoin('mlite_users', 'mlite_users.username = mlite_eklaim_logs.username')
      ->where('mlite_eklaim_logs.created_at', '>=', $start.' 00:00:00')
      ->where('mlite_eklaim_logs.created_at', '<=', $end.' 23:59:59');

    if ($phrase !== '') {
      $like = '%'.$phrase.'%';
      $query = $query
        ->like('mlite_eklaim_logs.nomor_sep', $like)
        ->orLike('mlite_eklaim_logs.username', $like)
        ->orLike('mlite_users.fullname', $like);
    }

    $rows = $query->select([
      'id' => 'mlite_eklaim_logs.id',
      'nomor_sep' => 'mlite_eklaim_logs.nomor_sep',
      'created_at' => 'mlite_eklaim_logs.created_at',
      'username' => 'mlite_eklaim_logs.username',
      'fullname' => 'mlite_users.fullname',
      'request_data' => 'mlite_eklaim_logs.request_data',
      'response_data' => 'mlite_eklaim_logs.response_data',
    ])
    ->desc('mlite_eklaim_logs.created_at')
    ->limit($limit)
    ->offset($offset)
    ->toArray();

    foreach ($rows as &$row) {
      $row['request_short'] = substr((string)$row['request_data'], 0, 120);
      $row['response_short'] = substr((string)$row['response_data'], 0, 120);
    }

    $assign = [
      'list' => $rows,
      'totalRecords' => $total,
      'pagination' => $pagination->nav('pagination', '5'),
      'start_date' => $start,
      'end_date' => $end,
      'searchUrl' => url([ADMIN, 'vedika', 'logseklaim']),
      'filterUrl' => url([ADMIN, 'vedika', 'logseklaim']),
    ];

    return $this->draw('logs.eklaim.html', ['logs' => htmlspecialchars_array($assign)]);
  }

  public function getMliteEklaimLogs()
  {

    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');

    $nosep = $_GET['nosep'] ?? '';

    $results = $this->db('mlite_eklaim_logs')->where('nomor_sep', $nosep)->where('status', 1)->toArray();
    $response = [
        'success' => true,
        'data' => $results
    ];
    
    echo json_encode(htmlspecialchars_array($response));

    exit();    
  }

  public function getIdrCodes()
  {
    $this->_addHeaderFiles();
    return $this->draw('idrcodes.html');
  }

  public function getIdrCodesData()
  {
    $draw = intval($_GET['draw'] ?? 0);
    $start = intval($_GET['start'] ?? 0);
    $length = intval($_GET['length'] ?? 10);
    $search = $_GET['search']['value'] ?? '';
    $orderColumn = intval($_GET['order'][0]['column'] ?? 0);
    $orderDir = $_GET['order'][0]['dir'] ?? 'asc';
    
    $columns = ['id', 'code', 'code2', 'description', 'system', 'validcode'];
    $orderBy = $columns[$orderColumn] ?? 'code';
    
    // Base query
    $query = $this->db('mlite_idr_codes');
    
    // Search filter
    if (!empty($search)) {
      $query->where('code', 'LIKE', "%$search%")
            ->orWhere('code2', 'LIKE', "%$search%")
            ->orWhere('description', 'LIKE', "%$search%")
            ->orWhere('system', 'LIKE', "%$search%");
    }
    
    // Get total records
    $recordsTotal = $this->db('mlite_idr_codes')->count();
    $recordsFiltered = $query->count();
    
    // Apply ordering
    if (strtolower($orderDir) === 'desc') {
      $query->desc($orderBy);
    } else {
      $query->asc($orderBy);
    }
    
    // Get data with limit
    $data = $query->limit($length)
                  ->offset($start)
                  ->toArray();
    
    // Add action buttons and format fields
    foreach ($data as &$row) {
      if (isset($row['validcode'])) {
        $row['validcode'] = $row['validcode'] ? 'Yes' : 'No';
      }
      $row['aksi'] = "<button class='btn btn-info btn-xs' onclick='showDetail({$row['id']})'>Detail</button>";
    }
    
    header('Content-Type: application/json');
    echo json_encode([
      'draw' => $draw,
      'recordsTotal' => $recordsTotal,
      'recordsFiltered' => $recordsFiltered,
      'data' => $data
    ]);
    exit();
  }

  public function getImportIdrCodes()
  {
    $fileName = 'https://basoro.id/downloads/mlite_idr_codes.csv';
    echo '['.date('d-m-Y H:i:s').'][info] --- Mengimpor file mlite_idr_codes.csv'."<br>";

    $csvData = file_get_contents($fileName);
    if($csvData) {
      echo '['.date('d-m-Y H:i:s').'][info] Berkas ditemukan'."<br>";
    } else {
      echo '['.date('d-m-Y H:i:s').'][error] File '.$fileName.' tidak ditemukan'."<br>";
      exit();
    }

    $lines = explode(PHP_EOL, $csvData);
    $array = array();
    foreach ($lines as $line) {
        $array[] = str_getcsv($line);
    }

    $value_query = [];
    $pdo = $this->core->db()->pdo();
    foreach ($array as $data){
      if(!isset($data[8])) continue;
      $id = $pdo->quote($data[0]);
      $code = $pdo->quote($data[1]);
      $code2 = $pdo->quote($data[2]);
      $description = $pdo->quote($data[3]);
      $system = $pdo->quote($data[4]);
      $validcode = $pdo->quote($data[5]);
      $accpdx = $pdo->quote($data[6]);
      $asterisk = $pdo->quote($data[7]);
      $im = $pdo->quote($data[8]);
      $value_query[] = "($id,$code,$code2,$description,$system,$validcode,$accpdx,$asterisk,$im)";
    }
    if (empty($value_query)) {
      echo '['.date('d-m-Y H:i:s').'][info] Tidak ada data untuk dimasukkan'."<br>";
      exit();
    }
    $str = implode(",", $value_query);
    echo '['.date('d-m-Y H:i:s').'][info] Memasukkan data'."<br>";
    $result = $pdo->exec("REPLACE INTO mlite_idr_codes (id, code, code2, description, `system`, `validcode`, `accpdx`, `asterisk`, `im`) VALUES $str");
    if($result) {
      echo '['.date('d-m-Y H:i:s').'][info] Impor selesai'."<br>";
    } else {
      echo '['.date('d-m-Y H:i:s').'][error] kesalahan selama import : <pre>'.json_encode($str, JSON_PRETTY_PRINT).''."</pre><br>";
      exit();
    }    
    exit();
  }

  public function getIdrCodesDetail($id)
  {
    $data = $this->db('mlite_idr_codes')->where('id', $id)->oneArray();
    
    if (!$data) {
      header('Content-Type: application/json');
      echo json_encode(['error' => 'Data not found']);
      http_response_code(404);
      exit();
    }
    
    header('Content-Type: application/json');
    echo json_encode(htmlspecialchars_array($data));
    exit();
  }

  public function getInacbgCodes()
  {
    $this->_addHeaderFiles();
    return $this->draw('inacbgcodes.html');
  }

  public function getInacbgCodesData()
  {
    $draw = intval($_GET['draw'] ?? 0);
    $start = intval($_GET['start'] ?? 0);
    $length = intval($_GET['length'] ?? 10);
    $search = $_GET['search']['value'] ?? '';
    $orderColumn = intval($_GET['order'][0]['column'] ?? 0);
    $orderDir = $_GET['order'][0]['dir'] ?? 'asc';
    
    $columns = ['id', 'code', 'code2', 'description', 'system', 'validcode'];
    $orderBy = $columns[$orderColumn] ?? 'code';
    
    // Base query
    $query = $this->db('mlite_inacbg_codes');
    
    // Search filter
    if (!empty($search)) {
      $query->where('code', 'LIKE', "%$search%")
            ->orWhere('code2', 'LIKE', "%$search%")
            ->orWhere('description', 'LIKE', "%$search%")
            ->orWhere('system', 'LIKE', "%$search%");
    }
    
    // Get total records
    $recordsTotal = $this->db('mlite_inacbg_codes')->count();
    $recordsFiltered = $query->count();
    
    // Apply ordering
    if (strtolower($orderDir) === 'desc') {
      $query->desc($orderBy);
    } else {
      $query->asc($orderBy);
    }
    
    // Get data with limit
    $data = $query->limit($length)
                  ->offset($start)
                  ->toArray();
    
    // Add action buttons and format fields
    foreach ($data as &$row) {
      if (isset($row['validcode'])) {
        $row['validcode'] = $row['validcode'] ? 'Yes' : 'No';
      }
      $row['aksi'] = "<button class='btn btn-info btn-xs' onclick='showDetail({$row['id']})'>Detail</button>";
    }
    
    header('Content-Type: application/json');
    echo json_encode([
      'draw' => $draw,
      'recordsTotal' => $recordsTotal,
      'recordsFiltered' => $recordsFiltered,
      'data' => $data
    ]);
    exit();
  }

  public function getImportInacbgCodes()
  {
    $fileName = 'https://basoro.id/downloads/mlite_inacbg_codes.csv';
    echo '['.date('d-m-Y H:i:s').'][info] --- Mengimpor file mlite_inacbg_codes.csv'."<br>";

    $csvData = file_get_contents($fileName);
    if($csvData) {
      echo '['.date('d-m-Y H:i:s').'][info] Berkas ditemukan'."<br>";
    } else {
      echo '['.date('d-m-Y H:i:s').'][error] File '.$fileName.' tidak ditemukan'."<br>";
      exit();
    }

    $lines = explode(PHP_EOL, $csvData);
    $array = array();
    foreach ($lines as $line) {
        $array[] = str_getcsv($line);
    }

    $value_query = [];
    $pdo = $this->core->db()->pdo();
    foreach ($array as $data){
      if(!isset($data[5])) continue;
      $id = $pdo->quote($data[0]);
      $code = $pdo->quote($data[1]);
      $code2 = $pdo->quote($data[2]);
      $description = $pdo->quote($data[3]);
      $system = $pdo->quote($data[4]);
      $validcode = $pdo->quote($data[5]);
      $value_query[] = "($id,$code,$code2,$description,$system,$validcode)";
    }
    if (empty($value_query)) {
      echo '['.date('d-m-Y H:i:s').'][info] Tidak ada data untuk dimasukkan'."<br>";
      exit();
    }
    $str = implode(",", $value_query);
    echo '['.date('d-m-Y H:i:s').'][info] Memasukkan data'."<br>";
    $result = $pdo->exec("REPLACE INTO mlite_inacbg_codes (id, code, code2, description, `system`, `validcode`) VALUES $str");
    if($result) {
      echo '['.date('d-m-Y H:i:s').'][info] Impor selesai'."<br>";
    } else {
      echo '['.date('d-m-Y H:i:s').'][error] kesalahan selama import : <pre>'.json_encode($str, JSON_PRETTY_PRINT).''."</pre><br>";
      exit();
    }        
    exit();
  }

  public function getInacbgCodesDetail($id)
  {
    $data = $this->db('mlite_inacbg_codes')->where('id', $id)->oneArray();
    
    if (!$data) {
      header('Content-Type: application/json');
      echo json_encode(['error' => 'Data not found']);
      http_response_code(404);
      exit();
    }
    
    header('Content-Type: application/json');
    echo json_encode(htmlspecialchars_array($data));
    exit();
  }

}
