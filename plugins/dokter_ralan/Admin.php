<?php
namespace Plugins\Dokter_Ralan;

use Systems\AdminModule;
use LZCompressor\LZString;
use Systems\Lib\BpjsService;

class Admin extends AdminModule
{
    private const ALLOWED_STATUS_PENYAKIT = ['Baru', 'Lama'];

    private $_uploads = WEBAPPS_PATH.'/berkasrawat/pages/upload';
    protected array $assign = [];
    private $consid = '';
    private $secretkey = '';
    private $api_url = '';
    private $user_key = '';
    
    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Dokter Ralan'   => 'data',
            'Pengaturan' => 'settings'
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Dokter Ralan', 'url' => url([ADMIN, 'dokter_ralan', 'data']), 'icon' => 'wheelchair', 'desc' => 'Data pasien rawat jalan'],
        ['name' => 'Pengaturan', 'url' => url([ADMIN, 'dokter_ralan', 'settings']), 'icon' => 'wrench', 'desc' => 'Pengaturan dokter rawat jalan'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyIndex()
    {
        redirect(url([ADMIN, 'dokter_ralan', 'data']));
    }

    public function anyData()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if(isset($_POST['periode_rawat_jalan'])) {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if(isset($_POST['periode_rawat_jalan_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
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
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $page, $q);

        // Tautan dari modul lain dapat membawa ?no_rawat=... agar pasien langsung dibuka.
        $this->assign['auto_no_rawat'] = '';
        $this->assign['auto_no_rkm_medis'] = '';
        $this->assign['auto_nm_pasien'] = '';
        $this->assign['auto_umur'] = '';
        $this->assign['auto_tgl_registrasi'] = '';
        if (isset($_GET['no_rawat']) && $_GET['no_rawat'] !== '') {
            $autoReg = $this->db('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                ->where('reg_periksa.no_rawat', $_GET['no_rawat'])
                ->where('reg_periksa.status_lanjut', 'Ralan')
                ->oneArray();
            if (!empty($autoReg)) {
                $this->assign['auto_no_rawat'] = $autoReg['no_rawat'];
                $this->assign['auto_no_rkm_medis'] = $autoReg['no_rkm_medis'];
                $this->assign['auto_nm_pasien'] = $autoReg['nm_pasien'];
                $this->assign['auto_umur'] = trim($autoReg['umurdaftar'] . ' ' . $autoReg['sttsumur']);
                $this->assign['auto_tgl_registrasi'] = $autoReg['tgl_registrasi'];
            }
        }

        return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'responsivevoice' => $responsivevoice, 'admin_mode' => $this->settings->get('settings.admin_mode')]);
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
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
        $page = isset($_POST['page']) ? (int) $_POST['page'] : (isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $q = isset($_POST['q']) ? (string) $_POST['q'] : (isset($_GET['q']) ? (string) $_GET['q'] : '');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $page, $q);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'responsivevoice' => $responsivevoice, 'admin_mode' => $this->settings->get('settings.admin_mode')]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $page=1, $q='')
    {
        ini_set('memory_limit', '512M');
        if($this->settings->get('settings.responsivevoice') == 'true') {
          $this->core->addJS(url('assets/jscripts/responsivevoice.js'));
        }
        $this->_addHeaderFiles();
        $username = $this->core->getUserInfo('username', null, true);
        $this->assign = [];
        $this->assign['poliklinik']     = $this->db('poliklinik')->where('status', '1')->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';
        $this->assign['no_reg']     = '';
        $this->assign['tgl_registrasi']= date('Y-m-d');
        $this->assign['jam_reg']= date('H:i:s');

        $poliklinik = str_replace(",","','", $this->core->getUserInfo('cap', null, true));
        $igd = $this->settings('settings', 'igd');
        $params = [];
        $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*, 
            pasien.tgl_lahir as umur_kunjungan
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.kd_poli != ?
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";
        $params[] = $igd;
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

        if ($this->core->getUserInfo('role') != 'admin') {
          if($this->settings->get('settings.dokter_ralan_per_dokter') == 'true') {
            $sql .= " AND reg_periksa.kd_dokter = ?";
            $params[] = $username;
          } else {
            $sql .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
          }
        }
        if($status_periksa == 'belum') {
          $sql .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }

        // Pencarian dikerjakan di SQL agar mencakup seluruh halaman, bukan
        // hanya baris yang sedang tampil.
        $q = trim((string) $q);
        if (mb_strlen($q) > 50) {
          $q = mb_substr($q, 0, 50);
        }
        if ($q !== '') {
          $sql .= " AND (pasien.nm_pasien LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR reg_periksa.no_rawat LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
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
          . " ORDER BY reg_periksa.tgl_registrasi DESC, reg_periksa.jam_reg DESC, reg_periksa.no_rawat DESC"
          . ' LIMIT ' . $perpage . ' OFFSET ' . $offset);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $this->assign['total_rows'] = $totalRows;
        $this->assign['page'] = $page;
        $this->assign['perpage'] = $perpage;
        $this->assign['total_pages'] = $totalPages;
        $this->assign['q'] = $q;
        $this->assign['status_periksa'] = $status_periksa;

        $pageBase = url([ADMIN, 'dokter_ralan', 'data']);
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

        // Potensi PRB seluruh baris halaman ini diambil sekaligus agar tidak ada
        // query di dalam loop daftar.
        $noRawatList = array_column($rows, 'no_rawat');
        $prbMap = [];
        if (!empty($noRawatList)) {
          foreach ($this->db('bpjs_prb')
            ->join('bridging_sep', 'bridging_sep.no_sep', 'bpjs_prb.no_sep')
            ->where('bridging_sep.no_rawat', 'IN', $noRawatList)
            ->toArray() as $prb) {
            if (!isset($prbMap[$prb['no_rawat']])) {
              $prbMap[$prb['no_rawat']] = $prb;
            }
          }
        }

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $row['potensi_prb'] = '';
          $bpjs_prb = isset($prbMap[$row['no_rawat']]) ? $prbMap[$row['no_rawat']] : [];
          if(!empty($bpjs_prb)) {
            $row['potensi_prb'] = $bpjs_prb['prb'];
          }
          $row['umur_kunjungan'] = hitungUmur($row['umur_kunjungan']);
          $this->assign['list'][] = $row;
        }

        // Query untuk rujukan internal
        $params_rujukan = [];
        $sql_rujukan_internal = "SELECT 
            reg_periksa.no_rkm_medis,
            pasien.nm_pasien,
            reg_periksa.no_rawat,
            p1.nm_poli as poli_asal,
            p2.nm_poli as poli_tujuan,
            d1.nm_dokter as dokter_perujuk,
            d2.nm_dokter as dokter_tujuan,
            reg_periksa.tgl_registrasi as tgl_rujukan,
            mlite_rujukan_internal_poli.kd_poli as kd_poli_tujuan,
            mlite_rujukan_internal_poli.kd_dokter as kd_dokter_tujuan,
            mlite_rujukan_internal_poli.isi_rujukan as keterangan,
            mlite_rujukan_internal_poli.jawab_rujukan as keterangan_jawab
          FROM mlite_rujukan_internal_poli
          INNER JOIN reg_periksa ON mlite_rujukan_internal_poli.no_rawat = reg_periksa.no_rawat
          INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          INNER JOIN poliklinik p1 ON reg_periksa.kd_poli = p1.kd_poli
          INNER JOIN poliklinik p2 ON mlite_rujukan_internal_poli.kd_poli = p2.kd_poli
          INNER JOIN dokter d1 ON reg_periksa.kd_dokter = d1.kd_dokter
          INNER JOIN dokter d2 ON mlite_rujukan_internal_poli.kd_dokter = d2.kd_dokter
          INNER JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj
          WHERE reg_periksa.kd_poli != ?
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";
        $params_rujukan[] = $igd;
        $params_rujukan[] = $tgl_kunjungan;
        $params_rujukan[] = $tgl_kunjungan_akhir;

        if ($this->core->getUserInfo('role') != 'admin') {
          if($this->settings->get('settings.dokter_ralan_per_dokter') == 'true') {
            $sql_rujukan_internal .= " AND reg_periksa.kd_dokter = ?";
            $params_rujukan[] = $username;
          } else {
            $sql_rujukan_internal .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
          }
        }
        if($status_periksa == 'belum') {
          $sql_rujukan_internal .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql_rujukan_internal .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql_rujukan_internal .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }

        // Kata kunci dari kotak pencarian juga menyaring daftar rujukan internal
        // agar pencarian mencakup seluruh baris, bukan hanya yang sedang tampil.
        if ($q !== '') {
          $sql_rujukan_internal .= " AND (pasien.nm_pasien LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR reg_periksa.no_rawat LIKE ? OR p1.nm_poli LIKE ? OR p2.nm_poli LIKE ? OR d1.nm_dokter LIKE ? OR d2.nm_dokter LIKE ?)";
          for ($i = 0; $i < 7; $i++) {
            $params_rujukan[] = '%' . $q . '%';
          }
        }

        $stmt = $this->db()->pdo()->prepare($sql_rujukan_internal);
        $stmt->execute($params_rujukan);
        $rows_rujukan = $stmt->fetchAll();

        $this->assign['list_rujukan_internal'] = [];
        foreach ($rows_rujukan as $row) {
          $this->assign['list_rujukan_internal'][] = $row;
        }

    }

    public function postSaveDetail()
    {
      $kapasitas_kosong = [];
      if($_POST['kat'] == 'tindakan') {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        $this->db('rawat_jl_dr')->save([
          'no_rawat' => $_POST['no_rawat'],
          'kd_jenis_prw' => $_POST['kd_jenis_prw'],
          'kd_dokter' => $this->core->getUserInfo('username', null, true),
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
                    'kd_dokter' => $this->core->getUserInfo('username', null, true),
                    'tgl_peresepan' => $_POST['tgl_perawatan'],
                    'jam_peresepan' => $_POST['jam_rawat'],
                    'status' => 'ralan',
                    'tgl_penyerahan' => '0000-00-00',
                    'jam_penyerahan' => '00:00:00'
                  ]);

                if ($this->db('resep_obat')->where('no_resep', $no_resep)->where('kd_dokter', $this->core->getUserInfo('username', null, true))->oneArray()) {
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

      if($_POST['kat'] == 'racikan') {
        $maxRetries = 5;
        $retryCount = 0;
        $success = false;

        while ($retryCount < $maxRetries && !$success) {
          $this->db()->pdo()->beginTransaction();
          try {
            $no_resep = $this->core->setNoResep($_POST['tgl_perawatan']);
            $cek_resep = $this->db('resep_obat')->join('resep_dokter_racikan', 'resep_obat.no_resep = resep_dokter_racikan.no_resep')->where('no_rawat', $_POST['no_rawat'])->where('tgl_peresepan', $_POST['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();

            if(empty($cek_resep)) {

              $resep_obat = $this->db('resep_obat')
                ->save([
                  'no_resep' => $no_resep,
                  'tgl_perawatan' => '0000-00-00',
                  'jam' => '00:00:00',
                  'no_rawat' => $_POST['no_rawat'],
                  'kd_dokter' => $this->core->getUserInfo('username', null, true),
                  'tgl_peresepan' => $_POST['tgl_perawatan'],
                  'jam_peresepan' => $_POST['jam_rawat'],
                  'status' => 'ralan',
                  'tgl_penyerahan' => '0000-00-00',
                  'jam_penyerahan' => '00:00:00'
                ]);

              if ($this->db('resep_obat')->where('no_resep', $no_resep)->where('kd_dokter', $this->core->getUserInfo('username', null, true))->oneArray()) {
                $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
                $no_racik = $no_racik+1;
                $this->db('resep_dokter_racikan')
                  ->save([
                    'no_resep' => $no_resep,
                    'no_racik' => $no_racik,
                    'nama_racik' => $_POST['nama_racik'],
                    'kd_racik' => $_POST['kd_jenis_prw'],
                    'jml_dr' => $_POST['jml'],
                    'aturan_pakai' => $_POST['aturan_pakai'],
                    'keterangan' => $_POST['keterangan']
                  ]);
                $post_kode_brng = json_decode($_POST['kode_brng'], true);
                $post_kandungan = json_decode($_POST['kandungan'], true);
                $post_kode_brng = is_array($post_kode_brng) ? $post_kode_brng : [];
                $post_kandungan = is_array($post_kandungan) ? $post_kandungan : [];
                $kode_brng_count = count($post_kode_brng);
                for ($i = 0; $i < $kode_brng_count; $i++) {
                  $kode_brng = isset($post_kode_brng[$i]['value']) ? $post_kode_brng[$i]['value'] : '';
                  if ($kode_brng === '') {
                    continue;
                  }
                  $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng)->oneArray();
                  $kandungan = isset($post_kandungan[$i]['value']) && $post_kandungan[$i]['value'] !== '' ? (float) $post_kandungan[$i]['value'] : 0;
                  // Master obat dengan kapasitas 0/kosong membuat pembagian gagal
                  // (DivisionByZeroError pada PHP 8) sehingga resep racikan tidak
                  // tersimpan. Anggap isi kemasan 1 bila datanya tidak valid.
                  $isi_kemasan = isset($kapasitas['kapasitas']) ? (float) $kapasitas['kapasitas'] : 0;
                  if ($isi_kemasan <= 0) {
                    $isi_kemasan = 1;
                    $kapasitas_kosong[$kode_brng] = isset($kapasitas['nama_brng']) ? $kapasitas['nama_brng'] : $kode_brng;
                  }
                  $jml = round(($_POST['jml'] * $kandungan) / $isi_kemasan, 1);
                  $this->db('resep_dokter_racikan_detail')
                    ->save([
                      'no_resep' => $no_resep,
                      'no_racik' => $no_racik,
                      'kode_brng' => $kode_brng,
                      'p1' => '1',
                      'p2' => '1',
                      'kandungan' => $kandungan,
                      'jml' => $jml
                    ]);
                }
              }

            } else {

              $no_resep = $cek_resep['no_resep'];

              $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
              $no_racik = $no_racik+1;
              $this->db('resep_dokter_racikan')
                ->save([
                  'no_resep' => $no_resep,
                  'no_racik' => $no_racik,
                  'nama_racik' => $_POST['nama_racik'],
                  'kd_racik' => $_POST['kd_jenis_prw'],
                  'jml_dr' => $_POST['jml'],
                  'aturan_pakai' => $_POST['aturan_pakai'],
                  'keterangan' => $_POST['keterangan']
                ]);
              $post_kode_brng = json_decode($_POST['kode_brng'], true);
              $post_kandungan = json_decode($_POST['kandungan'], true);
              $post_kode_brng = is_array($post_kode_brng) ? $post_kode_brng : [];
              $post_kandungan = is_array($post_kandungan) ? $post_kandungan : [];
              $kode_brng_count = count($post_kode_brng);
              for ($i = 0; $i < $kode_brng_count; $i++) {
                $kode_brng = isset($post_kode_brng[$i]['value']) ? $post_kode_brng[$i]['value'] : '';
                if ($kode_brng === '') {
                  continue;
                }
                $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng)->oneArray();
                $kandungan = isset($post_kandungan[$i]['value']) && $post_kandungan[$i]['value'] !== '' ? (float) $post_kandungan[$i]['value'] : 0;
                // Master obat dengan kapasitas 0/kosong membuat pembagian gagal
                // (DivisionByZeroError pada PHP 8) sehingga resep racikan tidak
                // tersimpan. Anggap isi kemasan 1 bila datanya tidak valid.
                $isi_kemasan = isset($kapasitas['kapasitas']) ? (float) $kapasitas['kapasitas'] : 0;
                if ($isi_kemasan <= 0) {
                  $isi_kemasan = 1;
                  $kapasitas_kosong[$kode_brng] = isset($kapasitas['nama_brng']) ? $kapasitas['nama_brng'] : $kode_brng;
                }
                $jml = round(($_POST['jml'] * $kandungan) / $isi_kemasan, 1);
                $this->db('resep_dokter_racikan_detail')
                  ->save([
                    'no_resep' => $no_resep,
                    'no_racik' => $no_racik,
                    'kode_brng' => $kode_brng,
                    'p1' => '1',
                    'p2' => '1',
                    'kandungan' => $kandungan,
                    'jml' => $jml
                  ]);
              }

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

      if (!empty($kapasitas_kosong)) {
        $daftar_obat = implode(', ', array_map('htmlspecialchars', $kapasitas_kosong));
        echo '<div class="alert alert-warning alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'
          . '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'
          . 'Resep tersimpan, tetapi kapasitas obat berikut masih 0/kosong: <strong>' . $daftar_obat . '</strong>. '
          . 'Jumlah racikan dihitung dengan asumsi isi kemasan 1. Lengkapi kapasitasnya di master Data Barang.'
          . '</div>';
      }

      if($_POST['kat'] == 'laboratorium') {
        $maxRetries = 5;
        $retryCount = 0;
        $success = false;

        while ($retryCount < $maxRetries && !$success) {
          $this->db()->pdo()->beginTransaction();
          try {
            $cek_lab = $this->db('permintaan_lab')->where('no_rawat', $_POST['no_rawat'])->where('tgl_permintaan', date('Y-m-d'))->where('tgl_sampel', '0000-00-00')->where('status', 'ralan')->oneArray();
            if(!$cek_lab) {
              $urut = $this->db('permintaan_lab')
                  ->where('tgl_permintaan', date('Y-m-d'))
                  ->nextRightNumber('noorder', 4);
              $noorder = 'PL' . date('Ymd') . sprintf('%04d', $urut);

              $permintaan_lab = $this->db('permintaan_lab')
                ->save([
                  'noorder' => $noorder,
                  'no_rawat' => $_POST['no_rawat'],
                  'tgl_permintaan' => $_POST['tgl_perawatan'],
                  'jam_permintaan' => $_POST['jam_rawat'],
                  'tgl_sampel' => '0000-00-00',
                  'jam_sampel' => '00:00:00',
                  'tgl_hasil' => '0000-00-00',
                  'jam_hasil' => '00:00:00',
                  'dokter_perujuk' => $this->core->getUserInfo('username', null, true),
                  'status' => 'ralan',
                  'informasi_tambahan' => $_POST['informasi_tambahan'],
                  'diagnosa_klinis' => $_POST['diagnosa_klinis']
                ]);
              $this->db('permintaan_pemeriksaan_lab')
                ->save([
                  'noorder' => $noorder,
                  'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                  'stts_bayar' => 'Belum'
                ]);
              $template_laboratorium = $this->db('template_laboratorium')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->toArray();
              $template_count = count($template_laboratorium);
              for ($i = 0; $i < $template_count; $i++) {
                $this->db('permintaan_detail_permintaan_lab')
                  ->save([
                    'noorder' => $noorder,
                    'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                    'id_template' => $template_laboratorium[$i]['id_template'],
                    'stts_bayar' => 'Belum'
                  ]);
              }
            } else {
              $noorder = $cek_lab['noorder'];
              $this->db('permintaan_pemeriksaan_lab')
                ->save([
                  'noorder' => $noorder,
                  'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                  'stts_bayar' => 'Belum'
                ]);
              $template_laboratorium = $this->db('template_laboratorium')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->toArray();
              $template_count = count($template_laboratorium);
              for ($i = 0; $i < $template_count; $i++) {
                $this->db('permintaan_detail_permintaan_lab')
                  ->save([
                    'noorder' => $noorder,
                    'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                    'id_template' => $template_laboratorium[$i]['id_template'],
                    'stts_bayar' => 'Belum'
                  ]);
              }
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

      if($_POST['kat'] == 'radiologi') {
        $maxRetries = 5;
        $retryCount = 0;
        $success = false;

        while ($retryCount < $maxRetries && !$success) {
          $this->db()->pdo()->beginTransaction();
          try {
            $cek_rad = $this->db('permintaan_radiologi')->where('no_rawat', $_POST['no_rawat'])->where('tgl_permintaan', date('Y-m-d'))->where('tgl_sampel', '<>', '0000-00-00')->where('status', 'ralan')->oneArray();
            if(!$cek_rad) {
              $urut = $this->db('permintaan_radiologi')
                  ->where('tgl_permintaan', date('Y-m-d'))
                  ->nextRightNumber('noorder', 4);
              $noorder = 'PR' . date('Ymd') . sprintf('%04d', $urut);

              $permintaan_rad = $this->db('permintaan_radiologi')
                ->save([
                  'noorder' => $noorder,
                  'no_rawat' => $_POST['no_rawat'],
                  'tgl_permintaan' => $_POST['tgl_perawatan'],
                  'jam_permintaan' => $_POST['jam_rawat'],
                  'tgl_sampel' => '0000-00-00',
                  'jam_sampel' => '00:00:00',
                  'tgl_hasil' => '0000-00-00',
                  'jam_hasil' => '00:00:00',
                  'dokter_perujuk' => $this->core->getUserInfo('username', null, true),
                  'status' => 'ralan',
                  'informasi_tambahan' => $_POST['informasi_tambahan'],
                  'diagnosa_klinis' => $_POST['diagnosa_klinis']
                ]);
              $this->db('permintaan_pemeriksaan_radiologi')
                ->save([
                  'noorder' => $noorder,
                  'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                  'stts_bayar' => 'Belum'
                ]);

            } else {
              $noorder = $cek_rad['noorder'];
              $this->db('permintaan_pemeriksaan_radiologi')
                ->save([
                  'noorder' => $noorder,
                  'kd_jenis_prw' => $_POST['kd_jenis_prw'],
                  'stts_bayar' => 'Belum'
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

    public function postHapusPermintaanLab()
    {
      $this->db('permintaan_lab')
      ->where('noorder', $_POST['noorder'])
      ->where('no_rawat', $_POST['no_rawat'])
      ->delete();
      exit();
    }

    public function postHapusPermintaanRad()
    {
      $this->db('permintaan_radiologi')
      ->where('noorder', $_POST['noorder'])
      ->where('no_rawat', $_POST['no_rawat'])
      ->delete();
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

    public function anyCopyResep()
    {
      $return = $this->db('resep_dokter')
        ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
        ->join('gudangbarang', 'gudangbarang.kode_brng=resep_dokter.kode_brng')
        ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->where('no_resep', $_POST['no_resep'])
        ->toArray();

      $racikan = $this->db('resep_dokter_racikan')
        ->where('no_resep', $_POST['no_resep'])
        ->toArray();

      foreach ($racikan as &$r) {
        $r['detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->join('gudangbarang', 'gudangbarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
          ->where('no_resep', $r['no_resep'])
          ->where('no_racik', $r['no_racik'])
          ->toArray();
      }

      echo $this->draw('copyresep.display.html', ['copy_resep' => htmlspecialchars_array($return), 'copy_resep_racikan' => htmlspecialchars_array($racikan), 'no_resep' => htmlspecialchars($_POST['no_resep'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
      exit();
    }

    public function postSaveCopyResep()
    {
      $_POST['kode_brng'] = json_decode($_POST['kode_brng'], true);
      $_POST['jml'] = json_decode($_POST['jml'], true);
      $_POST['aturan_pakai'] = json_decode($_POST['aturan_pakai'], true);

      $maxRetries = 5;
      $retryCount = 0;
      $success = false;

      while ($retryCount < $maxRetries && !$success) {
        $this->db()->pdo()->beginTransaction();
        try {
          $no_resep = $this->core->setNoResep($_POST['tgl_perawatan']);

          $resep_obat = $this->db('resep_obat')
            ->save([
              'no_resep' => $no_resep,
              'tgl_perawatan' => '0000-00-00',
              'jam' => '00:00:00',
              'no_rawat' => $_POST['no_rawat'],
              'kd_dokter' => $this->core->getUserInfo('username', null, true),
              'tgl_peresepan' => $_POST['tgl_perawatan'],
              'jam_peresepan' => $_POST['jam_rawat'],
              'status' => 'ralan',
              'tgl_penyerahan' => '0000-00-00',
              'jam_penyerahan' => '00:00:00'
            ]);

          if (!empty($_POST['kode_brng'])) {
              $kode_brng_count = count($_POST['kode_brng']);
              for ($i = 0; $i < $kode_brng_count; $i++) {
                  $this->db('resep_dokter')
                    ->save([
                      'no_resep' => $no_resep,
                      'kode_brng' => $_POST['kode_brng'][$i]['value'],
                      'jml' => $_POST['jml'][$i]['value'],
                      'aturan_pakai' => $_POST['aturan_pakai'][$i]['value']
                    ]);

              }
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

      if (isset($_POST['nama_racik'])) {
          $_POST['nama_racik'] = json_decode($_POST['nama_racik'], true);
          $_POST['kd_racik'] = json_decode($_POST['kd_racik'], true);
          $_POST['jml_dr'] = json_decode($_POST['jml_dr'], true);
          $_POST['aturan_pakai_racik'] = json_decode($_POST['aturan_pakai_racik'], true);
          $_POST['keterangan'] = json_decode($_POST['keterangan'], true);
          $_POST['no_racik'] = json_decode($_POST['no_racik'], true);

          $count_racik = count($_POST['nama_racik']);
          for ($i = 0; $i < $count_racik; $i++) {
              $no_racik = $_POST['no_racik'][$i]['value'];
              $nama_racik = $_POST['nama_racik'][$i]['value'];
              $kd_racik = $_POST['kd_racik'][$i]['value'];
              $jml_dr = $_POST['jml_dr'][$i]['value'];
              $aturan_pakai = $_POST['aturan_pakai_racik'][$i]['value'];
              $keterangan = $_POST['keterangan'][$i]['value'];

              $this->db('resep_dokter_racikan')
                ->save([
                  'no_resep' => $no_resep,
                  'no_racik' => $no_racik,
                  'nama_racik' => $nama_racik,
                  'kd_racik' => $kd_racik,
                  'jml_dr' => $jml_dr,
                  'aturan_pakai' => $aturan_pakai,
                  'keterangan' => $keterangan
                ]);
              
              $kode_brng_racikan = json_decode($_POST['kode_brng_racikan_'.$no_racik], true);
              $jml_racikan = json_decode($_POST['jml_racikan_'.$no_racik], true);
              $p1 = json_decode($_POST['p1_'.$no_racik], true);
              $p2 = json_decode($_POST['p2_'.$no_racik], true);

              if(!empty($kode_brng_racikan)) {
                $count_detail = count($kode_brng_racikan);
                for ($j = 0; $j < $count_detail; $j++) {
                    $this->db('resep_dokter_racikan_detail')
                        ->save([
                            'no_resep' => $no_resep,
                            'no_racik' => $no_racik,
                            'kode_brng' => $kode_brng_racikan[$j]['value'],
                            'p1' => $p1[$j]['value'],
                            'p2' => $p2[$j]['value'],
                            'kandungan' => '0', // Default or fetch if needed
                            'jml' => $jml_racikan[$j]['value']
                        ]);
                }
              }
          }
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
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();
      // Filter only records that do not have racikan
      $rows = array_filter($rows, function($row) {
        return $this->db('resep_dokter_racikan')->where('no_resep', $row['no_resep'])->count() == 0;
      });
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

      $rows_racikan = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->toArray();

      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->where('no_resep', $row['no_resep'])
          ->where('no_racik', $row['no_racik'])
          ->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as $value) {
          $value['ralan'] = $value['jml'] * $value['dasar'];
          $jumlah_total_resep_racikan += floatval($value['ralan']);
        }
        $resep_racikan[] = $row;
      }

      /*
      $rows_laboratorium = $this->db('permintaan_lab')->join('permintaan_pemeriksaan_lab', 'permintaan_pemeriksaan_lab.noorder=permintaan_lab.noorder')->where('no_rawat', $_POST['no_rawat'])->toArray();
      $jumlah_total_lab = 0;
      $laboratorium = [];

      if($rows_laboratorium) {
        foreach ($rows_laboratorium as $row) {
          $jns_perawatan = $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $row['kelas'] = $jns_perawatan['kelas'];
          $row['total_byr'] = $jns_perawatan['total_byr'];
          $jumlah_total_lab += $jns_perawatan['total_byr'];
          $laboratorium[] = $row;
        }
      }
      */

      $rows_laboratorium = $this->db('permintaan_lab')
        ->join('dokter', 'dokter.kd_dokter=permintaan_lab.dokter_perujuk')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('permintaan_lab.status', 'ralan')
        ->toArray();
      $laboratorium = [];
      foreach ($rows_laboratorium as $row) {
        $rows2 = $this->db('permintaan_pemeriksaan_lab')
          ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=permintaan_pemeriksaan_lab.kd_jenis_prw')
          //->join('permintaan_detail_permintaan_lab', 'permintaan_detail_permintaan_lab.noorder=permintaan_pemeriksaan_lab.noorder')
          ->where('permintaan_pemeriksaan_lab.noorder', $row['noorder'])
          ->toArray();
          $row['permintaan_pemeriksaan_lab'] = [];
          foreach ($rows2 as $row2) {
            $row2['noorder'] = $row2['noorder'];
            $row2['kd_jenis_prw'] = $row2['kd_jenis_prw'];
            $row2['stts_bayar'] = $row2['stts_bayar'];
            $row2['nm_perawatan'] = $row2['nm_perawatan'];
            $row2['kd_pj'] = $row2['kd_pj'];
            $row2['status'] = $row2['status'];
            $row2['kelas'] = $row2['kelas'];
            $row2['kategori'] = $row2['kategori'];
            $rows3 = $this->db('permintaan_detail_permintaan_lab')->where('noorder', $row2['noorder'])->where('kd_jenis_prw', $row2['kd_jenis_prw'])->toArray();
            $row2['permintaan_detail_permintaan_lab'] = [];
            foreach ($rows3 as $row3) {
              $row3['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row3['kd_jenis_prw'])->where('id_template', $row3['id_template'])->oneArray();
              $row2['permintaan_detail_permintaan_lab'][] = $row3;
            }
            $row['permintaan_pemeriksaan_lab'][] = $row2;
          }
        $laboratorium[] = $row;
      }

      $rows_radiologi = $this->db('permintaan_radiologi')
        ->join('permintaan_pemeriksaan_radiologi', 'permintaan_pemeriksaan_radiologi.noorder=permintaan_radiologi.noorder')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('permintaan_radiologi.status', 'ralan')
        ->toArray();
      $jumlah_total_rad = 0;
      $radiologi = [];

      if($rows_radiologi) {
        foreach ($rows_radiologi as $row) {
          $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $row['kelas'] = $jns_perawatan['kelas'];
          $row['total_byr'] = $jns_perawatan['total_byr'];
          $jumlah_total_rad += $jns_perawatan['total_byr'];
          $radiologi[] = $row;
        }
      }

      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $rows_data_resep = $this->db('resep_obat')
      ->join('reg_periksa', 'reg_periksa.no_rawat=resep_obat.no_rawat')
      ->where('resep_obat.kd_dokter', $this->core->getUserInfo('username', null, true))
      ->where('reg_periksa.no_rkm_medis', $reg_periksa['no_rkm_medis'])
      ->toArray();

      $data_resep = [];
      foreach ($rows_data_resep as $row) {
        $row['resep_dokter'] = $this->db('resep_dokter')
          ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
          ->where('no_resep', $row['no_resep'])
          ->toArray();

        $row['resep_racikan'] = $this->db('resep_dokter_racikan')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
          
        foreach ($row['resep_racikan'] as &$racikan) {
            $racikan['detail'] = $this->db('resep_dokter_racikan_detail')
              ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
              ->where('no_resep', $racikan['no_resep'])
              ->where('no_racik', $racikan['no_racik'])
              ->toArray();
        }

        $data_resep[] = $row;
      }

      echo $this->draw('rincian.html', [
        'rawat_jl_dr' => htmlspecialchars_array($rawat_jl_dr),
        'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr),
        'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr),
        'resep' => htmlspecialchars_array($resep),
        'resep_racikan' => htmlspecialchars_array($resep_racikan),
        'data_resep' => htmlspecialchars_array($data_resep),
        'laboratorium' => htmlspecialchars_array($laboratorium),
        'radiologi' => htmlspecialchars_array($radiologi),
        'jumlah_total' => $jumlah_total,
        'jumlah_total_resep' => $jumlah_total_resep,
        'jumlah_total_resep_racikan' => $jumlah_total_resep_racikan,
        //'jumlah_total_lab' => $jumlah_total_lab,
        'jumlah_total_rad' => $jumlah_total_rad,
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
      ]);
      exit();
    }

    public function anyRincianEresep()
    {
      $i = 1;

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();

      // Filter only records that do not have racikan
      $rows = array_filter($rows, function($row) {
        return $this->db('resep_dokter_racikan')->where('no_resep', $row['no_resep'])->count() == 0;
      });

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

      $rows_racikan = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->toArray();

      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->where('no_resep', $row['no_resep'])
          ->where('no_racik', $row['no_racik'])
          ->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as $value) {
          $value['ralan'] = $value['jml'] * $value['dasar'];
          $jumlah_total_resep_racikan += floatval($value['ralan']);
        }
        $resep_racikan[] = $row;
      }

      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $rows_data_resep = $this->db('resep_obat')
      ->join('reg_periksa', 'reg_periksa.no_rawat=resep_obat.no_rawat')
      ->where('resep_obat.kd_dokter', $this->core->getUserInfo('username', null, true))
      ->where('reg_periksa.no_rkm_medis', $reg_periksa['no_rkm_medis'])
      ->toArray();

      $data_resep = [];
      foreach ($rows_data_resep as $row) {
        $row['resep_dokter'] = $this->db('resep_dokter')
          ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        $data_resep[] = $row;
      }

      echo $this->draw('rincian.eresep.html', [
        'resep' => htmlspecialchars_array($resep),
        'resep_racikan' => htmlspecialchars_array($resep_racikan),
        'data_resep' => $data_resep,
        'jumlah_total_resep' => $jumlah_total_resep,
        'jumlah_total_resep_racikan' => $jumlah_total_resep_racikan,
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
      ]);
      exit();
    }

    public function postHapusNomorPermintaanLaboratorium()
    {
      $this->db('permintaan_lab')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('noorder', $_POST['noorder'])
      ->where('tgl_permintaan', $_POST['tgl_permintaan'])
      ->where('jam_permintaan', $_POST['jam_permintaan'])
      ->where('status', 'Ralan')
      ->delete();
      exit();
    }

    public function postHapusPermintaanLaboratorium()
    {
      $this->db('permintaan_pemeriksaan_lab')
      ->where('noorder', $_POST['noorder'])
      ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
      ->where('stts_bayar', 'Belum')
      ->delete();
      exit();
    }

    public function getDetailPermintaan($noorder, $kd_jenis_prw)
    {
      $rows = $this->db('permintaan_detail_permintaan_lab')->where('noorder', $noorder)->where('kd_jenis_prw', $kd_jenis_prw)->toArray();
      $detail_permintaan_lab = [];
      foreach ($rows as $row) {
        $row['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row['kd_jenis_prw'])->where('id_template', $row['id_template'])->oneArray();
        $detail_permintaan_lab[] = $row;
      }
      $this->tpl->set('detail', $detail_permintaan_lab);
      echo $this->tpl->draw(MODULES.'/dokter_ralan/view/admin/details.html', true);
      exit();
    }

    public function postHapusDetailPermintaan()
    {
      $this->db('permintaan_detail_permintaan_lab')
        ->where('noorder', $_POST['noorder'])
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->where('id_template', $_POST['id_template'])
        ->delete();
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
       $mapping_snomeds = $this->db('mlite_mapping_snomed_icd')
         ->where('no_rawat', $_POST['no_rawat'])
         ->asc('kd_penyakit')
         ->toArray();
       $mapping_snomed = [];
       foreach ($mapping_snomeds as $row_mapping_snomed) {
         $penyakit = $this->db('penyakit')->where('kd_penyakit', $row_mapping_snomed['kd_penyakit'])->oneArray();
         $row_mapping_snomed['nm_penyakit'] = $penyakit ? $penyakit['nm_penyakit'] : '';
         $mapping_snomed[] = $row_mapping_snomed;
       }
       $mapping_snomeds_icd9 = $this->db('mlite_mapping_snomed_icd9')
         ->where('no_rawat', $_POST['no_rawat'])
         ->asc('kd_tindakan')
         ->toArray();
       $mapping_snomed_icd9 = [];
       foreach ($mapping_snomeds_icd9 as $row_mapping_snomed_icd9) {
         $tindakan = $this->db('icd9')->where('kode', $row_mapping_snomed_icd9['kd_tindakan'])->oneArray();
         $row_mapping_snomed_icd9['nm_tindakan'] = $tindakan ? $tindakan['deskripsi_panjang'] : '';
         $mapping_snomed_icd9[] = $row_mapping_snomed_icd9;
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
        $row['stts_daftar'] = !empty($row['stts_daftar']) ? $row['stts_daftar'] : $stts_daftar;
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

      $result_ranap = [];
      $result_ranap_aktif = [];
      $result_ranap_void = [];
      if($this->db('mlite_settings')->where('module', 'rawat_inap')->oneArray()) {
        $rows_ranap = \Systems\Lib\SoapRevision::fetchSoapRows($pdo, 'pemeriksaan_ranap', $_POST['no_rawat'], true, 'ASC');
        foreach ($rows_ranap as $row) {
         $row['nomor'] = $i++;
         $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
         $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
         $row['stts_daftar'] = !empty($row['stts_daftar']) ? $row['stts_daftar'] : $stts_daftar;
         $row['kasus_poli'] = !empty($row['kasus_poli']) ? $row['kasus_poli'] : $status_poli_reg;
         $row['status_poli'] = $row['kasus_poli'];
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
      }
      $void_ranap_count = count($result_ranap_void);

      echo $this->draw('soap.html', [
          'pemeriksaan' => htmlspecialchars_array($result), 
          'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap), 
          'pemeriksaan_aktif' => htmlspecialchars_array($result_aktif),
          'pemeriksaan_ranap_aktif' => htmlspecialchars_array($result_ranap_aktif),
          'pemeriksaan_void' => htmlspecialchars_array($result_void),
          'pemeriksaan_ranap_void' => htmlspecialchars_array($result_ranap_void),
          'diagnosa' => htmlspecialchars_array($diagnosa), 
          'prosedur' => htmlspecialchars_array($prosedur), 
          'mapping_snomed' => htmlspecialchars_array($mapping_snomed),
          'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9),
          'void_count' => $void_count,
          'void_ranap_count' => $void_ranap_count,
          'current_user' => $current_user,
          'admin_mode' => $this->settings->get('settings.admin_mode')
      ]);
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
      $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'dokter_ralan', 'pemeriksaan_ralan', $_POST);

      if (($res['status'] ?? '') === 'success' && $this->settings->get('dokter_ralan.set_sudah') == 'ya') {
        $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save(['stts' => 'Sudah']);
      }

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
        'dokter_ralan',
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

    public function anyKontrol()
    {
      $rows = $this->db('booking_registrasi')
        ->select([
          'tanggal_periksa' => 'booking_registrasi.tanggal_periksa',
          'no_reg' => 'booking_registrasi.no_reg',
          'nm_poli' => 'poliklinik.nm_poli',
          'nm_dokter' => 'dokter.nm_dokter',
          'png_jawab' => 'penjab.png_jawab',
          'status' => 'booking_registrasi.status'
        ])
        ->join('poliklinik', 'poliklinik.kd_poli=booking_registrasi.kd_poli')
        ->join('dokter', 'dokter.kd_dokter=booking_registrasi.kd_dokter')
        ->join('penjab', 'penjab.kd_pj=booking_registrasi.kd_pj')
        ->where('no_rkm_medis', $_POST['no_rkm_medis'])
        ->toArray();
      $i = 1;
      $result = [];
      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $result[] = $row;
      }
      echo $this->draw('kontrol.html', ['booking_registrasi' => htmlspecialchars_array($result)]);
      exit();
    }

    public function postSaveKontrol()
    {

      $query = $this->db('skdp_bpjs')->save([
        'tahun' => date('Y'),
        'no_rkm_medis' => $_POST['no_rkm_medis'],
        'diagnosa' => $_POST['diagnosa'],
        'terapi' => $_POST['terapi'],
        'alasan1' => $_POST['alasan1'],
        'alasan2' => '',
        'rtl1' => $_POST['rtl1'],
        'rtl2' => '',
        'tanggal_datang' => $_POST['tanggal_datang'],
        'tanggal_rujukan' => $_POST['tanggal_rujukan'],
        'no_antrian' => $this->core->setNoSKDP(),
        'kd_dokter' => $this->core->getUserInfo('username', null, true),
        'status' => 'Menunggu'
      ]);

      if ($query) {
        $this->db('booking_registrasi')
          ->save([
            'tanggal_booking' => date('Y-m-d'),
            'jam_booking' => date('H:i:s'),
            'no_rkm_medis' => $_POST['no_rkm_medis'],
            'tanggal_periksa' => $_POST['tanggal_datang'],
            'kd_dokter' => $this->core->getUserInfo('username', null, true),
            'kd_poli' => $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']),
            'no_reg' => $this->core->setNoBooking($this->core->getUserInfo('username', null, true), $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']), $_POST['tanggal_datang']),
            'kd_pj' => $this->core->getRegPeriksaInfo('kd_pj', $_POST['no_rawat']),
            'limit_reg' => 0,
            'waktu_kunjungan' => $_POST['tanggal_datang'].' '.date('H:i:s'),
            'status' => 'Belum'
          ]);
      }

      exit();
    }

    public function postSaveKontrolBPJS()
    {

      date_default_timezone_set('UTC');
      $tStamp = strval(time() - strtotime("1970-01-01 00:00:00"));
      $key = $this->consid . $this->secretkey . $tStamp;
      $_POST['sep_user']  = $this->core->getUserInfo('fullname', null, true);

      $maping_dokter_dpjpvclaim = $this->db('maping_dokter_dpjpvclaim')->where('kd_dokter', $this->core->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']))->oneArray();
      $maping_poli_bpjs = $this->db('maping_poli_bpjs')->where('kd_poli', $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']))->oneArray();
      $get_sep = $this->db('bridging_sep')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $_POST['no_sep'] = $get_sep['no_sep'];
      $get_sep_internal = $this->db('bridging_sep_internal')->where('no_rawat', $_POST['no_rawat'])->oneArray();

      if(empty($get_sep['no_sep'])) {
        $_POST['no_sep'] = $get_sep_internal['no_sep'];
      }

      $data = [
        'request' => [
          'noSEP' => $_POST['no_sep'],
          'kodeDokter' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'],
          'poliKontrol' => $maping_poli_bpjs['kd_poli_bpjs'],
          'tglRencanaKontrol' => $_POST['tanggal_datang'],
          'user' => $_POST['sep_user']
        ]
      ];

      $data = json_encode($data);

      $url = $this->api_url . 'RencanaKontrol/insert';
      $output = BpjsService::post($url, $data, $this->consid, $this->secretkey, $this->user_key, $tStamp);
      $data = json_decode($output, true);
      //echo $data['metaData']['message'];
      if ($data == NULL) {
        echo 'Koneksi ke server BPJS terputus. Silahkan ulangi beberapa saat lagi!';
      } else if ($data['metaData']['code'] == 200) {
        $stringDecrypt = stringDecrypt($key, $data['response']);
        $decompress = '""';
        $decompress = \LZCompressor\LZString::decompressFromEncodedURIComponent(($stringDecrypt));
        $spri = json_decode($decompress, true);
        //echo $spri['noSuratKontrol'];

        $bridging_surat_pri_bpjs = $this->db('bridging_surat_kontrol_bpjs')->save([
          'no_sep' => $_POST['no_sep'],
          'tgl_surat' => $_POST['tanggal_rujukan'],
          'no_surat' => $spri['noSuratKontrol'],
          'tgl_rencana' => $_POST['tanggal_datang'],
          'kd_dokter_bpjs' => $maping_dokter_dpjpvclaim['kd_dokter_bpjs'],
          'nm_dokter_bpjs' => $maping_dokter_dpjpvclaim['nm_dokter_bpjs'],
          'kd_poli_bpjs' => $maping_poli_bpjs['kd_poli_bpjs'],
          'nm_poli_bpjs' => $maping_poli_bpjs['nm_poli_bpjs']
        ]);

      }

      exit();
    }

    public function postHapusKontrol()
    {
      $this->db('pemeriksaan_ralan')->where('no_rawat', $_POST['no_rawat'])->delete();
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
        ->where('total_byrdr', '<>', '0')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.$_POST['layanan'].'%')
        ->in('kd_poli', $poliklinik)
        ->limit(10)
        ->toArray();
      echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
      exit();
    }

    public function anyObat()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('status', '1')
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.deporalan'));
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

    public function anyObatRacikan()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('status', '1')
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.deporalan'));
          if ($efo && trim((string)$efo['no_batch']) !== '' && $efo['no_batch'] !== '0') {
            $row['no_batch_fefo'] = $efo['no_batch'];
            $row['expire_fefo'] = $efo['expire'];
            $row['stok_batch_fefo'] = $efo['stok'];
            $row['h_beli_batch_fefo'] = $efo['h_beli'];
          }
        }
      }
      unset($row);
      echo $this->draw('obat.racikan.html', ['obat' => htmlspecialchars_array($obat)]);
      exit();
    }

    public function anyRacikan()
    {
      $racikan = $this->db('metode_racik')
        ->like('nm_racik', '%'.htmlspecialchars($_POST['racikan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->toArray();
      echo $this->draw('racikan.html', ['racikan' => htmlspecialchars_array($racikan)]);
      exit();
    }

    public function anyLaboratorium()
    {
      $laboratorium = $this->db('jns_perawatan_lab')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.htmlspecialchars($_POST['laboratorium'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      echo $this->draw('laboratorium.html', ['laboratorium' => htmlspecialchars_array($laboratorium)]);
      exit();
    }

    public function anyRadiologi()
    {
      $radiologi = $this->db('jns_perawatan_radiologi')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.htmlspecialchars($_POST['radiologi'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      echo $this->draw('radiologi.html', ['radiologi' => htmlspecialchars_array($radiologi)]);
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

    public function getAjax()
    {
        header('Content-type: application/json');
        $show = isset($_GET['show']) ? $_GET['show'] : "";
        $array = [];
        $handled = true;
        switch($show){
        	default:
          $handled = false;
          break;
          case "databarang":
          $rows = $this->db('databarang')
            ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
            ->where('status', '1')
            ->where('stok', '>', '1')
            ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporalan'))
            ->like('databarang.nama_brng', '%'.$_GET['nama_brng'].'%')
            ->limit(10)
            ->toArray();

          foreach ($rows as $row) {
            $array[] = array(
                'kode_brng' => $row['kode_brng'],
                'nama_brng'  => $row['nama_brng']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "aturan_pakai":
          $rows = $this->db('master_aturan_pakai')->like('aturan', '%'.$_GET['aturan'].'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'aturan'  => $row['aturan']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "jns_perawatan":
          $rows = $this->db('jns_perawatan')->like('nm_perawatan', '%'.$_GET['nm_perawatan'].'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'kd_jenis_prw' => $row['kd_jenis_prw'],
                'nm_perawatan'  => $row['nm_perawatan']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "jns_perawatan_lab":
          $rows = $this->db('jns_perawatan_lab')->like('nm_perawatan', '%'.$_GET['nm_perawatan'].'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'kd_jenis_prw' => $row['kd_jenis_prw'],
                'nm_perawatan'  => $row['nm_perawatan']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "jns_perawatan_radiologi":
          $rows = $this->db('jns_perawatan_radiologi')->like('nm_perawatan', '%'.$_GET['nm_perawatan'].'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'kd_jenis_prw' => $row['kd_jenis_prw'],
                'nm_perawatan'  => $row['nm_perawatan']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "icd10":
          $phrase = '';
          if(isset($_GET['s']))
            $phrase = $_GET['s'];

          $rows = $this->db('penyakit')->like('kd_penyakit', '%'.$phrase.'%')->orLike('nm_penyakit', '%'.$phrase.'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'kd_penyakit' => $row['kd_penyakit'],
                'nm_penyakit'  => $row['nm_penyakit']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "icd9":
          $phrase = '';
          if(isset($_GET['s']))
            $phrase = $_GET['s'];

          $rows = $this->db('icd9')->like('kode', '%'.$phrase.'%')->orLike('deskripsi_panjang', '%'.$phrase.'%')->toArray();
          foreach ($rows as $row) {
            $array[] = array(
                'kode' => $row['kode'],
                'deskripsi_panjang'  => $row['deskripsi_panjang']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
          case "snomed":
          $phrase = '';
          if(isset($_GET['s']))
            $phrase = $_GET['s'];

          $rows = $this->db('mlite_snomed')
            ->like('kode', '%'.$phrase.'%')
            ->orLike('istilah', '%'.$phrase.'%')
            ->limit(30)
            ->toArray();
          foreach ($rows as $row) {
            $array[] = array(
              'kode' => $row['kode'],
              'istilah' => $row['istilah'],
              'text' => $row['kode'] . ' - ' . $row['istilah']
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
        }
        if (!$handled) {
          echo json_encode([], true);
        }
        exit();
    }

    public function getEresep($no_rawat)
    {
      $no_rawat = revertNorawat($no_rawat);
      $i = 1;

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $no_rawat)
        ->where('resep_obat.status', 'ralan')
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();

      // Filter only records that do not have racikan
      $rows = array_filter($rows, function($row) {
        return $this->db('resep_dokter_racikan')->where('no_resep', $row['no_resep'])->count() == 0;
      });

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

      // Get resep_racikan records that have racikan data
      $rows_racikan = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $no_rawat)
        ->where('resep_obat.status', 'ralan')
        ->toArray();

      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')
            ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
            ->where('no_resep', $row['no_resep'])
            ->where('no_racik', $row['no_racik'])
            ->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as $value) {
          $value['ralan'] = $value['jml'] * $value['dasar'];
          $jumlah_total_resep_racikan += floatval($value['ralan']);
        }
        $resep_racikan[] = $row;
      }

      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
      $rows_data_resep = $this->db('resep_obat')
      ->join('reg_periksa', 'reg_periksa.no_rawat=resep_obat.no_rawat')
      ->where('resep_obat.kd_dokter', $this->core->getUserInfo('username', null, true))
      ->where('reg_periksa.no_rkm_medis', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
      ->toArray();

      $data_resep = [];
      foreach ($rows_data_resep as $row) {
        $row['resep_dokter'] = $this->db('resep_dokter')
          ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        $data_resep[] = $row;
      }

      echo $this->draw('eresep.html', [
        'resep' => htmlspecialchars_array($resep),
        'resep_racikan' => htmlspecialchars_array($resep_racikan),
        'data_resep' => $data_resep,
        'jumlah_total_resep' => $jumlah_total_resep,
        'jumlah_total_resep_racikan' => $jumlah_total_resep_racikan,
        'no_rawat' => $no_rawat
      ]);
      exit();
    }

    public function postCekWaktu()
    {
      echo date('H:i:s');
      exit();
    }

    public function getOdontogram($no_rkm_medis)
    {
      $odt['18'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_18')->desc('tgl_input')->limit(1)->oneArray();
      $odt['17'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_17')->desc('tgl_input')->limit(1)->oneArray();
      $odt['16'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_16')->desc('tgl_input')->limit(1)->oneArray();
      $odt['15'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_15')->desc('tgl_input')->limit(1)->oneArray();
      $odt['14'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_14')->desc('tgl_input')->limit(1)->oneArray();
      $odt['13'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_13')->desc('tgl_input')->limit(1)->oneArray();
      $odt['12'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_12')->desc('tgl_input')->limit(1)->oneArray();
      $odt['11'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_11')->desc('tgl_input')->limit(1)->oneArray();
      $odt['21'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_21')->desc('tgl_input')->limit(1)->oneArray();
      $odt['22'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_22')->desc('tgl_input')->limit(1)->oneArray();
      $odt['23'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_23')->desc('tgl_input')->limit(1)->oneArray();
      $odt['24'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_24')->desc('tgl_input')->limit(1)->oneArray();
      $odt['25'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_25')->desc('tgl_input')->limit(1)->oneArray();
      $odt['26'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_26')->desc('tgl_input')->limit(1)->oneArray();
      $odt['27'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_27')->desc('tgl_input')->limit(1)->oneArray();
      $odt['28'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_28')->desc('tgl_input')->limit(1)->oneArray();
      $odt['38'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_38')->desc('tgl_input')->limit(1)->oneArray();
      $odt['37'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_37')->desc('tgl_input')->limit(1)->oneArray();
      $odt['36'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_36')->desc('tgl_input')->limit(1)->oneArray();
      $odt['35'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_35')->desc('tgl_input')->limit(1)->oneArray();
      $odt['34'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_34')->desc('tgl_input')->limit(1)->oneArray();
      $odt['33'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_33')->desc('tgl_input')->limit(1)->oneArray();
      $odt['32'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_32')->desc('tgl_input')->limit(1)->oneArray();
      $odt['31'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_31')->desc('tgl_input')->limit(1)->oneArray();
      $odt['41'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_41')->desc('tgl_input')->limit(1)->oneArray();
      $odt['42'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_42')->desc('tgl_input')->limit(1)->oneArray();
      $odt['43'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_43')->desc('tgl_input')->limit(1)->oneArray();
      $odt['44'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_44')->desc('tgl_input')->limit(1)->oneArray();
      $odt['45'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_45')->desc('tgl_input')->limit(1)->oneArray();
      $odt['46'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_46')->desc('tgl_input')->limit(1)->oneArray();
      $odt['47'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_47')->desc('tgl_input')->limit(1)->oneArray();
      $odt['48'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_48')->desc('tgl_input')->limit(1)->oneArray();
      $odt['55'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_55')->desc('tgl_input')->limit(1)->oneArray();
      $odt['54'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_54')->desc('tgl_input')->limit(1)->oneArray();
      $odt['53'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_53')->desc('tgl_input')->limit(1)->oneArray();
      $odt['52'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_52')->desc('tgl_input')->limit(1)->oneArray();
      $odt['51'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_51')->desc('tgl_input')->limit(1)->oneArray();
      $odt['61'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_61')->desc('tgl_input')->limit(1)->oneArray();
      $odt['62'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_62')->desc('tgl_input')->limit(1)->oneArray();
      $odt['63'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_63')->desc('tgl_input')->limit(1)->oneArray();
      $odt['64'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_64')->desc('tgl_input')->limit(1)->oneArray();
      $odt['65'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_65')->desc('tgl_input')->limit(1)->oneArray();
      $odt['75'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_75')->desc('tgl_input')->limit(1)->oneArray();
      $odt['74'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_74')->desc('tgl_input')->limit(1)->oneArray();
      $odt['73'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_73')->desc('tgl_input')->limit(1)->oneArray();
      $odt['72'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_72')->desc('tgl_input')->limit(1)->oneArray();
      $odt['71'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_71')->desc('tgl_input')->limit(1)->oneArray();
      $odt['81'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_81')->desc('tgl_input')->limit(1)->oneArray();
      $odt['82'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_82')->desc('tgl_input')->limit(1)->oneArray();
      $odt['83'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_83')->desc('tgl_input')->limit(1)->oneArray();
      $odt['84'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_84')->desc('tgl_input')->limit(1)->oneArray();
      $odt['85'] = $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->where('pemeriksaan', 'gg_85')->desc('tgl_input')->limit(1)->oneArray();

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
        'odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray()), 
        'ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray()), 
        'peta_mukosa_gambar' => $peta_mukosa_gambar,
        'odt' => $odt
      ]);
      exit();
    }

    public function getOdontogramTampil($no_rkm_medis)
    {
      echo $this->draw('odontogram.tampil.html', ['odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
      exit();
    }

    /**
     * Cetak PDF pemeriksaan odontogram lengkap dengan peta mukosa dan OHIS.
     */
    public function getOdontogramPdf($no_rkm_medis)
    {
      $no_rawat = isset($_GET['no_rawat']) ? trim((string) $_GET['no_rawat']) : '';
      if ($no_rawat !== '' && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
        $no_rawat = revertNorawat($no_rawat);
      }

      $pasien = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      if (empty($pasien)) {
        http_response_code(404);
        echo 'Data pasien tidak ditemukan';
        exit();
      }

      $reg = null;
      if ($no_rawat !== '') {
        $reg = $this->db('reg_periksa')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->where('no_rawat', $no_rawat)
          ->oneArray();
      }
      if (empty($reg)) {
        $reg = $this->db('reg_periksa')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->where('no_rkm_medis', $no_rkm_medis)
          ->desc('tgl_registrasi')
          ->desc('jam_reg')
          ->limit(1)
          ->oneArray();
        if ($reg) {
          $no_rawat = $reg['no_rawat'];
        }
      }

      $peta = null;
      if ($no_rawat !== '') {
        $peta = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
      }
      if (empty($peta) || empty($peta['gambar']) || $peta['gambar'] === '{}') {
        $peta_terakhir = $this->db('mlite_peta_mukosa_rongga_mulut')
          ->join('reg_periksa', 'reg_periksa.no_rawat=mlite_peta_mukosa_rongga_mulut.no_rawat')
          ->where('reg_periksa.no_rkm_medis', $no_rkm_medis)
          ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '')
          ->where('mlite_peta_mukosa_rongga_mulut.gambar', '!=', '{}')
          ->desc('mlite_peta_mukosa_rongga_mulut.tanggal')
          ->oneArray();
        if ($peta_terakhir) {
          $peta = $peta_terakhir;
        }
      }

      $dokter = [];
      if (!empty($reg['kd_dokter'])) {
        $dokter = $this->db('dokter')->where('kd_dokter', $reg['kd_dokter'])->oneArray();
        if (empty($dokter)) {
          $dokter = $this->db('petugas')->where('nip', $reg['kd_dokter'])->oneArray();
        }
      }

      $data = [
        'pasien' => $pasien,
        'reg' => $reg ? $reg : [],
        'dokter' => $dokter ? $dokter : [],
        'no_rawat' => $no_rawat,
        'odontogram' => $this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->asc('tgl_input')->toArray(),
        'ohis' => $this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->desc('tgl_input')->limit(1)->oneArray(),
        'peta_mukosa' => $peta ? $peta : [],
        'esignature' => $this->_dentalPdfEsignature($no_rawat),
      ];

      // Simpan konten dokumen (tanpa blok TTE) ke cache yang dibaca plugin
      // e-Signature, sehingga PDF hasil penandatanganan berisi dokumen yang sama.
      if ($no_rawat !== '') {
        $cacheDir = BASE_DIR . '/' . ADMIN . '/tmp';
        if (is_dir($cacheDir)) {
          @file_put_contents(
            $cacheDir . '/odontogram.' . convertNorawat($no_rawat) . '.html',
            $this->_renderHtmlDentalPdf(array_merge($data, ['esignature' => [], 'hide_signature' => true]))
          );
        }
      }

      // Kop surat (identitas instansi + logo) disusun dari mlite_settings dan
      // dipakai sebagai header cetak; margin_top menyediakan ruang setinggi kop.
      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_left' => 10,
        'margin_right' => 10,
        'margin_top' => 24,
        'margin_header' => 4,
        'margin_bottom' => 16,
        'margin_footer' => 6,
      ]);
      $mpdf->SetHTMLHeader($this->_dentalPdfKopHtml());
      $footer = $this->core->setPrintFooter();
      if (!empty($data['esignature'])) {
        $footer = '<div style="font-size:7.5px;color:#555;text-align:center;">'
          . 'Dokumen ini telah ditandatangani secara elektronik sesuai UU ITE No 11 Tahun 2008. '
          . 'Pindai kode QR untuk memverifikasi keaslian tanda tangannya.'
          . '</div>' . $footer;
      }
      $mpdf->SetHTMLFooter($footer);
      $mpdf->WriteHTML($this->_renderHtmlDentalPdf($data));
      $mpdf->Output('Odontogram_' . preg_replace('/[^A-Za-z0-9]/', '', (string) $no_rkm_medis) . '.pdf', 'I');
      exit();
    }

    /**
     * Kop rumah sakit untuk PDF odontogram, disusun dari mlite_settings
     * (nama instansi, alamat, kontak, dan logo) seperti kop RME Pro.
     */
    private function _dentalPdfKopHtml()
    {
      static $html = null;
      if ($html !== null) {
        return $html;
      }

      $field = [];
      foreach (['nama_instansi', 'alamat', 'kota', 'propinsi', 'nomor_telepon', 'email', 'website', 'logo'] as $name) {
        $field[$name] = trim((string) $this->settings->get('settings.' . $name));
      }

      $esc = function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      };

      $nama = $field['nama_instansi'] !== '' ? $field['nama_instansi'] : 'Rumah Sakit';

      $wilayah = [];
      foreach (['alamat', 'kota', 'propinsi'] as $name) {
        if ($field[$name] !== '') {
          $wilayah[] = $field[$name];
        }
      }
      $wilayah = implode(', ', $wilayah);

      $kontak = [];
      if ($field['nomor_telepon'] !== '') {
        $kontak[] = 'Telp. ' . $field['nomor_telepon'];
      }
      if ($field['email'] !== '') {
        $kontak[] = $field['email'];
      }
      if ($field['website'] !== '') {
        $kontak[] = preg_replace('#^https?://#i', '', $field['website']);
      }
      $kontak = implode(' | ', $kontak);

      $logo = $this->_dentalPdfKopLogo($field['logo']);
      $logoCell = '';
      if ($logo !== '') {
        $logoCell = '<td style="width: 58px; padding: 0 8px 0 0; vertical-align: middle; text-align: center; border: none;">'
          . '<img src="' . $logo . '" alt="Logo ' . $esc($nama) . '" style="max-width: 52px; max-height: 46px;">'
          . '</td>';
      }

      $lines = '<div style="font-size: 10pt; font-weight: bold; line-height: 1.2; text-transform: uppercase;">' . $esc($nama) . '</div>';
      if ($wilayah !== '') {
        $lines .= '<div style="font-size: 6.9pt; line-height: 1.25;">' . $esc($wilayah) . '</div>';
      }
      if ($kontak !== '') {
        $lines .= '<div style="font-size: 6.9pt; line-height: 1.25;">' . $esc($kontak) . '</div>';
      }

      $html = '<table style="width: 100%; border: none; border-collapse: collapse; font-family: Arial, Helvetica, sans-serif; color: #000;">'
        . '<tr>' . $logoCell
        . '<td style="vertical-align: middle; text-align: center; border: none;">' . $lines . '</td>'
        . '</tr></table>';

      return $html;
    }

    /**
     * Logo instansi dari mlite_settings sebagai data URI agar tampil sama
     * pada pratinjau browser maupun saat dirender mPDF.
     */
    private function _dentalPdfKopLogo($logoPath)
    {
      $mimes = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
      ];

      $candidates = [];
      if (trim((string) $logoPath) !== '') {
        $candidates[] = BASE_DIR . '/' . ltrim((string) $logoPath, '/');
      }

      foreach ($candidates as $file) {
        if (!is_file($file) || !is_readable($file)) {
          continue;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!isset($mimes[$ext])) {
          continue;
        }
        $data = @file_get_contents($file);
        if ($data === false || $data === '') {
          continue;
        }

        return 'data:' . $mimes[$ext] . ';base64,' . base64_encode($data);
      }

      return '';
    }

    private function _dentalPdfConditions()
    {
      return [
        'sou' => 'Normal / Baik',
        'car' => 'Karies',
        'amf' => 'Tambalan Amalgam',
        'cof' => 'Tambalan Composite',
        'fis' => 'Fissure Sealant',
        'nvt' => 'Gigi Non-Vital',
        'rct' => 'Perawatan Saluran Akar',
        'non' => 'Tidak Ada / Tidak Diketahui',
        'une' => 'Un-Erupted',
        'pre' => 'Partial Erupt',
        'ano' => 'Anomali',
        'imv' => 'Impaksi',
        'att' => 'Atrisi',
        'abr' => 'Abrasi',
        'cfr' => 'Fraktur Mahkota',
        'fmc' => 'Full Metal Crown',
        'poc' => 'Porcelain Crown',
        'mpc' => 'Metal Porcelain Crown',
        'gmc' => 'Gold Metal Crown',
        'rrx' => 'Sisa Akar',
        'mis' => 'Gigi Hilang',
        'ipx' => 'Implant',
        'meb' => 'Metal Bridge',
        'pob' => 'Porcelain Bridge',
        'pon' => 'Pontic',
        'frm' => 'Frame Denture',
        'acr' => 'Acrylic Denture',
        'prd' => 'Partial Denture',
        'fld' => 'Full Denture',
        'gif' => 'GIC / Silika',
        'dia' => 'Diastema',
        'custom' => 'Custom / Lainnya',
      ];
    }

    private function _dentalPdfMukosaConditions()
    {
      return [
        'nrm' => ['Normal', '#ffffff'],
        'uls' => ['Ulserasi / Afta', '#fde047'],
        'lpk' => ['Leukoplakia', '#f8fafc'],
        'eri' => ['Eritroplakia', '#ef4444'],
        'knd' => ['Kandidiasis', '#bfdbfe'],
        'bjk' => ['Benjolan / Tumor', '#a855f7'],
        'pmb' => ['Pembengkakan', '#f9a8d4'],
        'pig' => ['Pigmentasi / Melanin', '#78350f'],
        'trm' => ['Trauma / Luka', '#fb923c'],
        'vrs' => ['Varises', '#3b82f6'],
      ];
    }

    private function _dentalPdfMukosaRegions()
    {
      return [
        ['42', 'path', 'd="M 130 90 Q 200 40 270 90 Q 200 70 130 90 Z"', '42', 200, 75],
        ['5', 'path', 'd="M 135 100 Q 200 75 265 100 Q 200 115 135 100 Z"', '5', 200, 95],
        ['8', 'path', 'd="M 145 125 Q 200 115 255 125 Q 200 135 145 125 Z"', '8', 200, 127],
        ['14', 'path', 'd="M 155 145 Q 200 135 245 145 Q 200 155 155 145 Z"', '14', 200, 147],
        ['20', 'path', 'd="M 165 165 Q 200 155 235 165 Q 200 175 165 165 Z"', '20', 200, 167],
        ['36', 'path', 'd="M 170 180 L 200 180 L 200 300 Q 150 280 170 180 Z"', '36', 185, 240],
        ['37', 'path', 'd="M 200 180 L 230 180 Q 250 280 200 300 Z"', '37', 215, 240],
        ['38', 'path', 'd="M 175 305 L 200 305 L 200 350 Q 160 340 175 305 Z"', '38', 185, 325],
        ['39', 'path', 'd="M 200 305 L 225 305 Q 240 340 200 350 Z"', '39', 215, 325],
        ['40', 'path', 'd="M 150 365 L 180 365 C 160 380 160 400 180 430 Q 140 390 150 365 Z"', '40', 165, 390],
        ['41', 'path', 'd="M 220 365 L 250 365 Q 260 390 220 430 C 240 400 240 380 220 365 Z"', '41', 235, 390],
        ['19', 'path', 'd="M 165 185 L 155 185 Q 135 240 160 300 L 170 300 Q 145 240 165 185 Z"', '19', 155, 240],
        ['13', 'path', 'd="M 150 185 L 140 185 Q 120 240 150 310 L 160 310 Q 130 240 150 185 Z"', '13', 140, 240],
        ['7', 'path', 'd="M 135 185 L 125 185 Q 105 240 135 320 L 145 320 Q 115 240 135 185 Z"', '7', 125, 240],
        ['21', 'path', 'd="M 235 185 L 245 185 Q 265 240 240 300 L 230 300 Q 255 240 235 185 Z"', '21', 245, 240],
        ['15', 'path', 'd="M 250 185 L 260 185 Q 280 240 250 310 L 240 310 Q 270 240 250 185 Z"', '15', 260, 240],
        ['9', 'path', 'd="M 265 185 L 275 185 Q 295 240 265 320 L 255 320 Q 285 240 265 185 Z"', '9', 275, 240],
        ['2', 'ellipse', 'cx="70" cy="250" rx="40" ry="60"', '2', 70, 255],
        ['4', 'ellipse', 'cx="330" cy="250" rx="40" ry="60"', '4', 330, 255],
        ['1', 'rect', 'x="10" y="240" width="20" height="20" rx="5"', '1', 20, 255],
        ['3', 'rect', 'x="370" y="240" width="20" height="20" rx="5"', '3', 380, 255],
        ['35', 'path', 'd="M 170 410 Q 200 430 230 410 C 230 460 170 460 170 410 Z"', '35', 200, 440],
        ['33', 'path', 'd="M 170 470 L 200 470 L 200 600 C 160 550 160 510 170 470 Z"', '33', 185, 540],
        ['34', 'path', 'd="M 200 470 L 230 470 C 240 510 240 550 200 600 Z"', '34', 215, 540],
        ['30_{left}', 'path', 'd="M 160 500 C 140 540 160 600 185 615 L 195 605 C 170 590 155 540 160 500 Z"', '30', 160, 560],
        ['31_{left}', 'path', 'd="M 240 500 C 260 540 240 600 215 615 L 205 605 C 230 590 245 540 240 500 Z"', '31', 240, 560],
        ['32_{left}', 'path', 'd="M 185 620 Q 200 640 215 620 C 205 610 195 610 185 620 Z"', '32', 200, 625],
        ['32', 'path', 'd="M 530 220 Q 550 190 570 220 Q 550 240 530 220 Z"', '32', 550, 218],
        ['28', 'path', 'd="M 520 230 L 550 230 L 550 380 C 510 350 510 280 520 230 Z"', '28', 535, 300],
        ['29', 'path', 'd="M 550 230 L 580 230 C 590 280 590 350 550 380 Z"', '29', 565, 300],
        ['30_{right}', 'path', 'd="M 515 250 C 495 300 510 370 540 395 L 550 385 C 520 360 505 300 515 250 Z"', '30', 510, 320],
        ['31_{right}', 'path', 'd="M 585 250 C 605 300 590 370 560 395 L 550 385 C 580 360 595 300 585 250 Z"', '31', 590, 320],
        ['26', 'path', 'd="M 525 395 Q 550 420 575 395 Q 550 440 525 395 Z"', '26', 550, 415],
        ['25', 'path', 'd="M 500 360 C 520 390 535 390 520 415 Q 490 390 500 360 Z"', '25', 510, 390],
        ['27', 'path', 'd="M 600 360 C 580 390 565 390 580 415 Q 610 390 600 360 Z"', '27', 590, 390],
        ['23', 'path', 'd="M 520 445 Q 550 465 580 445 Q 550 485 520 445 Z"', '23', 550, 463],
        ['22', 'path', 'd="M 480 380 Q 500 430 515 450 Q 485 440 480 380 Z"', '22', 495, 425],
        ['24', 'path', 'd="M 620 380 Q 600 430 585 450 Q 615 440 620 380 Z"', '24', 605, 425],
        ['17', 'path', 'd="M 510 490 Q 550 510 590 490 Q 550 530 510 490 Z"', '17', 550, 508],
        ['16', 'path', 'd="M 465 390 Q 485 450 505 495 Q 470 470 465 390 Z"', '16', 480, 450],
        ['18', 'path', 'd="M 635 390 Q 615 450 595 495 Q 630 470 635 390 Z"', '18', 620, 450],
        ['11', 'path', 'd="M 500 535 Q 550 560 600 535 Q 550 580 500 535 Z"', '11', 550, 555],
        ['10', 'path', 'd="M 450 400 Q 470 470 495 540 Q 455 500 450 400 Z"', '10', 468, 480],
        ['12', 'path', 'd="M 650 400 Q 630 470 605 540 Q 645 500 650 400 Z"', '12', 632, 480],
        ['6', 'path', 'd="M 480 585 Q 550 620 620 585 Q 550 645 480 585 Z"', '6', 550, 610],
        ['43', 'path', 'd="M 470 650 Q 550 700 630 650 Q 550 730 470 650 Z"', '43', 550, 685],
      ];
    }

    private function _dentalPdfFill(array $states)
    {
      $map = [
        'car' => '#64748b', 'karies' => '#64748b', 'amf' => '#64748b', 'tambalan' => '#64748b',
        'cof' => '#cbd5e1', 'fis' => '#f9a8d4', 'rct' => '#94a3b8', 'nvt' => '#cbd5e1',
        'custom' => '#e9d5ff', 'mis' => '#fecaca', 'missing' => '#fecaca', 'rrx' => '#fca5a5',
        'pon' => '#f1f5f9', 'ipx' => '#e2e8f0', 'poc' => '#e2e8f0', 'pob' => '#e2e8f0',
        'fmc' => '#e2e8f0', 'gmc' => '#e2e8f0', 'mpc' => '#e2e8f0', 'gif' => '#f8fafc',
        'frm' => '#f1f5f9', 'acr' => '#f1f5f9', 'prd' => '#f1f5f9', 'fld' => '#f1f5f9',
      ];
      foreach (array_reverse($states) as $state) {
        if (isset($map[$state])) {
          return $map[$state];
        }
      }
      return '#ffffff';
    }

    private function _dentalPdfTooth($tooth, array $state, $isBottom)
    {
      $cell = function ($surface, $colspan = 1, $text = '') use ($state) {
        $states = isset($state[$surface]) && is_array($state[$surface]) ? $state[$surface] : [];
        $fill = $this->_dentalPdfFill($states);
        return '<td colspan="' . $colspan . '" style="height:3mm;line-height:1;font-size:5pt;text-align:center;color:#0f172a;background-color:' . $fill . ';border:0.3pt solid #94a3b8;">' . $text . '</td>';
      };

      $centerText = '';
      if (!empty($state['center']) && is_array($state['center'])) {
        $centerStates = array_values($state['center']);
        $centerText = strtoupper(substr((string) $centerStates[count($centerStates) - 1], 0, 3));
      }

      $toothTable = '<table style="border-collapse:collapse;width:9mm;"><tr>' . $cell('top', 3) . '</tr>'
        . '<tr>' . $cell('left') . $cell('center', 1, $centerText) . $cell('right') . '</tr>'
        . '<tr>' . $cell('bottom', 3) . '</tr></table>';
      $number = '<div style="font-size:6pt;font-weight:bold;color:#475569;">' . $tooth . '</div>';

      return '<div style="text-align:center;">' . ($isBottom ? $toothTable . $number : $number . $toothTable) . '</div>';
    }

    private function _dentalPdfTeethRow(array $teeth, array $gigi, $isBottom)
    {
      $cells = '';
      foreach ($teeth as $tooth) {
        $state = isset($gigi[$tooth]) ? $gigi[$tooth] : [];
        $cells .= '<td style="padding:0 0.5mm;text-align:center;vertical-align:middle;">' . $this->_dentalPdfTooth($tooth, $state, $isBottom) . '</td>';
      }
      return '<table align="center" style="border-collapse:collapse;"><tr>' . $cells . '</tr></table>';
    }

    private function _dentalPdfMukosaSvg($gambar)
    {
      $state = [];
      if (!empty($gambar) && $gambar !== '{}') {
        $decoded = json_decode($gambar, true);
        if (is_array($decoded)) {
          $state = $decoded;
        }
      }

      $conditions = $this->_dentalPdfMukosaConditions();
      $shapes = '';
      $labels = '';
      foreach ($this->_dentalPdfMukosaRegions() as $region) {
        list($id, $el, $attr, $label, $lx, $ly) = $region;
        $fill = '#fee2e2';
        if (!empty($state[$id]) && is_array($state[$id])) {
          foreach ($state[$id] as $code) {
            if (isset($conditions[$code])) {
              $fill = $conditions[$code][1];
            }
          }
        }
        $shapes .= '<' . $el . ' ' . $attr . ' fill="' . $fill . '" stroke="#94a3b8" stroke-width="1" />';
        $labels .= '<text x="' . $lx . '" y="' . $ly . '" font-size="12" font-weight="bold" fill="#334155" text-anchor="middle">' . $label . '</text>';
      }

      return '<svg width="125mm" height="130mm" viewBox="0 0 750 780">' . $shapes . $labels . '</svg>';
    }

    /**
     * Tanda tangan elektronik (plugin e-Signature) untuk dokumen odontogram
     * pada satu kunjungan. ref_type = odontogram, ref_id = no_rawat 14 digit.
     */
    private function _dentalPdfEsignature($no_rawat)
    {
      if (empty($no_rawat)) {
        return [];
      }
      $refIds = [convertNorawat($no_rawat), $no_rawat];
      try {
        foreach ($refIds as $refId) {
          $sig = $this->db('mlite_esignatures')
            ->where('ref_type', 'odontogram')
            ->where('ref_id', $refId)
            ->desc('id')
            ->limit(1)
            ->oneArray();
          if (!empty($sig)) {
            return $sig;
          }
        }
      } catch (\Throwable $e) {
        return [];
      }
      return [];
    }

    private function _dentalPdfLegend(array $items, $columns = 4)
    {
      if (empty($items)) {
        return '';
      }
      $html = '<table style="border-collapse:collapse;margin-top:1.5mm;">';
      foreach (array_chunk($items, $columns, true) as $chunk) {
        $html .= '<tr>';
        $filled = 0;
        foreach ($chunk as $label => $color) {
          $html .= '<td style="border:0;padding:0 2mm 1mm 0;font-size:7.5pt;">'
            . '<span style="background-color:' . $color . ';">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span> '
            . htmlspecialchars($label) . '</td>';
          $filled++;
        }
        for (; $filled < $columns; $filled++) {
          $html .= '<td style="border:0;"></td>';
        }
        $html .= '</tr>';
      }
      return $html . '</table>';
    }

    private function _renderHtmlDentalPdf(array $data)
    {
      $pasien = isset($data['pasien']) ? $data['pasien'] : [];
      $reg = isset($data['reg']) ? $data['reg'] : [];
      $peta = isset($data['peta_mukosa']) ? $data['peta_mukosa'] : [];
      $ohis = isset($data['ohis']) ? $data['ohis'] : [];

      $val = function ($row, $key) {
        return (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null) ? htmlspecialchars((string) $row[$key]) : '-';
      };

      $gigi = [];
      if (!empty($data['odontogram'])) {
        foreach ($data['odontogram'] as $row) {
          $parts = explode('_', (string) $row['pemeriksaan']);
          if (count($parts) >= 3) {
            $tooth = $parts[1];
            $surface = $parts[2];
          } elseif (count($parts) === 2) {
            $tooth = $parts[1];
            $surface = 'center';
          } else {
            continue;
          }
          if (!isset($gigi[$tooth][$surface]) || !is_array($gigi[$tooth][$surface])) {
            $gigi[$tooth][$surface] = [];
          }
          $gigi[$tooth][$surface][] = strtolower(trim((string) $row['kondisi']));
        }
      }

      $html = '
      <style>
        body { font-family: sans-serif; font-size: 8.5pt; color: #0f172a; }
        h1 { font-size: 12pt; text-align: center; margin: 0 0 3mm; }
        h2 { font-size: 9.5pt; background-color: #e2e8f0; padding: 1.2mm 2mm; margin: 3mm 0 1.5mm; }
        table.info, table.grid { border-collapse: collapse; width: 100%; }
        table.info td, table.grid th, table.grid td { border: 0.3pt solid #94a3b8; padding: 1mm 1.4mm; vertical-align: top; }
        table.grid th { background-color: #f1f5f9; font-weight: bold; }
        .muted { color: #64748b; font-style: italic; }
        .legend span { display: inline-block; margin: 0 3mm 1mm 0; font-size: 7.5pt; }
        .legend i { display: inline-block; width: 3mm; height: 3mm; border: 0.3pt solid #94a3b8; }
      </style>';

      $html .= '<h1>PEMERIKSAAN ODONTOGRAM, PETA MUKOSA &amp; OHIS</h1>';

      /* ===== IDENTITAS ===== */
      $html .= '<h2>Identitas Pasien</h2><table class="info">';
      $html .= '<tr><td width="18%">No. RM</td><td width="32%">' . $val($pasien, 'no_rkm_medis') . '</td>'
        . '<td width="18%">Nama Pasien</td><td width="32%">' . $val($pasien, 'nm_pasien') . '</td></tr>';
      $html .= '<tr><td>Tanggal Lahir</td><td>' . $val($pasien, 'tgl_lahir') . '</td>'
        . '<td>Jenis Kelamin</td><td>' . $val($pasien, 'jk') . '</td></tr>';
      $html .= '<tr><td>No. Rawat</td><td>' . ($data['no_rawat'] !== '' ? htmlspecialchars((string) $data['no_rawat']) : '-') . '</td>'
        . '<td>Tanggal Periksa</td><td>' . trim($val($reg, 'tgl_registrasi') . ' ' . ($reg['jam_reg'] ?? '')) . '</td></tr>';
      $html .= '<tr><td>Dokter</td><td>' . $val($reg, 'nm_dokter') . '</td>'
        . '<td>Poliklinik</td><td>' . $val($reg, 'nm_poli') . '</td></tr>';
      $html .= '</table>';

      /* ===== ODONTOGRAM ===== */
      $html .= '<h2>Peta Odontogram Gigi</h2>';
      if (empty($gigi)) {
        $html .= '<div class="muted">Belum ada data pemeriksaan odontogram.</div>';
      } else {
        $html .= '<div style="border:0.3pt solid #cbd5e1;padding:2mm 1mm;">';
        $html .= $this->_dentalPdfTeethRow([18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28], $gigi, false);
        $html .= '<div style="height:1mm;"></div>';
        $html .= $this->_dentalPdfTeethRow([55, 54, 53, 52, 51, 61, 62, 63, 64, 65], $gigi, false);
        $html .= '<div style="border-top:0.6pt solid #cbd5e1;margin:2mm 0;"></div>';
        $html .= $this->_dentalPdfTeethRow([85, 84, 83, 82, 81, 71, 72, 73, 74, 75], $gigi, true);
        $html .= '<div style="height:1mm;"></div>';
        $html .= $this->_dentalPdfTeethRow([48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38], $gigi, true);
        $html .= '</div>';

        $conditionNames = $this->_dentalPdfConditions();
        $used = [];
        foreach ($gigi as $surfaces) {
          foreach ($surfaces as $states) {
            foreach ($states as $state) {
              if (isset($conditionNames[$state])) {
                $used[$state] = true;
              }
            }
          }
        }
        if (!empty($used)) {
          $legend = [];
          foreach (array_keys($used) as $code) {
            $legend[$conditionNames[$code] . ' (' . $code . ')'] = $this->_dentalPdfFill([$code]);
          }
          $html .= $this->_dentalPdfLegend($legend);
        }

        $html .= '<table class="grid" style="margin-top:1.5mm;"><tr><th width="14%">Tanggal</th><th width="18%">Elemen</th><th width="20%">Kondisi</th><th>Catatan</th></tr>';
        foreach ($data['odontogram'] as $row) {
          $html .= '<tr><td>' . $val($row, 'tgl_input') . '</td>'
            . '<td>' . htmlspecialchars(str_replace('gg_', 'Gigi ', (string) $row['pemeriksaan'])) . '</td>'
            . '<td>' . $val($row, 'kondisi') . '</td>'
            . '<td>' . $val($row, 'catatan') . '</td></tr>';
        }
        $html .= '</table>';
      }

      /* ===== PETA MUKOSA ===== */
      $html .= '<pagebreak />';
      $html .= '<h2>Peta Mukosa Rongga Mulut</h2>';
      if (empty($peta)) {
        $html .= '<div class="muted">Belum ada data pemeriksaan peta mukosa.</div>';
      } else {
        $html .= $this->_dentalPdfMukosaSvg(isset($peta['gambar']) ? $peta['gambar'] : '');
        $html .= '<table class="info" style="margin-top:1.5mm;">';
        $html .= '<tr><td width="18%">Tanggal</td><td>' . $val($peta, 'tanggal') . '</td></tr>';
        $html .= '<tr><td>Kelainan</td><td>' . $val($peta, 'kelainan') . '</td></tr>';
        $html .= '<tr><td>Regio</td><td>' . $val($peta, 'regio') . '</td></tr>';
        $html .= '<tr><td>Catatan</td><td>' . $val($peta, 'catatan') . '</td></tr>';
        $html .= '</table>';

        if (!empty($peta['gambar'])) {
          $decoded = json_decode($peta['gambar'], true);
          $mukosaConditions = $this->_dentalPdfMukosaConditions();
          if (is_array($decoded)) {
            $usedMukosa = [];
            foreach ($decoded as $codes) {
              if (!is_array($codes)) {
                continue;
              }
              foreach ($codes as $code) {
                if (isset($mukosaConditions[$code])) {
                  $usedMukosa[$code] = true;
                }
              }
            }
            if (!empty($usedMukosa)) {
              $legendMukosa = [];
              foreach (array_keys($usedMukosa) as $code) {
                $legendMukosa[$mukosaConditions[$code][0] . ' (' . $code . ')'] = $mukosaConditions[$code][1];
              }
              $html .= $this->_dentalPdfLegend($legendMukosa, 3);
            }
          }
        }
      }

      /* ===== OHIS ===== */
      $html .= '<h2>Indeks Kebersihan Mulut (OHIS)</h2>';
      if (empty($ohis)) {
        $html .= '<div class="muted">Belum ada data pemeriksaan OHIS.</div>';
      } else {
        $html .= '<table class="grid"><tr><th width="28%">Gigi Indeks</th><th>16</th><th>11</th><th>26</th><th>46</th><th>31</th><th>36</th></tr>';
        $html .= '<tr><td>Debris Index (DI-S)</td>';
        foreach (['16', '11', '26', '46', '31', '36'] as $tooth) {
          $html .= '<td align="center">' . $val($ohis, 'd_' . $tooth) . '</td>';
        }
        $html .= '</tr><tr><td>Calculus Index (CI-S)</td>';
        foreach (['16', '11', '26', '46', '31', '36'] as $tooth) {
          $html .= '<td align="center">' . $val($ohis, 'c_' . $tooth) . '</td>';
        }
        $html .= '</tr></table>';
        $html .= '<table class="grid" style="margin-top:1.5mm;"><tr><th>Debris Index</th><th>Calculus Index</th><th>Nilai OHIS</th><th>Kriteria</th><th>Tanggal Input</th></tr>';
        $html .= '<tr><td align="center">' . $val($ohis, 'debris') . '</td>'
          . '<td align="center">' . $val($ohis, 'calculus') . '</td>'
          . '<td align="center"><b>' . $val($ohis, 'nilai') . '</b></td>'
          . '<td align="center">' . $val($ohis, 'kriteria') . '</td>'
          . '<td align="center">' . $val($ohis, 'tgl_input') . '</td></tr>';
        $html .= '</table>';
      }

      /* ===== TANDA TANGAN ELEKTRONIK (tata letak mengikuti RME Pro) ===== */
      $sig = isset($data['esignature']) && is_array($data['esignature']) ? $data['esignature'] : [];
      $dokter = isset($data['dokter']) && is_array($data['dokter']) ? $data['dokter'] : [];

      // Blok TTE dilewati saat HTML dipakai sebagai cache konten e-Signature,
      // karena plugin e-Signature menambahkan blok tanda tangannya sendiri.
      if (empty($data['hide_signature'])) {
        $nmDokter = '';
        foreach (['nm_dokter', 'nama', 'nm_pegawai'] as $key) {
          if (!empty($dokter[$key])) {
            $nmDokter = (string) $dokter[$key];
            break;
          }
        }
        if ($nmDokter === '' && !empty($data['reg']['nm_dokter'])) {
          $nmDokter = (string) $data['reg']['nm_dokter'];
        }
        if ($nmDokter === '' && !empty($sig['signer_name'])) {
          $nmDokter = (string) $sig['signer_name'];
        }

        $isSigned = !empty($sig['signature_hash']);
        $sigTime = ($isSigned && !empty($sig['signed_at'])) ? strtotime($sig['signed_at']) : time();

        $html .= '<table style="width:100%;border-collapse:collapse;margin-top:3mm;border-top:0.3pt solid #cbd5e1;">';
        $html .= '<tr><td width="55%" style="border:0;"></td>'
          . '<td width="45%" align="center" style="border:0;padding:2mm 2mm 0;">'
          . '<div style="font-size:8.5pt;"><strong>' . htmlspecialchars(date('d-m-Y', $sigTime))
          . ' Pukul ' . htmlspecialchars(date('H:i', $sigTime)) . '</strong></div>'
          . '<div style="font-size:8.5pt;font-weight:bold;padding-top:2mm;">DOKTER PEMERIKSA</div>'
          . '<div style="padding:1mm 0 2mm;">'
          . ($isSigned
            ? '<barcode code="' . htmlspecialchars(url(['esignature', 'verify', (string) $sig['signature_hash']])) . '" type="QR" class="barcode" size="0.8" error="M" disableborder="1" />'
            : '&nbsp;')
          . '</div>'
          . '<div style="font-size:8.5pt;">('
          . htmlspecialchars($nmDokter !== '' ? $nmDokter : '................................') . ')</div>'
          . '<div style="font-size:7.5pt;"><strong>Tanda Tangan &amp; Nama Jelas</strong></div>'
          . ($isSigned
            ? '<div style="font-size:6.5pt;color:#475569;padding-top:1mm;">TTE terverifikasi &middot; '
              . htmlspecialchars(substr((string) $sig['signature_hash'], 0, 16)) . '&hellip;</div>'
            : '<div style="font-size:6.5pt;color:#64748b;font-style:italic;padding-top:1mm;">Belum ditandatangani secara elektronik</div>')
          . '</td></tr></table>';
      }

      return $html;
    }

    private function resolveDentalInputNoRawat($no_rkm_medis)
    {
      if (!empty($_POST['no_rawat'])) {
        return $_POST['no_rawat'];
      }
      $v = $this->db('reg_periksa')
        ->where('no_rkm_medis', $no_rkm_medis)
        ->where('stts', '!=', 'Batal')
        ->where('tgl_registrasi', '=', date('Y-m-d'))
        ->desc('jam_reg')
        ->limit(1)
        ->oneArray();
      return $v ? $v['no_rawat'] : '';
    }

    public function postOdontogramSave()
    {
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $_POST['tgl_input'] = date('Y-m-d');
      $nr = $this->resolveDentalInputNoRawat($_POST['no_rkm_medis']);
      if ($nr !== '') {
        $_POST['no_rawat'] = $nr;
      }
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

      if(!empty($_POST['id'])) {
        $query = $query->where('id', $_POST['id']);
      } else {
        $_POST['id_user']	= $this->core->getUserInfo('id');
        if(!empty($_POST['pemeriksaan'])) {
          $query = $query->where('pemeriksaan', $_POST['pemeriksaan']);
        }
        if(!empty($_POST['kondisi'])) {
          $query = $query->where('kondisi', $_POST['kondisi']);
        }
        if(!empty($_POST['catatan'])) {
          $query = $query->where('catatan', $_POST['catatan']);
        }
        if(!empty($_POST['tgl_input'])) {
          $query = $query->where('tgl_input', $_POST['tgl_input']);
        }
        $query = $query->where('id_user', $_POST['id_user']);
      }

      $query->delete();
      exit();
    }

    public function postPetaMukosaSave()
    {
      $username = $this->core->getUserInfo('username', null, true);
      $no_rawat = htmlspecialchars($_POST['no_rawat'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
        $no_rawat = revertNorawat($no_rawat);
      }
      if (empty($no_rawat) && !empty($_POST['no_rkm_medis'])) {
        $no_rawat = $this->resolveDentalInputNoRawat($_POST['no_rkm_medis']);
      }
      if (empty($no_rawat)) {
        echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
        exit();
      }

      $nip = '';
      $petugas = $this->db('petugas')->where('nip', $username)->oneArray();
      if ($petugas && !empty($petugas['nip'])) {
        $nip = $petugas['nip'];
      } else {
        $dokter = $this->db('dokter')->where('kd_dokter', $username)->oneArray();
        if ($dokter && !empty($dokter['kd_dokter'])) {
          $nip = $dokter['kd_dokter'];
        } else {
          $pegawai = $this->db('pegawai')->where('nik', $username)->oneArray();
          if ($pegawai && !empty($pegawai['nik'])) {
            $nip = $pegawai['nik'];
          } else {
            $reg = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
            if ($reg && !empty($reg['kd_dokter'])) {
              $nip = $reg['kd_dokter'];
            } else {
              $nip = $username ?: '-';
            }
          }
        }
      }

      $regio_names = [];
      if (!empty($_POST['gambar']) && $_POST['gambar'] !== '{}') {
        $decoded = json_decode($_POST['gambar'], true);
        if (is_array($decoded)) {
          $mukosa_names = [
            '1' => 'Sudut mulut dextra',
            '2' => 'Mukosa bukal dextra',
            '3' => 'Sudut mulut sinistra',
            '4' => 'Mukosa bukal sinistra',
            '5' => 'Bibir atas',
            '6' => 'Bibir bawah',
            '7' => 'Gingiva labial / bukal RA',
            '8' => 'Gingiva labial / bukal RB',
            '9' => 'Gingiva palatinal RA',
            '10' => 'Gingiva lingual RB',
            '11' => 'Palatum durum',
            '12' => 'Palatum mole',
            '13' => 'Dorsum lidah',
            '14' => 'Dasar mulut',
            '15' => 'Frenulum labii superior',
            '16' => 'Frenulum labii inferior',
            '17' => 'Frenulum linguae',
            '18' => 'Trigonum retromolar dextra',
            '19' => 'Trigonum retromolar sinistra',
            '20' => 'Lateral lidah dextra',
            '21' => 'Lateral lidah sinistra',
            '22' => 'Ventral lidah',
            '23' => 'Uvula',
            '24' => 'Orofaring / Arkus faring'
          ];
          foreach (array_keys($decoded) as $regId) {
            if (isset($mukosa_names[$regId])) {
              $regio_names[] = $mukosa_names[$regId];
            }
          }
        }
      }
      $regio_str = !empty($regio_names) ? implode(', ', $regio_names) : '';

      $existing = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
      $data = [
        'no_rawat' => $no_rawat,
        'tanggal' => date('Y-m-d H:i:s'),
        'kelainan' => isset($_POST['kelainan']) ? $_POST['kelainan'] : '',
        'gambar' => isset($_POST['gambar']) ? $_POST['gambar'] : '{}',
        'regio' => $regio_str,
        'nip' => $nip
      ];
      if (isset($_POST['catatan'])) {
        $data['catatan'] = $_POST['catatan'];
      } elseif ($existing && isset($existing['catatan'])) {
        $data['catatan'] = $existing['catatan'];
      }

      try {
        if ($existing && !empty($existing['no_rawat'])) {
          $query = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->save($data);
        } else {
          $query = $this->db('mlite_peta_mukosa_rongga_mulut')->save($data);
        }
        echo json_encode(['status' => $query ? 'success' : 'error']);
      } catch (\Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
      }
      exit();
    }

    public function postPetaMukosaReset()
    {
      $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
      if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
        $no_rawat = revertNorawat($no_rawat);
      }
      if (empty($no_rawat) && !empty($_POST['no_rkm_medis'])) {
        $no_rawat = $this->resolveDentalInputNoRawat($_POST['no_rkm_medis']);
      }
      if (empty($no_rawat)) {
        echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
        exit();
      }
      $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->delete();
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function postPetaMukosaUpdateCatatan()
    {
      $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
      if (!empty($no_rawat) && strpos($no_rawat, '/') === false && strlen($no_rawat) == 14) {
        $no_rawat = revertNorawat($no_rawat);
      }
      if (empty($no_rawat)) {
        echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
        exit();
      }
      $catatan = isset($_POST['catatan']) ? $_POST['catatan'] : '';

      $existing = $this->db('mlite_peta_mukosa_rongga_mulut')->where('no_rawat', $no_rawat)->oneArray();
      if ($existing && !empty($existing['no_rawat'])) {
        $query = $this->db('mlite_peta_mukosa_rongga_mulut')
          ->where('no_rawat', $no_rawat)
          ->save(['catatan' => $catatan]);
      } else {
        $username = $this->core->getUserInfo('username', null, true);
        $nip = $username ?: '-';
        $query = $this->db('mlite_peta_mukosa_rongga_mulut')->save([
          'no_rawat' => $no_rawat,
          'tanggal' => date('Y-m-d H:i:s'),
          'kelainan' => 'Dalam Batas Normal (DBN)',
          'catatan' => $catatan,
          'gambar' => '{}',
          'regio' => '',
          'nip' => $nip
        ]);
      }
      echo json_encode(['status' => $query ? 'success' : 'error']);
      exit();
    }

    public function getPetaMukosaTampil($no_rkm_medis)
    {
      $riwayat = $this->db('mlite_peta_mukosa_rongga_mulut')
        ->select([
          'tgl_registrasi' => 'reg_periksa.tgl_registrasi',
          'no_rawat' => 'mlite_peta_mukosa_rongga_mulut.no_rawat',
          'tanggal' => 'mlite_peta_mukosa_rongga_mulut.tanggal',
          'kelainan' => 'mlite_peta_mukosa_rongga_mulut.kelainan',
          'catatan' => 'mlite_peta_mukosa_rongga_mulut.catatan',
          'gambar' => 'mlite_peta_mukosa_rongga_mulut.gambar',
          'regio' => 'mlite_peta_mukosa_rongga_mulut.regio',
          'nip' => 'mlite_peta_mukosa_rongga_mulut.nip',
          'nm_dokter' => 'dokter.nm_dokter'
        ])
        ->join('reg_periksa', 'reg_periksa.no_rawat=mlite_peta_mukosa_rongga_mulut.no_rawat')
        ->leftJoin('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
        ->where('reg_periksa.no_rkm_medis', $no_rkm_medis)
        ->desc('mlite_peta_mukosa_rongga_mulut.tanggal')
        ->toArray();

      foreach ($riwayat as &$r) {
        if (empty($r['nm_dokter']) && !empty($r['nip'])) {
          $dok = $this->db('dokter')->where('kd_dokter', $r['nip'])->oneArray();
          if ($dok) {
            $r['nm_dokter'] = $dok['nm_dokter'];
          } else {
            $pet = $this->db('petugas')->where('nip', $r['nip'])->oneArray();
            if ($pet) {
              $r['nm_dokter'] = $pet['nama'];
            }
          }
        }
      }
      unset($r);

      echo $this->draw('petamukosa.tampil.html', ['riwayat' => htmlspecialchars_array($riwayat)]);
      exit();
    }

    public function getOhisTampil($no_rkm_medis)
    {
      echo $this->draw('ohis.tampil.html', ['ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
      exit();
    }

    public function postOhisSave()
    {
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $_POST['tgl_input'] = date('Y-m-d');
      $_POST['debris'] = ($_POST['d_16']+$_POST['d_11']+$_POST['d_26']+$_POST['d_36']+$_POST['d_31']+$_POST['d_46'])/6;
      $_POST['debris'] = ceil($_POST['debris']*100)/100;
      $_POST['calculus'] = ($_POST['c_16']+$_POST['c_11']+$_POST['c_26']+$_POST['c_36']+$_POST['c_31']+$_POST['c_46'])/6;
      $_POST['calculus'] = ceil($_POST['calculus']*100)/100;
      $_POST['nilai'] = $_POST['debris']+$_POST['calculus'];
      if($_POST['nilai'] >= '0,0' && $_POST['nilai'] <= '1,2') {
        $_POST['kriteria'] = 'Baik';
      } elseif($_POST['nilai'] >= '1,3' && $_POST['nilai'] <= '3,0') {
        $_POST['kriteria'] = 'Sedang';
      } elseif($_POST['nilai'] >= '1,3' && $_POST['nilai'] <= '3,0') {
        $_POST['kriteria'] = 'Buruk';
      } else {
        $_POST['kriteria'] = '';
      }
      $query = $this->db('mlite_ohis')->save($_POST);
      exit();
    }

    public function postOhisDelete()
    {
      $_POST['id_user']	= $this->core->getUserInfo('id');
      $query = $this->db('mlite_ohis')
      ->where('no_rkm_medis', $_POST['no_rkm_medis'])
      ->where('tgl_input', $_POST['tgl_input'])
      ->where('id_user', $_POST['id_user'])
      ->delete();
      exit();
    }

    public function getResume($no_rawat)
    {
      $data_resume['pemeriksaan_ralan'] = $this->db('pemeriksaan_ralan')->where('no_rawat', revertNoRawat($no_rawat))->oneArray();
      $data_resume['diagnosa'] = $this->db('diagnosa_pasien')->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('diagnosa_pasien.status', 'Ralan')->oneArray();
      $data_resume['prosedur'] = $this->db('prosedur_pasien')->join('icd9', 'icd9.kode=prosedur_pasien.kode')->where('no_rawat', revertNoRawat($no_rawat))->where('prioritas', 1)->where('status', 'Ralan')->oneArray();
      echo $this->draw('resume.html', [
        'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'resume_pasien' => htmlspecialchars_array($this->db('resume_pasien')->where('no_rawat', revertNoRawat($no_rawat))->join('dokter', 'dokter.kd_dokter=resume_pasien.kd_dokter')->oneArray()),
        'data_resume' => htmlspecialchars_array($data_resume)
      ]);
      exit();
    }

    public function getResumeTampil($no_rawat)
    {
      echo $this->draw('resume.tampil.html', ['resume_pasien' => htmlspecialchars_array($this->db('resume_pasien')->where('no_rawat', revertNoRawat($no_rawat))->join('dokter', 'dokter.kd_dokter=resume_pasien.kd_dokter')->oneArray())]);
      exit();
    }

    public function postResumeSave()
    {
      $_POST['kd_dokter']	= $this->core->getUserInfo('username', $_SESSION['mlite_user']);

      if($this->db('resume_pasien')->where('no_rawat', $_POST['no_rawat'])->where('kd_dokter', $_POST['kd_dokter'])->oneArray()) {
        $this->db('resume_pasien')
          ->where('no_rawat', $_POST['no_rawat'])
          ->save([
          'kd_dokter'  => $_POST['kd_dokter'],
          'keluhan_utama' => $_POST['keluhan_utama'],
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
          'kd_dokter'  => $_POST['kd_dokter'],
          'keluhan_utama' => $_POST['keluhan_utama'],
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

    public function postResumeDelete()
    {
      $kd_dokter = $this->core->getUserInfo('username', $_SESSION['mlite_user']);
      
      $this->db('resume_pasien')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kd_dokter', $kd_dokter)
        ->delete();
      
      exit();
    }

    public function getMedisRalan($no_rawat)
    {
      $data_medisRalan['pemeriksaan_ralan'] = $this->db('pemeriksaan_ralan')->where('no_rawat', revertNoRawat($no_rawat))->oneArray();
      
      // Get existing penilaian_medis_ralan data
      $penilaian_medis_ralan = $this->db('penilaian_medis_ralan')
        ->where('no_rawat', revertNoRawat($no_rawat))
        ->join('dokter', 'dokter.kd_dokter=penilaian_medis_ralan.kd_dokter')
        ->oneArray();
      
      // If no penilaian_medis_ralan data exists, use fallback from pemeriksaan_ralan
      if (empty($penilaian_medis_ralan)) {
        // Get latest pemeriksaan_ralan data for fallback
        $pemeriksaan_fallback = $this->db('pemeriksaan_ralan')
          ->where('no_rawat', revertNoRawat($no_rawat))
          ->desc('tgl_perawatan')
          ->desc('jam_rawat')
          ->oneArray();
        
        if (!empty($pemeriksaan_fallback)) {
          // Get current user (dokter) info
          $current_dokter = $this->core->getUserInfo('username', $_SESSION['mlite_user']);
          $dokter_info = $this->db('dokter')->where('kd_dokter', $current_dokter)->oneArray();
          
          // Calculate BMI if height and weight are available
          $bmi = '';
          if (!empty($pemeriksaan_fallback['tinggi']) && !empty($pemeriksaan_fallback['berat']) && 
              $pemeriksaan_fallback['tinggi'] > 0) {
            $height_m = $pemeriksaan_fallback['tinggi'] / 100;
            $bmi = round($pemeriksaan_fallback['berat'] / ($height_m * $height_m), 2);
          }
          
          // Create fallback data structure matching penilaian_medis_ralan
          $penilaian_medis_ralan = [
            'no_rawat' => revertNoRawat($no_rawat),
            'kd_dokter' => $current_dokter,
            'tanggal' => date('Y-m-d H:i:s'),
            'anamnesis' => '',
            'hubungan' => '',
            'keluhan_utama' => $pemeriksaan_fallback['keluhan'] ?? '',
            'rps' => '',
            'rpd' => '',
            'rpk' => '',
            'rpo' => '',
            'alergi' => $pemeriksaan_fallback['alergi'] ?? '',
            'keadaan' => '',
            'gcs' => $pemeriksaan_fallback['gcs'] ?? '',
            'kesadaran' => $pemeriksaan_fallback['kesadaran'] ?? '',
            'td' => $pemeriksaan_fallback['tensi'] ?? '',
            'nadi' => $pemeriksaan_fallback['nadi'] ?? '',
            'rr' => $pemeriksaan_fallback['respirasi'] ?? '',
            'suhu' => $pemeriksaan_fallback['suhu_tubuh'] ?? '',
            'spo' => $pemeriksaan_fallback['spo2'] ?? '',
            'bb' => $pemeriksaan_fallback['berat'] ?? '',
            'tb' => $pemeriksaan_fallback['tinggi'] ?? '',
            'kepala' => '',
            'gigi' => '',
            'tht' => '',
            'thoraks' => '',
            'abdomen' => '',
            'genital' => '',
            'ekstremitas' => '',
            'kulit' => '',
            'ket_fisik' => '',
            'ket_lokalis' => '',
            'penunjang' => '',
            'diagnosis' => '',
            'tata' => '',
            'konsulrujuk' => '',
            // Add dokter info for join compatibility
            'nm_dokter' => htmlspecialchars_array($dokter_info)['nm_dokter'] ?? '',
            'jk' => htmlspecialchars_array($dokter_info)['jk'] ?? '',
            'tmp_lahir' => htmlspecialchars_array($dokter_info)['tmp_lahir'] ?? '',
            'tgl_lahir' => htmlspecialchars_array($dokter_info)['tgl_lahir'] ?? '',
            'gol_drh' => htmlspecialchars_array($dokter_info)['gol_drh'] ?? '',
            'agama' => htmlspecialchars_array($dokter_info)['agama'] ?? '',
            'almt_tgl' => htmlspecialchars_array($dokter_info)['almt_tgl'] ?? '',
            'no_telp' => htmlspecialchars_array($dokter_info)['no_telp'] ?? '',
            'stts_nikah' => htmlspecialchars_array($dokter_info)['stts_nikah'] ?? '',
            'kd_sps' => htmlspecialchars_array($dokter_info)['kd_sps'] ?? '',
            'alumni' => htmlspecialchars_array($dokter_info)['alumni'] ?? '',
            'no_ijn_praktek' => htmlspecialchars_array($dokter_info)['no_ijn_praktek'] ?? '',
            'status' => htmlspecialchars_array($dokter_info)['status'] ?? ''
          ];
        }
      }
      
      echo $this->draw('medis.ralan.html', [
        'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'penilaian_medis_ralan' => htmlspecialchars_array($penilaian_medis_ralan),
        'pasien'  => htmlspecialchars_array($this->db('pasien')->where('no_rawat', revertNoRawat($no_rawat))->join('reg_periksa','pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray()),
        'dokter'  => htmlspecialchars_array($this->db('dokter')->where('no_rawat', revertNoRawat($no_rawat))->join('reg_periksa','dokter.kd_dokter=reg_periksa.kd_dokter')->oneArray()),
        'data_medisRalan' => htmlspecialchars_array($data_medisRalan)
      ]);
      exit();
    }

    public function getMedisRalanTampil($no_rawat)
    {
      echo $this->draw('medis.ralan.tampil.html', ['penilaian_medis_ralan' => htmlspecialchars_array($this->db('penilaian_medis_ralan')->where('no_rawat', revertNoRawat($no_rawat))->join('dokter', 'dokter.kd_dokter=penilaian_medis_ralan.kd_dokter')->toArray())]);
      exit();
    }

    public function postMedisRalan()
    {
      $_POST['kd_dokter'] = $this->core->getUserInfo('username', $_SESSION['mlite_user']);
      
      // Handle edit mode
      if(isset($_POST['mode']) && $_POST['mode'] == 'edit' && isset($_POST['original_tanggal'])) {
        $this->db('penilaian_medis_ralan')
          ->where('no_rawat', $_POST['no_rawat'])
          ->where('tanggal', $_POST['original_tanggal'])
          ->save([
          'kd_dokter'           =>  $_POST['kd_dokter'],
          'tanggal'             =>  $_POST['tanggal'],  
          'anamnesis'           =>  $_POST['anamnesis'],    
          'hubungan'            =>  $_POST['hubungan'],    
          'keluhan_utama'       =>  $_POST['keluhan_utama'],    
          'rps'                 =>  $_POST['rps'],    
          'rpd'                 =>  $_POST['rpd'],    
          'rpk'                 =>  $_POST['rpk'],    
          'rpo'                 =>  $_POST['rpo'],    
          'alergi'              =>  $_POST['alergi'],    
          'keadaan'             =>  $_POST['keadaan'],    
          'gcs'                 =>  $_POST['gcs'],    
          'kesadaran'           =>  $_POST['kesadaran'],    
          'td'                  =>  $_POST['td'],    
          'nadi'                =>  $_POST['nadi'],    
          'rr'                  =>  $_POST['rr'],    
          'suhu'                =>  $_POST['suhu'],    
          'spo'                 =>  $_POST['spo'],    
          'bb'                  =>  $_POST['bb'],    
          'tb'                  =>  $_POST['tb'],    
          'kepala'              =>  $_POST['kepala'],    
          'gigi'                =>  $_POST['gigi'],    
          'tht'                 =>  $_POST['tht'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'kulit'               =>  $_POST['kulit'],    
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'penunjang'           =>  $_POST['penunjang'] ,    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata'],    
          'konsulrujuk'         =>  $_POST['konsulrujuk']
        ]);
      } else if($this->db('penilaian_medis_ralan')->where('no_rawat', $_POST['no_rawat'])->where('kd_dokter', $_POST['kd_dokter'])->oneArray()) {
        $this->db('penilaian_medis_ralan')
          ->where('no_rawat', $_POST['no_rawat'])
          ->save([
          'kd_dokter'           =>  $_POST['kd_dokter'],
          'tanggal'             =>  $_POST['tanggal'],  
          'anamnesis'           =>  $_POST['anamnesis'],    
          'hubungan'            =>  $_POST['hubungan'],    
          'keluhan_utama'       =>  $_POST['keluhan_utama'],    
          'rps'                 =>  $_POST['rps'],    
          'rpd'                 =>  $_POST['rpd'],    
          'rpk'                 =>  $_POST['rpk'],    
          'rpo'                 =>  $_POST['rpo'],    
          'alergi'              =>  $_POST['alergi'],    
          'keadaan'             =>  $_POST['keadaan'],    
          'gcs'                 =>  $_POST['gcs'],    
          'kesadaran'           =>  $_POST['kesadaran'],    
          'td'                  =>  $_POST['td'],    
          'nadi'                =>  $_POST['nadi'],    
          'rr'                  =>  $_POST['rr'],    
          'suhu'                =>  $_POST['suhu'],    
          'spo'                 =>  $_POST['spo'],    
          'bb'                  =>  $_POST['bb'],    
          'tb'                  =>  $_POST['tb'],    
          'kepala'              =>  $_POST['kepala'],    
          'gigi'                =>  $_POST['gigi'],    
          'tht'                 =>  $_POST['tht'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'kulit'               =>  $_POST['kulit'],    
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'penunjang'           =>  $_POST['penunjang'] ,    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata'],    
          'konsulrujuk'         =>  $_POST['konsulrujuk']
        ]);
      } else {
        $this->db('penilaian_medis_ralan')->save([
          'no_rawat'            => $_POST['no_rawat'],
          'kd_dokter'           => $_POST['kd_dokter'],
          'tanggal'             =>  $_POST['tanggal'],    
          'anamnesis'           =>  $_POST['anamnesis'],    
          'hubungan'            =>  $_POST['hubungan'],    
          'keluhan_utama'       =>  $_POST['keluhan_utama'],    
          'rps'                 =>  $_POST['rps'],    
          'rpd'                 =>  $_POST['rpd'],    
          'rpk'                 =>  $_POST['rpk'],    
          'rpo'                 =>  $_POST['rpo'],    
          'alergi'              =>  $_POST['alergi'],    
          'keadaan'             =>  $_POST['keadaan'],    
          'gcs'                 =>  $_POST['gcs'],    
          'kesadaran'           =>  $_POST['kesadaran'],    
          'td'                  =>  $_POST['td'],    
          'nadi'                =>  $_POST['nadi'],    
          'rr'                  =>  $_POST['rr'],    
          'suhu'                =>  $_POST['suhu'],    
          'spo'                 =>  $_POST['spo'],    
          'bb'                  =>  $_POST['bb'],    
          'tb'                  =>  $_POST['tb'],    
          'kepala'              =>  $_POST['kepala'],    
          'gigi'                =>  $_POST['gigi'],    
          'tht'                 =>  $_POST['tht'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'kulit'               =>  $_POST['kulit'],     
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'penunjang'           =>  $_POST['penunjang'] ,    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata'],    
          'konsulrujuk'         =>  $_POST['konsulrujuk']
        ]);
      }
      exit();
    }

    public function postHapusmedisralan()
    {
      $this->db('penilaian_medis_ralan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tanggal', $_POST['tanggal'])
        ->delete();
      exit();
    }

    public function getSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'dokter_ralan', 'data']));
        }
        $this->assign['title'] = 'Pengaturan Modul Dokter Ralan';
        $this->assign['dokter_ralan'] = htmlspecialchars_array($this->settings('dokter_ralan'));
        return $this->draw('settings.html', ['settings' => htmlspecialchars_array($this->assign)]);
    }

    public function postSaveSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'dokter_ralan', 'data']));
        }
        foreach ($_POST['dokter_ralan'] as $key => $val) {
            $this->settings('dokter_ralan', $key, $val);
        }
        $this->notify('success', 'Pengaturan telah disimpan');
        redirect(url([ADMIN, 'dokter_ralan', 'settings']));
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/dokter_ralan/view/admin/surat.rujukan.html', true);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/dokter_ralan/view/admin/surat.sehat.html', true);
        exit();
    }

    public function getSuratPerawatan($no_rawat)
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
        $this->tpl->set('surat', $this->db('mlite_surat_perawatan')->where('no_rawat', revertNoRawat($no_rawat))->desc('id')->oneArray());
        $esignature = [];
        try {
            $esignature = $this->db('mlite_esignatures')
              ->where('ref_type', 'surat.perawatan')
              ->where('ref_id', $no_rawat)
              ->desc('id')
              ->oneArray();
        } catch (\Throwable $e) {
            $esignature = [];
        }
        $this->tpl->set('esignature', htmlspecialchars_array($esignature));
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/dokter_ralan/view/admin/surat.perawatan.html', true);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/dokter_ralan/view/admin/surat.sakit.html', true);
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
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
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
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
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
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratPerawatan()
    {
      $query = $this->db('mlite_surat_perawatan')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => $_POST['no_rawat'], 
        'no_rkm_medis' => $_POST['no_rkm_medis'], 
        'nm_pasien' => $_POST['nm_pasien'], 
        'tgl_lahir' => $_POST['tgl_lahir'], 
        'umur' => $_POST['umur'], 
        'jk' => $_POST['jk'], 
        'alamat' => $_POST['alamat'], 
        'tanggal_perawatan' => $_POST['tanggal_perawatan'], 
        'diagnosa' => $_POST['diagnosa'], 
        'keperluan' => $_POST['keperluan'], 
        'dokter' => $_POST['dokter'], 
        'petugas' => $_POST['petugas']
      ]);

      if($query) {
        $nomor_surat = ltrim($this->settings->get('settings.set_nomor_surat'));
        $nomor_surat = sprintf('%03s', ($nomor_surat + 1));
        $this->db('mlite_settings')->where('module', 'settings')->where('field', 'set_nomor_surat')->set('value', $nomor_surat)->update();
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = htmlspecialchars($query->errorInfo()['2'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSaveICD10()
    {
      $snomed_concept_id = trim((string) ($_POST['snomed_concept_id'] ?? ''));
      $snomed_term = trim((string) ($_POST['snomed_term'] ?? ''));
      $snomed_term = strip_tags($snomed_term);
      $snomed_term = str_replace(["\r", "\n", "\t"], ' ', $snomed_term);
      $snomed_term = preg_replace('/\s+/', ' ', $snomed_term);
      $snomed_term = trim(mb_substr($snomed_term, 0, 255));
      $_POST['status_penyakit'] = 'Baru';
      unset($_POST['nama'], $_POST['snomed_concept_id'], $_POST['snomed_term']);
      $this->db('diagnosa_pasien')->save($_POST);
      if ($snomed_concept_id !== '' && $snomed_term !== '' && $this->isValidSnomedConceptId($snomed_concept_id)) {
        $this->saveSnomedMappingICD(
          $_POST['no_rawat'],
          $_POST['kd_penyakit'],
          $snomed_concept_id,
          $snomed_term,
          $_POST['status_penyakit']
        );
      }
      exit();
    }  

    public function postHapusICD10()
    {
      $diagnosa = $this->db('diagnosa_pasien')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('prioritas', $_POST['prioritas'])
        ->oneArray();
      $this->db('diagnosa_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
      if ($diagnosa) {
        $masih_ada_diagnosa = $this->db('diagnosa_pasien')
          ->where('no_rawat', $_POST['no_rawat'])
          ->where('kd_penyakit', $diagnosa['kd_penyakit'])
          ->oneArray();
        if (!$masih_ada_diagnosa) {
          $this->db('mlite_mapping_snomed_icd')
            ->where('no_rawat', $_POST['no_rawat'])
            ->where('kd_penyakit', $diagnosa['kd_penyakit'])
            ->delete();
        }
      }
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
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kd_tindakan = trim((string) ($_POST['kode'] ?? ''));
      $snomed_concept_id = trim((string) ($_POST['snomed_concept_id'] ?? ''));
      $snomed_term = trim((string) ($_POST['snomed_term'] ?? ''));
      $snomed_term = strip_tags($snomed_term);
      $snomed_term = str_replace(["\r", "\n", "\t"], ' ', $snomed_term);
      $snomed_term = preg_replace('/\s+/', ' ', $snomed_term);
      $snomed_term = trim(mb_substr($snomed_term, 0, 255));
      unset($_POST['nama'], $_POST['snomed_concept_id'], $_POST['snomed_term']);
      $this->db('prosedur_pasien')->save($_POST);
      if ($no_rawat !== '' && $kd_tindakan !== '' && $snomed_concept_id !== '' && $snomed_term !== '' && $this->isValidSnomedConceptId($snomed_concept_id)) {
        $this->saveSnomedMappingICD9(
          $no_rawat,
          $kd_tindakan,
          $snomed_concept_id,
          $snomed_term
        );
      }
      exit();
    }

    public function postHapusICD9()
    {
      $prosedur = $this->db('prosedur_pasien')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('prioritas', $_POST['prioritas'])
        ->oneArray();
      $this->db('prosedur_pasien')->where('no_rawat', $_POST['no_rawat'])->where('prioritas', $_POST['prioritas'])->delete();
      if ($prosedur) {
        $masih_ada_prosedur = $this->db('prosedur_pasien')
          ->where('no_rawat', $_POST['no_rawat'])
          ->where('kode', $prosedur['kode'])
          ->oneArray();
        if (!$masih_ada_prosedur) {
          $this->db('mlite_mapping_snomed_icd9')
            ->where('no_rawat', $_POST['no_rawat'])
            ->where('kd_tindakan', $prosedur['kode'])
            ->delete();
        }
      }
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

      $mapping_snomeds = $this->db('mlite_mapping_snomed_icd')
        ->where('no_rawat', $no_rawat)
        ->asc('kd_penyakit')
        ->toArray();
      $mapping_snomed = [];
      foreach ($mapping_snomeds as $row_mapping_snomed) {
        $icd10 = $this->db('penyakit')->where('kd_penyakit', $row_mapping_snomed['kd_penyakit'])->oneArray();
        $row_mapping_snomed['nm_penyakit'] = $icd10 ? $icd10['nm_penyakit'] : '';
        $mapping_snomed[] = $row_mapping_snomed;
      }
      $mapping_snomeds_icd9 = $this->db('mlite_mapping_snomed_icd9')
        ->where('no_rawat', $no_rawat)
        ->asc('kd_tindakan')
        ->toArray();
      $mapping_snomed_icd9 = [];
      foreach ($mapping_snomeds_icd9 as $row_mapping_snomed_icd9) {
        $icd9 = $this->db('icd9')->where('kode', $row_mapping_snomed_icd9['kd_tindakan'])->oneArray();
        $row_mapping_snomed_icd9['nm_tindakan'] = $icd9 ? $icd9['deskripsi_panjang'] : '';
        $mapping_snomed_icd9[] = $row_mapping_snomed_icd9;
      }
      
      echo $this->draw('display.icd.html', [
          'diagnosa' => htmlspecialchars_array($diagnosa), 
          'prosedur' => htmlspecialchars_array($prosedur),
          'mapping_snomed' => htmlspecialchars_array($mapping_snomed),
          'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9)
      ]);
      exit();
    }

    public function postSaveMappingSnomedIcd()
    {
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kd_penyakit = trim((string) ($_POST['kd_penyakit'] ?? ''));
      $snomed_concept_id = trim((string) ($_POST['snomed_concept_id'] ?? ''));
      $snomed_term = trim((string) ($_POST['snomed_term'] ?? ''));
      $status_penyakit = trim((string) ($_POST['status_penyakit'] ?? 'Baru'));

      $isPayloadEmpty = ($no_rawat === '' || $kd_penyakit === '' || $snomed_concept_id === '' || $snomed_term === '');
      if ($isPayloadEmpty) {
        echo '0';
        exit();
      }

      if (!$this->isValidSnomedConceptId($snomed_concept_id)) {
        echo '0';
        exit();
      }

      if (!$this->db('diagnosa_pasien')->where('no_rawat', $no_rawat)->where('kd_penyakit', $kd_penyakit)->oneArray()) {
        echo '0';
        exit();
      }

      $this->saveSnomedMappingICD($no_rawat, $kd_penyakit, $snomed_concept_id, $snomed_term, $status_penyakit);
      echo '1';
      exit();
    }

    public function postHapusMappingSnomedIcd()
    {
      $id = (int) ($_POST['id'] ?? 0);
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));

      if ($id > 0 && $no_rawat !== '') {
        $this->db('mlite_mapping_snomed_icd')
          ->where('id', $id)
          ->where('no_rawat', $no_rawat)
          ->delete();
      }

      exit();
    }

    public function postSaveMappingSnomedIcd9()
    {
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kd_tindakan = trim((string) ($_POST['kd_tindakan'] ?? ''));
      $snomed_concept_id = trim((string) ($_POST['snomed_concept_id'] ?? ''));
      $snomed_term = trim((string) ($_POST['snomed_term'] ?? ''));

      $isPayloadEmpty = ($no_rawat === '' || $kd_tindakan === '' || $snomed_concept_id === '' || $snomed_term === '');
      if ($isPayloadEmpty) {
        echo '0';
        exit();
      }

      if (!$this->isValidSnomedConceptId($snomed_concept_id)) {
        echo '0';
        exit();
      }

      $prosedur_exists = (bool) $this->db('prosedur_pasien')
        ->where('no_rawat', $no_rawat)
        ->where('kode', $kd_tindakan)
        ->oneArray();
      if (!$prosedur_exists) {
        echo '0';
        exit();
      }

      $this->saveSnomedMappingICD9($no_rawat, $kd_tindakan, $snomed_concept_id, $snomed_term);
      echo '1';
      exit();
    }

    public function postHapusMappingSnomedIcd9()
    {
      $id = (int) ($_POST['id'] ?? 0);
      $no_rawat = trim((string) ($_POST['no_rawat'] ?? ''));

      if ($id > 0 && $no_rawat !== '') {
        $this->db('mlite_mapping_snomed_icd9')
          ->where('id', $id)
          ->where('no_rawat', $no_rawat)
          ->delete();
      }

      exit();
    }


    private function saveSnomedMappingICD($no_rawat, $kd_penyakit, $snomed_concept_id, $snomed_term, $status_penyakit = 'Baru')
    {
      $status_penyakit = in_array($status_penyakit, self::ALLOWED_STATUS_PENYAKIT, true) ? $status_penyakit : 'Baru';
      $data_mapping = [
        'no_rawat' => $no_rawat,
        'kd_penyakit' => $kd_penyakit,
        'snomed_concept_id' => $snomed_concept_id,
        'snomed_term' => $snomed_term,
        'status_penyakit' => $status_penyakit
      ];

      $mapping_tersimpan = $this->db('mlite_mapping_snomed_icd')
        ->where('no_rawat', $no_rawat)
        ->where('kd_penyakit', $kd_penyakit)
        ->where('snomed_concept_id', $snomed_concept_id)
        ->oneArray();

      if ($mapping_tersimpan) {
        $this->db('mlite_mapping_snomed_icd')->where('id', $mapping_tersimpan['id'])->save($data_mapping);
      } else {
        $this->db('mlite_mapping_snomed_icd')->save($data_mapping);
      }
    }

    private function saveSnomedMappingICD9($no_rawat, $kd_tindakan, $snomed_concept_id, $snomed_term)
    {
      $snomed_term = strip_tags((string) $snomed_term);
      $snomed_term = str_replace(["\r", "\n", "\t"], ' ', $snomed_term);
      $snomed_term = preg_replace('/\s+/', ' ', $snomed_term);
      $snomed_term = trim(mb_substr($snomed_term, 0, 255));
      $data_mapping = [
        'no_rawat' => $no_rawat,
        'kd_tindakan' => $kd_tindakan,
        'snomed_concept_id' => $snomed_concept_id,
        'snomed_term' => $snomed_term
      ];

      $mapping_tersimpan = $this->db('mlite_mapping_snomed_icd9')
        ->where('no_rawat', $no_rawat)
        ->where('kd_tindakan', $kd_tindakan)
        ->where('snomed_concept_id', $snomed_concept_id)
        ->oneArray();

      if ($mapping_tersimpan) {
        $this->db('mlite_mapping_snomed_icd9')->where('id', $mapping_tersimpan['id'])->save($data_mapping);
      } else {
        $this->db('mlite_mapping_snomed_icd9')->save($data_mapping);
      }
    }

    private function isValidSnomedConceptId($concept_id)
    {
      return preg_match('/^[1-9][0-9]{5,17}$/', (string) $concept_id) === 1;
    }

    private function extractJsonObjectFromText($text)
    {
      $raw = trim((string) $text);
      if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $raw, $matches) && isset($matches[1])) {
        $raw = trim($matches[1]);
      }

      $start = strpos($raw, '{');
      $end = strrpos($raw, '}');
      if ($start !== false && $end !== false && $end > $start) {
        $candidate = substr($raw, $start, $end - $start + 1);
        $decoded = json_decode($candidate, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
          return $decoded;
        }
      }

      $decoded = json_decode($raw, true);
      if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return $decoded;
      }

      return [];
    }

    public function postRujukanInternal()
    {
        try {
            $query = $this->db('mlite_rujukan_internal_poli')
                ->save([
                    'no_rawat' => $_POST['no_rawat'],
                    'kd_poli' => $_POST['kd_poli'],
                    'kd_dokter' => $_POST['kd_dokter'], 
                    'isi_rujukan' => $_POST['isi_rujukan'],
                ]);
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data rujukan internal berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data rujukan internal']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function postGetRujukanInternal()
    {
        $rujukan = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        if ($rujukan) {
            $rujukan['isi_rujukan'] = htmlspecialchars($rujukan['isi_rujukan'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $rujukan['jawab_rujukan'] = htmlspecialchars($rujukan['jawab_rujukan'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        echo json_encode(htmlspecialchars_array($rujukan));
        exit();
    }

    public function postHapusrujukaninternal()
    {
        try {
            // Get POST data
            $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';

            if (empty($no_rawat)) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            // Delete rujukan internal
            $result = $this->db('mlite_rujukan_internal_poli')->where('no_rawat', $no_rawat)->delete();

            if ($result) {
                echo json_encode(['status' => 'success', 'message' => 'Rujukan internal berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus rujukan internal atau data tidak ditemukan']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function postEditrujukaninternal()
    {
        try {
            // Get POST data
            $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : '';
            $jawab_rujukan = isset($_POST['jawab_rujukan']) ? $_POST['jawab_rujukan'] : '';

            if (empty($jawab_rujukan)) {
                echo json_encode(['status' => 'error', 'message' => 'Jawaban rujukan tidak boleh kosong']);
                exit();
            }

            // Update rujukan internal
            $data = [
                'jawab_rujukan' => $jawab_rujukan
            ];

            $result = $this->db('mlite_rujukan_internal_poli')
                ->where('no_rawat', $no_rawat)
                ->save($data);

            if ($result) {
                echo json_encode(['status' => 'success', 'message' => 'Rujukan internal berhasil diupdate']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal mengupdate rujukan internal']);
            }
        } catch (\Exception $e) {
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
        $this->assign = [];
        $poliklinik = $this->db('poliklinik')->where('status', '1')->toArray();
        $dokter = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['poliklinik'] = $poliklinik;
        $this->assign['dokter'] = $dokter;
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        echo $this->draw(MODULES.'/dokter_ralan/js/admin/dokter_ralan.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    public function getCss()
    {
        header('Content-type: text/css');
        echo $this->draw(MODULES.'/dokter_ralan/css/admin/dokter_ralan.css');
        exit();
    }

    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));
        $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'));

        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
        $this->core->addCSS(url('assets/css/soap_revision.css'));
        $this->core->addJS(url('assets/jscripts/soap_revision.js'));
        $this->core->addCSS(url([ADMIN, 'dokter_ralan', 'css']));
        $this->core->addJS(url([ADMIN, 'dokter_ralan', 'javascript']), 'footer');
    }

}
