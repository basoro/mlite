<?php
namespace Plugins\Apotek_Ranap;

use Systems\AdminModule;

class Admin extends AdminModule
{
    protected $assign = [];

    protected function isBillingParsialEnabled()
    {
        $val = $this->settings->get('settings.billing_parsial');
        if ($val === null || $val === '') {
            return true;
        }
        return ((string) $val) === 'true';
    }

    protected function getDrugTaxPercent()
    {
        $taxPercent = $this->settings->get('farmasi.pajak_obat_persen');
        $taxPercent = is_numeric($taxPercent) ? (float) $taxPercent : 0;

        return max(0, min(100, $taxPercent));
    }

    protected function calculateDrugUnitPrice($basePrice)
    {
        $basePrice = (float) $basePrice;
        return round($basePrice + (($basePrice * $this->getDrugTaxPercent()) / 100), 2);
    }

    protected function calculateDrugSubtotal($basePrice, $quantity)
    {
        return round($this->calculateDrugUnitPrice($basePrice) * (float) $quantity, 2);
    }

    protected function calculateDrugGrandTotal($basePrice, $quantity, $embalase = 0, $tuslah = 0)
    {
        return round(
            $this->calculateDrugSubtotal($basePrice, $quantity) + (float) $embalase + (float) $tuslah,
            2
        );
    }

    protected function getParsialPaidTotalObat($noRawat)
    {
        try {
            $stmt = $this->core->db()->pdo()->prepare("SELECT COALESCE(SUM(d.jumlah_alokasi), 0) AS total
              FROM mlite_billing_pembayaran_detail d
              INNER JOIN mlite_billing_pembayaran h ON h.id = d.pembayaran_id
              WHERE h.no_rawat = ? AND d.kelompok = 'OBAT'");
            $stmt->execute([(string) $noRawat]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            return (float) ($row['total'] ?? 0);
        } catch (\Exception $e) {
            return 0;
        }
    }

    protected function getParsialHistoryObat($noRawat)
    {
        try {
            $stmt = $this->core->db()->pdo()->prepare("SELECT h.id, h.tgl_bayar, h.jam_bayar, h.metode, h.id_user, h.keterangan,
              COALESCE(SUM(d.jumlah_alokasi), 0) AS jumlah_obat
              FROM mlite_billing_pembayaran h
              INNER JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id = h.id AND d.kelompok = 'OBAT'
              WHERE h.no_rawat = ?
              GROUP BY h.id
              ORDER BY h.tgl_bayar DESC, h.jam_bayar DESC, h.id DESC");
            $stmt->execute([(string) $noRawat]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Apotek Ranap' => 'data',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Apotek Ranap', 'url' => url([ADMIN, 'apotek_ranap', 'data']), 'icon' => 'shopping-cart', 'desc' => 'Daftar pasien dan pelayanan apotek rawat inap'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyData()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if(isset($_POST['periode_rawat_inap'])) {
          $tgl_kunjungan = $_POST['periode_rawat_inap'];
        }
        if(isset($_POST['periode_rawat_inap_akhir'])) {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_inap_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        // Tautan paginasi membuka manage?tgl_awal=...&page=N
        if(isset($_GET['tgl_awal']) && $_GET['tgl_awal'] != '') {
          $tgl_kunjungan = $_GET['tgl_awal'];
        }
        if(isset($_GET['tgl_akhir']) && $_GET['tgl_akhir'] != '') {
          $tgl_kunjungan_akhir = $_GET['tgl_akhir'];
        }
        if(isset($_GET['status_pulang'])) {
          $status_periksa = $_GET['status_pulang'];
        }
        $q = isset($_GET['q']) ? (string) $_GET['q'] : (isset($_POST['q']) ? (string) $_POST['q'] : '');
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $page, $q);

        // Tautan dari modul lain dapat membawa ?no_rawat=... agar layanan obat
        // pasien tersebut langsung dibuka.
        $this->assign['auto_no_rawat'] = '';
        $this->assign['auto_no_rkm_medis'] = '';
        $this->assign['auto_nm_pasien'] = '';
        if (isset($_GET['no_rawat']) && $_GET['no_rawat'] !== '') {
            $autoReg = $this->db('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                ->where('reg_periksa.no_rawat', $_GET['no_rawat'])
                ->where('reg_periksa.status_lanjut', 'Ranap')
                ->oneArray();
            if (!empty($autoReg)) {
                $this->assign['auto_no_rawat'] = $autoReg['no_rawat'];
                $this->assign['auto_no_rkm_medis'] = $autoReg['no_rkm_medis'];
                $this->assign['auto_nm_pasien'] = $autoReg['nm_pasien'];
            }
        }

        return $this->draw('manage.html', ['rawat_inap' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim)]);
    }

    public function anyDisplay()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';

        if (isset($_POST['periode_rawat_inap']) && trim((string) $_POST['periode_rawat_inap']) !== '') {
          $tgl_kunjungan = $_POST['periode_rawat_inap'];
        }
        if (isset($_POST['periode_rawat_inap_akhir']) && trim((string) $_POST['periode_rawat_inap_akhir']) !== '') {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_inap_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $page = isset($_POST['page']) ? (int) $_POST['page'] : (isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $q = isset($_POST['q']) ? (string) $_POST['q'] : (isset($_GET['q']) ? (string) $_GET['q'] : '');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $page, $q);
        echo $this->draw('display.html', ['rawat_inap' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim)]);
        exit();
    }

    public function _Display($tgl_masuk='', $tgl_masuk_akhir='', $status_pulang='', $page=1, $q='')
    {
        ini_set('memory_limit', '512M');
        $this->_addHeaderFiles();

        $this->assign['kamar'] = $this->db('kamar')->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')->where('statusdata', '1')->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';

        $bangsal = str_replace(",","','", $this->core->getUserInfo('cap', null, true));

        $params = [];
        $sql = "SELECT
            kamar_inap.*,
            reg_periksa.*,
            pasien.*,
            kamar.*,
            bangsal.*,
            penjab.*
          FROM
            kamar_inap,
            reg_periksa,
            pasien,
            kamar,
            bangsal,
            penjab
          WHERE
            kamar_inap.no_rawat=reg_periksa.no_rawat
          AND
            reg_periksa.no_rkm_medis=pasien.no_rkm_medis
          AND
            kamar_inap.kd_kamar=kamar.kd_kamar
          AND
            bangsal.kd_bangsal=kamar.kd_bangsal
          AND
            reg_periksa.kd_pj=penjab.kd_pj";

        if ($this->core->getUserInfo('role') != 'admin') {
          $sql .= " AND bangsal.kd_bangsal IN ('$bangsal')";
        }
        if($status_pulang == '') {
          $sql .= " AND kamar_inap.stts_pulang = '-'";
        }
        if($status_pulang == 'all' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.stts_pulang = '-' AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }
        if($status_pulang == 'masuk' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.tgl_masuk BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }
        if($status_pulang == 'pulang' && $tgl_masuk !== '' && $tgl_masuk_akhir !== '') {
          $sql .= " AND kamar_inap.tgl_keluar BETWEEN ? AND ?";
          $params[] = $tgl_masuk;
          $params[] = $tgl_masuk_akhir;
        }

        // Kata kunci disaring di SQL agar mencakup seluruh halaman, bukan hanya
        // 50 baris yang sedang tampil.
        $q = trim((string) $q);
        if (mb_strlen($q) > 50) {
          $q = mb_substr($q, 0, 50);
        }
        if ($q !== '') {
          $sql .= " AND (pasien.nm_pasien LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR kamar_inap.no_rawat LIKE ? OR bangsal.nm_bangsal LIKE ? OR kamar.kd_kamar LIKE ?)";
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
          . " ORDER BY kamar_inap.tgl_masuk DESC, kamar_inap.jam_masuk DESC, kamar_inap.no_rawat DESC"
          . ' LIMIT ' . $perpage . ' OFFSET ' . $offset);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $this->assign['total_rows'] = $totalRows;
        $this->assign['page'] = $page;
        $this->assign['perpage'] = $perpage;
        $this->assign['total_pages'] = $totalPages;
        $this->assign['q'] = $q;
        $this->assign['status_periksa'] = $status_pulang;

        $pageBase = url([ADMIN, 'apotek_ranap', 'data']);
        $pageQuery = [
          'tgl_awal' => $tgl_masuk,
          'tgl_akhir' => $tgl_masuk_akhir
        ];
        if ($status_pulang !== '') {
          $pageQuery['status_pulang'] = $status_pulang;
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

        // Dokter DPJP seluruh baris halaman ini diambil sekaligus dalam satu query
        // (bukan satu query per baris).
        $dokterPerRawat = [];
        $noRawatHalaman = [];
        foreach ($rows as $row) {
          if (isset($row['no_rawat']) && $row['no_rawat'] !== '') {
            $noRawatHalaman[$row['no_rawat']] = true;
          }
        }
        if (!empty($noRawatHalaman)) {
          $placeholders = implode(',', array_fill(0, count($noRawatHalaman), '?'));
          $stmtDokter = $this->db()->pdo()->prepare(
            "SELECT dpjp_ranap.no_rawat, dokter.kd_dokter, dokter.nm_dokter
               FROM dpjp_ranap
               JOIN dokter ON dokter.kd_dokter = dpjp_ranap.kd_dokter
              WHERE dpjp_ranap.no_rawat IN ($placeholders)"
          );
          $stmtDokter->execute(array_keys($noRawatHalaman));
          foreach ($stmtDokter->fetchAll(\PDO::FETCH_ASSOC) as $dokterRow) {
            $dokterPerRawat[$dokterRow['no_rawat']][] = $dokterRow;
          }
        }

        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $row['dokter'] = isset($dokterPerRawat[$row['no_rawat']]) ? $dokterPerRawat[$row['no_rawat']] : [];
          $this->assign['list'][] = $row;
        }

    }

    public function postSaveDetail()
    {

      if($_POST['kat'] == 'obat') {
        $embalase = isset($_POST['embalase']) ? $_POST['embalase'] : 0;
        $tuslah = isset($_POST['tuslah']) ? $_POST['tuslah'] : 0;
        $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $_POST['kd_jenis_prw'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
        $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
        $get_databarang = $this->db('databarang')->where('kode_brng', $_POST['kd_jenis_prw'])->oneArray();

        // Alokasi FEFO per batch; harga mengikuti batch yang dikeluarkan
        $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
        $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $_POST['kd_jenis_prw'], $this->settings->get('farmasi.deporanap'), (float)$_POST['jml']);
        foreach ($portions as &$portion) {
          if ((float)$portion['h_beli'] <= 0) {
            $portion['h_beli'] = (float) ($get_databarang['h_beli'] ?? 0);
          }
        }
        unset($portion);
        if (!$terapkanBatch) {
          $jual_master = (float) ($get_databarang['dasar'] ?? 0);
          $portions = [[
            'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
            'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
            'h_beli' => $jual_master,
            'expire' => null,
            'jml' => (float) $_POST['jml'],
          ]];
        }
        $keluar = 0;
        foreach ($portions as $portion) {
          $keluar += (float) $portion['jml'];
        }

        $this->db('gudangbarang')
          ->where('kode_brng', $_POST['kd_jenis_prw'])
          ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
          ->update([
            'stok' => $get_gudangbarang['stok'] - $keluar
          ]);

        foreach ($portions as $portion) {
          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $_POST['kd_jenis_prw'],
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $portion['jml'],
              'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $_POST['tgl_perawatan'],
              'jam' => $_POST['jam_rawat'],
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => $portion['no_batch'],
              'no_faktur' => $portion['no_faktur'],
              'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
            ]);

          $this->db('detail_pemberian_obat')
            ->save([
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam' => $_POST['jam_rawat'],
              'no_rawat' => $_POST['no_rawat'],
              'kode_brng' => $_POST['kd_jenis_prw'],
              'h_beli' => $portion['h_beli'],
              'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
              'jml' => $portion['jml'],
              'embalase' => $embalase,
              'tuslah' => $tuslah,
              'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
              'status' => 'Ranap',
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'no_batch' => $portion['no_batch'],
              'no_faktur' => $portion['no_faktur']
            ]);
        }

        $this->db('aturan_pakai')
          ->save([
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'no_rawat' => $_POST['no_rawat'],
            'kode_brng' => $_POST['kd_jenis_prw'],
            'aturan' => $_POST['aturan_pakai']
          ]);
      }

      if($_POST['kat'] == 'racikan') {
        $no_racik = $this->db('obat_racikan')->where('no_rawat', $_POST['no_rawat'])->where('tgl_perawatan', $_POST['tgl_perawatan'])->count();
        $no_racik = $no_racik+1;
        $this->db('obat_racikan')
          ->save([
            'tgl_perawatan' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'no_rawat' => $_POST['no_rawat'],
            'no_racik' => $no_racik,
            'nama_racik' => $_POST['nama_racik'],
            'kd_racik' => $_POST['kd_jenis_prw'],
            'jml_dr' => $_POST['jml'],
            'aturan_pakai' => $_POST['aturan_pakai'],
            'keterangan' => $_POST['keterangan']
          ]);
        
        $kode_brng_arr = json_decode($_POST['kode_brng'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $kode_brng_arr = json_decode(stripslashes($_POST['kode_brng']), true);
        }
        
        $kandungan_arr = json_decode($_POST['kandungan'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $kandungan_arr = json_decode(stripslashes($_POST['kandungan']), true);
        }

        if (is_array($kode_brng_arr)) {
            for ($i = 0; $i < count($kode_brng_arr); $i++) {
              $kode_brng_val = $kode_brng_arr[$i]['value'];
              $kandungan_val = isset($kandungan_arr[$i]['value']) ? floatval($kandungan_arr[$i]['value']) : 0;

              $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $kode_brng_val)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
              $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
              $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_val)->oneArray();
              
              $kapasitas_nilai = isset($kapasitas['kapasitas']) && $kapasitas['kapasitas'] > 0 ? $kapasitas['kapasitas'] : 1;
              
              $jml = $_POST['jml'] * $kandungan_val;
              $jml = round(($jml/$kapasitas_nilai), 1);

              // Alokasi FEFO per batch
              $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
              $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $kode_brng_val, $this->settings->get('farmasi.deporanap'), (float)$jml);
              foreach ($portions as &$portion) {
                if ((float)$portion['h_beli'] <= 0) {
                  $portion['h_beli'] = (float) ($kapasitas['h_beli'] ?? 0);
                }
              }
              unset($portion);
              if (!$terapkanBatch) {
                $jual_master = (float) ($kapasitas['dasar'] ?? 0);
                $portions = [[
                  'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
                  'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
                  'h_beli' => $jual_master,
                  'expire' => null,
                  'jml' => (float) $jml,
                ]];
              }
              $keluar = 0;
              foreach ($portions as $portion) {
                $keluar += (float) $portion['jml'];
              }
    
              $this->db('gudangbarang')
              ->where('kode_brng', $kode_brng_val)
              ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
              ->update([
                'stok' => $get_gudangbarang['stok'] - $keluar
              ]);

              foreach ($portions as $portion) {
              $this->db('riwayat_barang_medis')
                ->save([
                  'kode_brng' => $kode_brng_val,
                  'stok_awal' => $get_gudangbarang['stok'],
                  'masuk' => '0',
                  'keluar' => $portion['jml'],
                  'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
                  'posisi' => 'Pemberian Obat',
                  'tanggal' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'petugas' => $this->core->getUserInfo('fullname', null, true),
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'status' => 'Simpan',
                  'no_batch' => $portion['no_batch'],
                  'no_faktur' => $portion['no_faktur'],
                  'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
                ]);

              $this->db('detail_pemberian_obat')
                ->save([
                  'tgl_perawatan' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'no_rawat' => $_POST['no_rawat'],
                  'kode_brng' => $kode_brng_val,
                  'h_beli' => $portion['h_beli'],
                  'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
                  'jml' => $portion['jml'],
                  'embalase' => $this->settings->get('farmasi.embalase'),
                  'tuslah' => $this->settings->get('farmasi.tuslah'),
                  'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
                  'status' => 'Ranap',
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'no_batch' => $portion['no_batch'],
                  'no_faktur' => $portion['no_faktur']
                ]);
              }

              $this->db('detail_obat_racikan')
                ->save([
                  'tgl_perawatan' => $_POST['tgl_perawatan'],
                  'jam' => $_POST['jam_rawat'],
                  'no_rawat' => $_POST['no_rawat'],
                  'no_racik' => $no_racik,
                  'kode_brng' => $kode_brng_val
                ]);          
    
            }
        }        
      }

      exit();
    }

    public function postValidasiResep()
    {
      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      if($_POST['penyerahan'] == 'penyerahan') {
        $this->db('resep_obat')->where('no_resep', $_POST['no_resep'])->save(['tgl_penyerahan' => $tgl_rawat, 'jam_penyerahan' => $jam_rawat]);
      } else {
        // Validasi dijalankan dalam satu transaksi: bila ada kegagalan di tengah
        // (mis. bentrok primary key), seluruh perubahan stok & tagihan ikut
        // dibatalkan agar resep tidak tersangkut setengah jadi.
        $pdo = $this->db()->pdo();
        $transaksi_validasi = !$pdo->inTransaction();
        if ($transaksi_validasi) {
          $pdo->beginTransaction();
        }
        try {
        $get_resep_dokter_nonracikan = $this->db('resep_dokter')
          ->select([
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->where('no_resep', $_POST['no_resep'])
          ->toArray();
        $get_resep_dokter_racikan = $this->db('resep_dokter_racikan')
          ->select([
              'no_racik' => 'resep_dokter_racikan.no_racik',
              'nama_racik' => 'resep_dokter_racikan.nama_racik',
              'kd_racik' => 'resep_dokter_racikan.kd_racik',
              'jml_dr' => 'resep_dokter_racikan.jml_dr',
              'keterangan' => 'resep_dokter_racikan.keterangan',
              'kode_brng' => 'kode_brng',
              'jml' => 'jml',
              'aturan_pakai' => 'aturan_pakai'
            ])
          ->join('resep_dokter_racikan_detail', 'resep_dokter_racikan_detail.no_resep=resep_dokter_racikan.no_resep AND resep_dokter_racikan.no_racik=resep_dokter_racikan_detail.no_racik')
          ->where('resep_dokter_racikan.no_resep', $_POST['no_resep'])
          ->toArray();
        $get_resep_dokter = array_merge($get_resep_dokter_nonracikan, $get_resep_dokter_racikan);

        // Obat yang sama bisa tercatat lebih dari sekali dalam satu resep
        // (diresepkan berulang, atau terbagi di beberapa grup racikan).
        // Jumlahnya dijumlahkan agar stok & tagihan dikeluarkan hanya sekali
        // dan tidak bentrok primary key pada detail_pemberian_obat/aturan_pakai.
        $jumlah_per_barang = [];
        foreach ($get_resep_dokter as $item) {
          $kd = $item['kode_brng'];
          $jumlah_per_barang[$kd] = (isset($jumlah_per_barang[$kd]) ? $jumlah_per_barang[$kd] : 0) + (float) $item['jml'];
        }
        $sudah_ditagih = [];

        if(!empty($get_resep_dokter_racikan)) {
            // Group by no_racik to avoid duplicate inserts
            $racikan_unique = [];
            foreach ($get_resep_dokter_racikan as $row) {
                if (!isset($racikan_unique[$row['no_racik']])) {
                    $racikan_unique[$row['no_racik']] = $row;
                }
            }
            
            foreach ($racikan_unique as $racikan) {
                $this->db('obat_racikan')->save(
                    [
                        'tgl_perawatan' => $tgl_rawat,
                        'jam' => $jam_rawat,
                        'no_rawat' => $_POST['no_rawat'],
                        'no_racik' => htmlspecialchars_array($racikan)['no_racik'],
                        'nama_racik' => htmlspecialchars_array($racikan)['nama_racik'],
                        'kd_racik' => htmlspecialchars_array($racikan)['kd_racik'],
                        'jml_dr' => htmlspecialchars_array($racikan)['jml_dr'],
                        'aturan_pakai' => htmlspecialchars_array($racikan)['aturan_pakai'],
                        'keterangan' => htmlspecialchars_array($racikan)['keterangan']
                    ]
                );
            }
        }

        $embalaseData = isset($_POST['embalase']) ? json_decode($_POST['embalase'], true) : [];
        $tuslahData = isset($_POST['tuslah']) ? json_decode($_POST['tuslah'], true) : [];
        $jumlahData = isset($_POST['jumlah']) ? json_decode($_POST['jumlah'], true) : [];
        $kandunganData = isset($_POST['kandungan']) ? json_decode($_POST['kandungan'], true) : [];

        foreach ($get_resep_dokter as $item) {

          $kd_barang = $item['kode_brng'];
          $baris_pertama = !isset($sudah_ditagih[$kd_barang]);
          $sudah_ditagih[$kd_barang] = true;

          // $jumlah_grup = jumlah baris/grup ini, $jumlah = jumlah total per obat
          // (dipakai untuk pengeluaran stok & tagihan).
          $jumlah_grup = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $item['jml'];
          $jumlah = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $jumlah_per_barang[$kd_barang];
          $kandungan = isset($kandunganData[$item['kode_brng']]) ? $kandunganData[$item['kode_brng']] : (isset($item['kandungan']) ? $item['kandungan'] : 0);

          if(isset($item['no_racik'])) {
             $jumlah_racik = isset($item['jml_dr']) ? $item['jml_dr'] : (isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml']);
             $jumlah = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $jumlah_per_barang[$kd_barang];
          }

          // Baris kembar (obat sama pada resep/racikan lain): stok & tagihan sudah
          // dihitung di baris pertama, sisanya hanya pembaruan data racikan grup ini.
          if (!$baris_pertama) {
            if (isset($item['no_racik'])) {
              $this->db('resep_dokter_racikan')
                ->where('no_resep', $_POST['no_resep'])
                ->where('no_racik', $item['no_racik'])
                ->update([
                  'jml_dr' => $jumlah_racik
                ]);
              $this->db('resep_dokter_racikan_detail')
                ->where('no_resep', $_POST['no_resep'])
                ->where('no_racik', $item['no_racik'])
                ->where('kode_brng', $item['kode_brng'])
                ->update([
                  'jml' => $jumlah_grup,
                  'kandungan' => $kandungan
                ]);
              $this->db('detail_obat_racikan')
                ->save([
                  'tgl_perawatan' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'no_rawat' => $_POST['no_rawat'],
                  'no_racik' => $item['no_racik'],
                  'kode_brng' => $item['kode_brng']
                ]);
            }
            continue;
          }

          $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
          if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }
          $get_databarang = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();

          // Alokasi FEFO per batch: harga mengikuti batch yang benar-benar dikeluarkan
          $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
          $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $item['kode_brng'], $this->settings->get('farmasi.deporanap'), (float)$jumlah);
          foreach ($portions as &$portion) {
            if ((float)$portion['h_beli'] <= 0) {
              $portion['h_beli'] = (float) ($get_databarang['h_beli'] ?? 0);
            }
          }
          unset($portion);
          if (!$terapkanBatch) {
            $jual_master = (float) ($get_databarang['dasar'] ?? 0);
            $portions = [[
              'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
              'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
              'h_beli' => $jual_master,
              'expire' => null,
              'jml' => (float) $jumlah,
            ]];
          }

          $this->db('gudangbarang')
            ->where('kode_brng', $item['kode_brng'])
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] - $jumlah
            ]);

          if(isset($item['no_racik'])) {
            $this->db('resep_dokter_racikan')
              ->where('no_resep', $_POST['no_resep'])
              ->where('no_racik', $item['no_racik'])
              ->update([
                'jml_dr' => $jumlah_racik
              ]);
            $this->db('resep_dokter_racikan_detail')
              ->where('no_resep', $_POST['no_resep'])
              ->where('no_racik', $item['no_racik'])
              ->where('kode_brng', $item['kode_brng'])                  ->update([
                    'jml' => $jumlah_grup,
                    'kandungan' => $kandungan
                  ]);
          } else {
            $this->db('resep_dokter')
              ->where('no_resep', $_POST['no_resep'])
              ->where('kode_brng', $item['kode_brng'])
              ->update([
                'jml' => $jumlah_grup
              ]);
          }

          foreach ($portions as $portion) {
          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $item['kode_brng'],
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $portion['jml'],
              'stok_akhir' => $get_gudangbarang['stok'] - $jumlah,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $tgl_rawat,
              'jam' => $jam_rawat,
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => $portion['no_batch'],
              'no_faktur' => $portion['no_faktur'],
              'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
            ]);

          $embalase = isset($embalaseData[$item['kode_brng']]) ? $embalaseData[$item['kode_brng']] : $this->settings->get('farmasi.embalase');
          $tuslah = isset($tuslahData[$item['kode_brng']]) ? $tuslahData[$item['kode_brng']] : $this->settings->get('farmasi.tuslah');

          $this->db('detail_pemberian_obat')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $_POST['no_rawat'],
              'kode_brng' => $item['kode_brng'],
              'h_beli' => $portion['h_beli'],
              'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
              'jml' => $portion['jml'],
              'embalase' => $embalase,
              'tuslah' => $tuslah,
              'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
              'status' => 'Ranap',
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'no_batch' => $portion['no_batch'],
              'no_faktur' => $portion['no_faktur']
            ]);
          }

          $this->db('aturan_pakai')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $_POST['no_rawat'],
              'kode_brng' => $item['kode_brng'],
              'aturan' => $item['aturan_pakai']
            ]);

          if(isset($item['no_racik'])) {
            $this->db('detail_obat_racikan')
              ->save([
                'tgl_perawatan' => $tgl_rawat,
                'jam' => $jam_rawat,
                'no_rawat' => $_POST['no_rawat'],
                'no_racik' => $item['no_racik'],
                'kode_brng' => $item['kode_brng']
              ]);
          }

        }

        $this->db('resep_obat')->where('no_resep', $_POST['no_resep'])->save(['tgl_perawatan' => $tgl_rawat, 'jam' => $jam_rawat]);
        if ($transaksi_validasi) {
          $pdo->commit();
        }
        } catch (\Throwable $e) {
          if ($transaksi_validasi && $pdo->inTransaction()) {
            $pdo->rollBack();
          }
          error_log('Validasi resep (apotek_ranap, no_resep=' . (isset($_POST['no_resep']) ? $_POST['no_resep'] : '-') . ') gagal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
          throw $e;
        }
      }
      exit();
    }

    public function postTambahItemResep()
    {
      $no_resep = $_POST['no_resep'];
      $no_rawat = revertNorawat($_POST['no_rawat']);
      $tgl_peresepan = $_POST['tgl_peresepan'];
      $jam_peresepan = $_POST['jam_peresepan'];
      $kode_brng = $_POST['kode_brng'];
      $tipe = isset($_POST['tipe']) ? $_POST['tipe'] : 'nonracikan';
      
      $tgl_rawat = date('Y-m-d');
      $jam_rawat = date('H:i:s');
      
      $embalase = isset($_POST['embalase']) ? $_POST['embalase'] : $this->settings->get('farmasi.embalase');
      $tuslah = isset($_POST['tuslah']) ? $_POST['tuslah'] : $this->settings->get('farmasi.tuslah');
      
      $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $kode_brng)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
      if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }
      $get_databarang = $this->db('databarang')->where('kode_brng', $kode_brng)->oneArray();

      if ($tipe == 'racikan') {
          $no_racik = $_POST['no_racik'];
          $kandungan = $_POST['kandungan'];
          $jml_dr = $_POST['jml_dr']; // Jumlah racikan (bungkus)
          $kapasitas = $get_databarang['kapasitas'] > 0 ? $get_databarang['kapasitas'] : 1;
          
          // Hitung jumlah obat
          $jml = round(($jml_dr * $kandungan) / $kapasitas, 1);
          
          // Alokasi FEFO per batch, lalu kurangi stok
          $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
          $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $kode_brng, $this->settings->get('farmasi.deporanap'), (float)$jml);
          foreach ($portions as &$portion) {
            if ((float)$portion['h_beli'] <= 0) {
              $portion['h_beli'] = (float) ($get_databarang['h_beli'] ?? 0);
            }
          }
          unset($portion);
          if (!$terapkanBatch) {
            $jual_master = (float) ($get_databarang['dasar'] ?? 0);
            $portions = [[
              'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
              'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
              'h_beli' => $jual_master,
              'expire' => null,
              'jml' => (float) $jml,
            ]];
          }
          $keluar = 0;
          foreach ($portions as $portion) {
            $keluar += (float) $portion['jml'];
          }

          $this->db('gudangbarang')
            ->where('kode_brng', $kode_brng)
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] - $keluar
            ]);

          // Riwayat & billing per portion batch
          foreach ($portions as $portion) {
          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $kode_brng,
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => '0',
              'keluar' => $portion['jml'],
              'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
              'posisi' => 'Pemberian Obat',
              'tanggal' => $tgl_rawat,
              'jam' => $jam_rawat,
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
              'status' => 'Simpan',
              'no_batch' => $portion['no_batch'],
              'no_faktur' => $portion['no_faktur'],
              'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
            ]);

          // Simpan ke detail racikan
          // $this->db('resep_dokter_racikan_detail')
          //   ->save([
          //       'no_resep' => $no_resep,
          //       'no_racik' => $no_racik,
          //       'kode_brng' => $kode_brng,
          //       'p1' => 1, // Default
          //       'p2' => 1, // Default
          //       'kandungan' => $kandungan,
          //       'jml' => $jml
          //   ]);

          // Simpan ke detail pemberian obat (billing) per portion batch
          foreach ($portions as $portion) {
            $this->db('detail_pemberian_obat')
              ->save([
                'tgl_perawatan' => $tgl_rawat,
                'jam' => $jam_rawat,
                'no_rawat' => $no_rawat,
                'kode_brng' => $kode_brng,
                'h_beli' => $portion['h_beli'],
                'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
                'jml' => $portion['jml'],
                'embalase' => $embalase,
                'tuslah' => $tuslah,
                'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
                'status' => 'Ranap',
                'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                'no_batch' => $portion['no_batch'],
                'no_faktur' => $portion['no_faktur']
              ]);
          }
          } // end foreach portions

          $this->db('detail_obat_racikan')
            ->save([
              'tgl_perawatan' => $tgl_rawat,
              'jam' => $jam_rawat,
              'no_rawat' => $no_rawat,
              'no_racik' => $no_racik,
              'kode_brng' => $kode_brng
            ]);
            
          header('Content-Type: application/json');
          echo json_encode([
            'kode_brng' => htmlspecialchars($kode_brng, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'nama_brng' => htmlspecialchars($get_databarang['nama_brng'] ?? 'Nama Obat Tidak Ditemukan', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'jml' => htmlspecialchars($jml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'kandungan' => htmlspecialchars($kandungan, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'kapasitas' => htmlspecialchars($kapasitas, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'ralan' => isset($get_databarang['dasar']) ? $this->calculateDrugUnitPrice($get_databarang['dasar']) : 0,
            'total_harga' => isset($get_databarang['dasar']) ? $this->calculateDrugGrandTotal($get_databarang['dasar'], $jml, $embalase, $tuslah) : 0,
            'embalase' => htmlspecialchars($embalase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'tuslah' => htmlspecialchars($tuslah, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
          ]);
          exit();
      } else {
        $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $_POST['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
        $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
        $get_databarang = $this->db('databarang')->where('kode_brng', $_POST['kode_brng'])->oneArray();

        // Alokasi FEFO per batch
        $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
        $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $_POST['kode_brng'], $this->settings->get('farmasi.deporanap'), (float)$_POST['jml']);
        foreach ($portions as &$portion) {
          if ((float)$portion['h_beli'] <= 0) {
            $portion['h_beli'] = (float) ($get_databarang['h_beli'] ?? 0);
          }
        }
        unset($portion);
        if (!$terapkanBatch) {
          $jual_master = (float) ($get_databarang['dasar'] ?? 0);
          $portions = [[
            'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
            'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
            'h_beli' => $jual_master,
            'expire' => null,
            'jml' => (float) $_POST['jml'],
          ]];
        }
        $keluar = 0;
        foreach ($portions as $portion) {
          $keluar += (float) $portion['jml'];
        }

        $this->db('gudangbarang')
          ->where('kode_brng', $_POST['kode_brng'])
          ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
          ->update([
            'stok' => $get_gudangbarang['stok'] - $keluar
          ]);

        foreach ($portions as $portion) {
        $this->db('riwayat_barang_medis')
          ->save([
            'kode_brng' => $_POST['kode_brng'],
            'stok_awal' => $get_gudangbarang['stok'],
            'masuk' => '0',
            'keluar' => $portion['jml'],
            'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
            'posisi' => 'Pemberian Obat',
            'tanggal' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'petugas' => $this->core->getUserInfo('fullname', null, true),
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'status' => 'Simpan',
            'no_batch' => $portion['no_batch'],
            'no_faktur' => $portion['no_faktur'],
            'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
          ]);

        // $this->db('resep_dokter')
        //   ->save([
        //     'no_resep' => $_POST['no_resep'],
        //     'kode_brng' => $_POST['kode_brng'],
        //     'jml' => $_POST['jml'],
        //     'aturan_pakai' => $_POST['aturan_pakai']
        //   ]);

        $this->db('detail_pemberian_obat')
          ->save([
            'tgl_perawatan' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'no_rawat' => $no_rawat,
            'kode_brng' => $_POST['kode_brng'],
            'h_beli' => $portion['h_beli'],
            'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
            'jml' => $portion['jml'],
            'embalase' => $this->settings->get('farmasi.embalase'),
            'tuslah' => $this->settings->get('farmasi.tuslah'),
            'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
            'status' => 'Ranap',
            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
            'no_batch' => $portion['no_batch'],
            'no_faktur' => $portion['no_faktur']
          ]);
        }

        $this->db('aturan_pakai')
          ->save([
            'tgl_perawatan' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'no_rawat' => $no_rawat,
            'kode_brng' => $_POST['kode_brng'],
            'aturan' => $_POST['aturan_pakai']
          ]);

        $get_databarang['jml'] = htmlspecialchars($_POST['jml'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['aturan_pakai'] = htmlspecialchars($_POST['aturan_pakai'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['ralan'] = $this->calculateDrugUnitPrice($get_databarang['dasar']);
        $get_databarang['total_harga'] = $this->calculateDrugGrandTotal($get_databarang['dasar'], $_POST['jml'], $embalase, $tuslah);
        $get_databarang['embalase'] = htmlspecialchars($embalase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $get_databarang['tuslah'] = htmlspecialchars($tuslah, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo json_encode(htmlspecialchars_array($get_databarang));
      }
      exit();
    }

    public function postHapusObat()
    {
      if(isset($_POST['kd_jenis_prw'])) {
        $kode_brng = $_POST['kd_jenis_prw'];
        $no_resep = $_POST['no_resep'];
        $no_rawat = $_POST['no_rawat'];
        $tgl_peresepan = $_POST['tgl_peresepan'];
        $jam_peresepan = $_POST['jam_peresepan'];

        $jml = 0;

        $check_non_racikan = $this->db('resep_dokter')
            ->where('no_resep', $no_resep)
            ->where('kode_brng', $kode_brng)
            ->oneArray();

        if ($check_non_racikan) {
            $jml = $check_non_racikan['jml'];
            $this->db('resep_dokter')
                ->where('no_resep', $no_resep)
                ->where('kode_brng', $kode_brng)
                ->delete();
        } else {
            $check_racikan = $this->db('resep_dokter_racikan_detail')
                ->where('no_resep', $no_resep)
                ->where('kode_brng', $kode_brng)
                ->oneArray();

            if ($check_racikan) {
                $jml = $check_racikan['jml'];
                $this->db('resep_dokter_racikan_detail')
                    ->where('no_resep', $no_resep)
                    ->where('kode_brng', $kode_brng)
                    ->delete();
            }
        }

        if ($jml > 0) {
            $get_gudangbarang = $this->db('gudangbarang')
                ->where('kode_brng', $kode_brng)
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->oneArray();

            $this->db('gudangbarang')
                ->where('kode_brng', $kode_brng)
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->update([
                    'stok' => $get_gudangbarang['stok'] + $jml
                ]);

            $detail_rows = $this->db('detail_pemberian_obat')
                ->where('no_rawat', $no_rawat)
                ->where('kode_brng', $kode_brng)
                ->where('tgl_perawatan', $tgl_peresepan)
                ->where('jam', $jam_peresepan)
                ->where('status', 'Ranap')
                ->toArray();
            \Systems\PharmacyBatches::credit($this->db()->pdo(), $kode_brng, $this->settings->get('farmasi.deporanap'), $get_gudangbarang['no_batch'], $get_gudangbarang['no_faktur'], (float)$jml);

            // Riwayat Hapus per batch asal
            if (!empty($detail_rows)) {
                foreach ($detail_rows as $detail_row) {
                    \Systems\PharmacyBatches::credit(
                        $this->db()->pdo(),
                        $kode_brng,
                        $this->settings->get('farmasi.deporanap'),
                        $detail_row['no_batch'],
                        $detail_row['no_faktur'],
                        $detail_row['jml'],
                        $detail_row['h_beli']
                    );
                    $this->db('riwayat_barang_medis')
                        ->save([
                            'kode_brng' => $kode_brng,
                            'stok_awal' => $get_gudangbarang['stok'],
                            'masuk' => $detail_row['jml'],
                            'keluar' => '0',
                            'stok_akhir' => $get_gudangbarang['stok'] + $jml,
                            'posisi' => 'Pemberian Obat',
                            'tanggal' => date('Y-m-d'),
                            'jam' => date('H:i:s'),
                            'petugas' => $this->core->getUserInfo('fullname', null, true),
                            'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                            'status' => 'Hapus',
                            'no_batch' => $detail_row['no_batch'],
                            'no_faktur' => $detail_row['no_faktur'],
                            'keterangan' => 'Hapus resep no rawat ' . $no_rawat
                        ]);
                }
            } else {
                $this->db('riwayat_barang_medis')
                    ->save([
                        'kode_brng' => $kode_brng,
                        'stok_awal' => $get_gudangbarang['stok'],
                        'masuk' => $jml,
                        'keluar' => '0',
                        'stok_akhir' => $get_gudangbarang['stok'] + $jml,
                        'posisi' => 'Pemberian Obat',
                        'tanggal' => date('Y-m-d'),
                        'jam' => date('H:i:s'),
                        'petugas' => $this->core->getUserInfo('fullname', null, true),
                        'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                        'status' => 'Hapus',
                        'no_batch' => $get_gudangbarang['no_batch'],
                        'no_faktur' => $get_gudangbarang['no_faktur'],
                        'keterangan' => 'Hapus resep no rawat ' . $no_rawat
                    ]);
            }

            $this->db('detail_pemberian_obat')
                ->where('no_rawat', $no_rawat)
                ->where('kode_brng', $kode_brng)
                ->where('tgl_perawatan', $tgl_peresepan)
                ->where('jam', $jam_peresepan)
                ->where('status', 'Ranap')
                ->delete();

            $this->db('aturan_pakai')
                ->where('no_rawat', $no_rawat)
                ->where('kode_brng', $kode_brng)
                ->where('tgl_perawatan', $tgl_peresepan)
                ->where('jam', $jam_peresepan)
                ->delete();
        }
      }
      exit();
    }

    public function postHapusResep()
    {
      if(isset($_POST['no_resep'])) {
        $this->db('resep_dokter')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_dokter_racikan')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_dokter_racikan_detail')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
        
        $this->db('resep_obat')
        ->where('no_resep', $_POST['no_resep'])
        ->delete();
      }
      exit();
    }

    public function postHapusObatRacikan()
    {
      $no_rawat = $_POST['no_rawat'];
      $tgl_perawatan = $_POST['tgl_perawatan'];
      $jam = $_POST['jam'];
      $no_racik = $_POST['no_racik'];

      // 1. Get all items belonging to this specific racikan
      $items_in_racikan = $this->db('detail_obat_racikan')
      ->where('no_rawat', $no_rawat)
      ->where('tgl_perawatan', $tgl_perawatan)
      ->where('jam', $jam)
      ->where('no_racik', $no_racik)
      ->toArray();

      foreach($items_in_racikan as $racikan_item) {
        
        $kode_brng = $racikan_item['kode_brng'];

        // 2. Restore Stock (Best Effort)
        $item_billing = $this->db('detail_pemberian_obat')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('kode_brng', $kode_brng)
        ->oneArray();

        if ($item_billing) {
            $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $kode_brng)->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
            if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }

            // Kembalikan stok ke batch yang tercatat di detail pemberian
            $detail_rows = $this->db('detail_pemberian_obat')
              ->where('no_rawat', $no_rawat)
              ->where('tgl_perawatan', $tgl_perawatan)
              ->where('jam', $jam)
              ->where('kode_brng', $kode_brng)
              ->toArray();
            foreach ($detail_rows as $detail_row) {
              \Systems\PharmacyBatches::credit(
                $this->db()->pdo(),
                $kode_brng,
                $this->settings->get('farmasi.deporanap'),
                $detail_row['no_batch'],
                $detail_row['no_faktur'],
                $detail_row['jml'],
                $detail_row['h_beli']
              );
            }

            $this->db('gudangbarang')
            ->where('kode_brng', $kode_brng)
            ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->update([
              'stok' => $get_gudangbarang['stok'] + $item_billing['jml']
            ]);

            // Riwayat Hapus per batch asal
            if (!empty($detail_rows)) {
              foreach ($detail_rows as $detail_row) {
                $this->db('riwayat_barang_medis')
                  ->save([
                    'kode_brng' => $kode_brng,
                    'stok_awal' => $get_gudangbarang['stok'],
                    'masuk' => $detail_row['jml'],
                    'keluar' => '0',
                    'stok_akhir' => $get_gudangbarang['stok'] + $item_billing['jml'],
                    'posisi' => 'Pemberian Obat',
                    'tanggal' => $tgl_perawatan,
                    'jam' => $jam,
                    'petugas' => $this->core->getUserInfo('fullname', null, true),
                    'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                    'status' => 'Hapus',
                    'no_batch' => $detail_row['no_batch'],
                    'no_faktur' => $detail_row['no_faktur'],
                    'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
                  ]);
              }
            } else {
              $this->db('riwayat_barang_medis')
                ->save([
                  'kode_brng' => $kode_brng,
                  'stok_awal' => $get_gudangbarang['stok'],
                  'masuk' => $item_billing['jml'],
                  'keluar' => '0',
                  'stok_akhir' => $get_gudangbarang['stok'] + $item_billing['jml'],
                  'posisi' => 'Pemberian Obat',
                  'tanggal' => $tgl_perawatan,
                  'jam' => $jam,
                  'petugas' => $this->core->getUserInfo('fullname', null, true),
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'status' => 'Hapus',
                  'no_batch' => $get_gudangbarang['no_batch'],
                  'no_faktur' => $get_gudangbarang['no_faktur'],
                  'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
                ]);
            }
        }

        // 3. Delete from detail_pemberian_obat (Unconditional delete based on keys)
        $this->db('detail_pemberian_obat')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('kode_brng', $kode_brng)
        ->delete();

        // 4. Delete from detail_obat_racikan (per item)
        $this->db('detail_obat_racikan')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('no_racik', $no_racik)
        ->where('kode_brng', $kode_brng)
        ->delete();
      }

      // 5. Finally delete the parent racikan entry
      $this->db('obat_racikan')
        ->where('no_rawat', $no_rawat)
        ->where('tgl_perawatan', $tgl_perawatan)
        ->where('jam', $jam)
        ->where('no_racik', $no_racik)
        ->delete();

      exit();
    }    

    public function anyRincian()
    {
      $racikan_nos = $this->db('resep_dokter_racikan')->select('no_resep')->toArray();
      $racikan_nos = array_column($racikan_nos, 'no_resep');

      $rows = $this->db('resep_obat')
        ->select('resep_obat.no_resep')
        ->select('resep_obat.no_rawat')
        ->select('resep_obat.kd_dokter')
        ->select('resep_obat.tgl_perawatan')
        ->select('resep_obat.jam')
        ->select('resep_obat.tgl_peresepan')
        ->select('resep_obat.jam_peresepan')
        ->select('resep_obat.tgl_penyerahan')
        ->select('resep_obat.jam_penyerahan')
        ->select('resep_obat.status')
        ->select('dokter.nm_dokter')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ranap')
        ->group('resep_obat.no_resep')
        ->toArray();

      // Filter out racikan from non-racikan list
      $rows = array_filter($rows, function($row) use ($racikan_nos) {
          return !in_array($row['no_resep'], $racikan_nos);
      });

      $resep = [];
      $jumlah_total_resep = 0;
      foreach ($rows as $row) {
        $bangsal = $this->settings->get('farmasi.deporanap');
        $row['resep_dokter'] = $this->db('resep_dokter')
          ->join('databarang', 'databarang.kode_brng=resep_dokter.kode_brng')
          ->leftJoin('gudangbarang', 'gudangbarang.kode_brng=resep_dokter.kode_brng AND gudangbarang.kd_bangsal = "'.$bangsal.'"')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        foreach ($row['resep_dokter'] as $value) {
          // Ensure 'jml' and 'dasar' keys exist with default values
          $jml_value = isset($value['jml']) ? floatval($value['jml']) : 0;
          $dasar_value = isset($value['dasar']) ? floatval($value['dasar']) : 0;
          
          $value['ranap'] = $this->calculateDrugGrandTotal(
            $dasar_value,
            $jml_value,
            $this->settings->get('farmasi.embalase'),
            $this->settings->get('farmasi.tuslah')
          );
          $jumlah_total_resep += floatval($value['ranap']);
        }

        $row['validasi'] = $this->db('resep_obat')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_perawatan','!=', $row['tgl_peresepan'])
        ->where('jam', '!=', $row['jam_peresepan'])
        ->where('status', 'ranap')
        ->oneArray();

        $resep[] = $row;
      }

      $rows_racikan = $this->db('resep_obat')
        ->select('resep_obat.*')
        ->select('dokter.nm_dokter')
        ->select('resep_dokter_racikan.no_racik')
        ->select('resep_dokter_racikan.nama_racik')
        ->select('resep_dokter_racikan.kd_racik')
        ->select('resep_dokter_racikan.jml_dr')
        ->select('resep_dokter_racikan.aturan_pakai')
        ->select('resep_dokter_racikan.keterangan')
        ->join('dokter', 'dokter.kd_dokter=resep_obat.kd_dokter')
        ->join('resep_dokter_racikan', 'resep_dokter_racikan.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('resep_obat.status', 'ranap')
        ->group('resep_obat.no_resep')
        ->group('resep_dokter_racikan.no_racik')
        ->toArray();
      $resep_racikan = [];
      $jumlah_total_resep_racikan = 0;
      foreach ($rows_racikan as $row) {
        $bangsal = $this->settings->get('farmasi.deporanap');
        $row['resep_dokter_racikan_detail'] = $this->db('resep_dokter_racikan_detail')
          ->join('databarang', 'databarang.kode_brng=resep_dokter_racikan_detail.kode_brng')
          ->leftJoin('gudangbarang', 'gudangbarang.kode_brng=resep_dokter_racikan_detail.kode_brng AND gudangbarang.kd_bangsal = "'.$bangsal.'"')
          ->where('no_resep', $row['no_resep'])
          ->toArray();
        foreach ($row['resep_dokter_racikan_detail'] as &$value) {
          $value['ranap'] = $this->calculateDrugGrandTotal(
            $value['dasar'],
            $value['jml'],
            $this->settings->get('farmasi.embalase'),
            $this->settings->get('farmasi.tuslah')
          );
          $jumlah_total_resep_racikan += floatval($value['ranap']);
        }

        $row['validasi'] = $this->db('resep_obat')
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('tgl_perawatan','!=', $row['tgl_peresepan'])
        ->where('jam', '!=', $row['jam_peresepan'])
        ->where('status', 'ranap')
        ->oneArray();

        $resep_racikan[] = $row;
      }

      $query = $this->db()->pdo()->prepare("SELECT * FROM detail_pemberian_obat WHERE no_rawat = ? AND status = 'Ranap'");
      $query->execute([$_POST['no_rawat']]);
      $rows_pemberian_obat = $query->fetchAll();

      // Filter out racikan from non-racikan list (detail_pemberian_obat)
      $obat_racikan_items = $this->db('detail_obat_racikan')
          ->select('kode_brng')
          ->where('no_rawat', $_POST['no_rawat'])
          ->toArray();
      $obat_racikan_items = array_column($obat_racikan_items, 'kode_brng');

      // Filter $rows_pemberian_obat agar tidak menampilkan barang yang sudah ada di racikan
      $rows_pemberian_obat = array_filter($rows_pemberian_obat, function($row) use ($obat_racikan_items) {
          return !in_array($row['kode_brng'], $obat_racikan_items);
      });

      $detail_pemberian_obat = [];
      $jumlah_total_obat = 0;
      foreach ($rows_pemberian_obat as $row) {
        $aturan_pakai = $this->db('aturan_pakai')
        ->where('no_rawat', $row['no_rawat'])
        ->where('kode_brng', $row['kode_brng'])
        ->where('tgl_perawatan', $row['tgl_perawatan'])
        ->where('jam', $row['jam'])
        ->oneArray();
        $row['aturan_pakai'] = isset($aturan_pakai['aturan']) ? $aturan_pakai['aturan'] : '';
        $data_barang = $this->db('databarang')->where('kode_brng', $row['kode_brng'])->oneArray();
        $row['nama_brng'] = isset($data_barang['nama_brng']) ? $data_barang['nama_brng'] : '';
        $row['ranap'] = isset($data_barang['dasar']) ? floatval($data_barang['dasar']) : 0;
        $jumlah_total_obat += (float) ($row['total'] ?? 0) + (float) ($row['embalase'] ?? 0) + (float) ($row['tuslah'] ?? 0);
        $detail_pemberian_obat[] = $row;
      }

      $query2 = $this->db()->pdo()->prepare("SELECT obat_racikan.* FROM obat_racikan WHERE obat_racikan.no_rawat = ? AND obat_racikan.jam NOT IN (SELECT resep_obat.jam FROM resep_obat WHERE resep_obat.no_rawat = ? AND resep_obat.tgl_perawatan = obat_racikan.tgl_perawatan)");
      $query2->execute([$_POST['no_rawat'], $_POST['no_rawat']]);
      $rows_pemberian_obat2 = $query2->fetchAll();

      $detail_pemberian_obat2 = [];
      $jumlah_total_obat2 = 0;
      foreach ($rows_pemberian_obat2 as $row) {
        $ingredients_map = $this->db('detail_obat_racikan')
            ->where('no_rawat', $row['no_rawat'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->where('no_racik', $row['no_racik'])
            ->toArray();

        $row['detail_pemberian_obat'] = [];

        foreach($ingredients_map as $map) {
             $detail = $this->db('detail_pemberian_obat')
                ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
                ->where('detail_pemberian_obat.no_rawat', $map['no_rawat'])
                ->where('detail_pemberian_obat.kode_brng', $map['kode_brng'])
                ->where('detail_pemberian_obat.tgl_perawatan', $map['tgl_perawatan'])
                ->where('detail_pemberian_obat.jam', $map['jam'])
                ->where('detail_pemberian_obat.status', 'Ranap')
                ->oneArray();
             
             if($detail) {
                 $detail['kandungan'] = isset($map['kandungan']) ? $map['kandungan'] : '';
                 $jumlah_total_obat2 += (float) ($detail['total'] ?? 0) + (float) ($detail['embalase'] ?? 0) + (float) ($detail['tuslah'] ?? 0);
                 $row['detail_pemberian_obat'][] = $detail;
             }
        }

        $detail_pemberian_obat2[] = $row;
      }

      $pasien = $this->db('pasien')->where('no_rkm_medis', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))->oneArray();
      $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      $billingParsialEnabled = $this->isBillingParsialEnabled();
      $parsialTotal = (float) $jumlah_total_obat + (float) $jumlah_total_obat2;
      $parsialPaid = $billingParsialEnabled ? (float) $this->getParsialPaidTotalObat($_POST['no_rawat']) : 0;
      $parsialRemaining = $parsialTotal - $parsialPaid;
      if ($parsialRemaining < 0) {
        $parsialRemaining = 0;
      }
      if (!$billingParsialEnabled) {
        $parsialRemaining = 0;
      }
      $parsialHistory = $billingParsialEnabled ? $this->getParsialHistoryObat($_POST['no_rawat']) : [];

      echo $this->draw('rincian.html', [
        'jumlah_total_resep' => $jumlah_total_resep,
        'jumlah_total_obat' => $jumlah_total_obat,
        'jumlah_total_obat2' => $jumlah_total_obat2,
        'resep' => htmlspecialchars_array($resep),
        'resep_racikan' => htmlspecialchars_array($resep_racikan),
        'jumlah_total_resep_racikan' => $jumlah_total_resep_racikan,
        'detail_pemberian_obat' => htmlspecialchars_array($detail_pemberian_obat),
        'detail_pemberian_obat_racikan' => htmlspecialchars_array($detail_pemberian_obat2),
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'pasien' => $pasien,
        'reg_periksa' => $reg_periksa,
        'billing_parsial_enabled' => $billingParsialEnabled ? 'true' : 'false',
        'parsial_total_obat' => $parsialTotal,
        'parsial_paid_obat' => $parsialPaid,
        'parsial_remaining_obat' => $parsialRemaining,
        'parsial_history_obat' => htmlspecialchars_array($parsialHistory)
      ]);
      exit();
    }

    public function postBayarparsial()
    {
      if (!$this->isBillingParsialEnabled()) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Fitur billing parsial tidak diaktifkan.']);
        exit();
      }

      $noRawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $metode = trim((string) ($_POST['metode'] ?? 'Tunai'));
      $jumlah = (float) str_replace(',', '.', (string) ($_POST['jumlah_bayar'] ?? 0));

      if ($noRawat === '' || $jumlah <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Data pembayaran tidak valid.']);
        exit();
      }

      $total = 0;
      try {
        $stmt = $this->core->db()->pdo()->prepare("SELECT COALESCE(SUM(total + embalase + tuslah), 0) AS total FROM detail_pemberian_obat WHERE no_rawat = ? AND status = 'Ranap'");
        $stmt->execute([$noRawat]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $total = (float) ($row['total'] ?? 0);
      } catch (\Exception $e) {
        $total = 0;
      }

      if ($total <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Tidak ada tagihan obat untuk rawat ini.']);
        exit();
      }

      $paid = (float) $this->getParsialPaidTotalObat($noRawat);
      $remaining = $total - $paid;
      if ($remaining < 0) {
        $remaining = 0;
      }
      if ($remaining <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Tagihan obat sudah lunas.']);
        exit();
      }
      if ($jumlah > $remaining) {
        $jumlah = $remaining;
      }

      try {
        $pdo = $this->core->db()->pdo();
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran (no_rawat, tgl_bayar, jam_bayar, metode, jumlah_bayar, id_user, keterangan)
          VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
          $noRawat,
          date('Y-m-d'),
          date('H:i:s'),
          $metode !== '' ? $metode : 'Tunai',
          $jumlah,
          (int) $this->core->getUserInfo('id'),
          'Parsial Obat'
        ]);
        $pembayaranId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran_detail (pembayaran_id, kelompok, jumlah_alokasi, ref_modul, kd_jenis_prw, tgl_periksa, jam, status_periksa)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$pembayaranId, 'OBAT', $jumlah, 'apotek_ranap', null, null, null, null]);

        $pdo->commit();
      } catch (\Exception $e) {
        try { $this->core->db()->pdo()->rollBack(); } catch (\Exception $x) {}
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pembayaran parsial.']);
        exit();
      }

      header('Content-Type: application/json');
      echo json_encode(['status' => 'success', 'message' => 'Pembayaran parsial berhasil disimpan.', 'pembayaran_id' => $pembayaranId]);
      exit();
    }

    public function anyNotaparsial()
    {
      $username = $this->core->checkAuth('GET');
      if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
        echo 'Anda tidak punya izin.';
        exit();
      }

      if (!$this->isBillingParsialEnabled()) {
        echo 'Fitur billing parsial tidak diaktifkan.';
        exit();
      }

      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));

      $pembayaranId = (int) ($_GET['pembayaran_id'] ?? 0);
      if ($pembayaranId <= 0) {
        echo 'ID pembayaran tidak valid.';
        exit();
      }

      $pdo = $this->core->db()->pdo();
      try {
        $stmt = $pdo->prepare("SELECT h.id, h.no_rawat, h.tgl_bayar, h.jam_bayar, h.metode, h.jumlah_bayar, h.id_user, h.keterangan,
          COALESCE(p.nama, u.fullname) AS nama_kasir
          FROM mlite_billing_pembayaran h
          LEFT JOIN mlite_users u ON u.id = h.id_user
          LEFT JOIN pegawai p ON p.nik = u.username
          WHERE h.id = ?");
        $stmt->execute([$pembayaranId]);
        $pembayaran = $stmt->fetch(\PDO::FETCH_ASSOC);
      } catch (\Exception $e) {
        $pembayaran = null;
      }

      if (!$pembayaran) {
        echo 'Data pembayaran tidak ditemukan.';
        exit();
      }

      $noRawat = (string) ($pembayaran['no_rawat'] ?? '');

      try {
        $stmt = $pdo->prepare("SELECT d.id, d.jumlah_alokasi, 'Obat & BHP' AS nm_perawatan
          FROM mlite_billing_pembayaran_detail d
          WHERE d.pembayaran_id = ? AND d.kelompok = 'OBAT'
          ORDER BY d.id ASC");
        $stmt->execute([$pembayaranId]);
        $detail = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      } catch (\Exception $e) {
        $detail = [];
      }

      $totalDetail = 0;
      foreach ($detail as $d) {
        $totalDetail += (float) ($d['jumlah_alokasi'] ?? 0);
      }

      $reg = $this->db('reg_periksa')->where('no_rawat', $noRawat)->oneArray();
      $pasien = [];
      if (!empty($reg['no_rkm_medis'])) {
        $pasien = $this->db('pasien')->where('no_rkm_medis', $reg['no_rkm_medis'])->oneArray();
      }

      $namaKasir = trim((string) ($pembayaran['nama_kasir'] ?? ''));
      if ($namaKasir === '') {
        $namaKasir = $this->core->getUserInfo('fullname', null, true);
      }

      $show = isset($_GET['show']) ? (string) $_GET['show'] : 'kecil';
      if ($show === 'besar') {
        echo $this->draw('nota_parsial.besar.html', [
          'pembayaran' => htmlspecialchars_array($pembayaran),
          'detail' => htmlspecialchars_array($detail),
          'pasien' => htmlspecialchars_array($pasien),
          'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'total_detail' => $totalDetail
        ]);
      } else {
        echo $this->draw('nota_parsial.kecil.html', [
          'pembayaran' => htmlspecialchars_array($pembayaran),
          'detail' => htmlspecialchars_array($detail),
          'pasien' => htmlspecialchars_array($pasien),
          'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'total_detail' => $totalDetail
        ]);
      }
      exit();
    }

    public function anyObat()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('status', '1')
        ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporanap'))
        ->like('databarang.nama_brng', '%'.htmlspecialchars($_POST['obat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
      foreach ($obat as &$row) {
        if ($terapkanBatch) {
          $efo = \Systems\PharmacyBatches::getOldestPortion($this->db()->pdo(), $row['kode_brng'], $this->settings->get('farmasi.deporanap'));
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

    public function getAjax()
    {
        header('Content-type: text/html');
        $show = isset($_GET['show']) ? $_GET['show'] : "";
        switch($show){
        	default:
          break;
          case "databarang":
          $rows = $this->db('databarang')
            ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
            ->where('status', '1')
            ->where('stok', '>', '1')
            ->where('gudangbarang.kd_bangsal', $this->settings->get('farmasi.deporanap'))
            ->like('databarang.nama_brng', '%'.$_GET['nama_brng'].'%')
            ->limit(10)
            ->toArray();

          foreach ($rows as $row) {
            $array[] = array(
                'kode_brng' => $row['kode_brng'],
                'nama_brng'  => $row['nama_brng'],
                'stok'  => $row['stok'],
                'ralan'  => $this->calculateDrugUnitPrice(isset($row['ralan']) ? $row['ralan'] : $row['dasar'])
            );
          }
          echo json_encode(htmlspecialchars_array($array), true);
          break;
        }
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

    public function getCetakLabel(
      $kode_brng,
      $no_rawat,
      $tgl_peresepan,
      $jam_peresepan,
      $tipe
    ) {
      $no_rawat_real = revertNoRawat($no_rawat);
      $detail_pemberian_obat = [];

      /* ================= NON RACIKAN ================= */
      if ($tipe === 'nonracikan') {

        $rows = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->join('reg_periksa', 'reg_periksa.no_rawat=detail_pemberian_obat.no_rawat')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->where('detail_pemberian_obat.no_rawat', $no_rawat_real)
          ->where('detail_pemberian_obat.status', 'Ranap')
          ->where('detail_pemberian_obat.tgl_perawatan', $tgl_peresepan)
          ->where('detail_pemberian_obat.jam', $jam_peresepan)
          ->where('detail_pemberian_obat.kode_brng', $kode_brng)
          ->toArray();

        foreach ($rows as $row) {
          $aturan = $this->db('aturan_pakai')
            ->where('no_rawat', $row['no_rawat'])
            ->where('kode_brng', $row['kode_brng'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->oneArray();

          $row['aturan_pakai'] = $aturan['aturan'] ?? '';
          $row['keterangan']   = '';
          $detail_pemberian_obat[] = $row;
        }
      }

      /* ================= RACIKAN ================= */
      if ($tipe === 'racikan') {

        $rows = $this->db('obat_racikan')
          ->join('reg_periksa', 'reg_periksa.no_rawat=obat_racikan.no_rawat')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->where('obat_racikan.no_rawat', $no_rawat_real)
          ->where('obat_racikan.kd_racik', $kode_brng)
          ->where('obat_racikan.tgl_perawatan', $tgl_peresepan)
          ->where('obat_racikan.jam', $jam_peresepan)
          ->toArray();

        foreach ($rows as $row) {
          $detail_pemberian_obat[] = [
            'nama_brng' => $row['nama_racik'],
            'jml'       => $row['jml_dr'],
            'aturan_pakai' => $row['aturan_pakai'],
            'keterangan'   => ''
          ];
        }
      }

      /* ================= DATA PASIEN ================= */
      $no_rm   = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat_real);
      $pasien  = $this->core->getPasienInfo('nm_pasien', $no_rm);
      $tanggal = dateIndonesia(date('Y-m-d'));

      /* ================= RENDER HTML ================= */
      $html = $this->draw('cetak.etiket.html', [
        'pasien'   => htmlspecialchars_array($pasien),
        'no_rm'    => htmlspecialchars_array($no_rm),
        'tanggal'  => htmlspecialchars_array($tanggal),
        'settings' => htmlspecialchars_array($this->settings('settings')),
        'farmasi'  => htmlspecialchars_array($this->settings('farmasi')),
        'detail'   => htmlspecialchars_array($detail_pemberian_obat)
      ]);

      /* ================= PDF ================= */
      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => [100, 70],
        'margin_left' => 2,
        'margin_right' => 2,
        'margin_top' => 2,
        'margin_bottom' => 2
      ]);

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

    public function getCetakEresep($no_rawat, $tipe, $tgl_peresepan, $jam_peresepan)
    {
      if ($tipe == 'nonracikan') {
        $rows = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->join('kamar_inap', 'kamar_inap.no_rawat=detail_pemberian_obat.no_rawat')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
          ->where('detail_pemberian_obat.no_rawat', revertNoRawat($no_rawat))
          ->where('detail_pemberian_obat.status', 'Ranap')
          ->where('detail_pemberian_obat.tgl_perawatan', $tgl_peresepan)
          ->where('detail_pemberian_obat.jam', $jam_peresepan)
          ->toArray();

        $detail = [];
        foreach ($rows as $row) {
          $aturan = $this->db('aturan_pakai')
            ->where('no_rawat', $row['no_rawat'])
            ->where('kode_brng', $row['kode_brng'])
            ->where('tgl_perawatan', $row['tgl_perawatan'])
            ->where('jam', $row['jam'])
            ->oneArray();

          $row['aturan_pakai'] = $aturan['aturan'] ?? '';
          $row['keterangan'] = '';
          $detail[] = $row;
        }
      }

      if ($tipe == 'racikan') {
        $rows = $this->db('obat_racikan')
          ->join('reg_periksa', 'reg_periksa.no_rawat=obat_racikan.no_rawat')
          ->join('kamar_inap', 'kamar_inap.no_rawat=obat_racikan.no_rawat')
          ->join('kamar', 'kamar.kd_kamar=kamar_inap.kd_kamar')
          ->join('bangsal', 'bangsal.kd_bangsal=kamar.kd_bangsal')
          ->where('obat_racikan.no_rawat', revertNoRawat($no_rawat))
          ->where('obat_racikan.tgl_perawatan', $tgl_peresepan)
          ->where('obat_racikan.jam', $jam_peresepan)
          ->toArray();

        $detail = [];
        foreach ($rows as $row) {
          $row['nama_brng'] = $row['nama_racik'];
          $row['jml'] = $row['jml_dr'];
          $detail[] = $row;
        }
      }

      $no_rm   = $this->core->getRegPeriksaInfo('no_rkm_medis', revertNoRawat($no_rawat));
      $pasien  = $this->core->getPasienInfo('nm_pasien', $no_rm);
      $umur    = $this->core->getRegPeriksaInfo('umurdaftar', revertNoRawat($no_rawat));
      $stts    = $this->core->getRegPeriksaInfo('sttsumur', revertNoRawat($no_rawat));
      $alamat  = $this->core->getPasienInfo('alamat', $no_rm);
      $tanggal = dateIndonesia(date('Y-m-d'));

      // ⬇️ render HTML langsung
      $html = $this->draw('cetak.eresep.html', [
        'pasien'   => htmlspecialchars_array($pasien),
        'no_rm'    => $no_rm,
        'umur'     => htmlspecialchars_array($umur . ' ' . $stts),
        'alamat'   => htmlspecialchars_array($alamat),
        'tanggal'  => htmlspecialchars_array($tanggal),
        'settings' => htmlspecialchars_array($this->settings('settings')),
        'detail'   => htmlspecialchars_array($detail)
      ]);

      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => [200, 400],
        'margin_left' => 20,
        'margin_right' => 20,
        'margin_top' => 2,
        'margin_bottom' => 2
      ]);

      $mpdf->WriteHTML($this->core->setPrintCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
      $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

      $mpdf->Output();
      exit;
    }

    public function getCetakTelaahResep($no_resep)
    {
      $embalase = (float) $this->settings->get('farmasi.embalase');
      $tuslah = (float) $this->settings->get('farmasi.tuslah');

      $header = $this->db('resep_obat')
        ->select('resep_obat.*')
        ->select('reg_periksa.no_reg')
        ->select('reg_periksa.umurdaftar')
        ->select('reg_periksa.sttsumur')
        ->select('pasien.no_rkm_medis')
        ->select('pasien.nm_pasien')
        ->select('pasien.alamat')
        ->select('dokter.nm_dokter')
        ->select('penjab.png_jawab')
        ->select('bangsal.nm_bangsal')
        ->select('kamar.kd_kamar')
        ->join('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
        ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
        ->join('dokter', 'dokter.kd_dokter = resep_obat.kd_dokter')
        ->join('penjab', 'penjab.kd_pj = reg_periksa.kd_pj')
        ->join('kamar_inap', 'kamar_inap.no_rawat = resep_obat.no_rawat')
        ->join('kamar', 'kamar.kd_kamar = kamar_inap.kd_kamar')
        ->join('bangsal', 'bangsal.kd_bangsal = kamar.kd_bangsal')
        ->where('resep_obat.no_resep', $no_resep)
        ->where('kamar_inap.stts_pulang', '-')
        ->oneArray();

      if (!$header) {
        echo 'Data resep tidak ditemukan.';
        exit;
      }

      $detail = [];
      $totalBiayaResep = 0;

      $nonRacikan = $this->db('resep_dokter')
        ->select('resep_dokter.*')
        ->select('databarang.nama_brng')
        ->select('databarang.dasar')
        ->join('databarang', 'databarang.kode_brng = resep_dokter.kode_brng')
        ->where('resep_dokter.no_resep', $no_resep)
        ->toArray();

      foreach ($nonRacikan as $item) {
        $basePrice = (float) ($item['dasar'] ?? $item['ranap'] ?? $item['ralan'] ?? 0);
        $unitPrice = $this->calculateDrugUnitPrice($basePrice);
        $grandTotal = $this->calculateDrugGrandTotal($basePrice, $item['jml'] ?? 0, $embalase, $tuslah);
        $totalBiayaResep += $grandTotal;
        $detail[] = [
          'nama_obat' => $item['nama_brng'] ?? '',
          'keterangan' => number_format((float) ($item['jml'] ?? 0), 0, ',', '.') . ' x ' . number_format($unitPrice, 0, ',', '.') . ' + ' . number_format($embalase, 0, ',', '.') . ' + ' . number_format($tuslah, 0, ',', '.') . ' = ' . number_format($grandTotal, 0, ',', '.'),
          'cara_pakai' => $item['aturan_pakai'] ?: '-'
        ];
      }

      $racikan = $this->db('resep_dokter_racikan')
        ->where('no_resep', $no_resep)
        ->toArray();

      foreach ($racikan as $racik) {
        $racikanDetail = $this->db('resep_dokter_racikan_detail')
          ->select('resep_dokter_racikan_detail.*')
          ->select('databarang.nama_brng')
          ->select('databarang.dasar')
          ->join('databarang', 'databarang.kode_brng = resep_dokter_racikan_detail.kode_brng')
          ->where('resep_dokter_racikan_detail.no_resep', $no_resep)
          ->where('resep_dokter_racikan_detail.no_racik', $racik['no_racik'])
          ->toArray();

        $racikanTotal = 0;
        $racikanItems = [];
        foreach ($racikanDetail as $racikanItem) {
          $basePrice = (float) ($racikanItem['dasar'] ?? $racikanItem['ranap'] ?? $racikanItem['ralan'] ?? 0);
          $racikanTotal += $this->calculateDrugGrandTotal($basePrice, $racikanItem['jml'] ?? 0, $embalase, $tuslah);
          if (!empty($racikanItem['nama_brng'])) {
            $racikanItems[] = $racikanItem['nama_brng'];
          }
        }

        $totalBiayaResep += $racikanTotal;
        $detail[] = [
          'nama_obat' => trim(($racik['nama_racik'] ?? 'Racikan') . ' (Racikan)'),
          'keterangan' => (!empty($racikanItems) ? implode(', ', $racikanItems) . ' | ' : '') . 'Total = ' . number_format($racikanTotal, 0, ',', '.'),
          'cara_pakai' => $racik['aturan_pakai'] ?: '-'
        ];
      }

      $semuaAturanPakaiTerisi = true;
      foreach ($detail as $item) {
        if (empty($item['cara_pakai']) || $item['cara_pakai'] === '-') {
          $semuaAturanPakaiTerisi = false;
          break;
        }
      }

      $header['umur_lengkap'] = trim(($header['umurdaftar'] ?? '') . ' ' . ($header['sttsumur'] ?? ''));
      $header['tanggal_peresepan_display'] = (!empty($header['tgl_peresepan']) && $header['tgl_peresepan'] !== '0000-00-00' ? dateIndonesia($header['tgl_peresepan']) : '-') . (!empty($header['jam_peresepan']) ? ' ' . $header['jam_peresepan'] : '');
      $header['unit_layanan_label'] = 'Ruangan';
      $header['unit_layanan'] = trim(($header['nm_bangsal'] ?? '-') . (!empty($header['kd_kamar']) ? ' / ' . $header['kd_kamar'] : ''));
      $header['cara_bayar'] = $header['png_jawab'] ?? '-';
      $header['nomor_antrian'] = !empty($header['no_reg']) ? str_pad((string) $header['no_reg'], 3, '0', STR_PAD_LEFT) : '-';
      $header['tanggal_cetak'] = dateIndonesia(date('Y-m-d'));
      $header['total_biaya_resep'] = number_format($totalBiayaResep, 0, ',', '.');

      $checklist = [
        'nama_pasien_yes' => !empty($header['nm_pasien']) ? 'v' : '',
        'nama_pasien_no' => empty($header['nm_pasien']) ? 'v' : '',
        'umur_pasien_yes' => !empty(trim($header['umur_lengkap'])) ? 'v' : '',
        'umur_pasien_no' => empty(trim($header['umur_lengkap'])) ? 'v' : '',
        'alamat_pasien_yes' => !empty($header['alamat']) ? 'v' : '',
        'alamat_pasien_no' => empty($header['alamat']) ? 'v' : '',
        'berat_badan_yes' => '',
        'berat_badan_no' => '',
        'nama_dokter_yes' => !empty($header['nm_dokter']) ? 'v' : '',
        'nama_dokter_no' => empty($header['nm_dokter']) ? 'v' : '',
        'paraf_dokter_yes' => '',
        'paraf_dokter_no' => '',
        'tanggal_resep_yes' => !empty($header['tgl_peresepan']) && $header['tgl_peresepan'] !== '0000-00-00' ? 'v' : '',
        'tanggal_resep_no' => empty($header['tgl_peresepan']) || $header['tgl_peresepan'] === '0000-00-00' ? 'v' : '',
        'nama_obat_yes' => !empty($detail) ? 'v' : '',
        'nama_obat_no' => empty($detail) ? 'v' : '',
        'aturan_pakai_yes' => $semuaAturanPakaiTerisi ? 'v' : '',
        'aturan_pakai_no' => !$semuaAturanPakaiTerisi ? 'v' : '',
        'unit_yes' => !empty($header['unit_layanan']) && $header['unit_layanan'] !== '-' ? 'v' : '',
        'unit_no' => empty($header['unit_layanan']) || $header['unit_layanan'] === '-' ? 'v' : '',
        'tulisan_yes' => '',
        'tulisan_no' => '',
      ];

      $html = $this->draw('cetak.telaah_resep.html', [
        'settings' => htmlspecialchars_array($this->settings('settings')),
        'header' => htmlspecialchars_array($header),
        'detail' => htmlspecialchars_array($detail),
        'checklist' => htmlspecialchars_array($checklist)
      ]);

      $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4-L',
        'margin_left' => 8,
        'margin_right' => 8,
        'margin_top' => 8,
        'margin_bottom' => 8
      ]);

      $mpdf->WriteHTML($this->core->setPrintCss(), \Mpdf\HTMLParserMode::HEADER_CSS);
      $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
      $mpdf->Output();
      exit;
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        echo $this->draw(MODULES.'/apotek_ranap/js/admin/apotek_ranap.js', ['mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
        $this->core->addJS(url([ADMIN, 'apotek_ranap', 'javascript']), 'footer');
    }

    public function apiResepList()
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $this->db()->pdo()->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $page = isset($_GET['page']) ? $_GET['page'] : 1;
        $per_page = isset($_GET['per_page']) ? $_GET['per_page'] : 10;
        $offset = ($page - 1) * $per_page;
        $search = isset($_GET['s']) ? $_GET['s'] : '';
        $tgl_awal = isset($_GET['tgl_awal']) ? $_GET['tgl_awal'] : date('Y-m-d');
        $tgl_akhir = isset($_GET['tgl_akhir']) ? $_GET['tgl_akhir'] : date('Y-m-d');

        $query = $this->db('resep_obat')
            ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
            ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->leftJoin('dokter', 'dokter.kd_dokter = resep_obat.kd_dokter')
            ->where(function($query) {
                $query->where('resep_obat.status', 'ranap');
            })
            ->where('resep_obat.tgl_peresepan', '>=', $tgl_awal)
            ->where('resep_obat.tgl_peresepan', '<=', $tgl_akhir);

        if ($search) {
             $query->like('resep_obat.no_resep', '%'.$search.'%');
        }

        $total = $query->count();
        $data = $query
            ->select('resep_obat.*')
            ->select('pasien.nm_pasien')
            ->select('pasien.no_rkm_medis')
            ->select('dokter.nm_dokter')
            ->offset($offset)
            ->limit($per_page)
            ->desc('resep_obat.tgl_peresepan')
            ->desc('resep_obat.jam_peresepan')
            ->toArray();

        foreach ($data as &$row) {
            $is_obat = $this->db('resep_dokter')->select('no_resep')->where('no_resep', $row['no_resep'])->oneArray();
            $is_racikan = $this->db('resep_dokter_racikan')->select('no_resep')->where('no_resep', $row['no_resep'])->oneArray();
            
            if ($is_obat && $is_racikan) {
                $row['kategori'] = 'obat,racikan';
            } elseif ($is_obat) {
                $row['kategori'] = 'obat';
            } elseif ($is_racikan) {
                $row['kategori'] = 'racikan';
            } else {
                $row['kategori'] = '-';
            }
        }

        // Optimization: Details are fetched asynchronously on frontend
        // foreach ($data as &$row) {
        //    $row['detail'] = $this->apiShowDetail('obat', $row['no_rawat'], $row['no_resep']);
        //    $row['racikan'] = $this->apiShowDetail('racikan', $row['no_rawat'], $row['no_resep']);
        // }

        return [
            'status' => 'success',
            'data' => $data,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page
        ];
    }

    public function apiShowDetail($category = null, $no_rawat = null, $no_resep = null)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $no_rawat = revertNorawat($no_rawat);
        $kategori = trim($category);
        
        if (!$no_resep) {
            $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;
        }

        $pasien = $this->db('reg_periksa')
            ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->where('no_rawat', $no_rawat)
            ->oneArray();

        $patient_info = [
            'nm_pasien' => $pasien['nm_pasien'] ?? '',
            'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
        ];

        try {
            if ($kategori == 'obat') {
                $query = $this->db('resep_dokter')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')
                    ->join('databarang', 'databarang.kode_brng = resep_dokter.kode_brng')
                    ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
                    ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where(function($query) {
                        $query->where('resep_obat.status', 'ranap');
                    });

                if ($no_resep) {
                    $query->where('resep_obat.no_resep', $no_resep);
                }

                $resep_dokter = $query->toArray();

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => $resep_dokter
                ];
            } elseif ($kategori == 'racikan') {
                $query = $this->db('resep_dokter_racikan')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter_racikan.no_resep')
                    ->join('metode_racik', 'metode_racik.kd_racik = resep_dokter_racikan.kd_racik')
                    ->leftJoin('reg_periksa', 'reg_periksa.no_rawat = resep_obat.no_rawat')
                    ->leftJoin('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where(function($query) {
                        $query->where('resep_obat.status', 'ranap');
                    });

                if ($no_resep) {
                    $query->where('resep_obat.no_resep', $no_resep);
                }

                $resep_racikan = $query->toArray();

                foreach ($resep_racikan as &$racikan) {
                    $racikan['detail'] = $this->db('resep_dokter_racikan_detail')
                        ->join('databarang', 'databarang.kode_brng = resep_dokter_racikan_detail.kode_brng')
                        ->where('no_resep', $racikan['no_resep'])
                        ->where('no_racik', $racikan['no_racik'])
                        ->toArray();
                }

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => htmlspecialchars_array($resep_racikan)
                ];
            } else {
                return ['status' => 'error', 'message' => 'Category not supported: ' . $kategori];
            }
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiValidasi($no_rawat = null, $no_resep = null)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $no_rawat = revertNorawat($no_rawat);
        if (!$no_resep) {
            $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;
        }

        $detail_pemberian_obat = $this->db('detail_pemberian_obat')
            ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
            ->where('no_rawat', $no_rawat)
            ->where('status', 'Ranap')
            ->toArray();

        // Also fetch obat_racikan
        $obat_racikan = $this->db('obat_racikan')
            ->where('no_rawat', $no_rawat)
            ->toArray();

        return [
            'status' => 'success',
            'data' => [
                'pemberian_obat' => htmlspecialchars_array($detail_pemberian_obat),
                'obat_racikan' => htmlspecialchars_array($obat_racikan)
            ]
        ];
    }

    public function apiSaveValidasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $tgl_rawat = date('Y-m-d');
        $jam_rawat = date('H:i:s');
        
        $no_resep = $input['no_resep'];
        $no_rawat = $input['no_rawat'];

        if(isset($input['penyerahan']) && $input['penyerahan'] == 'penyerahan') {
            $this->db('resep_obat')->where('no_resep', $no_resep)->save(['tgl_penyerahan' => $tgl_rawat, 'jam_penyerahan' => $jam_rawat]);
        } else {
            // Transaksi agar validasi gagal total (rollback) tanpa data setengah jadi
            $pdo = $this->db()->pdo();
            $transaksi_validasi = !$pdo->inTransaction();
            if ($transaksi_validasi) {
                $pdo->beginTransaction();
            }
            try {
            $get_resep_dokter_nonracikan = $this->db('resep_dokter')
              ->select([
                  'kode_brng' => 'kode_brng',
                  'jml' => 'jml',
                  'aturan_pakai' => 'aturan_pakai'
                ])
              ->where('no_resep', $no_resep)
              ->toArray();
            $get_resep_dokter_racikan = $this->db('resep_dokter_racikan')
              ->select([
                  'no_racik' => 'resep_dokter_racikan.no_racik',
                  'nama_racik' => 'resep_dokter_racikan.nama_racik',
                  'kd_racik' => 'resep_dokter_racikan.kd_racik',
                  'jml_dr' => 'resep_dokter_racikan.jml_dr',
                  'keterangan' => 'resep_dokter_racikan.keterangan',
                  'kode_brng' => 'kode_brng',
                  'jml' => 'jml',
                  'aturan_pakai' => 'aturan_pakai'
                ])
              ->join('resep_dokter_racikan_detail', 'resep_dokter_racikan_detail.no_resep=resep_dokter_racikan.no_resep AND resep_dokter_racikan.no_racik=resep_dokter_racikan_detail.no_racik')
              ->where('resep_dokter_racikan.no_resep', $no_resep)
              ->toArray();
            $get_resep_dokter = array_merge($get_resep_dokter_nonracikan, $get_resep_dokter_racikan);

            // Obat yang sama bisa tercatat lebih dari sekali dalam satu resep;
            // jumlahnya dijumlahkan agar stok & tagihan hanya sekali keluar dan
            // tidak bentrok primary key pada detail_pemberian_obat/aturan_pakai.
            $jumlah_per_barang = [];
            foreach ($get_resep_dokter as $item) {
                $kd = $item['kode_brng'];
                $jumlah_per_barang[$kd] = (isset($jumlah_per_barang[$kd]) ? $jumlah_per_barang[$kd] : 0) + (float) $item['jml'];
            }
            $sudah_ditagih = [];

            $embalaseData = isset($input['embalase']) ? (is_array($input['embalase']) ? $input['embalase'] : json_decode($input['embalase'], true)) : [];
            $tuslahData = isset($input['tuslah']) ? (is_array($input['tuslah']) ? $input['tuslah'] : json_decode($input['tuslah'], true)) : [];
            $jumlahData = isset($input['jumlah']) ? (is_array($input['jumlah']) ? $input['jumlah'] : json_decode($input['jumlah'], true)) : [];
            $kandunganData = isset($input['kandungan']) ? (is_array($input['kandungan']) ? $input['kandungan'] : json_decode($input['kandungan'], true)) : [];
            $aturanPakaiData = isset($input['aturan_pakai']) ? (is_array($input['aturan_pakai']) ? $input['aturan_pakai'] : json_decode($input['aturan_pakai'], true)) : [];


            if(!empty($get_resep_dokter_racikan)) {
                $racikan_unique = [];
                foreach ($get_resep_dokter_racikan as $row) {
                    if (!isset($racikan_unique[$row['no_racik']])) {
                        $racikan_unique[$row['no_racik']] = $row;
                    }
                }
                
                foreach ($racikan_unique as $racikan) {

                    // Ambil aturan pakai dari input jika ada (prioritas), jika tidak gunakan dari database
                    $aturan_pakai_racikan = isset($aturanPakaiData[$racikan['kd_racik']]) ? $aturanPakaiData[$racikan['kd_racik']] : $racikan['aturan_pakai'];

                    $this->db('obat_racikan')->save(
                        [
                            'tgl_perawatan' => $tgl_rawat,
                            'jam' => $jam_rawat,
                            'no_rawat' => $no_rawat,
                            'no_racik' => htmlspecialchars_array($racikan)['no_racik'],
                            'nama_racik' => htmlspecialchars_array($racikan)['nama_racik'],
                            'kd_racik' => htmlspecialchars_array($racikan)['kd_racik'],
                            'jml_dr' => htmlspecialchars_array($racikan)['jml_dr'],
                            'aturan_pakai' => $aturan_pakai_racikan,
                            'keterangan' => htmlspecialchars_array($racikan)['keterangan']
                        ]
                    );
                }
            }

            foreach ($get_resep_dokter as $item) {

              $kd_barang = $item['kode_brng'];
              $baris_pertama = !isset($sudah_ditagih[$kd_barang]);
              $sudah_ditagih[$kd_barang] = true;

              // $jumlah_grup = jumlah baris/grup ini, $jumlah = jumlah total per obat
              $jumlah_grup = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $item['jml'];
              $jumlah = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $jumlah_per_barang[$kd_barang];
              $kandungan = isset($kandunganData[$item['kode_brng']]) ? $kandunganData[$item['kode_brng']] : (isset($item['kandungan']) ? $item['kandungan'] : 0);

              if (isset($aturanPakaiData[$item['kode_brng']])) {
                  $aturan_pakai = $aturanPakaiData[$item['kode_brng']];
              } else {
                  $aturan_pakai = isset($item['aturan_pakai']) ? $item['aturan_pakai'] : '';
              }

              if(isset($item['no_racik'])) {
                 $jumlah_racik = isset($item['jml_dr']) ? $item['jml_dr'] : (isset($jumlahData[$item['kode_brng']]) ? $jumlahData[$item['kode_brng']] : $item['jml']);
                 $jumlah = isset($jumlahData[$kd_barang]) ? $jumlahData[$kd_barang] : $jumlah_per_barang[$kd_barang];
              }

              // Baris kembar: stok & tagihan sudah dihitung di baris pertama,
              // sisanya hanya pembaruan data racikan grup ini
              if (!$baris_pertama) {
                if (isset($item['no_racik'])) {
                  $this->db('resep_dokter_racikan')
                    ->where('no_resep', $no_resep)
                    ->where('no_racik', $item['no_racik'])
                    ->update([
                      'jml_dr' => $jumlah_racik
                    ]);
                  $this->db('resep_dokter_racikan_detail')
                    ->where('no_resep', $no_resep)
                    ->where('no_racik', $item['no_racik'])
                    ->where('kode_brng', $item['kode_brng'])
                    ->update([
                      'jml' => $jumlah_grup,
                      'kandungan' => $kandungan
                    ]);
                  $this->db('detail_obat_racikan')
                    ->save([
                      'tgl_perawatan' => $tgl_rawat,
                      'jam' => $jam_rawat,
                      'no_rawat' => $no_rawat,
                      'no_racik' => $item['no_racik'],
                      'kode_brng' => $item['kode_brng']
                    ]);
                }
                continue;
              }

              $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))->oneArray();
              if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }
              $get_databarang = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();

              // Alokasi FEFO per batch: harga mengikuti batch yang dikeluarkan
              $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
              $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $item['kode_brng'], $this->settings->get('farmasi.deporanap'), (float)$jumlah);
              foreach ($portions as &$portion) {
                if ((float)$portion['h_beli'] <= 0) {
                  $portion['h_beli'] = (float) ($get_databarang['h_beli'] ?? 0);
                }
              }
              unset($portion);
              if (!$terapkanBatch) {
                $jual_master = (float) ($get_databarang['dasar'] ?? 0);
                $portions = [[
                  'no_batch' => $portions[0]['no_batch'] ?? ($get_gudangbarang['no_batch'] ?? '0'),
                  'no_faktur' => $portions[0]['no_faktur'] ?? ($get_gudangbarang['no_faktur'] ?? '0'),
                  'h_beli' => $jual_master,
                  'expire' => null,
                  'jml' => (float) $jumlah,
                ]];
              }

              $this->db('gudangbarang')
                ->where('kode_brng', $item['kode_brng'])
                ->where('kd_bangsal', $this->settings->get('farmasi.deporanap'))
                ->update([
                  'stok' => $get_gudangbarang['stok'] - $jumlah
                ]);

              if(isset($item['no_racik'])) {
                $this->db('resep_dokter_racikan')
                  ->where('no_resep', $no_resep)
                  ->where('no_racik', $item['no_racik'])
                  ->update([
                    'jml_dr' => $jumlah_racik
                  ]);
                $this->db('resep_dokter_racikan_detail')
                  ->where('no_resep', $no_resep)
                  ->where('no_racik', $item['no_racik'])
                  ->where('kode_brng', $item['kode_brng'])
                  ->update([
                    'jml' => $jumlah_grup,
                    'kandungan' => $kandungan
                  ]);
              } else {
                $this->db('resep_dokter')
                  ->where('no_resep', $no_resep)
                  ->where('kode_brng', $item['kode_brng'])
                  ->update([
                    'jml' => $jumlah_grup
                  ]);
              }

              foreach ($portions as $portion) {
              $this->db('riwayat_barang_medis')
                ->save([
                  'kode_brng' => $item['kode_brng'],
                  'stok_awal' => $get_gudangbarang['stok'],
                  'masuk' => '0',
                  'keluar' => $portion['jml'],
                  'stok_akhir' => $get_gudangbarang['stok'] - $jumlah,
                  'posisi' => 'Pemberian Obat',
                  'tanggal' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'petugas' => $this->core->getUserInfo('fullname', null, true),
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'status' => 'Simpan',
                  'no_batch' => $portion['no_batch'],
                  'no_faktur' => $portion['no_faktur'],
                  'keterangan' => $no_rawat . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat))
                ]);

              $embalase = isset($embalaseData[$item['kode_brng']]) ? $embalaseData[$item['kode_brng']] : $this->settings->get('farmasi.embalase');
              $tuslah = isset($tuslahData[$item['kode_brng']]) ? $tuslahData[$item['kode_brng']] : $this->settings->get('farmasi.tuslah');

              $this->db('detail_pemberian_obat')
                ->save([
                  'tgl_perawatan' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'no_rawat' => $no_rawat,
                  'kode_brng' => $item['kode_brng'],
                  'h_beli' => $portion['h_beli'],
                  'biaya_obat' => $this->calculateDrugUnitPrice($portion['h_beli']),
                  'jml' => $portion['jml'],
                  'embalase' => $embalase,
                  'tuslah' => $tuslah,
                  'total' => $this->calculateDrugSubtotal($portion['h_beli'], $portion['jml']),
                  'status' => 'Ranap',
                  'kd_bangsal' => $this->settings->get('farmasi.deporanap'),
                  'no_batch' => $portion['no_batch'],
                  'no_faktur' => $portion['no_faktur']
                ]);
              }

              $this->db('aturan_pakai')
                ->save([
                  'tgl_perawatan' => $tgl_rawat,
                  'jam' => $jam_rawat,
                  'no_rawat' => $no_rawat,
                  'kode_brng' => $item['kode_brng'],
                  'aturan' => $aturan_pakai
                ]);

              if(isset($item['no_racik'])) {
                $this->db('detail_obat_racikan')
                  ->save([
                    'tgl_perawatan' => $tgl_rawat,
                    'jam' => $jam_rawat,
                    'no_rawat' => $no_rawat,
                    'no_racik' => $item['no_racik'],
                    'kode_brng' => $item['kode_brng']
                  ]);
              }

            }

            $this->db('resep_obat')->where('no_resep', $no_resep)->save(['tgl_perawatan' => $tgl_rawat, 'jam' => $jam_rawat]);
            if ($transaksi_validasi) {
                $pdo->commit();
            }
            } catch (\Throwable $e) {
                if ($transaksi_validasi && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Validasi resep API (apotek_ranap, no_resep=' . $no_resep . ') gagal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
                throw $e;
            }
        }
        
        return ['status' => 'success'];
    }

    public function apiSimpanObatResep()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $check = $this->db('resep_dokter')
            ->where('no_resep', $input['no_resep'])
            ->where('kode_brng', $input['kode_brng'])
            ->oneArray();

        if ($check) {
            $this->db('resep_dokter')
                ->where('no_resep', $input['no_resep'])
                ->where('kode_brng', $input['kode_brng'])
                ->update([
                    'jml' => $input['jml'],
                    'aturan_pakai' => $input['aturan_pakai']
                ]);
        } else {
            $this->db('resep_dokter')
                ->save([
                    'no_resep' => $input['no_resep'],
                    'kode_brng' => $input['kode_brng'],
                    'jml' => $input['jml'],
                    'aturan_pakai' => $input['aturan_pakai']
                ]);
        }

        return ['status' => 'success'];
    }

    public function apiSimpanRacikanResep()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'apotek_ranap')) {
            return ['status' => 'error', 'message' => 'You do not have permission to access this resource'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        // 1. Save Header Racikan
        $no_racik = $input['no_racik'];
        $check = $this->db('resep_dokter_racikan')
            ->where('no_resep', $input['no_resep'])
            ->where('no_racik', $no_racik)
            ->oneArray();

        if (!$check) {
            $this->db('resep_dokter_racikan')->save([
                'no_resep' => $input['no_resep'],
                'no_racik' => $no_racik,
                'nama_racik' => $input['nama_racik'],
                'kd_racik' => $input['kd_racik'],
                'jml_dr' => $input['jml_dr'],
                'aturan_pakai' => $input['aturan_pakai'],
                'keterangan' => $input['keterangan']
            ]);
        } else {
            $this->db('resep_dokter_racikan')
                ->where('no_resep', $input['no_resep'])
                ->where('no_racik', $no_racik)
                ->update([
                    'nama_racik' => $input['nama_racik'],
                    'jml_dr' => $input['jml_dr'],
                    'aturan_pakai' => $input['aturan_pakai'],
                    'keterangan' => $input['keterangan']
                ]);
        }

        // 2. Save Ingredients
        $items = isset($input['items']) ? (is_array($input['items']) ? $input['items'] : json_decode($input['items'], true)) : [];
        
        if (is_array($items)) {
            // Delete existing details for this racikan to allow full update
            $this->db('resep_dokter_racikan_detail')
                ->where('no_resep', $input['no_resep'])
                ->where('no_racik', $no_racik)
                ->delete();

            foreach ($items as $item) {
                $this->db('resep_dokter_racikan_detail')->save([
                    'no_resep' => $input['no_resep'],
                    'no_racik' => $no_racik,
                    'kode_brng' => $item['kode_brng'],
                    'p1' => 1,
                    'p2' => 1,
                    'kandungan' => $item['kandungan'],
                    'jml' => $item['jml']
                ]);
            }
        }

        return ['status' => 'success'];
    }

}
