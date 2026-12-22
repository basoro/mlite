<?php
namespace Plugins\Oral_Diagnostic;

use Systems\AdminModule;

class Admin extends AdminModule
{
    protected $oral_diagnostic;
    protected $assign = [];
    private $_uploads = WEBAPPS_PATH.'/berkasrawat/pages/upload';

    public function init()
    {
      $this->oral_diagnostic = 'OD';
    }

    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Oral Diagnostic' => 'data',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Oral Diagnostic', 'url' => url([ADMIN, 'oral_diagnostic', 'data']), 'icon' => 'ambulance', 'desc' => 'Daftar pasien dan pelayanan oral diagnostic'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyData()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';
        $status_bayar = '';

        if(isset($_POST['periode_rawat_jalan'])) {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if(isset($_POST['periode_rawat_jalan_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        if(isset($_POST['status_bayar'])) {
          $status_bayar = $_POST['status_bayar'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
        // Tautan paginasi membuka manage?tgl_awal=...&page=N
        if(isset($_GET['tgl_awal']) && $_GET['tgl_awal'] != '') {
          $tgl_kunjungan = $_GET['tgl_awal'];
        }
        if(isset($_GET['tgl_akhir']) && $_GET['tgl_akhir'] != '') {
          $tgl_kunjungan_akhir = $_GET['tgl_akhir'];
        }
        if(isset($_GET['status_periksa'])) {
          $status_periksa = $_GET['status_periksa'];
        }
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $q = isset($_GET['q']) ? (string) $_GET['q'] : '';
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar, $page, $q);

        // Tautan dari modul lain dapat membawa ?no_rawat=... agar pasien langsung dibuka.
        $this->assign['auto_no_rawat'] = '';
        $this->assign['auto_no_rkm_medis'] = '';
        $this->assign['auto_nm_pasien'] = '';
        if (isset($_GET['no_rawat']) && $_GET['no_rawat'] !== '') {
            $autoReg = $this->db('mlite_pendaftaran_oral_diagnostic')
                ->join('pasien', 'pasien.no_rkm_medis=mlite_pendaftaran_oral_diagnostic.no_rkm_medis')
                ->where('mlite_pendaftaran_oral_diagnostic.no_rawat', $_GET['no_rawat'])
                ->oneArray();
            if (!empty($autoReg)) {
                $this->assign['auto_no_rawat'] = $autoReg['no_rawat'];
                $this->assign['auto_no_rkm_medis'] = $autoReg['no_rkm_medis'];
                $this->assign['auto_nm_pasien'] = $autoReg['nm_pasien'];
            }
        }

        return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
    }

    public function anyDisplay()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if (isset($_POST['periode_rawat_jalan']) && trim((string) $_POST['periode_rawat_jalan']) !== '') {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if (isset($_POST['periode_rawat_jalan_akhir']) && trim((string) $_POST['periode_rawat_jalan_akhir']) !== '') {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $page = isset($_POST['page']) ? (int) $_POST['page'] : (isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $q = isset($_POST['q']) ? (string) $_POST['q'] : (isset($_GET['q']) ? (string) $_GET['q'] : '');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, '', $page, $q);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $status_bayar='', $page=1, $q='')
    {
        ini_set('memory_limit', '512M');
        $this->_addHeaderFiles();

        $this->assign['poliklinik']     = $this->db('poliklinik')->where('status', '1')->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';
        $this->assign['no_reg']     = '';
        $this->assign['tgl_registrasi']= date('Y-m-d');
        $this->assign['jam_reg']= date('H:i:s');

        $params = [$this->oral_diagnostic, $tgl_kunjungan, $tgl_kunjungan_akhir];
        $sql = "SELECT mlite_pendaftaran_oral_diagnostic.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM mlite_pendaftaran_oral_diagnostic, pasien, dokter, poliklinik, penjab
          WHERE mlite_pendaftaran_oral_diagnostic.no_rkm_medis = pasien.no_rkm_medis
          AND mlite_pendaftaran_oral_diagnostic.kd_poli = ?
          AND mlite_pendaftaran_oral_diagnostic.tgl_registrasi BETWEEN ? AND ?
          AND mlite_pendaftaran_oral_diagnostic.kd_dokter = dokter.kd_dokter
          AND mlite_pendaftaran_oral_diagnostic.kd_poli = poliklinik.kd_poli
          AND mlite_pendaftaran_oral_diagnostic.kd_pj = penjab.kd_pj";

        if($status_periksa == 'belum') {
          $sql .= " AND mlite_pendaftaran_oral_diagnostic.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql .= " AND mlite_pendaftaran_oral_diagnostic.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql .= " AND mlite_pendaftaran_oral_diagnostic.status_bayar = 'Sudah Bayar'";
        }

        // Pencarian dikerjakan di SQL agar mencakup seluruh halaman, bukan
        // hanya baris yang sedang tampil.
        $q = trim((string) $q);
        if (mb_strlen($q) > 50) {
          $q = mb_substr($q, 0, 50);
        }
        if ($q !== '') {
          $sql .= " AND (pasien.nm_pasien LIKE ? OR mlite_pendaftaran_oral_diagnostic.no_rkm_medis LIKE ? OR mlite_pendaftaran_oral_diagnostic.no_rawat LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
          for ($i = 0; $i < 5; $i++) {
            $params[] = '%' . $q . '%';
          }
        }

        $page = max(1, (int) $page);
        $perpage = 50;
        // Hitung baris dengan filter yang sama, tanpa membungkus SELECT *.
        // MySQL menolak nama kolom ganda (no_rkm_medis) di tabel turunan.
        $countSql = preg_replace('/^SELECT\s+(?:DISTINCT\s+)?.*?\sFROM\s/is', 'SELECT COUNT(*) FROM ', $sql);
        $countStmt = $this->db()->pdo()->prepare($countSql);
        $countStmt->execute($params);
        $totalRows = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalRows / $perpage));
        if ($page > $totalPages) {
          $page = $totalPages;
        }
        $offset = ($page - 1) * $perpage;

        // Daftar dibatasi per halaman agar filter periode lebar tidak menghabiskan memori.
        $stmt = $this->db()->pdo()->prepare($sql
          . " ORDER BY mlite_pendaftaran_oral_diagnostic.tgl_registrasi DESC, mlite_pendaftaran_oral_diagnostic.jam_reg DESC, mlite_pendaftaran_oral_diagnostic.no_rawat DESC"
          . ' LIMIT ' . $perpage . ' OFFSET ' . $offset);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $this->assign['total_rows'] = $totalRows;
        $this->assign['page'] = $page;
        $this->assign['perpage'] = $perpage;
        $this->assign['total_pages'] = $totalPages;
        $this->assign['q'] = $q;
        $this->assign['status_periksa'] = $status_periksa;

        $pageBase = url([ADMIN, 'oral_diagnostic', 'data']);
        $pageQuery = [
          'tgl_awal' => $tgl_kunjungan,
          'tgl_akhir' => $tgl_kunjungan_akhir
        ];
        if ($status_periksa !== '') {
          $pageQuery['status_periksa'] = $status_periksa;
        }
        if ($q !== '') {
          $pageQuery['q'] = $q;
        }
        $pageUrl = function ($target) use ($pageBase, $pageQuery) {
          return $pageBase . '&' . http_build_query(array_merge($pageQuery, ['page' => $target]));
        };

        $this->assign['page_links'] = [];
        $this->assign['page_links'][] = ['label' => '«', 'url' => $page > 1 ? $pageUrl(1) : '#', 'disabled' => $page <= 1, 'active' => false];
        $this->assign['page_links'][] = ['label' => '‹', 'url' => $page > 1 ? $pageUrl($page - 1) : '#', 'disabled' => $page <= 1, 'active' => false];
        for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++) {
          $this->assign['page_links'][] = ['label' => (string) $i, 'url' => $pageUrl($i), 'disabled' => false, 'active' => $i === $page];
        }
        $this->assign['page_links'][] = ['label' => '›', 'url' => $page < $totalPages ? $pageUrl($page + 1) : '#', 'disabled' => $page >= $totalPages, 'active' => false];
        $this->assign['page_links'][] = ['label' => '»', 'url' => $page < $totalPages ? $pageUrl($totalPages) : '#', 'disabled' => $page >= $totalPages, 'active' => false];

        // Nomor SEP seluruh baris halaman ini diambil sekaligus agar tidak ada
        // query di dalam loop daftar.
        $sepMap = [];
        $noRawatList = array_column($rows, 'no_rawat');
        if (!empty($noRawatList)) {
          foreach ($this->db('bridging_sep')->where('no_rawat', 'IN', $noRawatList)->toArray() as $sep) {
            if (!isset($sepMap[$sep['no_rawat']])) {
              $sepMap[$sep['no_rawat']] = $sep;
            }
          }
        }

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $row['no_sep'] = isset($sepMap[$row['no_rawat']]['no_sep']) ? $sepMap[$row['no_rawat']]['no_sep'] : null;
          $this->assign['list'][] = $row;
        }

        $selectedNoRawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : (isset($_GET['no_rawat']) ? $_GET['no_rawat'] : '');
        if ($selectedNoRawat !== ''){
          $this->assign['mlite_pendaftaran_oral_diagnostic'] = $this->db('mlite_pendaftaran_oral_diagnostic')
            ->join('pasien', 'pasien.no_rkm_medis=mlite_pendaftaran_oral_diagnostic.no_rkm_medis')
            ->join('poliklinik', 'poliklinik.kd_poli=mlite_pendaftaran_oral_diagnostic.kd_poli')
            ->join('dokter', 'dokter.kd_dokter=mlite_pendaftaran_oral_diagnostic.kd_dokter')
            ->join('penjab', 'penjab.kd_pj=mlite_pendaftaran_oral_diagnostic.kd_pj')
            ->where('no_rawat', htmlspecialchars($selectedNoRawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            ->oneArray();
        } else {
          $this->assign['mlite_pendaftaran_oral_diagnostic'] = [
            'no_rkm_medis' => '',
            'nm_pasien' => '',
            'no_reg' => '',
            'no_rawat' => '',
            'tgl_registrasi' => '',
            'jam_reg' => '',
            'kd_dokter' => '',
            'no_rm' => '',
            'kd_poli' => '',
            'p_jawab' => '',
            'almt_pj' => '',
            'hubunganpj' => '',
            'biaya_reg' => '',
            'stts' => '',
            'stts_daftar' => '',
            'status_lanjut' => '',
            'kd_pj' => '',
            'umurdaftar' => '',
            'sttsumur' => '',
            'status_bayar' => '',
            'status_poli' => '',
            'tgl_lahir' => '',
            'jk' => '',
            'alamat' => '',
            'no_tlp' => '',
            'pekerjaan' => ''
          ];
        }
    }

    public function anyForm()
    {

      $this->assign['poliklinik'] = $this->db('poliklinik')->where('status', '1')->toArray();
      $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
      $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
      $this->assign['no_rawat'] = '';
      $this->assign['no_reg']     = '';
      $this->assign['tgl_registrasi']= date('Y-m-d');
      $this->assign['jam_reg']= date('H:i:s');
      if (isset($_POST['no_rawat'])){
        $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $this->assign['mlite_pendaftaran_oral_diagnostic'] = $this->db('mlite_pendaftaran_oral_diagnostic')
          ->select('pasien.no_rkm_medis')
          ->select('pasien.nm_pasien')
          ->select('pasien.tgl_lahir')
          ->select('pasien.jk')
          ->select('pasien.no_tlp')
          ->select('mlite_pendaftaran_oral_diagnostic.tgl_registrasi')
          ->select('mlite_pendaftaran_oral_diagnostic.jam_reg')
          ->select('mlite_pendaftaran_oral_diagnostic.no_rawat')
          ->select('mlite_pendaftaran_oral_diagnostic.no_reg')
          ->select('poliklinik.kd_poli')
          ->select('dokter.kd_dokter')
          ->select('penjab.kd_pj')
          ->join('pasien', 'pasien.no_rkm_medis=mlite_pendaftaran_oral_diagnostic.no_rkm_medis')
          ->join('poliklinik', 'poliklinik.kd_poli=mlite_pendaftaran_oral_diagnostic.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=mlite_pendaftaran_oral_diagnostic.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=mlite_pendaftaran_oral_diagnostic.kd_pj')
          ->where('no_rawat', $no_rawat)
          ->oneArray();
        echo $this->draw('form.html', [
          'rawat_jalan' => htmlspecialchars_array($this->assign)
        ]);
      } else {
        $this->assign['mlite_pendaftaran_oral_diagnostic'] = [
          'no_rkm_medis' => '',
          'nm_pasien' => '',
          'no_reg' => '',
          'no_rawat' => '',
          'tgl_registrasi' => '',
          'jam_reg' => '',
          'kd_dokter' => '',
          'no_rm' => '',
          'kd_poli' => '',
          'p_jawab' => '',
          'almt_pj' => '',
          'hubunganpj' => '',
          'biaya_reg' => '',
          'stts' => '',
          'stts_daftar' => '',
          'status_lanjut' => '',
          'kd_pj' => '',
          'umurdaftar' => '',
          'sttsumur' => '',
          'status_bayar' => '',
          'status_poli' => '',
          'tgl_lahir' => '',
          'jk' => '',
          'alamat' => '',
          'no_tlp' => '',
          'pekerjaan' => ''
        ];
        echo $this->draw('form.html', [
          'rawat_jalan' => htmlspecialchars_array($this->assign)
        ]);
      }
      exit();
    }

    public function anyStatusDaftar()
    {
      if(isset($_POST['no_rkm_medis'])) {
        $no_rkm_medis = htmlspecialchars($_POST['no_rkm_medis'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rawat = $this->db('reg_periksa')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->where('status_bayar', 'Belum Bayar')
          ->limit(1)
          ->oneArray();
          if($rawat) {
            $stts_daftar = "Transaki tanggal ".date('Y-m-d', strtotime($rawat['tgl_registrasi']))." belum diselesaikan" ;
            $stts_daftar_hidden = $stts_daftar;
            if($this->settings->get('settings.cekstatusbayar') == 'false'){
              $stts_daftar_hidden = 'Lama';
            }
            $bg_status = 'has-error';
          } else {
            $result = $this->db('reg_periksa')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
            if(!empty($result['no_rawat'])) {
              $stts_daftar = 'Lama';
              $bg_status = 'has-info';
              $stts_daftar_hidden = $stts_daftar;
            } else {
              $stts_daftar = 'Baru';
              $bg_status = 'has-success';
              $stts_daftar_hidden = $stts_daftar;
            }
          }
        echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($stts_daftar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'stts_daftar_hidden' => htmlspecialchars($stts_daftar_hidden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'bg_status' => htmlspecialchars($bg_status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
      } else {
        $no_rawat = htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rawat = $this->db('reg_periksa')
          ->where('no_rawat', $no_rawat)
          ->oneArray();
        echo $this->draw('stts.daftar.html', ['stts_daftar' => htmlspecialchars($rawat['stts_daftar'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
      }
      exit();
    }

    public function postSave()
    {
      if (!$this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {

        $_POST['status_lanjut'] = 'Ralan';
        $_POST['stts'] = 'Belum';
        $_POST['status_bayar'] = 'Belum Bayar';
        $_POST['p_jawab'] = '-';
        $_POST['almt_pj'] = '-';
        $_POST['hubunganpj'] = '-';

        $poliklinik = $this->db('poliklinik')->where('kd_poli', $this->oral_diagnostic)->oneArray();

        $_POST['biaya_reg'] = $poliklinik['registrasi'];

        $pasien = $this->db('pasien')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();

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

        $_POST['umurdaftar'] = $umur_daftar;
        $_POST['sttsumur'] = $status_umur;
        $_POST['status_poli'] = 'Lama';
        $_POST['kd_poli'] = $this->oral_diagnostic;
        
        $query = $this->db('mlite_pendaftaran_oral_diagnostic')->save($_POST);
        if($query) {
          $reg_periksa = $this->db('reg_periksa')->save($_POST);
        }
      } else {
        $query = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->save([
          'kd_dokter' => $_POST['kd_dokter'],
          'kd_pj' => $_POST['kd_pj']
        ]);
      }

      if($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSetPoliTujuan()
    {
      
      if($_POST['kd_poli'] !='' && $_POST['kd_dokter'] !='') {
        $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
          'kd_poli' => $_POST['kd_poli'], 'kd_dokter' => $_POST['kd_dokter']
        ]);
      } elseif($_POST['kd_poli'] !='' && $_POST['kd_dokter'] =='') {
        $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
          'kd_poli' => $_POST['kd_poli']
        ]);
      } elseif($_POST['kd_poli'] =='' && $_POST['kd_dokter'] !='') {
        $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
          'kd_dokter' => $_POST['kd_dokter']
        ]);
      } else {
        // default
      }
      $query = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->save(['stts' => 'Sudah']);
      
      exit();
    }

    public function anyPasien()
    {
      if(isset($_POST['cari'])) {
        $cari = htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $pasien = $this->db('pasien')
          ->like('no_rkm_medis', '%'.$cari.'%')
          ->orLike('nm_pasien', '%'.$cari.'%')
          ->asc('no_rkm_medis')
          ->limit(5)
          ->toArray();
      }
      echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien)]);
      exit();
    }

    public function getAntrian()
    {
      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
      $rawat_jalan = $this->db('reg_periksa')
        ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
        ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
        ->where('no_rawat', htmlspecialchars($_GET['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
        ->oneArray();
      echo $this->draw('antrian.html', ['rawat_jalan' => htmlspecialchars_array($rawat_jalan)]);
      exit();
    }

    public function postHapus()
    {
      $query = $this->db('mlite_pendaftaran_oral_diagnostic')->where('no_rawat', $_POST['no_rawat'])->delete();
      if($query) {
        $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->delete();
      }
      exit();
    }

    public function postSaveDetail()
    {
      if($_POST['kat'] == 'tindakan') {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        if($_POST['provider'] == 'rawat_jl_dr') {
          $this->db('rawat_jl_dr')->save([
            'no_rawat' => $_POST['no_rawat'],
            'kd_jenis_prw' => $_POST['kd_jenis_prw'],
            'kd_dokter' => $_POST['kode_provider'],
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrdr'],
            'stts_bayar' => 'Belum'
          ]);
        }
        if($_POST['provider'] == 'rawat_jl_pr') {
          $this->db('rawat_jl_pr')->save([
            'no_rawat' => $_POST['no_rawat'],
            'kd_jenis_prw' => $_POST['kd_jenis_prw'],
            'nip' => $_POST['kode_provider2'],
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrpr'],
            'stts_bayar' => 'Belum'
          ]);
        }
        if($_POST['provider'] == 'rawat_jl_drpr') {
          $this->db('rawat_jl_drpr')->save([
            'no_rawat' => $_POST['no_rawat'],
            'kd_jenis_prw' => $_POST['kd_jenis_prw'],
            'kd_dokter' => $_POST['kode_provider'],
            'nip' => $_POST['kode_provider2'],
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam_rawat' => $_POST['jam_rawat'],
            'material' => $jns_perawatan['material'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
            'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya_rawat' => $jns_perawatan['total_byrdrpr'],
            'stts_bayar' => 'Belum'
          ]);
        }
      }
      if($_POST['kat'] == 'obat') {
        $maxRetries = 5;
        $retryCount = 0;
        $success = false;

        while ($retryCount < $maxRetries && !$success) {
          $this->db()->pdo()->beginTransaction();
          try {
            $no_resep = $this->core->setNoResep($_POST['tgl_perawatan']);
            $cek_resep = $this->db('resep_obat')->join('resep_dokter', 'resep_obat.no_resep = resep_dokter.no_resep')->where('no_rawat', $_POST['no_rawat'])->where('tgl_peresepan', $_POST['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();

            if(empty($cek_resep)) {

              $resep_obat = $this->db('resep_obat')
                ->save([
                  'no_resep' => $no_resep,
                  'tgl_perawatan' => '0000-00-00',
                  'jam' => '00:00:00',
                  'no_rawat' => $_POST['no_rawat'],
                  'kd_dokter' => $_POST['kode_provider'],
                  'tgl_peresepan' => $_POST['tgl_perawatan'],
                  'jam_peresepan' => $_POST['jam_rawat'],
                  'status' => 'ralan',
                  'tgl_penyerahan' => '0000-00-00',
                  'jam_penyerahan' => '00:00:00'
                ]);

              if ($this->db('resep_obat')->where('no_resep', $no_resep)->where('kd_dokter', $_POST['kode_provider'])->oneArray()) {
                $this->db('resep_dokter')
                  ->save([
                    'no_resep' => $no_resep,
                    'kode_brng' => $_POST['kd_jenis_prw'],
                    'jml' => $_POST['jml'],
                    'aturan_pakai' => $_POST['aturan_pakai']
                  ]);
              }

            } else {

              $no_resep = $cek_resep['no_resep'];

              $this->db('resep_dokter')
                ->save([
                  'no_resep' => $no_resep,
                  'kode_brng' => $_POST['kd_jenis_prw'],
                  'jml' => $_POST['jml'],
                  'aturan_pakai' => $_POST['aturan_pakai']
                ]);

            }
            $this->db()->pdo()->commit();
            $success = true;
          } catch (\Exception $e) {
            $this->db()->pdo()->rollBack();
            if ($e->getCode() == '23000' && $retryCount < $maxRetries - 1) {
              $retryCount++;
              usleep(100000);
              continue;
            }
            throw $e;
          }
        }

      }
      exit();
    }

    public function postHapusDetail()
    {
      if($_POST['provider'] == 'rawat_jl_dr') {
        $this->db('rawat_jl_dr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      if($_POST['provider'] == 'rawat_jl_pr') {
        $this->db('rawat_jl_pr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      if($_POST['provider'] == 'rawat_jl_drpr') {
        $this->db('rawat_jl_drpr')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('tgl_perawatan', $_POST['tgl_perawatan'])
        ->where('jam_rawat', $_POST['jam_rawat'])
        ->delete();
      }
      exit();
    }

    public function postHapusResep()
    {
      if(isset($_POST['kd_jenis_prw'])) {
        $this->db('resep_dokter')
        ->where('no_resep', $_POST['no_resep'])
        ->where('kode_brng', $_POST['kd_jenis_prw'])
        ->delete();
      } else {
        $this->db('resep_obat')
        ->where('no_resep', $_POST['no_resep'])
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_peresepan', $_POST['tgl_peresepan'])
        ->where('jam_peresepan', $_POST['jam_peresepan'])
        ->delete();
      }

      exit();
    }

    public function anyRincian()
    {
      $rows_rawat_jl_dr = $this->db('rawat_jl_dr')->where('no_rawat', $_POST['no_rawat'])->toArray();
      $rows_rawat_jl_pr = $this->db('rawat_jl_pr')->where('no_rawat', $_POST['no_rawat'])->toArray();
      $rows_rawat_jl_drpr = $this->db('rawat_jl_drpr')->where('no_rawat', $_POST['no_rawat'])->toArray();

      $jumlah_total = 0;
      $rawat_jl_dr = [];
      $rawat_jl_pr = [];
      $rawat_jl_drpr = [];
      $i = 1;

      if($rows_rawat_jl_dr) {
        foreach ($rows_rawat_jl_dr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_dr';
          $rawat_jl_dr[] = $row;
        }
      }

      if($rows_rawat_jl_pr) {
        foreach ($rows_rawat_jl_pr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_pr';
          $rawat_jl_pr[] = $row;
        }
      }

      if($rows_rawat_jl_drpr) {
        foreach ($rows_rawat_jl_drpr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'rawat_jl_drpr';
          $rawat_jl_drpr[] = $row;
        }
      }

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->toArray();
      $resep = [];
      $jumlah_total_resep = 0;
      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter'] = $this->db('resep_dokter')->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')->where('no_resep', $row['no_resep'])->toArray();
        foreach ($row['resep_dokter'] as $value) {
          $value['ralan'] = $value['jml'] * $value['dasar'];
          $jumlah_total_resep += floatval($value['ralan']);
        }
        $resep[] = $row;
      }
      echo $this->draw('rincian.html', ['rawat_jl_dr' => htmlspecialchars_array($rawat_jl_dr), 'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr), 'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr), 'jumlah_total' => $jumlah_total, 'jumlah_total_resep' => $jumlah_total_resep, 'resep' => htmlspecialchars_array($resep), 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
      exit();
    }

    public function anySoap()
    {

      $prosedurs = $this->db('prosedur_pasien')
         ->where('no_rawat', $_POST['no_rawat'])
         ->asc('prioritas')
         ->toArray();
       $prosedur = [];
       foreach ($prosedurs as $row) {
         $icd9 = $this->db('icd9')->where('kode', $row['kode'])->oneArray();
         $row['nama'] = $icd9['deskripsi_panjang'];
         $prosedur[] = $row;
       }
       $diagnosas = $this->db('diagnosa_pasien')
         ->where('no_rawat', $_POST['no_rawat'])
         ->asc('prioritas')
         ->toArray();
       $diagnosa = [];
       foreach ($diagnosas as $row) {
         $icd10 = $this->db('penyakit')->where('kd_penyakit', $row['kd_penyakit'])->oneArray();
         $row['nama'] = $icd10['nm_penyakit'];
         $diagnosa[] = $row;
       }

      // Data void, revisi, dan TTE diambil dari SoapRevision agar widget
      // riwayat CPPT (badge koreksi, VOID, QR TTE) bisa aktif.
      $pdo = $this->db()->pdo();
      $current_user = $this->core->getUserInfo('username');
      $reg = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $stts_daftar = !empty($reg['stts_daftar']) ? $reg['stts_daftar'] : '-';
      $status_poli_reg = !empty($reg['status_poli']) ? $reg['status_poli'] : '-';

      $i = 1;
      $row['nama_petugas'] = '';
      $row['departemen_petugas'] = '';
      $result = [];
      $is_dokter_cache = [];
      $check_dokter = function ($nip) use (&$is_dokter_cache) {
        if (!isset($is_dokter_cache[$nip])) {
          $dok = $this->db('dokter')->where('kd_dokter', $nip)->oneArray();
          $is_dokter_cache[$nip] = !empty($dok);
        }
        return $is_dokter_cache[$nip];
      };

      $rows = \Systems\Lib\SoapRevision::fetchSoapRows($pdo, 'pemeriksaan_ralan', $_POST['no_rawat'], true, 'ASC');
      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
        $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
        $row['stts_daftar'] = $stts_daftar;
        $row['kasus_poli'] = !empty($row['kasus_poli']) ? $row['kasus_poli'] : $status_poli_reg;
        $row['status_poli'] = $row['kasus_poli'];
        $row['is_dokter'] = $check_dokter($row['nip']);
        $row['sign_ref_id'] = \Systems\Lib\SoapRevision::buildTteRefId($row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat']);
        $row['is_signed'] = false;
        try {
          $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ralan')->where('ref_id', $row['sign_ref_id'])->desc('id')->oneArray();
          if ($sig) {
            $row['is_signed'] = true;
            $row['signature_hash'] = $sig['signature_hash'];
          }
        } catch (\Throwable $e) {
          // Modul esignature belum terpasang.
        }
        $result[] = $row;
      }
      $result_all = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ralan', $result, $current_user);
      $result_void = array_values(array_filter($result_all, function ($r) { return !empty($r['is_voided']); }));
      $result_aktif = array_values(array_filter($result_all, function ($r) { return empty($r['is_voided']); }));
      $result = $result_all;
      $void_count = count($result_void);

      $rows_ranap = \Systems\Lib\SoapRevision::fetchSoapRows($pdo, 'pemeriksaan_ranap', $_POST['no_rawat'], true, 'ASC');
      $result_ranap = [];
      foreach ($rows_ranap as $row) {
        $row['nomor'] = $i++;
        $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
        $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
        $row['is_dokter'] = $check_dokter($row['nip']);
        $row['sign_ref_id'] = \Systems\Lib\SoapRevision::buildTteRefId($row['no_rawat'], $row['tgl_perawatan'], $row['jam_rawat']);
        $row['is_signed'] = false;
        try {
          $sig = $this->db('mlite_esignatures')->where('ref_type', 'soap_ranap')->where('ref_id', $row['sign_ref_id'])->desc('id')->oneArray();
          if ($sig) {
            $row['is_signed'] = true;
            $row['signature_hash'] = $sig['signature_hash'];
          }
        } catch (\Throwable $e) {
          // Modul esignature belum terpasang.
        }
        $result_ranap[] = $row;
      }
      $result_ranap_all = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ranap', $result_ranap, $current_user);
      $result_ranap_void = array_values(array_filter($result_ranap_all, function ($r) { return !empty($r['is_voided']); }));
      $result_ranap_aktif = array_values(array_filter($result_ranap_all, function ($r) { return empty($r['is_voided']); }));
      $result_ranap = $result_ranap_all;
      $void_ranap_count = count($result_ranap_void);

      echo $this->draw('soap.html', ['pemeriksaan' => htmlspecialchars_array($result), 'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap), 'pemeriksaan_aktif' => htmlspecialchars_array($result_aktif), 'pemeriksaan_ranap_aktif' => htmlspecialchars_array($result_ranap_aktif), 'pemeriksaan_void' => htmlspecialchars_array($result_void), 'pemeriksaan_ranap_void' => htmlspecialchars_array($result_ranap_void), 'void_count' => $void_count, 'void_ranap_count' => $void_ranap_count, 'current_user' => $current_user, 'diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
      exit();
    }

    public function anySoapHistory()
    {
      \Systems\Lib\SoapRevision::outputHistoryJson($this->core);
    }

    public function postSaveSOAP()
    {
      $_POST['nip'] = $this->core->getUserInfo('username', null, true);

      // Lewat SoapRevision agar koreksi tercatat sebagai revisi berjejak audit.
      $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'oral_diagnostic', 'pemeriksaan_ralan', $_POST);

      header('Content-Type: application/json; charset=utf-8');
      echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit();
    }

    public function postHapusSOAP()
    {
      // Soft-delete (VOID) supaya jejak catatan tetap tersimpan untuk audit.
      $reason = trim((string) ($_POST['void_reason'] ?? ''));
      $res = \Systems\Lib\SoapRevision::voidSoap(
        $this->core,
        'oral_diagnostic',
        'pemeriksaan_ralan',
        $_POST['no_rawat'] ?? '',
        $_POST['tgl_perawatan'] ?? '',
        $_POST['jam_rawat'] ?? '',
        $reason
      );

      header('Content-Type: application/json; charset=utf-8');
      echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit();
    }

    public function anyLayanan()
    {
      $poliklinik = $this->db('poliklinik')->select('kd_poli')->where('status', '1')->toArray();
      $poliklinik = implode(",", array_column($poliklinik, 'kd_poli'));
      $poliklinik = explode(',', $poliklinik);
      if($this->core->getUserInfo('role', null, true) != 'admin') {
        $poliklinik = explode(',', $this->core->getUserInfo('cap', null, true));
      }
      $layanan = $this->db('jns_perawatan')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.htmlspecialchars($_POST['layanan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->in('kd_poli', $poliklinik)
        ->limit(10)
        ->toArray();
      echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
      exit();
    }

    public function postGetLayanan()
    {
      $layanan = $this->db('jns_perawatan')
        ->where('status', '1')
        ->where('kd_jenis_prw', $_POST['layanan'])
        ->oneArray();
      echo json_encode(htmlspecialchars_array($layanan));
      exit();
    }    

    public function anyObat()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('status', '1')
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.oral_diagnostic'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.oral_diagnostic'));
          if ($efo && trim((string)$efo['no_batch']) !== '' && $efo['no_batch'] !== '0') {
            $row['no_batch_fefo'] = $efo['no_batch'];
            $row['expire_fefo'] = $efo['expire'];
            $row['stok_batch_fefo'] = $efo['stok'];
            $row['h_beli_batch_fefo'] = $efo['h_beli'];
          }
        }
      }
      unset($row);
      echo $this->draw('obat.html', ['obat' => htmlspecialchars_array($obat)]);
      exit();
    }

    public function postAturanPakai()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('master_aturan_pakai')->like('aturan', $key)->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["aturan"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        }
        echo $output;
      }

      exit();

    }

    public function anyBerkasDigital()
    {
      $berkas_digital = $this->db('berkas_digital_perawatan')->where('no_rawat', $_POST['no_rawat'])->toArray();
      echo $this->draw('berkasdigital.html', ['berkas_digital' => htmlspecialchars_array($berkas_digital)]);
      exit();
    }

    public function postSaveBerkasDigital()
    {

      if(MULTI_APP) {

        $curl = curl_init();
        $filePath = $_FILES['file']['tmp_name'];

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

        $image = $_FILES['file']['tmp_name'];
        $img = new \Systems\Lib\Image();
        $id = convertNorawat($_POST['no_rawat']);
        if ($img->load($image)) {
            $imgName = time().$cntr++;
            $imgPath = $dir.'/'.$id.'_'.$imgName.'.'.$img->getInfos('type');
            $lokasi_file = 'pages/upload/'.$id.'_'.$imgName.'.'.$img->getInfos('type');
            $img->save($imgPath);
            $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => $_POST['no_rawat'], 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
            if($query) {
              echo '<br><img src="'.WEBAPPS_URL.'/berkasrawat/'.$lokasi_file.'" width="150" />';
            }
        }
      }
      exit();

    }

    public function postProviderList()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('dokter')->like('nm_dokter', $key)->where('status', '1')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["kd_dokter"].': '.$row["nm_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        }
        echo $output;
      }

      exit();

    }

    public function postProviderList2()
    {

      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('petugas')->like('nama', $key)->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["nip"].': '.$row["nama"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        }
        echo $output;
      }

      exit();

    }

    public function postCekWaktu()
    {
      echo date('H:i:s');
      exit();
    }

    public function postMaxid()
    {
      if(isset($_POST['tgl_registrasi'])) {
        $tgl_registrasi = $_POST['tgl_registrasi'];
      } else {
        $tgl_registrasi = date('Y-m-d');
      }
      $urut = $this->db('reg_periksa')
          ->where('tgl_registrasi', $tgl_registrasi)
          ->nextRightNumber('no_rawat', 6);

      $next_no_rawat =
          date('Y/m/d', strtotime($tgl_registrasi)) .
          '/' .
          sprintf('%06d', $urut);

      echo $next_no_rawat;

      exit();
    }

    public function postMaxAntrian()
    {
      if(isset($_POST['tgl_registrasi'])) {
        $tgl_registrasi = $_POST['tgl_registrasi'];
      } else {
        $tgl_registrasi = date('Y-m-d');
      }

      $urut = $this->db('reg_periksa')
          ->where('kd_poli', $this->oral_diagnostic)
          ->where('tgl_registrasi', $tgl_registrasi)
          ->nextRightNumber('no_reg', 3);

      echo sprintf('%03d', $urut);
      exit();
    }

    public function convertNorawat($text)
    {
        setlocale(LC_ALL, 'en_EN');
        $text = str_replace('/', '', trim($text));
        return $text;
    }

    public function getSepDetail($no_sep){
      $sep = $this->db('bridging_sep')->where('no_sep', $no_sep)->oneArray();
      $this->tpl->set('sep', $this->tpl->noParse_array(htmlspecialchars_array($sep)));

      $potensi_prb = $this->db('bpjs_prb')->where('no_sep', $no_sep)->oneArray();
      $data_sep['potensi_prb'] = $potensi_prb['prb'];
      echo $this->draw('sep.detail.html', ['data_sep' => htmlspecialchars_array($data_sep)]);
      exit();
    }

    public function postSaveICD10()
    {
      $_POST['status_penyakit'] = 'Baru';
      unset($_POST['nama']);
      $this->db('diagnosa_pasien')->save($_POST);
      exit();
    }  

    public function postHapusICD10()
    {
      $this->db('diagnosa_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
      exit();
    }
  
    public function postICD10()
    {
  
      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('penyakit')->like('kd_penyakit', $key)->orLike('nm_penyakit', $key)->asc('kd_penyakit')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["kd_penyakit"].': '.$row["nm_penyakit"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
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

    public function postHapusICD9()
    {
      $this->db('prosedur_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
      exit();
    }

    public function postICD9()
    {
  
      if(isset($_POST["query"])){
        $output = '';
        $key = "%".$_POST["query"]."%";
        $rows = $this->db('icd9')->like('kode', $key)->orLike('deskripsi_panjang', $key)->asc('kode')->limit(10)->toArray();
        $output = '';
        if(count($rows)){
          foreach ($rows as $row) {
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["kode"].': '.$row["deskripsi_panjang"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
          }
        } else {
          $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
        }
        echo $output;
      }
  
      exit();
  
    }

    public function getDisplayICD()
    {
      $no_rawat = $_GET['no_rawat'];
      $prosedurs = $this->db('prosedur_pasien')
        ->where('no_rawat', $no_rawat)
        ->asc('prioritas')
        ->toArray();
      $prosedur = [];
      foreach ($prosedurs as $row_prosedur) {
        $icd9 = $this->db('icd9')->where('kode', $row_prosedur['kode'])->oneArray();
        $row_prosedur['nama'] = $icd9['deskripsi_panjang'];
        $prosedur[] = $row_prosedur;
      }
  
      $diagnosas = $this->db('diagnosa_pasien')
        ->where('no_rawat', $no_rawat)
        ->asc('prioritas')
        ->toArray();
      $diagnosa = [];
      foreach ($diagnosas as $row_diagnosa) {
        $icd10 = $this->db('penyakit')->where('kd_penyakit', $row_diagnosa['kd_penyakit'])->oneArray();
        $row_diagnosa['nama'] = $icd10['nm_penyakit'];
        $diagnosa[] = $row_diagnosa;
      }
  
      echo $this->draw('display.icd.html', ['diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur)]);
      exit();
    }

    public function getSuratRujukan($no_rawat)
    {
        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
        $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
        $pasien = $this->db('pasien')
          ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
          ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
          ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
          ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->oneArray();
        $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
        $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
        $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
        $this->tpl->set('nm_dokter', $nm_dokter);
        $this->tpl->set('sip_dokter', $sip_dokter);
        $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
        $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
        $this->tpl->set('surat', $this->db('mlite_surat_rujukan')->where('no_rawat', revertNoRawat($no_rawat))->desc('id')->oneArray());
        $esignature = [];
        try {
            $esignature = $this->db('mlite_esignatures')
              ->where('ref_type', 'surat.rujukan')
              ->where('ref_id', $no_rawat)
              ->desc('id')
              ->oneArray();
        } catch (\Throwable $e) {
            $esignature = [];
        }
        $this->tpl->set('esignature', htmlspecialchars_array($esignature));
        echo $this->tpl->draw(MODULES.'/oral_diagnostic/view/admin/surat.rujukan.html', true);
        exit();
    }

    public function getSuratSehat($no_rawat)
    {
        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
        $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
        $pasien = $this->db('pasien')
          ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
          ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
          ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
          ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->oneArray();
        $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
        $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
        $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
        $this->tpl->set('nm_dokter', $nm_dokter);
        $this->tpl->set('sip_dokter', $sip_dokter);
        $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
        $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
        $this->tpl->set('surat', $this->db('mlite_surat_sehat')->where('no_rawat', revertNoRawat($no_rawat))->desc('id')->oneArray());
        $esignature = [];
        try {
            $esignature = $this->db('mlite_esignatures')
              ->where('ref_type', 'surat.sehat')
              ->where('ref_id', $no_rawat)
              ->desc('id')
              ->oneArray();
        } catch (\Throwable $e) {
            $esignature = [];
        }
        $this->tpl->set('esignature', htmlspecialchars_array($esignature));
        echo $this->tpl->draw(MODULES.'/oral_diagnostic/view/admin/surat.sehat.html', true);
        exit();
    }

    public function getSuratSakit($no_rawat)
    {
        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', revertNoRawat($no_rawat));
        $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
        $pasien = $this->db('pasien')
          ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
          ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
          ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
          ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->oneArray();
        $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
        $sip_dokter = $this->core->getDokterInfo('no_ijn_praktek', $kd_dokter);
        $this->tpl->set('pasien', $this->tpl->noParse_array(htmlspecialchars_array($pasien)));
        $this->tpl->set('nm_dokter', $nm_dokter);
        $this->tpl->set('sip_dokter', $sip_dokter);
        $this->tpl->set('no_rawat', revertNoRawat($no_rawat));
        $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($this->settings('settings'))));
        $this->tpl->set('surat', $this->db('mlite_surat_sakit')->where('no_rawat', revertNoRawat($no_rawat))->desc('id')->oneArray());
        $esignature = [];
        try {
            $esignature = $this->db('mlite_esignatures')
              ->where('ref_type', 'surat.sakit')
              ->where('ref_id', $no_rawat)
              ->desc('id')
              ->oneArray();
        } catch (\Throwable $e) {
            $esignature = [];
        }
        $this->tpl->set('esignature', htmlspecialchars_array($esignature));
        echo $this->tpl->draw(MODULES.'/oral_diagnostic/view/admin/surat.sakit.html', true);
        exit();
    }

    public function postSimpanSuratSakit()
    {
      $query = $this->db('mlite_surat_sakit')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => $_POST['no_rawat'], 
        'no_rkm_medis' => $_POST['no_rkm_medis'], 
        'nm_pasien' => $_POST['nm_pasien'], 
        'tgl_lahir' => $_POST['tgl_lahir'], 
        'umur' => $_POST['umur'], 
        'jk' => $_POST['jk'], 
        'alamat' => $_POST['alamat'], 
        'keadaan' => $_POST['keadaan'], 
        'diagnosa' => $_POST['diagnosa'], 
        'lama_angka' => $_POST['lama_angka'], 
        'lama_huruf' => $_POST['lama_huruf'], 
        'tanggal_mulai' => $_POST['tanggal_mulai'], 
        'tanggal_selesai' => $_POST['tanggal_selesai'], 
        'dokter' => $_POST['dokter'], 
        'petugas' => $_POST['petugas']
      ]);

      if($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratSehat()
    {
      $query = $this->db('mlite_surat_sehat')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => $_POST['no_rawat'], 
        'no_rkm_medis' => $_POST['no_rkm_medis'], 
        'nm_pasien' => $_POST['nm_pasien'], 
        'tgl_lahir' => $_POST['tgl_lahir'], 
        'umur' => $_POST['umur'], 
        'jk' => $_POST['jk'], 
        'alamat' => $_POST['alamat'], 
        'tanggal' => $_POST['tanggal'], 
        'berat_badan' => $_POST['berat_badan'], 
        'tinggi_badan' => $_POST['tinggi_badan'], 
        'tensi' => $_POST['tensi'], 
        'gol_darah' => $_POST['gol_darah'], 
        'riwayat_penyakit' => $_POST['riwayat_penyakit'], 
        'keperluan' => $_POST['keperluan'], 
        'dokter' => $_POST['dokter'], 
        'petugas' => $_POST['petugas']
      ]);

      if($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratRujukan()
    {
      $query = $this->db('mlite_surat_rujukan')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => $_POST['no_rawat'], 
        'no_rkm_medis' => $_POST['no_rkm_medis'], 
        'nm_pasien' => $_POST['nm_pasien'], 
        'tgl_lahir' => $_POST['tgl_lahir'], 
        'umur' => $_POST['umur'], 
        'jk' => $_POST['jk'], 
        'alamat' => $_POST['alamat'], 
        'kepada' => $_POST['kepada'], 
        'di' => $_POST['di'], 
        'anamnesa' => $_POST['anamnesa'], 
        'pemeriksaan_fisik' => $_POST['pemeriksaan_fisik'], 
        'pemeriksaan_penunjang' => $_POST['pemeriksaan_penunjang'], 
        'diagnosa' => $_POST['diagnosa'], 
        'terapi' => $_POST['terapi'], 
        'alasan_dirujuk' => $_POST['alasan_dirujuk'], 
        'dokter' => $_POST['dokter'], 
        'petugas' => $_POST['petugas']
      ]);

      if($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postCetak()
    {
        $this->db()->pdo()->exec("DELETE FROM `mlite_temporary`");

        $tgl_awal  = $_POST['tgl_awal'];
        $tgl_akhir = $_POST['tgl_akhir'];

        $this->db()->pdo()->exec("
            INSERT INTO `mlite_temporary` (
                `temp1`,`temp2`,`temp3`,`temp4`,`temp5`,`temp6`,`temp7`,
                `temp8`,`temp9`,`temp10`,`temp11`,`temp12`,`temp13`,
                `temp14`,`temp15`,`temp16`,`temp17`,`temp18`,`temp19`
            )
            SELECT *
            FROM `mlite_pendaftaran_oral_diagnostic`
            WHERE `kd_poli` = '{$this->oral_diagnostic}'
            AND `tgl_registrasi` BETWEEN '$tgl_awal' AND '$tgl_akhir'
        ");

        $cetak = $this->db('mlite_temporary')->toArray();

        echo $this->draw('cetak.oral_diagnostic.html', [
            'cetak' => htmlspecialchars_array($cetak),
            'tgl_awal' => htmlspecialchars($tgl_awal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'tgl_akhir' => htmlspecialchars($tgl_akhir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        ]);

        exit;
    }

    public function getCetakPdf()
    {
        $cetak = $this->db('mlite_temporary')->toArray();

        /* ===============================
        * INJECT DATA KE TEMPLATE
        * =============================== */
        $this->tpl->set('cetak', $cetak);

        /* ===============================
        * RENDER HTML SEKALI
        * =============================== */
        $html = $this->draw('cetak.oral_diagnostic.html');

        /* ===============================
        * GENERATE PDF
        * =============================== */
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


  public function getOdontogram($no_rkm_medis)
  {
    $no_rawat = isset($_GET['no_rawat']) ? $_GET['no_rawat'] : '';
    if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
      $no_rawat = revertNorawat($no_rawat);
    }
    $peta_mukosa_gambar = '';
    if (!empty($no_rawat)) {
      $peta_mukosa = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
      if ($peta_mukosa && !empty($peta_mukosa['gambar'])) {
        $peta_mukosa_gambar = $peta_mukosa['gambar'];
      }
    }
    if (empty($peta_mukosa_gambar)) {
      $peta_mukosa_terakhir = $this->db('mlite_peta_mukosa_rongga_mulut')
        ->join('reg_periksa', 'reg_periksa.no_rawat=mlite_peta_mukosa_rongga_mulut.no_rawat')
        ->where('reg_periksa.no_rkm_medis', $no_rkm_medis)
        ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '')
        ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '{}')
        ->desc('mlite_peta_mukosa_rongga_mulut.tanggal')
        ->oneArray();
      if ($peta_mukosa_terakhir && !empty($peta_mukosa_terakhir['gambar'])) {
        $peta_mukosa_gambar = $peta_mukosa_terakhir['gambar'];
      }
    }
    echo $this->draw('odontogram.html', [
      'no_rkm_medis' => $no_rkm_medis,
      'no_rawat' => $no_rawat,
      'odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->asc('tgl_input')->toArray()),
      'ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray()),
      'peta_mukosa_gambar' => $peta_mukosa_gambar
    ]);
    exit();
  }

  public function getOdontogramTampil($no_rkm_medis)
  {
    echo $this->draw('odontogram.tampil.html', ['odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
    exit();
  }

  public function postOdontogramSave()
  {
    $_POST['id_user'] = $this->core->getUserInfo('id');
    $_POST['tgl_input'] = date('Y-m-d');
    $query = $this->db('mlite_odontogram')->save($_POST);
    exit();
  }

  public function postOdontogramUpdateCatatan()
  {
    $data = ['catatan' => isset($_POST['catatan']) ? $_POST['catatan'] : ''];
    if (!empty($_POST['kondisi_baru'])) {
      $data['kondisi'] = $_POST['kondisi_baru'];
    }
    $query = $this->db('mlite_odontogram')
      ->where('no_rkm_medis', $_POST['no_rkm_medis'])
      ->where('pemeriksaan', $_POST['pemeriksaan'])
      ->where('kondisi', $_POST['kondisi'])
      ->where('tgl_input', $_POST['tgl_input'])
      ->save($data);
    exit();
  }

  public function postOdontogramDelete()
  {
    $query = $this->db('mlite_odontogram')->where('no_rkm_medis', $_POST['no_rkm_medis']);

    if (!empty($_POST['id'])) {
      $query = $query->where('id', $_POST['id']);
    } else {
      $_POST['id_user'] = $this->core->getUserInfo('id');
      if (!empty($_POST['pemeriksaan'])) {
        $query = $query->where('pemeriksaan', $_POST['pemeriksaan']);
      }
      if (!empty($_POST['kondisi'])) {
        $query = $query->where('kondisi', $_POST['kondisi']);
      }
      if (!empty($_POST['catatan'])) {
        $query = $query->where('catatan', $_POST['catatan']);
      }
      if (!empty($_POST['tgl_input'])) {
        $query = $query->where('tgl_input', $_POST['tgl_input']);
      }
      $query = $query->where('id_user', $_POST['id_user']);
    }

    $query->delete();
    exit();
  }

    public function getLokalis()
    {
      echo $this->draw('lokalis.html');
      exit();
    }

    public function getPersetujuanUmum($no_rkm_medis)
    {
      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
      $pasien = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      echo $this->draw('persetujuan.umum.html', ['pasien' => htmlspecialchars_array($pasien)]);
      echo \Systems\Lib\Event::render('oral_diagnostic.persetujuan_umum_link', [$no_rkm_medis]);
      exit();
    }
    
    public function getAssessment($no_rawat)
    {
        $no_rawat_reverted = revertNoRawat($no_rawat);
        
        // Cek apakah data assessment sudah ada
        $existing_assessment = $this->db('penilaian_awal_keperawatan_ralan')
            ->where('no_rawat', $no_rawat_reverted)
            ->oneArray();
        
        $penilaian_awal_keperawatan_ralan = null;
        
        if($existing_assessment) {
            // Jika data assessment sudah ada, ambil dengan join petugas
            $penilaian_awal_keperawatan_ralan = $this->db('penilaian_awal_keperawatan_ralan')
                ->where('no_rawat', $no_rawat_reverted)
                ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')
                ->oneArray();
        } else {
            // Jika belum ada, ambil data dari pemeriksaan_ralan sebagai fallback
            $pemeriksaan_data = $this->db('pemeriksaan_ralan')
                ->where('no_rawat', $no_rawat_reverted)
                ->desc('tgl_perawatan')
                ->desc('jam_rawat')
                ->oneArray();
            
            if($pemeriksaan_data) {
                // Map data dari pemeriksaan_ralan ke format penilaian_awal_keperawatan_ralan
                $penilaian_awal_keperawatan_ralan = [
                    'no_rawat' => $pemeriksaan_data['no_rawat'],
                    'tanggal' => $pemeriksaan_data['tgl_perawatan'] . 'T' . substr($pemeriksaan_data['jam_rawat'], 0, 5),
                    'informasi' => 'Autoanamnesis', // default
                    'td' => $pemeriksaan_data['tensi'] ?? '',
                    'nadi' => $pemeriksaan_data['nadi'] ?? '',
                    'rr' => $pemeriksaan_data['respirasi'] ?? '',
                    'suhu' => $pemeriksaan_data['suhu_tubuh'] ?? '',
                    'gcs' => $pemeriksaan_data['gcs'] ?? '',
                    'bb' => $pemeriksaan_data['berat'] ?? '',
                    'tb' => $pemeriksaan_data['tinggi'] ?? '',
                    'bmi' => '', // akan dihitung otomatis jika bb dan tb ada
                    'keluhan_utama' => $pemeriksaan_data['keluhan'] ?? '',
                    'rpd' => '',
                    'rpk' => '',
                    'rpo' => '',
                    'alergi' => $pemeriksaan_data['alergi'] ?? '',
                    'alat_bantu' => 'Tidak',
                    'ket_bantu' => '',
                    'prothesa' => 'Tidak',
                    'ket_pro' => '',
                    'adl' => 'Mandiri',
                    'status_psiko' => 'Tenang',
                    'ket_psiko' => '',
                    'hub_keluarga' => 'Baik',
                    'tinggal_dengan' => 'Keluarga',
                    'ket_tinggal' => '',
                    'ekonomi' => 'Cukup',
                    'budaya' => 'Tidak Ada',
                    'ket_budaya' => '',
                    'edukasi' => 'Pasien',
                    'ket_edukasi' => '',
                    'berjalan_a' => 'Tidak',
                    'berjalan_b' => 'Tidak',
                    'berjalan_c' => 'Tidak',
                    'hasil' => 'Rendah',
                    'lapor' => 'Tidak',
                    'ket_lapor' => '',
                    'sg1' => 'Tidak',
                    'nilai1' => '0',
                    'sg2' => 'Tidak',
                    'nilai2' => '0',
                    'total_hasil' => 0,
                    'nyeri' => 'Tidak',
                    'provokes' => 'Aktivitas',
                    'ket_provokes' => '',
                    'quality' => 'Seperti Tertusuk',
                    'ket_quality' => '',
                    'lokasi' => '',
                    'menyebar' => 'Tidak',
                    'skala_nyeri' => '0',
                    'durasi' => '',
                    'nyeri_hilang' => 'Istirahat',
                    'ket_nyeri' => '',
                    'pada_dokter' => 'Tidak',
                    'ket_dokter' => '',
                    'rencana' => '',
                    'nip' => $this->core->getUserInfo('username') ?? ''
                ];
                
                // Hitung BMI jika bb dan tb tersedia
                if(!empty($penilaian_awal_keperawatan_ralan['bb']) && !empty($penilaian_awal_keperawatan_ralan['tb'])) {
                    $bb = floatval($penilaian_awal_keperawatan_ralan['bb']);
                    $tb = floatval($penilaian_awal_keperawatan_ralan['tb']) / 100; // convert cm to m
                    if($tb > 0) {
                        $bmi = $bb / ($tb * $tb);
                        $penilaian_awal_keperawatan_ralan['bmi'] = number_format($bmi, 2);
                    }
                }
            }
        }
        
        $data_assessment['penilaian_awal_keperawatan_ralan'] = $existing_assessment;
        
        echo $this->draw('assesment.html', [
            'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', $no_rawat_reverted)->oneArray()),
            'penilaian_awal_keperawatan_ralan' => htmlspecialchars_array($penilaian_awal_keperawatan_ralan),
            'pasien' => $this->db('pasien')->where('no_rawat', $no_rawat_reverted)->join('reg_periksa','pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray(),
            'petugas' => $existing_assessment ? $this->db('petugas')->where('no_rawat', $no_rawat_reverted)->join('penilaian_awal_keperawatan_ralan','petugas.nip=penilaian_awal_keperawatan_ralan.nip')->oneArray() : [],
            'data_assessment' => $data_assessment
        ]);
        exit();
    }

    public function postAssessmentsave()
    {
        // Trim semua input POST untuk menghilangkan whitespace
        foreach($_POST as $key => $value) {
            if(is_string($value)) {
                $_POST[$key] = trim($value);
            }
        }
        
        // Log untuk debugging
        error_log('POST data received: ' . print_r($_POST, true));
        
        // Debug khusus untuk field GCS
        error_log('GCS field debug - isset: ' . (isset($_POST['gcs']) ? 'true' : 'false') . ', value: "' . (isset($_POST['gcs']) ? $_POST['gcs'] : 'NOT_SET') . '"');
        
        // Validasi input required
        $required_fields = ['no_rawat', 'tanggal', 'informasi', 'rr', 'gcs', 'bmi', 'rpk', 'rpo', 'ket_pro', 'ket_psiko', 'ket_tinggal', 'ket_budaya', 'ket_edukasi', 'ket_lapor', 'ket_provokes', 'ket_quality', 'lokasi', 'durasi', 'ket_nyeri', 'ket_dokter', 'rencana', 'nip'];
        
        foreach($required_fields as $field) {
            $value = isset($_POST[$field]) ? $_POST[$field] : '';
            $trimmed_value = is_string($value) ? trim($value) : $value;
            
            // Log detail untuk setiap field
            error_log('Field validation - ' . $field . ': isset=' . (isset($_POST[$field]) ? 'true' : 'false') . ', original="' . $value . '", trimmed="' . $trimmed_value . '", empty=' . (empty($trimmed_value) ? 'true' : 'false'));
            
            if(empty($trimmed_value) || $trimmed_value === '') {
                error_log('Validation failed for field: ' . $field . ', value: "' . $value . '"');
                echo json_encode([
                    'status' => 'error', 
                    'message' => 'Field ' . htmlspecialchars($field, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' harus diisi',
                    'field' => htmlspecialchars($field, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'value' => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'trimmed_value' => htmlspecialchars($trimmed_value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'debug_info' => [
                        'isset' => isset($_POST[$field]),
                        'original_value' => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        'trimmed_value' => htmlspecialchars($trimmed_value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        'is_empty' => empty($trimmed_value)
                    ]
                ]);
                exit();
            }
        }

        // Cek apakah data sudah ada
        $existing = $this->db('penilaian_awal_keperawatan_ralan')
            ->where('no_rawat', $_POST['no_rawat'])
            ->oneArray();

        $data = [
            'no_rawat' => $_POST['no_rawat'],
            'tanggal' => $_POST['tanggal'],
            'informasi' => $_POST['informasi'],
            'td' => $_POST['td'] ?? '',
            'nadi' => $_POST['nadi'] ?? '',
            'rr' => $_POST['rr'],
            'suhu' => $_POST['suhu'] ?? '',
            'gcs' => $_POST['gcs'],
            'bb' => $_POST['bb'] ?? '',
            'tb' => $_POST['tb'] ?? '',
            'bmi' => $_POST['bmi'],
            'keluhan_utama' => $_POST['keluhan_utama'] ?? '',
            'rpd' => $_POST['rpd'] ?? '',
            'rpk' => $_POST['rpk'],
            'rpo' => $_POST['rpo'],
            'alergi' => $_POST['alergi'] ?? '',
            'alat_bantu' => $_POST['alat_bantu'],
            'ket_bantu' => $_POST['ket_bantu'] ?? '',
            'prothesa' => $_POST['prothesa'],
            'ket_pro' => $_POST['ket_pro'],
            'adl' => $_POST['adl'],
            'status_psiko' => $_POST['status_psiko'],
            'ket_psiko' => $_POST['ket_psiko'],
            'hub_keluarga' => $_POST['hub_keluarga'],
            'tinggal_dengan' => $_POST['tinggal_dengan'],
            'ket_tinggal' => $_POST['ket_tinggal'],
            'ekonomi' => $_POST['ekonomi'],
            'budaya' => $_POST['budaya'],
            'ket_budaya' => $_POST['ket_budaya'],
            'edukasi' => $_POST['edukasi'],
            'ket_edukasi' => $_POST['ket_edukasi'],
            'berjalan_a' => $_POST['berjalan_a'],
            'berjalan_b' => $_POST['berjalan_b'],
            'berjalan_c' => $_POST['berjalan_c'],
            'hasil' => $_POST['hasil'],
            'lapor' => $_POST['lapor'],
            'ket_lapor' => $_POST['ket_lapor'],
            'sg1' => $_POST['sg1'],
            'nilai1' => $_POST['nilai1'],
            'sg2' => $_POST['sg2'],
            'nilai2' => $_POST['nilai2'],
            'total_hasil' => (int)$_POST['total_hasil'],
            'nyeri' => $_POST['nyeri'],
            'provokes' => $_POST['provokes'],
            'ket_provokes' => $_POST['ket_provokes'],
            'quality' => $_POST['quality'],
            'ket_quality' => $_POST['ket_quality'],
            'lokasi' => $_POST['lokasi'],
            'menyebar' => $_POST['menyebar'],
            'skala_nyeri' => $_POST['skala_nyeri'],
            'durasi' => $_POST['durasi'],
            'nyeri_hilang' => $_POST['nyeri_hilang'],
            'ket_nyeri' => $_POST['ket_nyeri'],
            'pada_dokter' => $_POST['pada_dokter'],
            'ket_dokter' => $_POST['ket_dokter'],
            'rencana' => $_POST['rencana'],
            'nip' => $_POST['nip']
        ];

        try {
            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('penilaian_awal_keperawatan_ralan')
                    ->where('no_rawat', $_POST['no_rawat'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('penilaian_awal_keperawatan_ralan')->save($data);
            }

            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data assessment']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function getAssessmenttampil($no_rawat)
    {
        $no_rawat = revertNorawat($no_rawat);
        $penilaian_awal_keperawatan_ralan = $this->db('penilaian_awal_keperawatan_ralan')
            ->join('petugas', 'petugas.nip=penilaian_awal_keperawatan_ralan.nip')
            ->where('no_rawat', $no_rawat)
            ->oneArray();
        
        if($penilaian_awal_keperawatan_ralan) {
            $penilaian_awal_keperawatan_ralan['nm_petugas'] = $penilaian_awal_keperawatan_ralan['nama'];
        }
        
        echo $this->draw('assesment.tampil.html', ['penilaian_awal_keperawatan_ralan' => htmlspecialchars_array($penilaian_awal_keperawatan_ralan)]);
        exit();
    }

    public function postAssessmentdelete()
    {
        try {
            $query = $this->db('penilaian_awal_keperawatan_ralan')
                ->where('no_rawat', $_POST['no_rawat'])
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data assessment berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data assessment']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        $cek_pegawai = $this->db('pegawai')->where('nik', $this->core->getUserInfo('username', $_SESSION['mlite_user']))->oneArray();
        $cek_role = '';
        if($cek_pegawai) {
          $cek_role = $this->core->getPegawaiInfo('nik', $this->core->getUserInfo('username', $_SESSION['mlite_user']));
        }
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        echo $this->draw(MODULES.'/oral_diagnostic/js/admin/oral_diagnostic.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));
        $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
        $this->core->addCSS(url('assets/css/soap_revision.css'));
        $this->core->addJS(url('assets/jscripts/soap_revision.js'));
        $this->core->addJS(url([ADMIN, 'oral_diagnostic', 'javascript']), 'footer');
    }

}
