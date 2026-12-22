<?php
namespace Plugins\Dokter_Igd;

use Systems\AdminModule;

class Admin extends AdminModule
{
    private const ALLOWED_STATUS_PENYAKIT = ['Baru', 'Lama'];
    protected array $assign = [];

    private $_uploads = WEBAPPS_PATH.'/berkasrawat/pages/upload';
    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Dokter IGD' => 'data',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Dokter IGD', 'url' => url([ADMIN, 'dokter_igd', 'data']), 'icon' => 'user-md', 'desc' => 'Daftar pasien dan pelayanan dokter IGD'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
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
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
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

        return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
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
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $page, $q);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $page=1, $q='')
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

        $igd = $this->settings('settings', 'igd');
        $params = [];
        $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.kd_poli = ?
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";
        $params[] = $igd;
        $params[] = $tgl_kunjungan;
        $params[] = $tgl_kunjungan_akhir;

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

        $pageBase = url([ADMIN, 'dokter_igd', 'data']);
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

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $this->assign['list'][] = $row;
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
            $cek_lab = $this->db('permintaan_lab')->where('no_rawat', $_POST['no_rawat'])->where('tgl_permintaan', date('Y-m-d'))->where('tgl_sampel', '<>', '0000-00-00')->where('status', 'ralan')->oneArray();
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
        ->where('kd_bangsal', $this->settings->get('farmasi.igd'))
        ->where('no_resep', $_POST['no_resep'])
        ->toArray();

      $racikan = $this->db('resep_dokter_racikan')
        ->where('no_resep', $_POST['no_resep'])
        ->toArray();

      foreach ($racikan as &$r) {
        $r['detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->join('gudangbarang', 'gudangbarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->where('kd_bangsal', $this->settings->get('farmasi.igd'))
          ->where('no_resep', $r['no_resep'])
          ->where('no_racik', $r['no_racik'])
          ->toArray();
      }

      $return = htmlspecialchars_array($return);
      foreach ($racikan as &$r) {
        $r['detail'] = htmlspecialchars_array($r['detail']);
      }
      echo $this->draw('copyresep.display.html', ['copy_resep' => htmlspecialchars_array($return), 'copy_resep_racikan' => htmlspecialchars_array($racikan)]);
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

      // Get list of no_resep that have racikan
      $resep_racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $resep_racikan_nos = array_column($resep_racikan_nos, 'no_resep');

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();
      
      // Filter out racikan
      $rows = array_filter($rows, function($row) use ($resep_racikan_nos) {
          return !in_array($row['no_resep'], $resep_racikan_nos);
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

      $rows_racikan = [];
      if (!empty($resep_racikan_nos)) {
        $rows_racikan = $this->db('resep_obat')
          ->select('resep_obat.*')
          ->select('dokter.nm_dokter')
          ->select('resep_dokter_racikan.nama_racik')
          ->select('resep_dokter_racikan.jml_dr')
          ->select('resep_dokter_racikan.aturan_pakai')
          ->select('resep_dokter_racikan.keterangan')
          ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
          ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
          ->where('no_rawat', $_POST['no_rawat'])
          ->in('resep_obat.no_resep', $resep_racikan_nos)
          ->group('resep_obat.no_resep')
          ->group('resep_obat.no_rawat')
          ->group('resep_obat.kd_dokter')
          ->group('resep_dokter_racikan.nama_racik')
          ->group('resep_dokter_racikan.jml_dr')
          ->group('resep_dokter_racikan.aturan_pakai')
          ->group('resep_dokter_racikan.keterangan')
          ->toArray();
      }
      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')->where('no_resep', $row['no_resep'])->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as $value) {
          $value['ralan'] = $value['jml'] * $value['dasar'];
          $jumlah_total_resep_racikan += floatval($value['ralan']);
        }
        $resep_racikan[] = $row;
      }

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

      // Get list of no_resep that have racikan
      $resep_racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $resep_racikan_nos = array_column($resep_racikan_nos, 'no_resep');

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ralan')
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();
      
      // Filter out racikan
      $rows = array_filter($rows, function($row) use ($resep_racikan_nos) {
          return !in_array($row['no_resep'], $resep_racikan_nos);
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

      // Get list of no_resep that have racikan
      $resep_racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $resep_racikan_nos = array_column($resep_racikan_nos, 'no_resep');
      
      $rows_racikan = [];
      if (!empty($resep_racikan_nos)) {
        $rows_racikan = $this->db('resep_obat')
          ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
          ->where('no_rawat', $_POST['no_rawat'])
          ->in('resep_obat.no_resep', $resep_racikan_nos)
          ->group('resep_obat.no_resep')
          ->group('resep_obat.no_rawat')
          ->group('resep_obat.kd_dokter')
          ->where('resep_obat.status', 'ralan')
          ->toArray();
      }
      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $row['nomor'] = $i++;
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')->where('no_resep', $row['no_resep'])->toArray();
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

    public function getDetailPermintaan($noorder, $kd_jenis_prw)
    {
      $rows = $this->db('permintaan_detail_permintaan_lab')->where('noorder', $noorder)->where('kd_jenis_prw', $kd_jenis_prw)->toArray();
      $detail_permintaan_lab = [];
      foreach ($rows as $row) {
        $row['template_laboratorium'] = $this->db('template_laboratorium')->where('kd_jenis_prw', $row['kd_jenis_prw'])->where('id_template', $row['id_template'])->oneArray();
        $detail_permintaan_lab[] = $row;
      }
      $this->tpl->set('detail', $detail_permintaan_lab);
      echo $this->tpl->draw(MODULES.'/dokter_igd/view/admin/details.html', true);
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

      $pdo = $this->db()->pdo();
      $current_user = $this->core->getUserInfo('username');
      $reg = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $stts_daftar = !empty($reg['stts_daftar']) ? $reg['stts_daftar'] : '-';
      $status_poli_reg = !empty($reg['status_poli']) ? $reg['status_poli'] : '-';
      $i = 1;
      $row['nama_petugas'] = '';
      $row['departemen_petugas'] = '';
      $rows = \Systems\Lib\SoapRevision::fetchSoapRows($pdo, 'pemeriksaan_ralan', $_POST['no_rawat'], true, 'ASC');
      $result = [];
      foreach ($rows as $row) {
        $row['nomor'] = $i++;
        $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
        $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
        $row['stts_daftar'] = !empty($row['stts_daftar']) ? $row['stts_daftar'] : $stts_daftar;
        $row['kasus_poli'] = !empty($row['kasus_poli']) ? $row['kasus_poli'] : $status_poli_reg;
        $row['status_poli'] = $row['kasus_poli'];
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

      $rows_ranap = \Systems\Lib\SoapRevision::fetchSoapRows($pdo, 'pemeriksaan_ranap', $_POST['no_rawat'], true, 'ASC');
      $result_ranap = [];
      foreach ($rows_ranap as $row) {
       $row['nomor'] = $i++;
       $row['nama_petugas'] = $this->core->getPegawaiInfo('nama',$row['nip']);
       $row['departemen_petugas'] = $this->core->getDepartemenInfo($this->core->getPegawaiInfo('departemen',$row['nip']));
       $row['stts_daftar'] = !empty($row['stts_daftar']) ? $row['stts_daftar'] : $stts_daftar;
       $row['kasus_poli'] = !empty($row['kasus_poli']) ? $row['kasus_poli'] : $status_poli_reg;
       $row['status_poli'] = $row['kasus_poli'];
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
      $result_all = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ralan', $result, $current_user);
      $result_ranap_all = \Systems\Lib\SoapRevision::enrichRows($this->core, 'pemeriksaan_ranap', $result_ranap, $current_user);
      $result_void = array_values(array_filter($result_all, function ($r) { return !empty($r['is_voided']); }));
      $result_ranap_void = array_values(array_filter($result_ranap_all, function ($r) { return !empty($r['is_voided']); }));
      $result_aktif = array_values(array_filter($result_all, function ($r) { return empty($r['is_voided']); }));
      $result_ranap_aktif = array_values(array_filter($result_ranap_all, function ($r) { return empty($r['is_voided']); }));
      $result = $result_all;
      $result_ranap = $result_ranap_all;
      $void_count = count($result_void);
      $void_ranap_count = count($result_ranap_void);

      echo $this->draw('soap.html', ['pemeriksaan' => htmlspecialchars_array($result), 'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap), 'pemeriksaan_aktif' => htmlspecialchars_array($result_aktif), 'pemeriksaan_ranap_aktif' => htmlspecialchars_array($result_ranap_aktif), 'pemeriksaan_void' => htmlspecialchars_array($result_void), 'pemeriksaan_ranap_void' => htmlspecialchars_array($result_ranap_void), 'void_count' => $void_count, 'void_ranap_count' => $void_ranap_count, 'current_user' => $current_user, 'diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur), 'mapping_snomed' => htmlspecialchars_array($mapping_snomed), 'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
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
      $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'dokter_igd', 'pemeriksaan_ralan', $_POST);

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
        'dokter_igd',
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
            'no_reg' => $this->core->setNoBooking($this->core->getUserInfo('username', null, true), $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']), $_POST['tanggal_rujukan']),
            'kd_pj' => $this->core->getRegPeriksaInfo('kd_pj', $_POST['no_rawat']),
            'limit_reg' => 0,
            'waktu_kunjungan' => $_POST['tanggal_datang'].' '.date('H:i:s'),
            'status' => 'Belum'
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
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.igd'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.igd'));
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
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.igd'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.igd'));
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
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["kd_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').': '.htmlspecialchars($row["nm_dokter"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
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
            $output .= '<li class="list-group-item link-class">'.htmlspecialchars($row["nip"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').': '.htmlspecialchars($row["nama"], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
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
            ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.igd'))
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

      // Get list of no_resep that have racikan
      $racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $racikan_nos = array_column($racikan_nos, 'no_resep');

      $rows = $this->db('resep_obat')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $no_rawat)
        ->where('resep_obat.status', 'ralan')
        ->group('resep_obat.no_resep')
        ->group('resep_obat.no_rawat')
        ->group('resep_obat.kd_dokter')
        ->toArray();

      // Filter out racikan from the main list
      $rows = array_filter($rows, function($row) use ($racikan_nos) {
          return !in_array($row['no_resep'], $racikan_nos);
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

      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;

      if (!empty($racikan_nos)) {
        $rows_racikan = $this->db('resep_obat')
          ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
          ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
          ->select('resep_obat.*, dokter.nm_dokter, resep_dokter_racikan.nama_racik, resep_dokter_racikan.jml_dr, resep_dokter_racikan.aturan_pakai')
          ->where('no_rawat', $no_rawat)
          ->where('resep_obat.status', 'ralan')
          ->in('resep_obat.no_resep', $racikan_nos)
          ->group('resep_obat.no_resep')
          ->group('resep_obat.no_rawat')
          ->group('resep_obat.kd_dokter')
          ->toArray();

        foreach ($rows_racikan as $row) {
          $row['nomor'] = $i++;
          $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')->where('no_resep', $row['no_resep'])->toArray();
          foreach ($row['resep_dokter_racikan_detail'] as $value) {
            $value['ralan'] = $value['jml'] * $value['dasar'];
            $jumlah_total_resep_racikan += floatval($value['ralan']);
          }
          $resep_racikan[] = $row;
        }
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
        'no_rawat' => htmlspecialchars($no_rawat, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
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

      echo $this->draw('odontogram.html', [
        'odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray()),
        'ohis' => htmlspecialchars_array($this->db('mlite_ohis')->where('no_rkm_medis', $no_rkm_medis)->toArray()),
        'odt' => $odt
      ]);
      exit();
    }

    public function getOdontogramTampil($no_rkm_medis)
    {
      echo $this->draw('odontogram.tampil.html', ['odontogram' => htmlspecialchars_array($this->db('mlite_odontogram')->where('no_rkm_medis', $no_rkm_medis)->toArray())]);
      exit();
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

    public function getLokalis($no_rawat)
    {
      $filename = 'lokalis_' . $no_rawat . '.png';
      $lokalis = UPLOADS . '/lokalis/' . $filename;
      if(!file_exists($lokalis)) {
        $filename = '';
      }
      echo $this->draw('lokalis.html', [
        'no_rawat' => htmlspecialchars(revertNorawat($no_rawat), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'lokalis' => htmlspecialchars($filename, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
      ]);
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
            $output .= '<li class="list-group-item link-class">'.$row["kd_penyakit"].': '.$row["nm_penyakit"].'</li>';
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
            $output .= '<li class="list-group-item link-class">'.$row["kode"].': '.$row["deskripsi_panjang"].'</li>';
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
  
      echo $this->draw('display.icd.html', ['diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur), 'mapping_snomed' => htmlspecialchars_array($mapping_snomed), 'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9)]);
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

      $icd9_exists = (bool) $this->db('icd9')->where('kode', $kd_tindakan)->oneArray();
      if (!$icd9_exists) {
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
        echo $this->draw(MODULES.'/dokter_igd/js/admin/dokter_igd.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    public function getCss()
    {
        header('Content-type: text/css');
        echo $this->draw(MODULES.'/dokter_igd/css/admin/dokter_igd.css');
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

    public function getMedisIgd($no_rawat)
    {
      $data_medisIgd['pemeriksaan_ralan'] = $this->db('pemeriksaan_ralan')->where('no_rawat', revertNoRawat($no_rawat))->oneArray();
      
      // Get existing penilaian_medis_igd data
      $penilaian_medis_igd = $this->db('penilaian_medis_igd')
        ->where('no_rawat', revertNoRawat($no_rawat))
        ->join('dokter', 'dokter.kd_dokter=penilaian_medis_igd.kd_dokter')
        ->oneArray();
      
      // If no penilaian_medis_igd data exists, use fallback from pemeriksaan_ralan
      if (empty($penilaian_medis_igd)) {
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
          
          // Create fallback data structure matching penilaian_medis_igd
          $penilaian_medis_igd = [
            'no_rawat' => revertNoRawat($no_rawat),
            'kd_dokter' => $current_dokter,
            'tanggal' => date('Y-m-d H:i:s'),
            'anamnesis' => 'Autoanamnesis',
            'hubungan' => '',
            'keluhan_utama' => $pemeriksaan_fallback['keluhan'] ?? '',
            'rps' => '',
            'rpd' => '',
            'rpk' => '',
            'rpo' => '',
            'alergi' => $pemeriksaan_fallback['alergi'] ?? '',
            'keadaan' => 'Sehat',
            'gcs' => $pemeriksaan_fallback['gcs'] ?? '',
            'kesadaran' => $pemeriksaan_fallback['kesadaran'] ?? 'Compos Mentis',
            'td' => $pemeriksaan_fallback['tensi'] ?? '',
            'nadi' => $pemeriksaan_fallback['nadi'] ?? '',
            'rr' => $pemeriksaan_fallback['respirasi'] ?? '',
            'suhu' => $pemeriksaan_fallback['suhu_tubuh'] ?? '',
            'spo' => $pemeriksaan_fallback['spo2'] ?? '',
            'bb' => $pemeriksaan_fallback['berat'] ?? '',
            'tb' => $pemeriksaan_fallback['tinggi'] ?? '',
            'kepala' => 'Normal',
            'mata' => 'Normal',
            'gigi' => 'Normal',
            'leher' => 'Normal',
            'thoraks' => 'Normal',
            'abdomen' => 'Normal',
            'genital' => 'Normal',
            'ekstremitas' => 'Normal',
            'ket_fisik' => '',
            'ket_lokalis' => '',
            'ekg' => '',
            'rad' => '',
            'lab' => '',
            'diagnosis' => '',
            'tata' => '',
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
      
      echo $this->draw('medis.igd.html', [
        'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', revertNoRawat($no_rawat))->oneArray()),
        'penilaian_medis_igd' => htmlspecialchars_array($penilaian_medis_igd),
        'pasien'  => htmlspecialchars_array($this->db('pasien')->where('no_rawat', revertNoRawat($no_rawat))->join('reg_periksa','pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray()),
        'dokter'  => htmlspecialchars_array($this->db('dokter')->where('no_rawat', revertNoRawat($no_rawat))->join('reg_periksa','dokter.kd_dokter=reg_periksa.kd_dokter')->oneArray()),
        'data_medisIgd' => htmlspecialchars_array($data_medisIgd)
      ]);
      exit();
    }

    public function getMedisIgdTampil($no_rawat)
    {
      echo $this->draw('medis.igd.tampil.html', ['penilaian_medis_igd' => htmlspecialchars_array($this->db('penilaian_medis_igd')->where('no_rawat', revertNoRawat($no_rawat))->join('dokter', 'dokter.kd_dokter=penilaian_medis_igd.kd_dokter')->toArray())]);
      exit();
    }

    public function postMedisIgd()
    {
      $_POST['kd_dokter'] = $this->core->getUserInfo('username', $_SESSION['mlite_user']);
      
      // Handle edit mode
      if(isset($_POST['mode']) && $_POST['mode'] == 'edit' && isset($_POST['original_tanggal'])) {
        $this->db('penilaian_medis_igd')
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
          'mata'                =>  $_POST['mata'],    
          'gigi'                =>  $_POST['gigi'],    
          'leher'               =>  $_POST['leher'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'ekg'                 =>  $_POST['ekg'],    
          'rad'                 =>  $_POST['rad'],    
          'lab'                 =>  $_POST['lab'],    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata']
        ]);
      } else if($this->db('penilaian_medis_igd')->where('no_rawat', $_POST['no_rawat'])->where('kd_dokter', $_POST['kd_dokter'])->oneArray()) {
        $this->db('penilaian_medis_igd')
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
          'mata'                =>  $_POST['mata'],    
          'gigi'                =>  $_POST['gigi'],    
          'leher'               =>  $_POST['leher'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'ekg'                 =>  $_POST['ekg'],    
          'rad'                 =>  $_POST['rad'],    
          'lab'                 =>  $_POST['lab'],    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata']
        ]);
      } else {
        $this->db('penilaian_medis_igd')->save([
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
          'mata'                =>  $_POST['mata'],    
          'gigi'                =>  $_POST['gigi'],    
          'leher'               =>  $_POST['leher'],    
          'thoraks'             =>  $_POST['thoraks'],    
          'abdomen'             =>  $_POST['abdomen'],    
          'genital'             =>  $_POST['genital'],    
          'ekstremitas'         =>  $_POST['ekstremitas'],    
          'ket_fisik'           =>  $_POST['ket_fisik'],    
          'ket_lokalis'         =>  $_POST['ket_lokalis'],    
          'ekg'                 =>  $_POST['ekg'],    
          'rad'                 =>  $_POST['rad'],    
          'lab'                 =>  $_POST['lab'],    
          'diagnosis'           =>  $_POST['diagnosis'],    
          'tata'                =>  $_POST['tata']
        ]);
      }
      exit();
    }

    public function postHapusmedisigd()
    {
      $this->db('penilaian_medis_igd')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tanggal', $_POST['tanggal'])
        ->delete();
      exit();
    }

    // ===== TRIASE IGD METHODS =====
    
    public function anyTriaseIgd()
    {
        if(isset($_POST['no_rawat'])) {
            $no_rawat = $_POST['no_rawat'];
            $no_rkm_medis = $_POST['no_rkm_medis'];
            $nm_pasien = $_POST['nm_pasien'];
            $tgl_registrasi = $_POST['tgl_registrasi'];
            
            // Cek apakah sudah ada data triase
            $triase_igd = $this->db('mlite_triase_igd')
                ->where('no_rawat', $no_rawat)
                ->oneArray();
            
            // Jika belum ada, buat data default
            if(!$triase_igd) {
                $triase_igd = [
                    'id_triase' => '',
                    'no_rawat' => $no_rawat,
                    'no_rkm_medis' => $no_rkm_medis,
                    'nm_pasien' => $nm_pasien,
                    'tgl_registrasi' => $tgl_registrasi,
                    'tgl_triase' => date('Y-m-d\TH:i'),
                    'petugas_id' => $this->core->getUserInfo('username', null, true),
                    'kesadaran' => '',
                    'airway' => '',
                    'breathing' => '',
                    'circulation' => '',
                    'tekanan_darah' => '',
                    'nadi' => '',
                    'respirasi' => '',
                    'suhu' => '',
                    'spo2' => '',
                    'gcs_e' => '',
                    'gcs_v' => '',
                    'gcs_m' => '',
                    'kategori' => '',
                    'skala_triase' => '',
                    'keluhan_utama' => '',
                    'diagnosa_awal' => ''
                ];
            } else {
                $triase_igd['nm_pasien'] = $nm_pasien;
                $triase_igd['tgl_registrasi'] = $tgl_registrasi;
                // Format datetime untuk input datetime-local
                if($triase_igd['tgl_triase']) {
                    $triase_igd['tgl_triase'] = date('Y-m-d\TH:i', strtotime($triase_igd['tgl_triase']));
                }
            }
            
            // Ambil data petugas untuk dropdown
            $petugas = $this->db('petugas')->where('status', '1')->toArray();
            
            echo $this->draw('triase_igd.html', [
                'triase_igd' => htmlspecialchars_array($triase_igd),
                'petugas' => $petugas
            ]);
        }
        exit();
    }
    
    public function postTriaseIgdSave()
    {
        try {
            // Validasi input required
            $required_fields = ['no_rawat', 'no_rkm_medis', 'tgl_triase', 'petugas_id', 'kesadaran_triase', 'airway', 'breathing', 'circulation', 'kategori'];
            foreach($required_fields as $field) {
                if(empty($_POST[$field])) {
                    throw new \Exception("Field {$field} harus diisi");
                }
            }
            
            // Prepare clean data array
            $data_to_save = [];
            
            // Copy only allowed fields
            $allowed_fields = ['no_rawat', 'no_rkm_medis', 'tgl_triase', 'petugas_id', 'kesadaran', 'airway', 'breathing', 'circulation', 'tekanan_darah', 'nadi', 'respirasi', 'suhu', 'spo2', 'gcs_e', 'gcs_v', 'gcs_m', 'kategori', 'skala_triase', 'keluhan_utama', 'diagnosa_awal'];
            
            foreach($allowed_fields as $field) {
                if(isset($_POST[$field]) && $_POST[$field] !== '') {
                    $data_to_save[$field] = $_POST[$field];
                }
            }
            
            // Handle kesadaran_triase mapping
            if(isset($_POST['kesadaran_triase'])) {
                $data_to_save['kesadaran'] = $_POST['kesadaran_triase'];
            }
            
            // Format datetime
            if(isset($data_to_save['tgl_triase'])) {
                $data_to_save['tgl_triase'] = date('Y-m-d H:i:s', strtotime($data_to_save['tgl_triase']));
            }
            
            // Remove null timestamp fields and let MySQL handle them
            unset($data_to_save['created_at']);
            // unset($data_to_save['updated_at']);
            $data_to_save['updated_at'] = date('Y-m-d H:i:s');
            
            // Use direct SQL approach to bypass framework timestamp behavior
            if(!empty($_POST['id_triase'])) {
                // Update data yang sudah ada
                $fields = array_keys($data_to_save);
                $set_clause = [];
                foreach($fields as $field) {
                    $set_clause[] = "`{$field}` = :{$field}";
                }
                $sql = "UPDATE mlite_triase_igd SET " . implode(', ', $set_clause) . " WHERE id_triase = :id_triase";
                
                // Add id_triase to data for WHERE clause
                $data_to_save['id_triase'] = $_POST['id_triase'];
                
                $stmt = $this->db()->pdo()->prepare($sql);
                $query = $stmt->execute($data_to_save);
                $message = 'Data triase berhasil diupdate';
            } else {
                // Insert data baru
                $fields = array_keys($data_to_save);
                $placeholders = ':' . implode(', :', $fields);
                $escaped_fields = [];
                foreach ($fields as $f) {
                    $escaped_fields[] = "`$f`";
                }
                $sql = "INSERT INTO mlite_triase_igd (" . implode(', ', $escaped_fields) . ") VALUES (" . $placeholders . ")";
                
                $stmt = $this->db()->pdo()->prepare($sql);
                $query = $stmt->execute($data_to_save);
                $message = 'Data triase berhasil disimpan';
            }
            
            if($query) {
                $data['status'] = 'success';
                $data['msg'] = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } else {
                $data['status'] = 'error';
                $data['msg'] = 'Gagal menyimpan data triase';
            }
            
        } catch(\Exception $e) {
            $data['status'] = 'error';
            $data['msg'] = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        
        echo json_encode(htmlspecialchars_array($data));
        exit();
    }
    
    public function postTriaseIgdDelete()
    {
        try {
            if(empty($_POST['no_rawat'])) {
                throw new \Exception('No rawat tidak boleh kosong');
            }
            
            $query = $this->db('mlite_triase_igd')
                ->where('no_rawat', $_POST['no_rawat'])
                ->delete();
            
            if($query) {
                $data['status'] = 'success';
                $data['msg'] = 'Data triase berhasil dihapus';
            } else {
                $data['status'] = 'error';
                $data['msg'] = 'Gagal menghapus data triase';
            }
            
        } catch(\Exception $e) {
            $data['status'] = 'error';
            $data['msg'] = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        
        echo json_encode(htmlspecialchars_array($data));
        exit();
    }
    
    public function postTriaseIgdView()
    {
        if(isset($_POST['no_rawat'])) {
            $triase_igd = $this->db('mlite_triase_igd')
                ->join('petugas', 'petugas.nip=mlite_triase_igd.petugas_id')
                ->join('pasien', 'pasien.no_rkm_medis=mlite_triase_igd.no_rkm_medis')
                ->where('mlite_triase_igd.no_rawat', $_POST['no_rawat'])
                ->oneArray();
            
            if($triase_igd) {
                $triase_igd['nama_petugas'] = $triase_igd['nama'];
                // Pastikan nm_pasien tersedia, jika tidak ada berikan fallback
                if(empty($triase_igd['nm_pasien'])) {
                    $triase_igd['nm_pasien'] = 'Nama Pasien Tidak Ditemukan';
                }
                // Hitung total GCS
                $total_gcs = ($triase_igd['gcs_e'] ?? 0) + ($triase_igd['gcs_v'] ?? 0) + ($triase_igd['gcs_m'] ?? 0);
                $triase_igd['total_gcs'] = $total_gcs > 0 ? $total_gcs : '-';
                
                echo $this->draw('triase_igd_view.html', ['triase_igd' => htmlspecialchars_array($triase_igd)]);
            } else {
                echo '<div class="alert alert-warning">Data triase tidak ditemukan</div>';
            }
        }
        exit();
    }
    
    public function postSimpanLokalis()
    {
        $img = $_POST['image'] ?? '';
        $no_rawat = $_POST['no_rawat'] ?? '';
        $no_rawat = convertNoRawat($no_rawat);

        if (!$img) {
            http_response_code(400);
            exit('Data kosong');
        }

        $img = str_replace('data:image/png;base64,', '', $img);
        $img = base64_decode($img);

        if(!is_dir(UPLOADS . '/lokalis/')) {
            mkdir(UPLOADS . '/lokalis/', 0755, true);
        }

        $filename = 'lokalis_' . $no_rawat . '.png';
        file_put_contents(UPLOADS . '/lokalis/' . $filename, $img);

        echo json_encode([
            'status' => 'ok',
            'file' => $filename
        ]);
        exit;
    }


    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
        $this->core->addCSS(url('assets/css/soap_revision.css'));
        $this->core->addJS(url('assets/jscripts/soap_revision.js'));
        $this->core->addCSS(url([ADMIN, 'dokter_igd', 'css']));
        $this->core->addJS(url([ADMIN, 'dokter_igd', 'javascript']), 'footer');
    }

}
