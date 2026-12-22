<?php
namespace Plugins\Kasir_Rawat_Jalan;

use Systems\AdminModule;
use Systems\Lib\QRCode;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Admin extends AdminModule
{
    public $assign = [];

    protected function userIsAdmin()
    {
        $role = $this->core->getUserInfo('role', null, true);

        if (is_array($role)) {
            return in_array('admin', array_map('trim', $role), true);
        }

        if (is_string($role) && trim($role) !== '') {
            $decoded = json_decode($role, true);
            if (is_array($decoded)) {
                return in_array('admin', array_map('trim', $decoded), true);
            }

            $roles = array_map('trim', explode(',', $role));
            return in_array('admin', $roles, true);
        }

        return $this->core->getUserInfo('role') === 'admin';
    }

    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Kasir Rawat Jalan' => 'data',
            'Kasir'    => 'shift',
            'Laporan'  => 'report',
            'Penjualan Obat' => 'obatsales',
            'Rekap Shift' => 'shiftreport',
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Kasir Rawat Jalan', 'url' => url([ADMIN, 'kasir_rawat_jalan', 'data']), 'icon' => 'money', 'desc' => 'Daftar pasien dan pelayanan kasir rawat jalan'],
        ['name' => 'Kasir', 'url' => url([ADMIN, 'kasir_rawat_jalan', 'shift']), 'icon' => 'money', 'desc' => 'Buka dan tutup kasir/shift'],
        ['name' => 'Laporan', 'url' => url([ADMIN, 'kasir_rawat_jalan', 'report']), 'icon' => 'file-text', 'desc' => 'Laporan keuangan kasir rawat jalan'],
        ['name' => 'Penjualan Obat', 'url' => url([ADMIN, 'kasir_rawat_jalan', 'obatsales']), 'icon' => 'medkit', 'desc' => 'Laporan penjualan obat'],
        ['name' => 'Rekap Shift', 'url' => url([ADMIN, 'kasir_rawat_jalan', 'shiftreport']), 'icon' => 'calendar', 'desc' => 'Rekap laporan shift kasir'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    protected function getBillingClosingState($noRawat)
    {
        $noRawat = trim((string) $noRawat);
        if ($noRawat === '') {
            return [
                'exists' => false,
                'billing_exists' => false,
                'edit_locked' => true,
                'print_locked' => true,
                'message' => 'Nomor rawat tidak valid.'
            ];
        }

        $registration = $this->db('reg_periksa')->where('no_rawat', $noRawat)->oneArray();
        if (!$registration) {
            return [
                'exists' => false,
                'billing_exists' => false,
                'edit_locked' => true,
                'print_locked' => true,
                'message' => 'Data registrasi pasien tidak ditemukan.'
            ];
        }

        $billingExists = (bool) $this->db('mlite_billing')
            ->where('no_rawat', $noRawat)
            ->like('kd_billing', 'RJ%')
            ->oneArray();

        if ($this->userIsAdmin()) {
            return [
                'exists' => true,
                'registration' => $registration,
                'billing_exists' => $billingExists,
                'is_paid' => (($registration['status_bayar'] ?? '') === 'Sudah Bayar'),
                'is_exam_closed' => (($registration['stts'] ?? '') === 'Sudah'),
                'edit_locked' => false,
                'print_locked' => false,
                'message' => ''
            ];
        }

        $splitLock = $this->getSplitBillSummaryForLocking($noRawat, 'Ralan');
        $isPaid = (($registration['status_bayar'] ?? '') === 'Sudah Bayar');
        if ($splitLock !== null) {
            $isPaid = ((float) ($splitLock['total_sisa'] ?? 0) <= 0) && ((float) ($splitLock['total_tagihan'] ?? 0) > 0);
        }
        $isExamClosed = (($registration['stts'] ?? '') === 'Sudah');

        $message = '';
        if ($isPaid) {
            $message = 'Billing sudah closing. Semua transaksi yang berkaitan dengan uang dikunci karena status bayar sudah lunas.';
        } elseif (!$isExamClosed) {
            $message = 'Billing belum dapat diproses. Status periksa belum selesai, sehingga kasir tidak dapat membuat nota atau bukti pembayaran.';
        } elseif ($splitLock !== null && ((float) ($splitLock['total_sisa'] ?? 0) > 0) && (($registration['status_bayar'] ?? '') === 'Sudah Bayar')) {
            $message = 'Terdapat tagihan susulan. Kasir dapat memproses pembayaran parsial per kelompok billing.';
        }

        return [
            'exists' => true,
            'registration' => $registration,
            'billing_exists' => $billingExists,
            'is_paid' => $isPaid,
            'is_exam_closed' => $isExamClosed,
            'edit_locked' => ($isPaid || !$isExamClosed),
            'print_locked' => (!$billingExists && !$isExamClosed),
            'message' => $message
        ];
    }

    protected function respondBillingLock(array $billingControl, $json = false)
    {
        $message = $billingControl['message'] ?? 'Billing sedang dikunci.';

        if ($json) {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'error',
                'message' => $message
            ]);
        } else {
            echo $message;
        }
        exit();
    }

    protected function isBillingParsialEnabled()
    {
        $val = $this->settings->get('settings.billing_parsial');
        if ($val === null || $val === '') {
            return true;
        }
        return ((string) $val) === 'true';
    }

    /**
     * Kategori layanan yang dibebaskan untuk pasien (coass).
     * Sumber: pengaturan modul kasir_coass, ditambah tindakan berstatus Suspen.
     */
    public function getCoassKategori($no_rawat)
    {
      $no_rawat = trim((string) $no_rawat);
      $cats = [];
      if ($no_rawat === '') {
        return $cats;
      }

      try {
        $setting = $this->db('mlite_settings')
          ->where('module', 'kasir_coass')
          ->where('field', $no_rawat)
          ->oneArray();
        if ($setting && !empty($setting['value'])) {
          $decoded = json_decode($setting['value'], true);
          if (is_array($decoded)) {
            $cats = $decoded;
          }
        }

        $has_suspen = $this->db('rawat_jl_dr')->where('no_rawat', $no_rawat)->where('stts_bayar', 'Suspen')->oneArray()
          || $this->db('rawat_jl_pr')->where('no_rawat', $no_rawat)->where('stts_bayar', 'Suspen')->oneArray()
          || $this->db('rawat_jl_drpr')->where('no_rawat', $no_rawat)->where('stts_bayar', 'Suspen')->oneArray();
        if ($has_suspen && !isset($cats['tindakan'])) {
          $cats['tindakan'] = true;
        }
      } catch (\Exception $e) {
        return $cats;
      }

      return $cats;
    }

    protected function getSplitBillPaidByKelompok($noRawat)
    {
        try {
            $stmt = $this->core->db()->pdo()->prepare("SELECT d.kelompok, SUM(d.jumlah_alokasi) AS total
                FROM mlite_billing_pembayaran_detail d
                INNER JOIN mlite_billing_pembayaran h ON h.id = d.pembayaran_id
                WHERE h.no_rawat = ?
                GROUP BY d.kelompok");
            $stmt->execute([$noRawat]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $result = [];
            foreach ($rows as $r) {
                $k = strtoupper(trim((string) ($r['kelompok'] ?? '')));
                if ($k === '') {
                    continue;
                }
                $result[$k] = (float) ($r['total'] ?? 0);
            }
            return $result;
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Ubah JSON alokasi dari form kasir menjadi total per kelompok billing.
     * Hasil: ['ADMIN' => ['bayar' => 0, 'dibebaskan' => 0], ...]
     */
    protected function parseAlokasiPembayaran($raw)
    {
        $map = [
            'pendaftaran' => 'ADMIN',
            'tindakan' => 'TINDAKAN',
            'obat' => 'OBAT',
            'obat_pulang' => 'OBAT',
            'laboratorium' => 'LAB',
            'radiologi' => 'RAD',
            'operasi' => 'OPERASI',
            'tambahan' => 'TAMBAHAN'
        ];

        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($data)) {
            return [];
        }

        $hasil = [];
        foreach ($data as $kategori => $item) {
            $kunci = strtolower(trim((string) $kategori));
            $kelompok = $map[$kunci] ?? '';
            if ($kelompok === '' || !is_array($item)) {
                continue;
            }

            $bayar = (float) ($item['bayar'] ?? 0);
            $tagihan = (float) ($item['tagihan'] ?? 0);
            $sisa = (float) ($item['sisa'] ?? 0);
            $dibebaskan = array_key_exists('dibebaskan', $item)
                ? (float) $item['dibebaskan']
                : max(0, $tagihan - $bayar - $sisa);

            if (!isset($hasil[$kelompok])) {
                $hasil[$kelompok] = ['bayar' => 0, 'dibebaskan' => 0];
            }
            $hasil[$kelompok]['bayar'] += max(0, $bayar);
            $hasil[$kelompok]['dibebaskan'] += max(0, $dibebaskan);
        }

        return $hasil;
    }

    /**
     * Simpan alokasi pembayaran kasir ke mlite_billing_pembayaran + detail.
     * Pembayaran biasa memakai ref_modul 'kasir_rawat_jalan'.
     * Bebas biaya (tidak di-claim) memakai ref_modul 'nonklaim'.
     */
    protected function simpanAlokasiPembayaran(\PDO $pdo, array $billing, array $alokasi, $tidakDiklaim)
    {
        $noRawat = (string) ($billing['no_rawat'] ?? '');
        if ($noRawat === '' || empty($alokasi)) {
            return;
        }

        $totalBayar = 0;
        $totalDibebaskan = 0;
        foreach ($alokasi as $baris) {
            $totalBayar += (float) ($baris['bayar'] ?? 0);
            $totalDibebaskan += (float) ($baris['dibebaskan'] ?? 0);
        }

        if ($tidakDiklaim) {
            if ($totalDibebaskan <= 0) {
                return;
            }
            $totalBayar = 0;
        } elseif ($totalBayar <= 0) {
            return;
        }

        $tglBayar = (string) ($billing['tgl_billing'] ?? '');
        if ($tglBayar === '') {
            $tglBayar = date('Y-m-d');
        }
        $jamBayar = (string) ($billing['jam_billing'] ?? '');
        if ($jamBayar === '') {
            $jamBayar = date('H:i:s');
        }

        $keterangan = trim((string) ($billing['keterangan'] ?? ''));
        if ($keterangan === '') {
            $keterangan = 'Tunai';
        }
        $metode = (stripos($keterangan, 'Non Tunai') === 0) ? 'Non Tunai' : 'Tunai';

        // Keterangan disamakan dengan split bill bawaan plugin; catatan kasir
        // tetap disimpan di belakangnya.
        $catatan = trim((string) preg_replace('/^(Tunai|Non Tunai)\s*-?\s*/i', '', $keterangan));
        $ketSimpan = 'Split bill';
        if ($tidakDiklaim) {
            $ketSimpan .= ' (Tidak Di-claim)';
        }
        if ($catatan !== '' && stripos($catatan, 'tidak di-claim') === false) {
            $ketSimpan .= ' - ' . $catatan;
        }

        $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran (no_rawat, tgl_bayar, jam_bayar, metode, jumlah_bayar, id_user, keterangan)
          VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $noRawat,
            $tglBayar,
            $jamBayar,
            $metode,
            $totalBayar,
            (int) ($billing['id_user'] ?? 0),
            $ketSimpan
        ]);

        $pembayaranId = (int) $pdo->lastInsertId();
        if ($pembayaranId <= 0) {
            throw new \Exception('ID pembayaran alokasi tidak didapat.');
        }

        $stmtDetail = $pdo->prepare("INSERT INTO mlite_billing_pembayaran_detail (pembayaran_id, kelompok, jumlah_alokasi, ref_modul)
          VALUES (?, ?, ?, ?)");
        foreach ($alokasi as $kelompok => $baris) {
            $nominal = $tidakDiklaim
                ? (float) ($baris['dibebaskan'] ?? 0)
                : (float) ($baris['bayar'] ?? 0);
            if ($nominal <= 0) {
                continue;
            }
            $stmtDetail->execute([
                $pembayaranId,
                $kelompok,
                $nominal,
                $tidakDiklaim ? 'nonklaim' : null
            ]);
        }
    }

    protected function getSplitBillHistory($noRawat)
    {
        try {
            $stmt = $this->core->db()->pdo()->prepare("SELECT h.id, h.tgl_bayar, h.jam_bayar, h.metode, h.jumlah_bayar, h.id_user, h.keterangan,
                GROUP_CONCAT(DISTINCT d.kelompok ORDER BY d.id SEPARATOR ', ') AS kelompok,
                GROUP_CONCAT(DISTINCT CASE d.kelompok
                    WHEN 'ADMIN' THEN 'Administrasi/Registrasi'
                    WHEN 'TINDAKAN' THEN 'Tindakan'
                    WHEN 'OBAT' THEN 'Obat & BHP'
                    WHEN 'LAB' THEN 'Laboratorium'
                    WHEN 'RAD' THEN 'Radiologi'
                    WHEN 'OPERASI' THEN 'Operasi'
                    WHEN 'TAMBAHAN' THEN 'Tambahan/Lain-lain'
                    ELSE d.kelompok
                END ORDER BY d.id SEPARATOR ', ') AS kelompok_label
                FROM mlite_billing_pembayaran h
                LEFT JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id = h.id
                WHERE h.no_rawat = ?
                GROUP BY h.id
                ORDER BY h.tgl_bayar DESC, h.jam_bayar DESC, h.id DESC");
            $stmt->execute([$noRawat]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    protected function buildSplitBillSummary($noRawat, array $totals)
    {
        $paid = $this->getSplitBillPaidByKelompok($noRawat);

        $map = [
            'ADMIN' => 'Administrasi/Registrasi',
            'TINDAKAN' => 'Tindakan',
            'OBAT' => 'Obat & BHP',
            'LAB' => 'Laboratorium',
            'RAD' => 'Radiologi',
            'OPERASI' => 'Operasi',
            'TAMBAHAN' => 'Tambahan/Lain-lain'
        ];

        $groups = [];
        $totalTagihan = 0;
        $totalTerbayar = 0;
        $totalSisa = 0;

        foreach ($map as $code => $label) {
            $total = (float) ($totals[$code] ?? 0);
            $paidAmt = (float) ($paid[$code] ?? 0);
            $remaining = $total - $paidAmt;
            if ($remaining < 0) {
                $remaining = 0;
            }

            $groups[] = [
                'kelompok' => $code,
                'label' => $label,
                'total' => $total,
                'paid' => $paidAmt,
                'remaining' => $remaining,
                'status' => ($remaining <= 0 ? 'Lunas' : ($paidAmt > 0 ? 'Parsial' : 'Open'))
            ];

            $totalTagihan += $total;
            $totalTerbayar += $paidAmt;
            $totalSisa += $remaining;
        }

        return [
            'groups' => $groups,
            'total_tagihan' => $totalTagihan,
            'total_terbayar' => $totalTerbayar,
            'total_sisa' => $totalSisa
        ];
    }

    protected function calculateSplitBillGroupTotals($noRawat, $status = 'Ralan')
    {
        try {
            $pdo = $this->core->db()->pdo();

            $reg = $this->db('poliklinik')
                ->join('reg_periksa', 'reg_periksa.kd_poli=poliklinik.kd_poli')
                ->where('no_rawat', $noRawat)
                ->oneArray();
            $registrasi = 0;
            if ($reg) {
                $registrasi = (float) ($reg['registrasi'] ?? 0);
                if (($reg['stts_daftar'] ?? '') === 'Lama') {
                    $registrasi = (float) ($reg['registrasilama'] ?? $registrasi);
                }
            }

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(biaya_rawat),0) AS total FROM rawat_jl_dr WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $tindakan = (float) ($stmt->fetchColumn() ?: 0);
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(biaya_rawat),0) AS total FROM rawat_jl_pr WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $tindakan += (float) ($stmt->fetchColumn() ?: 0);
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(biaya_rawat),0) AS total FROM rawat_jl_drpr WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $tindakan += (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(total + embalase + tuslah),0) AS total FROM detail_pemberian_obat WHERE no_rawat = ? AND status = ?");
            $stmt->execute([$noRawat, $status]);
            $obat = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(biaya),0) AS total FROM periksa_lab WHERE no_rawat = ? AND status = ?");
            $stmt->execute([$noRawat, $status]);
            $lab = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(biaya),0) AS total FROM periksa_radiologi WHERE no_rawat = ? AND status = ?");
            $stmt->execute([$noRawat, $status]);
            $rad = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(
                biayaoperator1+biayaoperator2+biayaoperator3+
                biayaasisten_operator1+biayaasisten_operator2+
                biayadokter_anak+biayaperawaat_resusitas+
                biayadokter_anestesi+biayaasisten_anestesi+
                biayabidan+biayaperawat_luar
            ),0) AS total FROM operasi WHERE no_rawat = ? AND status = ?");
            $stmt->execute([$noRawat, $status]);
            $operasi = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(hargasatuan * jumlah),0) AS total FROM beri_obat_operasi WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $operasiObat = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(total),0) AS total FROM resep_pulang WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $obatPulang = (float) ($stmt->fetchColumn() ?: 0);

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(besar_biaya),0) AS total FROM tambahan_biaya WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $tambahan = (float) ($stmt->fetchColumn() ?: 0);

            return [
                'ADMIN' => $registrasi,
                'TINDAKAN' => $tindakan,
                'OBAT' => $obat,
                'LAB' => $lab,
                'RAD' => $rad,
                'OPERASI' => ($operasi + $operasiObat),
                'TAMBAHAN' => ($obatPulang + $tambahan)
            ];
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Total tagihan seluruh kunjungan rawat jalan (semua pos layanan).
     * Dipakai nota (struk) dan invoice lengkap supaya keduanya mencetak total
     * semua tagihan kunjungan, bukan hanya baris faktur terakhir.
     */
    protected function getTotalTagihanKunjungan($noRawat)
    {
        $total = 0;
        foreach ($this->calculateSplitBillGroupTotals($noRawat) as $nominal) {
            $total += (float) $nominal;
        }
        return $total;
    }

    /**
     * Ganti nilai uang faktur dengan total seluruh kunjungan.
     * Potongan tetap diambil dari faktur terakhir (potongan aktif).
     */
    protected function terapkanTotalKunjunganKeBilling(array $billing, $noRawat)
    {
        $total = $this->getTotalTagihanKunjungan($noRawat);
        if ($total <= 0) {
            $total = (float) ($billing['jumlah_total'] ?? 0);
        }
        $potongan = (float) ($billing['potongan'] ?? 0);

        $billing['jumlah_total'] = $total;
        $billing['potongan'] = $potongan;
        $billing['jumlah_harus_bayar'] = max(0, $total - $potongan);

        return $billing;
    }

    /**
     * Hitung ulang nominal faktur dan status bayar dari catatan split bill.
     * Dipakai setelah pembayaran disimpan atau dihapus.
     */
    protected function updateFakturSetelahPembayaran($noRawat)
    {
        $noRawat = trim((string) $noRawat);
        if ($noRawat === '') {
            return;
        }

        $faktur = $this->db('mlite_billing')
            ->where('no_rawat', $noRawat)
            ->like('kd_billing', 'RJ%')
            ->desc('id_billing')
            ->oneArray();

        $totalDibayar = 0;
        try {
            $stmt = $this->core->db()->pdo()->prepare("SELECT COALESCE(SUM(jumlah_bayar),0) FROM mlite_billing_pembayaran WHERE no_rawat = ?");
            $stmt->execute([$noRawat]);
            $totalDibayar = (float) $stmt->fetchColumn();
        } catch (\Exception $e) {
        }

        if (!empty($faktur['id_billing'])) {
            $this->db('mlite_billing')->where('id_billing', $faktur['id_billing'])->update(['jumlah_bayar' => $totalDibayar]);
        }

        $totals = $this->calculateSplitBillGroupTotals($noRawat, 'Ralan');
        if ($totals) {
            $this->updateStatusBayarFromSplitSummary($noRawat, $this->buildSplitBillSummary($noRawat, $totals));
        } elseif (!empty($faktur['id_billing'])) {
            $this->db('reg_periksa')->where('no_rawat', $noRawat)->update(['status_bayar' => 'Sudah Bayar']);
        }
    }

    protected function getSplitBillSummaryForLocking($noRawat, $status = 'Ralan')
    {
        try {
            if (!$this->isBillingParsialEnabled()) {
                return null;
            }
            $totals = $this->calculateSplitBillGroupTotals($noRawat, $status);
            if (!$totals) {
                return null;
            }
            return $this->buildSplitBillSummary($noRawat, $totals);
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function updateStatusBayarFromSplitSummary($noRawat, array $summary)
    {
        $totalSisa = (float) ($summary['total_sisa'] ?? 0);
        $totalTagihan = (float) ($summary['total_tagihan'] ?? 0);
        $statusBayar = ($totalTagihan > 0 && $totalSisa <= 0) ? 'Sudah Bayar' : 'Belum Bayar';
        try {
            $this->db('reg_periksa')->where('no_rawat', $noRawat)->save(['status_bayar' => $statusBayar]);
        } catch (\Exception $e) {
        }
    }

    public function apiBillingList()
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'kasir_rawat_jalan')) {
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission to access this resource']);
            exit;
        }
        
        $page = $_GET['page'] ?? 1;
        $per_page = $_GET['per_page'] ?? 10;
        $offset = ($page - 1) * $per_page;
        $search = $_GET['s'] ?? '';
        $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
        $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');

        $query = $this->db('mlite_billing')
            ->join('reg_periksa', 'reg_periksa.no_rawat = mlite_billing.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
            ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
            ->join('penjab', 'penjab.kd_pj = reg_periksa.kd_pj')
            ->where('mlite_billing.tgl_billing', '>=', $tgl_awal)
            ->where('mlite_billing.tgl_billing', '<=', $tgl_akhir)
            ->like('mlite_billing.kd_billing', 'RJ%');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('reg_periksa.no_rawat', 'LIKE', "%$search%")
                  ->orWhere('pasien.nm_pasien', 'LIKE', "%$search%")
                  ->orWhere('pasien.no_rkm_medis', 'LIKE', "%$search%");
            });
        }

        $total = $query->count();
        $data = $query->select('mlite_billing.*')
            ->select('reg_periksa.no_rkm_medis')
            ->select('reg_periksa.status_bayar')
            ->select('pasien.nm_pasien')
            ->select('poliklinik.nm_poli')
            ->select('dokter.nm_dokter')
            ->select('penjab.png_jawab')
            ->offset($offset)
            ->limit($per_page)
            ->desc('mlite_billing.tgl_billing')
            ->desc('mlite_billing.jam_billing')
            ->toArray();

        foreach ($data as &$row) {
             $row['total_tagihan'] = $row['jumlah_harus_bayar'];
        }

        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'data' => htmlspecialchars_array($data),
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page
        ]);
        exit;
    }

    public function apiBillingDetail($no_rawat)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'kasir_rawat_jalan')) {
             echo json_encode(['status' => 'error', 'message' => 'You do not have permission to access this resource']);
             exit;
        }
        $no_rawat = revertNorawat($no_rawat);
        $billingControl = $this->getBillingClosingState($no_rawat);

        // Basic Info
        $reg_periksa = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli = reg_periksa.kd_poli')
            ->where('reg_periksa.no_rawat', $no_rawat)
            ->oneArray();

        if (!$reg_periksa) {
            echo json_encode(['status' => 'error', 'message' => 'Data not found']);
            exit;
        }

        $details = [];
        $total_biaya = 0;

        // 1. Registrasi
        $poliklinik = $this->db('poliklinik')->where('kd_poli', $reg_periksa['kd_poli'])->oneArray();
        $biaya_reg = ($reg_periksa['stts_daftar'] == 'Lama') ? $poliklinik['registrasilama'] : $poliklinik['registrasi'];
        $details[] = [
            'kategori' => 'Registrasi',
            'nama' => 'Biaya Registrasi',
            'biaya' => $biaya_reg,
            'jumlah' => 1,
            'subtotal' => $biaya_reg
        ];
        $total_biaya += $biaya_reg;

        // 2. Tindakan Dokter
        $tindakan_dr = $this->db('rawat_jl_dr')
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_dr.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)->toArray();
        foreach ($tindakan_dr as $t) {
            $details[] = [
                'kategori' => 'Tindakan Dokter',
                'nama' => $t['nm_perawatan'],
                'biaya' => $t['biaya_rawat'],
                'jumlah' => 1,
                'subtotal' => $t['biaya_rawat'],
                'kd_jenis_prw' => $t['kd_jenis_prw'],
                'tgl_perawatan' => $t['tgl_perawatan'],
                'jam_rawat' => $t['jam_rawat'],
                'provider' => 'rawat_jl_dr',
                'type' => 'tindakan'
            ];
            $total_biaya += $t['biaya_rawat'];
        }

        // 3. Tindakan Perawat
        $tindakan_pr = $this->db('rawat_jl_pr')
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_pr.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)->toArray();
        foreach ($tindakan_pr as $t) {
            $details[] = [
                'kategori' => 'Tindakan Perawat',
                'nama' => $t['nm_perawatan'],
                'biaya' => $t['biaya_rawat'],
                'jumlah' => 1,
                'subtotal' => $t['biaya_rawat'],
                'kd_jenis_prw' => $t['kd_jenis_prw'],
                'tgl_perawatan' => $t['tgl_perawatan'],
                'jam_rawat' => $t['jam_rawat'],
                'provider' => 'rawat_jl_pr',
                'type' => 'tindakan'
            ];
            $total_biaya += $t['biaya_rawat'];
        }

        // 4. Tindakan Dokter & Perawat
        $tindakan_drpr = $this->db('rawat_jl_drpr')
            ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_drpr.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)->toArray();
        foreach ($tindakan_drpr as $t) {
            $details[] = [
                'kategori' => 'Tindakan Dokter & Perawat',
                'nama' => $t['nm_perawatan'],
                'biaya' => $t['biaya_rawat'],
                'jumlah' => 1,
                'subtotal' => $t['biaya_rawat'],
                'kd_jenis_prw' => $t['kd_jenis_prw'],
                'tgl_perawatan' => $t['tgl_perawatan'],
                'jam_rawat' => $t['jam_rawat'],
                'provider' => 'rawat_jl_drpr',
                'type' => 'tindakan'
            ];
            $total_biaya += $t['biaya_rawat'];
        }

        // 5. Obat & BHP
        $obat = $this->db('detail_pemberian_obat')
            ->join('databarang', 'databarang.kode_brng = detail_pemberian_obat.kode_brng')
            ->where('no_rawat', $no_rawat)
            ->where('detail_pemberian_obat.status', 'Ralan')
            ->toArray();
            
        foreach ($obat as $o) {
            $details[] = [
                'kategori' => 'Obat & BHP',
                'nama' => $o['nama_brng'],
                'biaya' => $o['biaya_obat'],
                'jumlah' => $o['jml'],
                'subtotal' => $o['total'] + $o['embalase'] + $o['tuslah'],
                'kode_brng' => $o['kode_brng'],
                'tgl_peresepan' => $o['tgl_perawatan'],
                'jam_peresepan' => $o['jam'],
                'kd_bangsal' => $o['kd_bangsal'],
                'type' => 'obat'
            ];
            $total_biaya += ($o['total'] + $o['embalase'] + $o['tuslah']);
        }

        // 6. Laboratorium
        $lab = $this->db('periksa_lab')
            ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = periksa_lab.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)
            ->where('periksa_lab.status', 'Ralan')
            ->toArray();
        foreach ($lab as $l) {
            $details[] = [
                'kategori' => 'Laboratorium',
                'nama' => $l['nm_perawatan'],
                'biaya' => $l['biaya'],
                'jumlah' => 1,
                'subtotal' => $l['biaya'],
                'kd_jenis_prw' => $l['kd_jenis_prw'],
                'tgl_perawatan' => $l['tgl_periksa'],
                'jam_rawat' => $l['jam'],
                'type' => 'lab'
            ];
            $total_biaya += $l['biaya'];
        }

        // 7. Radiologi
        $rad = $this->db('periksa_radiologi')
            ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = periksa_radiologi.kd_jenis_prw')
            ->where('no_rawat', $no_rawat)
            ->where('periksa_radiologi.status', 'Ralan')
            ->toArray();
        foreach ($rad as $r) {
            $details[] = [
                'kategori' => 'Radiologi',
                'nama' => $r['nm_perawatan'],
                'biaya' => $r['biaya'],
                'jumlah' => 1,
                'subtotal' => $r['biaya'],
                'kd_jenis_prw' => $r['kd_jenis_prw'],
                'tgl_perawatan' => $r['tgl_periksa'],
                'jam_rawat' => $r['jam'],
                'type' => 'rad'
            ];
            $total_biaya += $r['biaya'];
        }
        
        // 8. Tambahan Biaya
        $tambahan = $this->db('tambahan_biaya')->where('no_rawat', $no_rawat)->toArray();
        foreach ($tambahan as $t) {
             $details[] = [
                'kategori' => 'Tambahan',
                'nama' => $t['nama_biaya'],
                'biaya' => $t['besar_biaya'],
                'jumlah' => 1,
                'subtotal' => $t['besar_biaya']
            ];
            $total_biaya += $t['besar_biaya'];
        }

        // 9. Obat Pulang
        $resep_pulang = $this->db('resep_pulang')
            ->join('databarang', 'databarang.kode_brng = resep_pulang.kode_brng')
            ->where('resep_pulang.no_rawat', $no_rawat)
            ->toArray();
        foreach ($resep_pulang as $r) {
            $details[] = [
                'kategori' => 'Obat Pulang',
                'nama' => $r['nama_brng'],
                'biaya' => $r['harga'],
                'jumlah' => $r['jml_barang'],
                'subtotal' => $r['total'],
                'kode_brng' => $r['kode_brng'],
                'tanggal' => $r['tanggal'],
                'jam' => $r['jam'],
                'type' => 'obat_pulang'
            ];
            $total_biaya += $r['total'];
        }

        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'data' => [
                'registrasi' => $reg_periksa,
                'details' => $details,
                'total' => $total_biaya,
                'billing_control' => $billingControl
            ]
        ], JSON_PRETTY_PRINT);
        exit;
    }

    public function apiBilling($no_rawat)
    {
        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'kasir_rawat_jalan')) {
             echo json_encode(['status' => 'error', 'message' => 'You do not have permission to access this resource']);
             exit;
        }
        $no_rawat = revertNorawat($no_rawat);
        $all = isset($_GET['all']) && $_GET['all'] == 'true';

        $query = $this->db('mlite_billing')
            ->where('no_rawat', $no_rawat)
            ->like('kd_billing', 'RJ%');

        if (isset($_GET['tgl_awal']) && isset($_GET['tgl_akhir'])) {
            $query->where('tgl_billing', '>=', $_GET['tgl_awal'])
                  ->where('tgl_billing', '<=', $_GET['tgl_akhir']);
        }

        if ($all) {
            $billing = $query
                ->desc('tgl_billing')
                ->desc('jam_billing')
                ->toArray();
        } else {
            $billing = $query
                ->desc('tgl_billing')
                ->desc('jam_billing')
                ->oneArray();
        }
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'success',
            'data' => $billing
        ]);
        exit;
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
        $q = isset($_GET['q']) ? (string) $_GET['q'] : (isset($_POST['q']) ? (string) $_POST['q'] : '');
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $cek_laboratorium = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
        $cek_radiologi = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar, $page, $q);

        // Tautan dari modul lain (mis. vedika_pro) dapat membawa ?no_rawat=...
        // agar billing perawatan tersebut langsung dibuka tanpa mencari di daftar.
        $this->assign['auto_no_rawat'] = '';
        $this->assign['auto_no_rkm_medis'] = '';
        $this->assign['auto_nm_pasien'] = '';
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
            }
        }

        return $this->draw('manage.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'cek_laboratorium' => htmlspecialchars_array($cek_laboratorium), 'cek_radiologi' => htmlspecialchars_array($cek_radiologi)]);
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
        $cek_laboratorium = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
        $cek_radiologi = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();
        $page = isset($_POST['page']) ? (int) $_POST['page'] : (isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $q = isset($_POST['q']) ? (string) $_POST['q'] : (isset($_GET['q']) ? (string) $_GET['q'] : '');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, '', $page, $q);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'cek_laboratorium' => htmlspecialchars_array($cek_laboratorium), 'cek_radiologi' => htmlspecialchars_array($cek_radiologi)]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $status_bayar='', $page=1, $q='')
    {
        ini_set('memory_limit', '512M');
        $this->_addHeaderFiles();

        $this->assign['kd_billing'] = 'RJ.'.date('d.m.Y.H.i.s');
        $this->assign['poliklinik']     = $this->db('poliklinik')->where('status', '1')->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';
        $this->assign['no_reg']     = '';
        $this->assign['tgl_registrasi']= date('Y-m-d');
        $this->assign['jam_reg']= date('H:i:s');
        $this->assign['input_kasir'] = $this->settings('settings', 'input_kasir');

        $params = [$tgl_kunjungan, $tgl_kunjungan_akhir];
        $sql = "SELECT reg_periksa.*,
            pasien.*,
            dokter.*,
            poliklinik.*,
            penjab.*
          FROM reg_periksa, pasien, dokter, poliklinik, penjab
          WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.tgl_registrasi BETWEEN ? AND ?
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";

        if($status_periksa == 'belum') {
          $sql .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $sql .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $sql .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }

        // Kata kunci disaring di SQL agar mencakup seluruh halaman, bukan hanya
        // 50 baris yang sedang tampil.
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

        $pageBase = url([ADMIN, 'kasir_rawat_jalan', 'data']);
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

        // Ringkasan billing per kunjungan untuk kolom cicilan dan metode bayar.
        $billing_map = [];
        $noRawats = [];
        foreach ($rows as $r) {
          if (isset($r['no_rawat']) && $r['no_rawat'] !== '') {
            $noRawats[] = $r['no_rawat'];
          }
        }
        if (!empty($noRawats)) {
          try {
            $inClause = implode(',', array_fill(0, count($noRawats), '?'));
            $bStmt = $this->db()->pdo()->prepare("SELECT no_rawat, jumlah_bayar, keterangan FROM mlite_billing WHERE kd_billing LIKE 'RJ%' AND no_rawat IN ($inClause)");
            $bStmt->execute(array_values($noRawats));
            while ($b = $bStmt->fetch(\PDO::FETCH_ASSOC)) {
              $billing_map[$b['no_rawat']][] = $b;
            }
          } catch (\Exception $e) {
            $billing_map = [];
          }
        }

        // Hasil query billing tidak pernah dipakai: kondisi di bawah masih memakai
        // $get_faktur yang tak terdefinisi, jadi query per baris tidak dijalankan lagi.
        $this->assign['list'] = [];
        foreach ($rows as $row) {
          $billings = isset($billing_map[$row['no_rawat']]) ? $billing_map[$row['no_rawat']] : [];
          $total_bayar = 0;
          $metode_list = [];
          foreach ($billings as $b) {
            $total_bayar += floatval($b['jumlah_bayar']);
            $ket = trim((string) ($b['keterangan'] ?? ''));
            if (preg_match('/non[\s_-]*tunai/i', $ket) || preg_match('/transfer|debit|kredit|edc|qris|bank/i', $ket)) {
              $m = 'Non Tunai';
            } elseif (preg_match('/tidak\s*di-?claim|coass/i', $ket)) {
              $m = 'Tidak Di-claim';
            } else {
              $m = 'Tunai';
            }
            if (!in_array($m, $metode_list, true)) {
              $metode_list[] = $m;
            }
          }
          $row['total_bayar'] = $total_bayar;
          $row['jml_faktur'] = count($billings);
          if (count($metode_list) > 0) {
            $row['metode_bayar'] = implode(' & ', $metode_list);
          } elseif (($row['status_bayar'] ?? '') == 'Sudah Bayar') {
            $row['metode_bayar'] = 'Tunai';
          } else {
            $row['metode_bayar'] = '-';
          }
          if(empty($get_faktur)) {
            $row['kd_billing'] = 'RJ.'.date('d.m.Y.H.i.s');
            $row['tgl_billing'] = date('Y-m-d H:i');
          }
          $this->assign['list'][] = $row;
        }

    }

    public function postSaveDetail()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      if($_POST['kat'] == 'tindakan') {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        if($_POST['provider'] == 'rawat_jl_dr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {
            $this->db('rawat_jl_dr')->save([
              'no_rawat' => $_POST['no_rawat'],
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'kd_dokter' => $_POST['kode_provider'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
              'material' => $jns_perawatan['material'],
              'bhp' => $jns_perawatan['bhp'],
              'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
              'kso' => $jns_perawatan['kso'],
              'menejemen' => $jns_perawatan['menejemen'],
              'biaya_rawat' => $jns_perawatan['total_byrdr'],
              'stts_bayar' => 'Belum'
            ]);
          }
        }
        if($_POST['provider'] == 'rawat_jl_pr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {
            $this->db('rawat_jl_pr')->save([
              'no_rawat' => $_POST['no_rawat'],
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'nip' => $_POST['kode_provider2'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
              'material' => $jns_perawatan['material'],
              'bhp' => $jns_perawatan['bhp'],
              'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
              'kso' => $jns_perawatan['kso'],
              'menejemen' => $jns_perawatan['menejemen'],
              'biaya_rawat' => $jns_perawatan['total_byrpr'],
              'stts_bayar' => 'Belum'
            ]);
          }
        }
        if($_POST['provider'] == 'rawat_jl_drpr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {
            $this->db('rawat_jl_drpr')->save([
              'no_rawat' => $_POST['no_rawat'],
              'kd_jenis_prw' => $_POST['kd_jenis_prw'],
              'kd_dokter' => $_POST['kode_provider'],
              'nip' => $_POST['kode_provider2'],
              'tgl_perawatan' => $_POST['tgl_perawatan'],
              'jam_rawat' => date('H:i:s', strtotime($_POST['jam_rawat']. ' +'.$i.'0 seconds')),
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
      }
      if($_POST['kat'] == 'obat') {

        $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $_POST['kd_jenis_prw'])->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))->oneArray();
        $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
        $get_databarang = $this->db('databarang')->where('kode_brng', $_POST['kd_jenis_prw'])->oneArray();

        // Alokasi FEFO per batch
        $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
        $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $_POST['kd_jenis_prw'], $this->settings->get('farmasi.deporalan'), (float)$_POST['jml']);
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
          ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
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
              'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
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
              'biaya_obat' => isset($_POST['biaya']) ? $_POST['biaya'] : $portion['h_beli'],
              'jml' => $portion['jml'],
              'embalase' => '0',
              'tuslah' => '0',
              'total' => (isset($_POST['biaya']) ? $_POST['biaya'] : $portion['h_beli']) * $portion['jml'],
              'status' => 'Ralan',
              'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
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

      if($_POST['kat'] == 'laboratorium') {
        $jns_perawatan = $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        $this->db('periksa_lab')
          ->save([
            'no_rawat' => $_POST['no_rawat'],
            'nip' => $_POST['kode_provider2'],
            'kd_jenis_prw' => $_POST['kd_jenis_prw'],
            'tgl_periksa' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'dokter_perujuk' => $_POST['kode_provider'],
            'bagian_rs' => $jns_perawatan['bagian_rs'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'],
            'kd_dokter' => $this->settings->get('settings.pj_laboratorium'),
            'status' => 'Ralan'
          ]);
      }

      if($_POST['kat'] == 'radiologi') {
        $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        $this->db('periksa_radiologi')
          ->save([
            'no_rawat' => $_POST['no_rawat'],
            'nip' => $_POST['kode_provider2'],
            'kd_jenis_prw' => $_POST['kd_jenis_prw'],
            'tgl_periksa' => $_POST['tgl_perawatan'],
            'jam' => $_POST['jam_rawat'],
            'dokter_perujuk' => $_POST['kode_provider'],
            'bagian_rs' => $jns_perawatan['bagian_rs'],
            'bhp' => $jns_perawatan['bhp'],
            'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
            'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
            'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
            'kso' => $jns_perawatan['kso'],
            'menejemen' => $jns_perawatan['menejemen'],
            'biaya' => $jns_perawatan['total_byr'],
            'kd_dokter' => $this->settings->get('settings.pj_radiologi'),
            'status' => 'Ralan'
          ]);
      }

      header('Content-Type: application/json');
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function postHapusDetail()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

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
      header('Content-Type: application/json');
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function postHapusLaboratorium()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      $this->db('periksa_lab')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
      ->where('tgl_periksa', $_POST['tgl_perawatan'])
      ->where('jam', $_POST['jam_rawat'])
      ->where('status', 'Ralan')
      ->delete();
      header('Content-Type: application/json');
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function postHapusRadiologi()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      $this->db('periksa_radiologi')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
      ->where('tgl_periksa', $_POST['tgl_perawatan'])
      ->where('jam', $_POST['jam_rawat'])
      ->where('status', 'Ralan')
      ->delete();
      header('Content-Type: application/json');
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function postHapusObat()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $_POST['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))->oneArray();
      if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }

      // Baca detail pemberian sebelum dihapus: batch asal yang dikembalikan
      $detail_rows = $this->db('detail_pemberian_obat')
        ->where('tgl_perawatan', $_POST['tgl_peresepan'])
        ->where('jam', $_POST['jam_peresepan'])
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kode_brng', $_POST['kode_brng'])
        ->where('status', 'Ralan')
        ->toArray();
      foreach ($detail_rows as $detail_row) {
        \Systems\PharmacyBatches::credit(
          $this->db()->pdo(),
          $_POST['kode_brng'],
          $this->settings->get('farmasi.deporalan'),
          $detail_row['no_batch'],
          $detail_row['no_faktur'],
          $detail_row['jml'],
          $detail_row['h_beli']
        );
      }

      $this->db('gudangbarang')
        ->where('kode_brng', $_POST['kode_brng'])
        ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->update([
          'stok' => $get_gudangbarang['stok'] + $_POST['jml']
        ]);

      // Riwayat Hapus per batch asal
      if (!empty($detail_rows)) {
        foreach ($detail_rows as $detail_row) {
          $this->db('riwayat_barang_medis')
            ->save([
              'kode_brng' => $_POST['kode_brng'],
              'stok_awal' => $get_gudangbarang['stok'],
              'masuk' => $detail_row['jml'],
              'keluar' => '0',
              'stok_akhir' => $get_gudangbarang['stok'] + $_POST['jml'],
              'posisi' => 'Pemberian Obat',
              'tanggal' => $_POST['tgl_peresepan'],
              'jam' => $_POST['jam_peresepan'],
              'petugas' => $this->core->getUserInfo('fullname', null, true),
              'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
              'status' => 'Hapus',
              'no_batch' => $detail_row['no_batch'],
              'no_faktur' => $detail_row['no_faktur'],
              'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
            ]);
        }
      } else {
        \Systems\PharmacyBatches::credit(
          $this->db()->pdo(),
          $_POST['kode_brng'],
          $this->settings->get('farmasi.deporalan'),
          $get_gudangbarang['no_batch'],
          $get_gudangbarang['no_faktur'],
          (float) $_POST['jml']
        );
        $this->db('riwayat_barang_medis')
          ->save([
            'kode_brng' => $_POST['kode_brng'],
            'stok_awal' => $get_gudangbarang['stok'],
            'masuk' => $_POST['jml'],
            'keluar' => '0',
            'stok_akhir' => $get_gudangbarang['stok'] + $_POST['jml'],
            'posisi' => 'Pemberian Obat',
            'tanggal' => $_POST['tgl_peresepan'],
            'jam' => $_POST['jam_peresepan'],
            'petugas' => $this->core->getUserInfo('fullname', null, true),
            'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
            'status' => 'Hapus',
            'no_batch' => $get_gudangbarang['no_batch'],
            'no_faktur' => $get_gudangbarang['no_faktur'],
            'keterangan' => $_POST['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $_POST['no_rawat']))
          ]);
      }

      $this->db('detail_pemberian_obat')
        ->where('tgl_perawatan', $_POST['tgl_peresepan'])
        ->where('jam', $_POST['jam_peresepan'])
        ->where('no_rawat', $_POST['no_rawat'])
        ->where('kode_brng', $_POST['kode_brng'])
        ->where('jml', $_POST['jml'])
        ->where('status', 'Ralan')
        ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->delete();

      header('Content-Type: application/json');
      echo json_encode(['status' => 'success']);
      exit();
    }

    public function anyRincian()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');

      $cek_laboratorium = $this->db('mlite_modules')->where('dir', 'laboratorium')->oneArray();
      $cek_radiologi = $this->db('mlite_modules')->where('dir', 'radiologi')->oneArray();

      $poliklinik = $this->db('poliklinik')
        ->join('reg_periksa', 'reg_periksa.kd_poli=poliklinik.kd_poli')
        ->where('no_rawat', $_POST['no_rawat'])
        ->oneArray();
      if($poliklinik['stts_daftar'] == 'Lama') {
        $poliklinik['registrasi'] = $poliklinik['registrasilama'];
      }
      $biaya_registrasi = (float) ($poliklinik['registrasi'] ?? 0);

      $rows_rawat_jl_dr = $this->db('rawat_jl_dr')->where('no_rawat', $_POST['no_rawat'])->toArray();
      $rows_rawat_jl_pr = $this->db('rawat_jl_pr')->where('no_rawat', $_POST['no_rawat'])->toArray();
      $rows_rawat_jl_drpr = $this->db('rawat_jl_drpr')->where('no_rawat', $_POST['no_rawat'])->toArray();

      $jumlah_total = 0;
      $rawat_jl_dr = [];
      $rawat_jl_pr = [];
      $rawat_jl_drpr = [];
      $no_tindakan = 1;

      if($rows_rawat_jl_dr) {
        foreach ($rows_rawat_jl_dr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'Dokter';
          $rawat_jl_dr[] = $row;
        }
      }

      if($rows_rawat_jl_pr) {
        foreach ($rows_rawat_jl_pr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'Perawat';
          $rawat_jl_pr[] = $row;
        }
      }

      if($rows_rawat_jl_drpr) {
        foreach ($rows_rawat_jl_drpr as $row) {
          $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $row['kd_jenis_prw'])->oneArray();
          $row['nm_perawatan'] = $jns_perawatan['nm_perawatan'];
          $jumlah_total = $jumlah_total + $row['biaya_rawat'];
          $row['provider'] = 'Dokter & Perawat';
          $rawat_jl_drpr[] = $row;
        }
      }

      $merge_tindakan = array_merge($rawat_jl_dr, $rawat_jl_pr, $rawat_jl_drpr);
      $tindakan = [];
      foreach ($merge_tindakan as $row) {
        $row['nomor'] = $no_tindakan++;
        $tindakan[] = $row;
      }

      // Collect racikan timestamps to exclude from detail_pemberian_obat
      $exclude_jams = [];
      $racikan_jams = $this->db('detail_obat_racikan')->where('no_rawat', $_POST['no_rawat'])->toArray();
      foreach($racikan_jams as $rj) {
          $exclude_jams[] = $rj['jam'];
      }

      $query_pemberian = $this->db('detail_pemberian_obat')
        ->where('detail_pemberian_obat.no_rawat', $_POST['no_rawat'])
        ->where('detail_pemberian_obat.status', 'Ralan');

      if(!empty($exclude_jams)) {
          $query_pemberian->notIn('jam', $exclude_jams);
      }

      $rows_pemberian_obat = $query_pemberian->toArray();

      $detail_pemberian_obat = [];
      $jumlah_total_obat = 0;
      $jumlah_total_embalase = 0;
      $jumlah_total_tuslah = 0;
      $jumlah_total_harga_beli = 0;
      $no_obat = 1;
      foreach ($rows_pemberian_obat as $row) {
        $row['nomor'] = $no_obat++;
        $databarang = $this->db('databarang')->where('kode_brng', $row['kode_brng'])->oneArray();
        $row['nama_brng'] = $databarang['nama_brng'];

        // Harga beli: nilai terekam saat pemberian obat, fallback ke master databarang
        $harga_beli = floatval($row['h_beli'] ?? 0);
        if ($harga_beli <= 0) {
          $harga_beli = floatval($databarang['h_beli'] ?? 0);
        }
        $jml_obat = floatval($row['jml']);
        $row['harga_beli'] = $harga_beli;
        $row['sub_harga_beli'] = $harga_beli * $jml_obat;

        // Harga jual ke pasien (satuan): biaya_obat bila terisi, dihitung dari total bila kosong
        $harga_jual = floatval($row['biaya_obat'] ?? 0);
        if ($harga_jual <= 0 && $jml_obat > 0) {
          $harga_jual = (floatval($row['total']) - floatval($row['embalase']) - floatval($row['tuslah'])) / $jml_obat;
        }
        $row['harga_jual'] = $harga_jual;
        $row['is_header'] = 0;
        $row['is_ingredient'] = 0;

        $jumlah_total_obat += floatval($row['total']);
        $jumlah_total_embalase += floatval($row['embalase']);
        $jumlah_total_tuslah += floatval($row['tuslah']);
        $jumlah_total_harga_beli += $harga_beli * $jml_obat;
        $detail_pemberian_obat[] = $row;
      }

      // Fetch detail_obat_racikan linked with riwayat_barang_medis for quantity
      $rows_obat_racikan = $this->db('obat_racikan')
        ->where('no_rawat', $_POST['no_rawat'])
        ->toArray();

      foreach ($rows_obat_racikan as $header) {
        $ingredients_map = $this->db('detail_obat_racikan')
            ->where('no_rawat', $header['no_rawat'])
            ->where('no_racik', $header['no_racik'])
            ->where('tgl_perawatan', $header['tgl_perawatan'])
            ->where('jam', $header['jam'])
            ->toArray();

        $total_racikan = 0;
        $total_embalase_racikan = 0;
        $total_tuslah_racikan = 0;
        $total_harga_beli_racikan = 0;
        $ingredient_rows = [];

        foreach ($ingredients_map as $map) {
            $row = $this->db('detail_pemberian_obat')
                ->where('no_rawat', $map['no_rawat'])
                ->where('kode_brng', $map['kode_brng'])
                ->where('tgl_perawatan', $map['tgl_perawatan'])
                ->where('jam', $map['jam'])
                ->where('status', 'Ralan')
                ->oneArray();

            if ($row) {
                $databarang = $this->db('databarang')->where('kode_brng', $row['kode_brng'])->oneArray();
                $row['nama_brng'] = $databarang['nama_brng'];

                // Harga beli per obat dalam racikan (fallback master databarang)
                $harga_beli = floatval($row['h_beli'] ?? 0);
                if ($harga_beli <= 0) {
                    $harga_beli = floatval($databarang['h_beli'] ?? 0);
                }
                $jml_obat = floatval($row['jml']);
                $row['harga_beli'] = $harga_beli;
                $row['sub_harga_beli'] = $harga_beli * $jml_obat;

                // Harga jual ke pasien (satuan)
                $harga_jual = floatval($row['biaya_obat'] ?? 0);
                if ($harga_jual <= 0 && $jml_obat > 0) {
                    $harga_jual = (floatval($row['total']) - floatval($row['embalase']) - floatval($row['tuslah'])) / $jml_obat;
                }
                $row['harga_jual'] = $harga_jual;

                $total_racikan += floatval($row['total']);
                $total_embalase_racikan += floatval($row['embalase']);
                $total_tuslah_racikan += floatval($row['tuslah']);
                $total_harga_beli_racikan += $harga_beli * $jml_obat;

                // Baris per obat dalam racikan: harga beli & harga jual ikut ditampilkan
                $row['nomor'] = '';
                $row['nama_brng'] = str_repeat("\u{00A0}", 4) . ' - ' . $row['nama_brng'];
                $row['is_header'] = 0;
                $row['is_ingredient'] = 1;

                $ingredient_rows[] = $row;
            }
        }

        $header_row = [];
        $header_row['nomor'] = $no_obat++;
        $header_row['nama_brng'] = ">> Racikan " . $header['no_racik'] . ": " . $header['nama_racik'] . " (" . $header['jml_dr'] . " Bungkus)";
        $header_row['jml'] = $header['jml_dr'];
        
        // Calculate unit price for display: total / qty
        if ($header['jml_dr'] > 0) {
            $header_row['biaya_obat'] = $total_racikan / $header['jml_dr'];
        } else {
            $header_row['biaya_obat'] = $total_racikan;
        }

        $header_row['total'] = $total_racikan;
        $header_row['harga_beli'] = $total_harga_beli_racikan;
        $header_row['sub_harga_beli'] = $total_harga_beli_racikan;
        $header_row['harga_jual'] = $header_row['biaya_obat'];
        $header_row['is_header'] = 1;
        $header_row['is_ingredient'] = 0;
        $header_row['embalase'] = $total_embalase_racikan;
        $header_row['tuslah'] = $total_tuslah_racikan;
        $header_row['no_rawat'] = $header['no_rawat'];
        $header_row['tgl_perawatan'] = $header['tgl_perawatan'];
        $header_row['jam'] = $header['jam'];
        $header_row['kode_brng'] = '-';

        $jumlah_total_obat += $total_racikan;
        $jumlah_total_embalase += $total_embalase_racikan;
        $jumlah_total_tuslah += $total_tuslah_racikan;
        $jumlah_total_harga_beli += $total_harga_beli_racikan;

        $detail_pemberian_obat[] = $header_row;
        
        foreach ($ingredient_rows as $row) {
            $detail_pemberian_obat[] = $row;
        }
      }
      

      $rows_periksa_lab = $this->db('periksa_lab')
      ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('periksa_lab.status', 'Ralan')
      ->toArray();

      $periksa_lab = [];
      $jumlah_total_lab = 0;
      $no_lab = 1;
      foreach ($rows_periksa_lab as $row) {
        $jumlah_total_lab += $row['biaya'];
        $row['nomor'] = $no_lab++;
        $periksa_lab[] = $row;
      }

      $rows_periksa_radiologi = $this->db('periksa_radiologi')
      ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
      ->where('no_rawat', $_POST['no_rawat'])
      ->where('periksa_radiologi.status', 'Ralan')
      ->toArray();

      $periksa_radiologi = [];
      $jumlah_total_radiologi = 0;
      $no_rad = 1;
      foreach ($rows_periksa_radiologi as $row) {
        $jumlah_total_radiologi += $row['biaya'];
        $row['nomor'] = $no_rad++;
        $periksa_radiologi[] = $row;
      }

      $jumlah_total_operasi = 0;
      $operasis = $this->db('operasi')->where('no_rawat', $_POST['no_rawat'])->where('status', 'Ralan')->toArray();
      foreach ($operasis as $operasi) {
        $operasi['jumlah'] = $operasi['biayaoperator1']+$operasi['biayaoperator2']+$operasi['biayaoperator3']+$operasi['biayaasisten_operator1']+$operasi['biayaasisten_operator2']+$operasi['biayadokter_anak']+$operasi['biayaperawaat_resusitas']+$operasi['biayadokter_anestesi']+$operasi['biayaasisten_anestesi']+$operasi['biayabidan']+$operasi['biayaperawat_luar'];
        $jumlah_total_operasi += $operasi['jumlah'];
      }
      $jumlah_total_obat_operasi = 0;
      $obat_operasis = $this->db('beri_obat_operasi')->where('no_rawat', $_POST['no_rawat'])->toArray();
      foreach ($obat_operasis as $obat_operasi) {
        $obat_operasi['harga'] = $obat_operasi['hargasatuan'] * $obat_operasi['jumlah'];
        $jumlah_total_obat_operasi += $obat_operasi['harga'];
      }

      $rows_resep_pulang = $this->db('resep_pulang')
        ->join('databarang', 'databarang.kode_brng=resep_pulang.kode_brng')
        ->where('resep_pulang.no_rawat', $_POST['no_rawat'])
        ->toArray();
      $resep_pulang = [];
      $no_resep_pulang = 1;
      $jumlah_total_obat_pulang = 0;
      foreach ($rows_resep_pulang as $row) {
        $row['nomor'] = $no_resep_pulang++;
        $jumlah_total_obat_pulang += $row['total'];
        $resep_pulang[] = $row;
      }

      $rows_tambahan_biaya = $this->db('tambahan_biaya')
        ->where('no_rawat', $_POST['no_rawat'])
        ->toArray();
      $tambahan_biaya = [];
      $no_tambahan_biaya = 1;
      $jumlah_total_tambahan = 0;
      foreach ($rows_tambahan_biaya as $row) {
        $row['nomor'] = $no_tambahan_biaya++;
        $jumlah_total_tambahan += $row['besar_biaya'];
        $tambahan_biaya[] = $row;
      }

      $totalTagihan = (float) $biaya_registrasi
        + (float) $jumlah_total
        + (float) $jumlah_total_obat
        + (float) $jumlah_total_embalase
        + (float) $jumlah_total_tuslah
        + (float) $jumlah_total_lab
        + (float) $jumlah_total_radiologi
        + (float) $jumlah_total_operasi
        + (float) $jumlah_total_obat_operasi
        + (float) $jumlah_total_obat_pulang
        + (float) $jumlah_total_tambahan;

      $billingTerakhir = $this->db('mlite_billing')
        ->where('no_rawat', $_POST['no_rawat'])
        ->like('kd_billing', 'RJ%')
        ->desc('id_billing')
        ->oneArray();

      $potonganAktif = (float) ($billingTerakhir['potongan'] ?? 0);
      $jumlahHarusBayarAktif = isset($billingTerakhir['jumlah_harus_bayar'])
        ? (float) $billingTerakhir['jumlah_harus_bayar']
        : max(0, $totalTagihan - $potonganAktif);
      $jumlahBayarAktif = (float) ($billingTerakhir['jumlah_bayar'] ?? 0);
      $kembalianAktif = $jumlahBayarAktif - $jumlahHarusBayarAktif;

      $billingParsialEnabled = $this->isBillingParsialEnabled();
      $splitBill = null;
      $splitHistory = [];
      if ($billingParsialEnabled) {
        $splitTotals = [
          'ADMIN' => (float) $biaya_registrasi,
          'TINDAKAN' => (float) $jumlah_total,
          'OBAT' => (float) ($jumlah_total_obat + $jumlah_total_embalase + $jumlah_total_tuslah),
          'LAB' => (float) $jumlah_total_lab,
          'RAD' => (float) $jumlah_total_radiologi,
          'OPERASI' => (float) ($jumlah_total_operasi + $jumlah_total_obat_operasi),
          'TAMBAHAN' => (float) ($jumlah_total_obat_pulang + $jumlah_total_tambahan)
        ];
        $splitBill = $this->buildSplitBillSummary($_POST['no_rawat'], $splitTotals);
        $splitHistory = $this->getSplitBillHistory($_POST['no_rawat']);
      }

      // ---------------------------------------------------------------------
      // Data tambahan untuk view tema. Tema berbayar dapat memakai rincian.html
      // sendiri yang butuh pos tagihan per kategori, status bebas biaya, dan
      // riwayat pembayaran. View bawaan plugin tidak memakai variabel di blok
      // ini, jadi hasil view bawaan tidak berubah.
      // ---------------------------------------------------------------------
      $noRawatTema = isset($_POST['no_rawat']) ? (string) $_POST['no_rawat'] : '';

      $pasien_tema = [];
      if ($noRawatTema !== '') {
        $pasien_tema = $this->db('reg_periksa')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->where('reg_periksa.no_rawat', $noRawatTema)
          ->select('pasien.*')
          ->select('reg_periksa.*')
          ->select(['nm_poli' => 'poliklinik.nm_poli'])
          ->select(['nm_dokter' => 'dokter.nm_dokter'])
          ->select(['png_jawab' => 'penjab.png_jawab'])
          ->oneArray();
        if (!$pasien_tema) {
          $pasien_tema = [];
        }
      }

      // Tandai tindakan yang tidak di-claim (stts_bayar = Suspen).
      $jumlah_total_coass = 0;
      foreach ($tindakan as $idxTindakan => $rowTindakan) {
        $isCoassTindakan = (($rowTindakan['stts_bayar'] ?? '') == 'Suspen');
        if (($rowTindakan['provider'] ?? '') == 'Dokter') {
          $providerTable = 'rawat_jl_dr';
        } elseif (($rowTindakan['provider'] ?? '') == 'Perawat') {
          $providerTable = 'rawat_jl_pr';
        } else {
          $providerTable = 'rawat_jl_drpr';
        }
        $tindakan[$idxTindakan]['is_coass'] = $isCoassTindakan;
        $tindakan[$idxTindakan]['provider_table'] = $providerTable;
        if ($isCoassTindakan) {
          $jumlah_total_coass += floatval($rowTindakan['biaya_rawat'] ?? 0);
        }
      }

      // Harga obat murni (tanpa embalase dan tuslah) untuk kolom Total.
      foreach ($detail_pemberian_obat as $idxObat => $rowObat) {
        $totalObatMurni = floatval($rowObat['total'] ?? 0) - floatval($rowObat['embalase'] ?? 0) - floatval($rowObat['tuslah'] ?? 0);
        $detail_pemberian_obat[$idxObat]['total_obat'] = max(0, $totalObatMurni);
        if (empty($detail_pemberian_obat[$idxObat]['tgl_peresepan'])) {
          $detail_pemberian_obat[$idxObat]['tgl_peresepan'] = $rowObat['tgl_perawatan'] ?? '';
          $detail_pemberian_obat[$idxObat]['jam_peresepan'] = $rowObat['jam'] ?? '';
        }
      }

      // Riwayat pembayaran memakai catatan split bill (mlite_billing_pembayaran),
      // sumber data yang sama dengan panel split bill bawaan plugin.
      $riwayat_billing = [];
      $kd_billing_aktif = (string) ($billingTerakhir['kd_billing'] ?? '');
      if ($noRawatTema !== '') {
        try {
          $stmtRiwayat = $this->db()->pdo()->prepare("SELECT h.id AS pembayaran_id, h.no_rawat, h.tgl_bayar, h.jam_bayar,
            h.metode, h.jumlah_bayar, h.keterangan, COALESCE(p.nama, u.fullname) AS nama_petugas
            FROM mlite_billing_pembayaran h
            LEFT JOIN mlite_users u ON u.id = h.id_user
            LEFT JOIN pegawai p ON p.nik = u.username
            WHERE h.no_rawat = ?
            ORDER BY h.tgl_bayar ASC, h.jam_bayar ASC, h.id ASC");
          $stmtRiwayat->execute([$noRawatTema]);
          $riwayat_billing = $stmtRiwayat->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
          $riwayat_billing = [];
        }
      }

      if (empty($riwayat_billing) && $noRawatTema !== '') {
        // Data lama: faktur tersimpan sebelum ada catatan split bill. Tampilkan
        // dari mlite_billing agar riwayat kunjungan lama tidak hilang.
        try {
          $rowsLama = $this->db('mlite_billing')
            ->leftJoin('mlite_users', 'mlite_users.id=mlite_billing.id_user')
            ->where('no_rawat', $noRawatTema)
            ->like('kd_billing', 'RJ%')
            ->asc('id_billing')
            ->select('mlite_billing.*')
            ->select(['nama_petugas' => 'mlite_users.fullname'])
            ->toArray();
        } catch (\Exception $e) {
          $rowsLama = [];
        }
        foreach ($rowsLama as $rowLama) {
          $riwayat_billing[] = [
            'pembayaran_id' => 0,
            'no_rawat' => $rowLama['no_rawat'] ?? $noRawatTema,
            'tgl_bayar' => $rowLama['tgl_billing'] ?? '',
            'jam_bayar' => $rowLama['jam_billing'] ?? '',
            'metode' => '',
            'jumlah_bayar' => (float) ($rowLama['jumlah_bayar'] ?? 0),
            'keterangan' => $rowLama['keterangan'] ?? '',
            'nama_petugas' => $rowLama['nama_petugas'] ?? '',
            'kd_billing' => $rowLama['kd_billing'] ?? ''
          ];
        }
      }

      // Alokasi pembayaran per kelompok (split bill) untuk badge sub rincian.
      $label_kelompok = [
        'ADMIN' => 'Administrasi/Registrasi',
        'TINDAKAN' => 'Tindakan',
        'OBAT' => 'Obat & BHP',
        'LAB' => 'Laboratorium',
        'RAD' => 'Radiologi',
        'OPERASI' => 'Operasi',
        'TAMBAHAN' => 'Tambahan/Lain-lain'
      ];
      $alokasi_bayar = [];
      if ($noRawatTema !== '') {
        try {
          $stmtAlokasi = $this->db()->pdo()->prepare("SELECT d.pembayaran_id, d.kelompok, d.jumlah_alokasi
            FROM mlite_billing_pembayaran h
            INNER JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id=h.id
            WHERE h.no_rawat = ? AND (d.ref_modul IS NULL OR d.ref_modul <> 'nonklaim')
            ORDER BY d.id ASC");
          $stmtAlokasi->execute([$noRawatTema]);
          while ($alokasi = $stmtAlokasi->fetch(\PDO::FETCH_ASSOC)) {
            $kelompokAlokasi = strtoupper(trim((string) ($alokasi['kelompok'] ?? '')));
            $kunciAlokasi = (int) ($alokasi['pembayaran_id'] ?? 0);
            $alokasi_bayar[$kunciAlokasi][] = [
              'nama' => $label_kelompok[$kelompokAlokasi] ?? $kelompokAlokasi,
              'kategori' => strtolower($kelompokAlokasi),
              'bayar' => floatval($alokasi['jumlah_alokasi'] ?? 0)
            ];
          }
        } catch (\Exception $e) {
          $alokasi_bayar = [];
        }
      }
      $alokasi_tunggal = (count($alokasi_bayar) === 1) ? reset($alokasi_bayar) : [];

      // Tagihan yang dibebaskan lewat tombol "Tidak Di-claim" (ref_modul nonklaim).
      $nonklaim_pos = [];
      if ($noRawatTema !== '') {
        try {
          $stmtNonklaim = $this->db()->pdo()->prepare("SELECT d.kelompok, SUM(d.jumlah_alokasi) AS total
            FROM mlite_billing_pembayaran h
            INNER JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id=h.id
            WHERE h.no_rawat = ? AND d.ref_modul = 'nonklaim'
            GROUP BY d.kelompok");
          $stmtNonklaim->execute([$noRawatTema]);
          while ($rowNonklaim = $stmtNonklaim->fetch(\PDO::FETCH_ASSOC)) {
            $kelompokNonklaim = strtoupper(trim((string) ($rowNonklaim['kelompok'] ?? '')));
            if ($kelompokNonklaim === '') {
              continue;
            }
            $nonklaim_pos[$kelompokNonklaim] = floatval($rowNonklaim['total'] ?? 0);
          }
        } catch (\Exception $e) {
          $nonklaim_pos = [];
        }
      }

      $total_sudah_bayar_sebelumnya = 0;
      foreach ($riwayat_billing as $idxRiwayat => $rowRiwayat) {
        $nominalRiwayat = floatval($rowRiwayat['jumlah_bayar'] ?? 0);
        $riwayat_billing[$idxRiwayat]['jumlah_bayar'] = $nominalRiwayat;
        $total_sudah_bayar_sebelumnya += $nominalRiwayat;

        // Kolom tampilan tetap memakai nama lama (tgl_billing/jam_billing/kd_billing).
        $riwayat_billing[$idxRiwayat]['kd_billing'] = !empty($rowRiwayat['kd_billing']) ? $rowRiwayat['kd_billing'] : $kd_billing_aktif;
        $riwayat_billing[$idxRiwayat]['tgl_billing'] = $rowRiwayat['tgl_bayar'] ?? '';
        $riwayat_billing[$idxRiwayat]['jam_billing'] = $rowRiwayat['jam_bayar'] ?? '';
        $riwayat_billing[$idxRiwayat]['no_rawat'] = $rowRiwayat['no_rawat'] ?? $noRawatTema;

        $kunciRiwayat = (int) ($rowRiwayat['pembayaran_id'] ?? 0);
        if (isset($alokasi_bayar[$kunciRiwayat])) {
          $riwayat_billing[$idxRiwayat]['rincian_item'] = $alokasi_bayar[$kunciRiwayat];
        } elseif (!empty($alokasi_tunggal)) {
          $riwayat_billing[$idxRiwayat]['rincian_item'] = $alokasi_tunggal;
        } else {
          $riwayat_billing[$idxRiwayat]['rincian_item'] = [];
        }

        // Keterangan hanya menampilkan metode bayar, tanpa akhiran jenis layanan.
        $ketRiwayat = trim((string) ($rowRiwayat['keterangan'] ?? ''));
        if ($ketRiwayat === '') {
          $ketRiwayat = 'Tunai';
        }
        $metodeRiwayat = trim((string) ($rowRiwayat['metode'] ?? ''));
        if ($metodeRiwayat === '') {
          $metodeRiwayat = 'Tunai';
        }
        if (stripos($ketRiwayat, 'Split bill') === 0) {
          // Catatan split bill: tampilkan metode bayar + catatan kasir.
          $sisaKet = trim(ltrim(trim(substr($ketRiwayat, strlen('Split bill'))), '-'));
          if (stripos($sisaKet, 'tidak di-claim') !== false) {
            $ketRiwayat = 'Tidak Di-claim';
          } else {
            $ketRiwayat = $metodeRiwayat;
            if ($sisaKet !== '') {
              $ketRiwayat .= ' - ' . $sisaKet;
            }
          }
        } elseif (preg_match('/^(Tunai|Non Tunai)/i', $ketRiwayat, $mKet)) {
          $prefixKet = (strtolower($mKet[1]) === 'non tunai') ? 'Non Tunai' : 'Tunai';
          $suffixKet = trim(substr($ketRiwayat, strlen($mKet[0])));
          if ($suffixKet === '' || preg_match('/^-\s*(Semua Layanan|Tindakan|Pendaftaran|Obat.*|Laboratorium|Radiologi|Operasi|Biaya Tambahan|Biaya Lainnya|Pembayaran)$/i', $suffixKet)) {
            $ketRiwayat = $prefixKet;
          }
        }
        $riwayat_billing[$idxRiwayat]['keterangan'] = $ketRiwayat;
      }

      // Tagihan per pos, memperhitungkan kategori bebas biaya (coass).
      $coass_kategori = $this->getCoassKategori($noRawatTema);

      $biaya_registrasi_asli = floatval($poliklinik['registrasi'] ?? 0);
      $is_coass_reg = !empty($coass_kategori['pendaftaran']);
      $tagihan_pendaftaran = $is_coass_reg ? 0 : $biaya_registrasi_asli;
      $coass_registrasi = $is_coass_reg ? $biaya_registrasi_asli : 0;

      $is_coass_tindakan = !empty($coass_kategori['tindakan']);
      $biaya_tindakan_asli = floatval($jumlah_total);
      if ($is_coass_tindakan) {
        $tagihan_tindakan = 0;
        $coass_tindakan = $biaya_tindakan_asli;
      } else {
        $tagihan_tindakan = max(0, $biaya_tindakan_asli - $jumlah_total_coass);
        $coass_tindakan = $jumlah_total_coass;
      }

      $biaya_obat_asli = floatval($jumlah_total_obat);
      $is_coass_obat = !empty($coass_kategori['obat']);
      $tagihan_obat = $is_coass_obat ? 0 : $biaya_obat_asli;
      $coass_obat = $is_coass_obat ? $biaya_obat_asli : 0;

      $biaya_lab_asli = floatval($jumlah_total_lab);
      $is_coass_lab = !empty($coass_kategori['laboratorium']);
      $tagihan_lab = $is_coass_lab ? 0 : $biaya_lab_asli;
      $coass_lab = $is_coass_lab ? $biaya_lab_asli : 0;

      $biaya_rad_asli = floatval($jumlah_total_radiologi);
      $is_coass_rad = !empty($coass_kategori['radiologi']);
      $tagihan_rad = $is_coass_rad ? 0 : $biaya_rad_asli;
      $coass_rad = $is_coass_rad ? $biaya_rad_asli : 0;

      $biaya_operasi_asli = floatval($jumlah_total_operasi) + floatval($jumlah_total_obat_operasi);
      $is_coass_operasi = !empty($coass_kategori['operasi']);
      $tagihan_operasi = $is_coass_operasi ? 0 : $biaya_operasi_asli;
      $coass_operasi = $is_coass_operasi ? $biaya_operasi_asli : 0;

      $biaya_obat_pulang_asli = floatval($jumlah_total_obat_pulang);
      $is_coass_obat_pulang = !empty($coass_kategori['obat_pulang']);
      $tagihan_obat_pulang = $is_coass_obat_pulang ? 0 : $biaya_obat_pulang_asli;
      $coass_obat_pulang = $is_coass_obat_pulang ? $biaya_obat_pulang_asli : 0;

      $biaya_tambahan_asli = floatval($jumlah_total_tambahan);
      $is_coass_tambahan = !empty($coass_kategori['tambahan']);
      $tagihan_tambahan = $is_coass_tambahan ? 0 : $biaya_tambahan_asli;
      $coass_tambahan = $is_coass_tambahan ? $biaya_tambahan_asli : 0;

      // Pembayaran yang sudah masuk per pos (dari alokasi split bill).
      $sudah_bayar_pos = [
        'pendaftaran' => 0,
        'tindakan' => 0,
        'obat' => 0,
        'laboratorium' => 0,
        'radiologi' => 0,
        'operasi' => 0,
        'obat_pulang' => 0,
        'tambahan' => 0
      ];
      $splitPaid = $this->getSplitBillPaidByKelompok($noRawatTema);
      $sudah_bayar_pos['pendaftaran'] = floatval($splitPaid['ADMIN'] ?? 0);
      $sudah_bayar_pos['tindakan'] = floatval($splitPaid['TINDAKAN'] ?? 0);
      $sudah_bayar_pos['obat'] = floatval($splitPaid['OBAT'] ?? 0);
      $sudah_bayar_pos['laboratorium'] = floatval($splitPaid['LAB'] ?? 0);
      $sudah_bayar_pos['radiologi'] = floatval($splitPaid['RAD'] ?? 0);
      $sudah_bayar_pos['operasi'] = floatval($splitPaid['OPERASI'] ?? 0);
      $paidTambahan = floatval($splitPaid['TAMBAHAN'] ?? 0);
      if ($paidTambahan > 0) {
        $tagihanGabungan = $tagihan_obat_pulang + $tagihan_tambahan;
        if ($tagihanGabungan > 0) {
          $sudah_bayar_pos['obat_pulang'] = $paidTambahan * ($tagihan_obat_pulang / $tagihanGabungan);
          $sudah_bayar_pos['tambahan'] = $paidTambahan - $sudah_bayar_pos['obat_pulang'];
        } else {
          $sudah_bayar_pos['tambahan'] = $paidTambahan;
        }
      }

      // Data lama tanpa alokasi kelompok: isi berurutan sesuai urutan tagihan.
      if (array_sum($sudah_bayar_pos) == 0 && $total_sudah_bayar_sebelumnya > 0) {
        $sisa_alokasi = $total_sudah_bayar_sebelumnya;
        $tagihan_sementara = [
          'pendaftaran' => $tagihan_pendaftaran,
          'radiologi' => $tagihan_rad,
          'laboratorium' => $tagihan_lab,
          'tindakan' => $tagihan_tindakan,
          'obat' => $tagihan_obat,
          'operasi' => $tagihan_operasi,
          'obat_pulang' => $tagihan_obat_pulang,
          'tambahan' => $tagihan_tambahan
        ];
        foreach ($tagihan_sementara as $katAlokasi => $tagAlokasi) {
          if ($sisa_alokasi <= 0) {
            break;
          }
          $bayarAlokasi = min($tagAlokasi, $sisa_alokasi);
          $sudah_bayar_pos[$katAlokasi] = $bayarAlokasi;
          $sisa_alokasi -= $bayarAlokasi;
        }
      }

      // Pisahkan bebas biaya (tidak di-claim) dari pembayaran tunai.
      $tidak_diklaim_pos = array_fill_keys(array_keys($sudah_bayar_pos), 0);
      $tidak_diklaim_pos['pendaftaran'] = floatval($nonklaim_pos['ADMIN'] ?? 0);
      $tidak_diklaim_pos['tindakan'] = floatval($nonklaim_pos['TINDAKAN'] ?? 0);
      $tidak_diklaim_pos['obat'] = floatval($nonklaim_pos['OBAT'] ?? 0);
      $tidak_diklaim_pos['laboratorium'] = floatval($nonklaim_pos['LAB'] ?? 0);
      $tidak_diklaim_pos['radiologi'] = floatval($nonklaim_pos['RAD'] ?? 0);
      $tidak_diklaim_pos['operasi'] = floatval($nonklaim_pos['OPERASI'] ?? 0);
      $nonklaimTambahan = floatval($nonklaim_pos['TAMBAHAN'] ?? 0);
      if ($nonklaimTambahan > 0) {
        $tagihanGabunganNonklaim = $tagihan_obat_pulang + $tagihan_tambahan;
        if ($tagihanGabunganNonklaim > 0) {
          $tidak_diklaim_pos['obat_pulang'] = $nonklaimTambahan * ($tagihan_obat_pulang / $tagihanGabunganNonklaim);
          $tidak_diklaim_pos['tambahan'] = $nonklaimTambahan - $tidak_diklaim_pos['obat_pulang'];
        } else {
          $tidak_diklaim_pos['tambahan'] = $nonklaimTambahan;
        }
      }
      $terbayar_net = [];
      foreach ($sudah_bayar_pos as $katNet => $nilaiNet) {
        $terbayar_net[$katNet] = max(0, $nilaiNet - floatval($tidak_diklaim_pos[$katNet] ?? 0));
      }
      $total_tidak_diklaim = array_sum($tidak_diklaim_pos);

      $pos_billing = [
        'pendaftaran' => [
          'nama' => 'Pendaftaran',
          'ada' => ($biaya_registrasi_asli > 0),
          'tagihan_asli' => $biaya_registrasi_asli,
          'tagihan' => $tagihan_pendaftaran,
          'tagihan_coass' => $coass_registrasi,
          'is_coass' => $is_coass_reg,
          'sudah_bayar' => $terbayar_net['pendaftaran'],
          'tidak_diklaim' => $tidak_diklaim_pos['pendaftaran'],
          'sisa' => max(0, $tagihan_pendaftaran - $sudah_bayar_pos['pendaftaran'])
        ],
        'tindakan' => [
          'nama' => 'Tindakan',
          'ada' => !empty($tindakan),
          'tagihan_asli' => $biaya_tindakan_asli,
          'tagihan' => $tagihan_tindakan,
          'tagihan_coass' => $coass_tindakan,
          'is_coass' => $is_coass_tindakan || ($coass_tindakan > 0 && $tagihan_tindakan == 0),
          'sudah_bayar' => $terbayar_net['tindakan'],
          'tidak_diklaim' => $tidak_diklaim_pos['tindakan'],
          'sisa' => max(0, $tagihan_tindakan - $sudah_bayar_pos['tindakan'])
        ],
        'obat' => [
          'nama' => 'Obat dan BHP',
          'ada' => !empty($detail_pemberian_obat) || !empty($rows_obat_racikan),
          'tagihan_asli' => $biaya_obat_asli,
          'tagihan' => $tagihan_obat,
          'tagihan_coass' => $coass_obat,
          'is_coass' => $is_coass_obat,
          'sudah_bayar' => $terbayar_net['obat'],
          'tidak_diklaim' => $tidak_diklaim_pos['obat'],
          'sisa' => max(0, $tagihan_obat - $sudah_bayar_pos['obat'])
        ],
        'laboratorium' => [
          'nama' => 'Laboratorium',
          'ada' => !empty($periksa_lab),
          'tagihan_asli' => $biaya_lab_asli,
          'tagihan' => $tagihan_lab,
          'tagihan_coass' => $coass_lab,
          'is_coass' => $is_coass_lab,
          'sudah_bayar' => $terbayar_net['laboratorium'],
          'tidak_diklaim' => $tidak_diklaim_pos['laboratorium'],
          'sisa' => max(0, $tagihan_lab - $sudah_bayar_pos['laboratorium'])
        ],
        'radiologi' => [
          'nama' => 'Radiologi',
          'ada' => !empty($periksa_radiologi),
          'tagihan_asli' => $biaya_rad_asli,
          'tagihan' => $tagihan_rad,
          'tagihan_coass' => $coass_rad,
          'is_coass' => $is_coass_rad,
          'sudah_bayar' => $terbayar_net['radiologi'],
          'tidak_diklaim' => $tidak_diklaim_pos['radiologi'],
          'sisa' => max(0, $tagihan_rad - $sudah_bayar_pos['radiologi'])
        ],
        'operasi' => [
          'nama' => 'Operasi',
          'ada' => !empty($jumlah_total_operasi) || ($biaya_operasi_asli > 0),
          'tagihan_asli' => $biaya_operasi_asli,
          'tagihan' => $tagihan_operasi,
          'tagihan_coass' => $coass_operasi,
          'is_coass' => $is_coass_operasi,
          'sudah_bayar' => $terbayar_net['operasi'],
          'tidak_diklaim' => $tidak_diklaim_pos['operasi'],
          'sisa' => max(0, $tagihan_operasi - $sudah_bayar_pos['operasi'])
        ],
        'obat_pulang' => [
          'nama' => 'Obat Pulang',
          'ada' => !empty($resep_pulang),
          'tagihan_asli' => $biaya_obat_pulang_asli,
          'tagihan' => $tagihan_obat_pulang,
          'tagihan_coass' => $coass_obat_pulang,
          'is_coass' => $is_coass_obat_pulang,
          'sudah_bayar' => $terbayar_net['obat_pulang'],
          'tidak_diklaim' => $tidak_diklaim_pos['obat_pulang'],
          'sisa' => max(0, $tagihan_obat_pulang - $sudah_bayar_pos['obat_pulang'])
        ],
        'tambahan' => [
          'nama' => 'Biaya Tambahan',
          'ada' => !empty($tambahan_biaya),
          'tagihan_asli' => $biaya_tambahan_asli,
          'tagihan' => $tagihan_tambahan,
          'tagihan_coass' => $coass_tambahan,
          'is_coass' => $is_coass_tambahan,
          'sudah_bayar' => $terbayar_net['tambahan'],
          'tidak_diklaim' => $tidak_diklaim_pos['tambahan'],
          'sisa' => max(0, $tagihan_tambahan - $sudah_bayar_pos['tambahan'])
        ]
      ];

      $grand_total_tagihan = $tagihan_pendaftaran + $tagihan_tindakan + $tagihan_obat + $tagihan_lab + $tagihan_rad + $tagihan_operasi + $tagihan_obat_pulang + $tagihan_tambahan;
      $grand_total_coass = $coass_registrasi + $coass_tindakan + $coass_obat + $coass_lab + $coass_rad + $coass_operasi + $coass_obat_pulang + $coass_tambahan;
      $grand_total_sisa = max(0, $grand_total_tagihan - $total_sudah_bayar_sebelumnya - $total_tidak_diklaim);

      $has_layanan_poli = !empty($tindakan) || !empty($detail_pemberian_obat) || !empty($periksa_lab)
        || !empty($periksa_radiologi) || ($biaya_operasi_asli > 0) || !empty($resep_pulang) || !empty($tambahan_biaya);

      $has_pemeriksaan_ralan = [];
      $has_diagnosa = [];
      try {
        $has_pemeriksaan_ralan = $this->db('pemeriksaan_ralan')->where('no_rawat', $noRawatTema)->oneArray();
        $has_diagnosa = $this->db('diagnosa_pasien')->where('no_rawat', $noRawatTema)->oneArray();
      } catch (\Exception $e) {
        $has_pemeriksaan_ralan = [];
        $has_diagnosa = [];
      }
      $stts_periksa = $pasien_tema['stts'] ?? '';
      $has_perawatan_poli = $has_layanan_poli || !empty($has_pemeriksaan_ralan) || !empty($has_diagnosa) || ($stts_periksa == 'Sudah');

      echo $this->draw('rincian.html', [
        'rawat_jl_dr' => $rawat_jl_dr,
        'rawat_jl_pr' => $rawat_jl_pr,
        'rawat_jl_drpr' => $rawat_jl_drpr,
        'tindakan' => htmlspecialchars_array($tindakan),
        'jumlah_total' => htmlspecialchars_array($jumlah_total),
        'jumlah_total_obat' => htmlspecialchars_array($jumlah_total_obat),
        'jumlah_total_embalase' => htmlspecialchars_array($jumlah_total_embalase),
        'jumlah_total_tuslah' => htmlspecialchars_array($jumlah_total_tuslah),
        'jumlah_total_harga_beli' => $jumlah_total_harga_beli,
        'poliklinik' => htmlspecialchars_array($poliklinik),
        'biaya_registrasi' => htmlspecialchars_array($poliklinik)['registrasi'],
        'detail_pemberian_obat' => htmlspecialchars_array($detail_pemberian_obat),
        'periksa_lab' => htmlspecialchars_array($periksa_lab),
        'jumlah_total_lab' => htmlspecialchars_array($jumlah_total_lab),
        'periksa_radiologi' => htmlspecialchars_array($periksa_radiologi),
        'jumlah_total_radiologi' => htmlspecialchars_array($jumlah_total_radiologi),
        'jumlah_total_operasi' => htmlspecialchars_array($jumlah_total_operasi),
        'jumlah_total_obat_operasi' => htmlspecialchars_array($jumlah_total_obat_operasi),
        'resep_pulang' => htmlspecialchars_array($resep_pulang),
        'jumlah_total_obat_pulang' => htmlspecialchars_array($jumlah_total_obat_pulang),
        'tambahan_biaya' => htmlspecialchars_array($tambahan_biaya),
        'jumlah_total_tambahan' => htmlspecialchars_array($jumlah_total_tambahan),
        'total_tagihan' => htmlspecialchars_array($totalTagihan),
        'billing_terakhir' => htmlspecialchars_array($billingTerakhir ?? []),
        'potongan_aktif' => htmlspecialchars_array($potonganAktif),
        'jumlah_harus_bayar_aktif' => htmlspecialchars_array($jumlahHarusBayarAktif),
        'jumlah_bayar_aktif' => htmlspecialchars_array($jumlahBayarAktif),
        'kembalian_aktif' => htmlspecialchars_array($kembalianAktif > 0 ? $kembalianAktif : 0),
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'kd_billing_aktif' => htmlspecialchars((string) ($billingTerakhir['kd_billing'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        'billing_control' => htmlspecialchars_array($billingControl),
        'billing_parsial_enabled' => $billingParsialEnabled ? 'true' : 'false',
        'split_bill' => htmlspecialchars_array($splitBill),
        'split_history' => htmlspecialchars_array($splitHistory),
        'jumlah_total_coass' => $jumlah_total_coass,
        'pasien' => htmlspecialchars_array($pasien_tema),
        'stts_periksa' => $stts_periksa,
        'pos_billing' => $pos_billing,
        'coass_kategori' => $coass_kategori,
        'grand_total_tagihan' => $grand_total_tagihan,
        'grand_total_coass' => $grand_total_coass,
        'grand_total_sisa' => $grand_total_sisa,
        'total_tidak_diklaim' => $total_tidak_diklaim,
        'riwayat_billing' => htmlspecialchars_array($riwayat_billing),
        'total_sudah_bayar_sebelumnya' => $total_sudah_bayar_sebelumnya,
        'has_layanan_poli' => $has_layanan_poli,
        'has_perawatan_poli' => $has_perawatan_poli
      ]);
      exit();
    }

    public function anyLayanan()
    {
      $layanan = $this->db('jns_perawatan')
        ->where('status', '1')
        ->like('nm_perawatan', '%'.htmlspecialchars($_POST['layanan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
        ->limit(10)
        ->toArray();
      echo $this->draw('layanan.html', ['layanan' => htmlspecialchars_array($layanan)]);
      exit();
    }

    public function anyObat()
    {
      $obat = $this->db('databarang')
        ->join('gudangbarang', 'gudangbarang.kode_brng=databarang.kode_brng')
        ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
        ->where('status', '1')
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

    public function postSplitpay()
    {
      if (!$this->isBillingParsialEnabled()) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Fitur billing parsial/split bill tidak diaktifkan.']);
        exit();
      }

      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if (!$billingControl['exists']) {
        $this->respondBillingLock($billingControl, true);
      }

      if (!$this->userIsAdmin() && !($billingControl['is_exam_closed'] ?? false)) {
        $this->respondBillingLock($billingControl, true);
      }

      if (!$this->userIsAdmin() && ($billingControl['edit_locked'] ?? false) && ($billingControl['is_paid'] ?? false)) {
        $this->respondBillingLock($billingControl, true);
      }

      $noRawat = trim((string) ($_POST['no_rawat'] ?? ''));
      $kelompok = strtoupper(trim((string) ($_POST['kelompok'] ?? '')));
      $metode = trim((string) ($_POST['metode'] ?? 'Tunai'));
      $jumlah = (float) str_replace(',', '.', (string) ($_POST['jumlah_bayar'] ?? 0));

      $allowed = ['ADMIN', 'TINDAKAN', 'OBAT', 'LAB', 'RAD', 'OPERASI', 'TAMBAHAN'];
      if ($noRawat === '' || $kelompok === '' || !in_array($kelompok, $allowed, true) || $jumlah <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Data pembayaran split bill tidak valid.']);
        exit();
      }

      $totals = $this->calculateSplitBillGroupTotals($noRawat, 'Ralan');
      $summary = $this->buildSplitBillSummary($noRawat, $totals);
      $remaining = 0;
      foreach (($summary['groups'] ?? []) as $g) {
        if (($g['kelompok'] ?? '') === $kelompok) {
          $remaining = (float) ($g['remaining'] ?? 0);
          break;
        }
      }
      if ($remaining <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Kelompok billing sudah lunas.']);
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
          'Split bill'
        ]);

        $pembayaranId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare("INSERT INTO mlite_billing_pembayaran_detail (pembayaran_id, kelompok, jumlah_alokasi) VALUES (?, ?, ?)");
        $stmt->execute([$pembayaranId, $kelompok, $jumlah]);

        $pdo->commit();
      } catch (\Exception $e) {
        try { $this->core->db()->pdo()->rollBack(); } catch (\Exception $x) {}
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pembayaran split bill.']);
        exit();
      }

      $summary = $this->buildSplitBillSummary($noRawat, $this->calculateSplitBillGroupTotals($noRawat, 'Ralan'));
      $this->updateStatusBayarFromSplitSummary($noRawat, $summary);

      header('Content-Type: application/json');
      echo json_encode(['status' => 'success', 'message' => 'Pembayaran split bill berhasil disimpan.']);
      exit();
    }

    /**
     * Hapus satu pembayaran split bill (tombol "Hapus" pada riwayat tema).
     */
    public function postHapusPembayaran()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      $pembayaranId = (int) ($_POST['pembayaran_id'] ?? 0);
      header('Content-Type: application/json');
      if ($pembayaranId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Data pembayaran tidak valid.']);
        exit();
      }

      $noRawat = '';
      try {
        $pdo = $this->core->db()->pdo();
        $stmt = $pdo->prepare("SELECT no_rawat FROM mlite_billing_pembayaran WHERE id = ?");
        $stmt->execute([$pembayaranId]);
        $noRawat = (string) $stmt->fetchColumn();
        if ($noRawat === '') {
          echo json_encode(['status' => 'error', 'message' => 'Pembayaran tidak ditemukan.']);
          exit();
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("DELETE FROM mlite_billing_pembayaran_detail WHERE pembayaran_id = ?");
        $stmt->execute([$pembayaranId]);
        $stmt = $pdo->prepare("DELETE FROM mlite_billing_pembayaran WHERE id = ?");
        $stmt->execute([$pembayaranId]);
        $pdo->commit();
      } catch (\Exception $e) {
        try { $this->core->db()->pdo()->rollBack(); } catch (\Exception $x) {}
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus pembayaran: ' . $e->getMessage()]);
        exit();
      }

      $this->updateFakturSetelahPembayaran($noRawat);

      echo json_encode(['status' => 'success', 'message' => 'Riwayat pembayaran berhasil dihapus.']);
      exit();
    }

    public function postSave()
    {
      $billingControl = $this->getBillingClosingState($_POST['no_rawat'] ?? '');
      if ($billingControl['edit_locked']) {
        $this->respondBillingLock($billingControl, true);
      }

      $_POST['id_user']	= $this->core->getUserInfo('id');

      if($this->settings('keuangan', 'jurnal_kasir') == 1) {
          // jurnal_pendaftaran //
          if($_POST['jurnal_pendaftaran'] != '0,00') {
              $no_jurnal_pendaftaran = $this->core->setNoJurnal();
              $keterangan = $this->db('mlite_rekening')
                  ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_pendaftaran'))
                  ->oneArray();
              $jumlah = str_replace(".", "", substr($_POST['jurnal_pendaftaran'], 0, strpos($_POST['jurnal_pendaftaran'], ",")));
              
              $query_jurnal_pendaftaran = $this->db('mlite_jurnal')->save([
                  'no_jurnal' => $no_jurnal_pendaftaran,
                  'no_bukti' => $_POST['no_rawat'],
                  'tgl_jurnal' => date('Y-m-d'),
                  'jenis' => 'U',
                  'kegiatan' => $keterangan['nm_rek'],
                  'keterangan' => $keterangan['nm_rek'].' '.$_POST['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
              ]);
              
              if($query_jurnal_pendaftaran) {
                  // DEBET: Kas/Piutang Usaha (Aset bertambah)
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_pendaftaran,
                      'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'), // Setting untuk akun kas
                      'arus_kas' => '1',
                      'debet' => $jumlah,
                      'kredit' => '0'
                  ]);
                  
                  // KREDIT: Pendapatan Pendaftaran (Pendapatan bertambah)
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_pendaftaran,
                      'kd_rek' => $this->settings('keuangan', 'akun_kredit_pendaftaran'),
                      'arus_kas' => '0',
                      'debet' => '0',
                      'kredit' => $jumlah
                  ]);
              }
              unset($_POST['jurnal_pendaftaran']);
          }
          // End jurnal_pendaftaran // 

          // jurnal_tindakan_ralan //
          if($_POST['jurnal_tindakan_ralan'] != '0,00') {
              $no_jurnal_tindakan_ralan = $this->core->setNoJurnal();
              $keterangan = $this->db('mlite_rekening')
                  ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_tindakan'))
                  ->oneArray();
              $jumlah = str_replace(".", "", substr($_POST['jurnal_tindakan_ralan'], 0, strpos($_POST['jurnal_tindakan_ralan'], ",")));
              
              $query_jurnal_tindakan_ralan = $this->db('mlite_jurnal')->save([
                  'no_jurnal' => $no_jurnal_tindakan_ralan,
                  'no_bukti' => $_POST['no_rawat'],
                  'tgl_jurnal' => date('Y-m-d'),
                  'jenis' => 'U',
                  'kegiatan' => $keterangan['nm_rek'],
                  'keterangan' => $keterangan['nm_rek'].' '.$_POST['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
              ]);
              
              if($query_jurnal_tindakan_ralan) {
                  // DEBET: Kas/Piutang Usaha
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_tindakan_ralan,
                      'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                      'arus_kas' => '1',
                      'debet' => $jumlah,
                      'kredit' => '0'
                  ]);
                  
                  // KREDIT: Pendapatan Tindakan
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_tindakan_ralan,
                      'kd_rek' => $this->settings('keuangan', 'akun_kredit_tindakan'),
                      'arus_kas' => '0',
                      'debet' => '0',
                      'kredit' => $jumlah
                  ]);
              }
              unset($_POST['jurnal_tindakan_ralan']);
          }
          // End jurnal_tindakan_ralan //

          // jurnal_obat_bhp //
          if($_POST['jurnal_obat_bhp'] != '0,00') {
              $no_jurnal_obat_bhp = $this->core->setNoJurnal();
              $keterangan = $this->db('mlite_rekening')
                  ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_obat_bhp'))
                  ->oneArray();
              $jumlah = str_replace(".", "", substr($_POST['jurnal_obat_bhp'], 0, strpos($_POST['jurnal_obat_bhp'], ",")));
              
              $query_jurnal_obat_bhp = $this->db('mlite_jurnal')->save([
                  'no_jurnal' => $no_jurnal_obat_bhp,
                  'no_bukti' => $_POST['no_rawat'],
                  'tgl_jurnal' => date('Y-m-d'),
                  'jenis' => 'U',
                  'kegiatan' => $keterangan['nm_rek'],
                  'keterangan' => $keterangan['nm_rek'].' '.$_POST['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
              ]);
              
              if($query_jurnal_obat_bhp) {
                  // DEBET: Kas/Piutang Usaha
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_obat_bhp,
                      'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                      'arus_kas' => '1',
                      'debet' => $jumlah,
                      'kredit' => '0'
                  ]);
                  
                  // KREDIT: Pendapatan Obat dan BHP
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_obat_bhp,
                      'kd_rek' => $this->settings('keuangan', 'akun_kredit_obat_bhp'),
                      'arus_kas' => '0',
                      'debet' => '0',
                      'kredit' => $jumlah
                  ]);
              }
              unset($_POST['jurnal_obat_bhp']);
          }
          // End jurnal_obat_bhp //

          // jurnal_laboratorium //
          if($_POST['jurnal_laboratorium'] != '0,00') {
              $no_jurnal_laboratorium = $this->core->setNoJurnal();
              $keterangan = $this->db('mlite_rekening')
                  ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_laboratorium'))
                  ->oneArray();
              $jumlah = str_replace(".", "", substr($_POST['jurnal_laboratorium'], 0, strpos($_POST['jurnal_laboratorium'], ",")));
              
              $query_jurnal_laboratorium = $this->db('mlite_jurnal')->save([
                  'no_jurnal' => $no_jurnal_laboratorium,
                  'no_bukti' => $_POST['no_rawat'],
                  'tgl_jurnal' => date('Y-m-d'),
                  'jenis' => 'U',
                  'kegiatan' => $keterangan['nm_rek'],
                  'keterangan' => $keterangan['nm_rek'].' '.$_POST['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
              ]);
              
              if($query_jurnal_laboratorium) {
                  // DEBET: Kas/Piutang Usaha
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_laboratorium,
                      'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                      'arus_kas' => '1',
                      'debet' => $jumlah,
                      'kredit' => '0'
                  ]);
                  
                  // KREDIT: Pendapatan Laboratorium
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_laboratorium,
                      'kd_rek' => $this->settings('keuangan', 'akun_kredit_laboratorium'),
                      'arus_kas' => '0',
                      'debet' => '0',
                      'kredit' => $jumlah
                  ]);
              }
              unset($_POST['jurnal_laboratorium']);
          }
          // End jurnal_laboratorium //

          // jurnal_radiologi//
          if($_POST['jurnal_radiologi'] != '0,00') {
              $no_jurnal_radiologi = $this->core->setNoJurnal();
              $keterangan = $this->db('mlite_rekening')
                  ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_radiologi'))
                  ->oneArray();
              $jumlah = str_replace(".", "", substr($_POST['jurnal_radiologi'], 0, strpos($_POST['jurnal_radiologi'], ",")));
              
              $query_jurnal_radiologi = $this->db('mlite_jurnal')->save([
                  'no_jurnal' => $no_jurnal_radiologi,
                  'no_bukti' => $_POST['no_rawat'],
                  'tgl_jurnal' => date('Y-m-d'),
                  'jenis' => 'U',
                  'kegiatan' => $keterangan['nm_rek'],
                  'keterangan' => $keterangan['nm_rek'].' '.$_POST['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
              ]);
              
              if($query_jurnal_radiologi) {
                  // DEBET: Kas/Piutang Usaha
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_radiologi,
                      'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                      'arus_kas' => '1',
                      'debet' => $jumlah,
                      'kredit' => '0'
                  ]);
                  
                  // KREDIT: Pendapatan Radiologi
                  $this->db('mlite_detailjurnal')->save([
                      'no_jurnal' => $no_jurnal_radiologi,
                      'kd_rek' => $this->settings('keuangan', 'akun_kredit_radiologi'),
                      'arus_kas' => '0',
                      'debet' => '0',
                      'kredit' => $jumlah
                  ]);
              }
              unset($_POST['jurnal_radiologi']);
          }
          // End jurnal_radiologi //
      }

      unset($_POST['jurnal_pendaftaran']);
      unset($_POST['jurnal_tindakan_ralan']);
      unset($_POST['jurnal_obat_bhp']);
      unset($_POST['jurnal_laboratorium']);
      unset($_POST['jurnal_radiologi']);

      // Hanya kirim kolom yang ada di tabel mlite_billing.
      $billingColumns = ['kd_billing', 'no_rawat', 'jumlah_total', 'potongan', 'jumlah_harus_bayar', 'jumlah_bayar', 'tgl_billing', 'jam_billing', 'id_user', 'keterangan'];
      $billingData = array_intersect_key($_POST, array_flip($billingColumns));

      $alokasiData = $this->parseAlokasiPembayaran($_POST['alokasi'] ?? '');
      $nilaiTidakDiklaim = strtolower(trim((string) ($_POST['tidak_diklaim'] ?? '')));
      $tidakDiklaim = !in_array($nilaiTidakDiklaim, ['', '0', 'false', 'off', 'no'], true);

      try {
        $pdo = $this->core->db()->pdo();
        $pdo->beginTransaction();

        // Satu faktur (mlite_billing) per kunjungan. Pembayaran dicatat terpisah
        // sebagai split bill (mlite_billing_pembayaran), seperti plugin bawaan.
        $billingLama = [];
        if (!empty($billingData['no_rawat'])) {
          $billingLama = $this->db('mlite_billing')
            ->where('no_rawat', $billingData['no_rawat'])
            ->like('kd_billing', 'RJ%')
            ->desc('id_billing')
            ->oneArray();
          if (empty($billingLama['id_billing'])) {
            // Faktur lama tanpa kode RJ (mis. tersimpan sebelum kode dibuat).
            $billingLama = $this->db('mlite_billing')
              ->where('no_rawat', $billingData['no_rawat'])
              ->desc('id_billing')
              ->oneArray();
          }
        }

        $totalKunjungan = $this->getTotalTagihanKunjungan($billingData['no_rawat'] ?? '');
        $potonganKunjungan = (float) ($billingData['potongan'] ?? 0);
        if (!empty($billingLama['kd_billing'])) {
          $billingData['kd_billing'] = $billingLama['kd_billing'];
        }
        if (empty($billingData['kd_billing'])) {
          $billingData['kd_billing'] = 'RJ.' . date('d.m.Y.H.i.s');
        }
        // Nilai total hanya ditimpa dari pembayaran kasir tema. Simpan faktur
        // bawaan plugin tetap memakai angka yang dikirim form plugin.
        if ($totalKunjungan > 0 && !empty($alokasiData)) {
          $billingData['jumlah_total'] = $totalKunjungan;
          $billingData['jumlah_harus_bayar'] = max(0, $totalKunjungan - $potonganKunjungan);
        }

        if (!empty($billingLama['id_billing'])) {
          $query = $this->db('mlite_billing')->where('id_billing', $billingLama['id_billing'])->update($billingData);
        } else {
          $query = $this->db('mlite_billing')->save($billingData);
        }

        if ($query) {
          $this->simpanAlokasiPembayaran($pdo, $billingData, $alokasiData, $tidakDiklaim);
          if (!empty($alokasiData)) {
            $this->updateFakturSetelahPembayaran($billingData['no_rawat'] ?? '');
          } else {
            $this->db('reg_periksa')->where('no_rawat', $billingData['no_rawat'] ?? '')->update(['status_bayar' => 'Sudah Bayar']);
          }
        }

        $pdo->commit();
      } catch (\Exception $e) {
        try { $this->core->db()->pdo()->rollBack(); } catch (\Exception $x) {}
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 'error',
          'message' => 'Billing gagal disimpan: ' . $e->getMessage()
        ]);
        exit();
      }

      header('Content-Type: application/json');
      echo json_encode([
        'status' => $query ? 'success' : 'error',
        'message' => $query ? 'Billing berhasil disimpan.' : 'Billing gagal disimpan.'
      ]);
      exit();
    }

    public function apiSimpanKasir()
    {
        $payload = json_decode(file_get_contents('php://input'), true);
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'kasir_rawat_jalan')) {
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission to access this resource']);
            exit;
        }

        $billingControl = $this->getBillingClosingState($payload['no_rawat'] ?? '');
        if ($billingControl['edit_locked']) {
            $this->respondBillingLock($billingControl, true);
        }

        $payload['id_user'] = $this->db('mlite_users')->where('username', $username)->oneArray()['id'];
        $payload['kd_billing'] = 'RJ.'.date('d.m.Y.H.i.s');
        $payload['tgl_billing'] = $payload['tgl_bayar'] ?? date('Y-m-d');
        $payload['jam_billing'] = $payload['jam_bayar'] ?? date('H:i:s');
        
        unset($payload['tgl_bayar']);
        unset($payload['jam_bayar']);

        if($this->settings('keuangan', 'jurnal_kasir') == 1) {
            // jurnal_pendaftaran //
            if(isset($payload['jurnal_pendaftaran']) && $payload['jurnal_pendaftaran'] != '0' && $payload['jurnal_pendaftaran'] != 0) {
                $no_jurnal_pendaftaran = $this->core->setNoJurnal();
                $keterangan = $this->db('mlite_rekening')
                    ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_pendaftaran'))
                    ->oneArray();
                $jumlah = $payload['jurnal_pendaftaran'];
                
                $query_jurnal_pendaftaran = $this->db('mlite_jurnal')->save([
                    'no_jurnal' => $no_jurnal_pendaftaran,
                    'no_bukti' => $payload['no_rawat'],
                    'tgl_jurnal' => date('Y-m-d'),
                    'jenis' => 'U',
                    'kegiatan' => $keterangan['nm_rek'],
                    'keterangan' => $keterangan['nm_rek'].' '.$payload['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
                ]);
                
                if($query_jurnal_pendaftaran) {
                    // DEBET: Kas/Piutang Usaha (Aset bertambah)
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_pendaftaran,
                        'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'), // Setting untuk akun kas
                        'arus_kas' => '1',
                        'debet' => $jumlah,
                        'kredit' => '0'
                    ]);
                    
                    // KREDIT: Pendapatan Pendaftaran (Pendapatan bertambah)
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_pendaftaran,
                        'kd_rek' => $this->settings('keuangan', 'akun_kredit_pendaftaran'),
                        'arus_kas' => '0',
                        'debet' => '0',
                        'kredit' => $jumlah
                    ]);
                }
            }
            // End jurnal_pendaftaran // 

            // jurnal_tindakan_ralan //
            if(isset($payload['jurnal_tindakan_ralan']) && $payload['jurnal_tindakan_ralan'] != '0' && $payload['jurnal_tindakan_ralan'] != 0) {
                $no_jurnal_tindakan_ralan = $this->core->setNoJurnal();
                $keterangan = $this->db('mlite_rekening')
                    ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_tindakan'))
                    ->oneArray();
                $jumlah = $payload['jurnal_tindakan_ralan'];
                
                $query_jurnal_tindakan_ralan = $this->db('mlite_jurnal')->save([
                    'no_jurnal' => $no_jurnal_tindakan_ralan,
                    'no_bukti' => $payload['no_rawat'],
                    'tgl_jurnal' => date('Y-m-d'),
                    'jenis' => 'U',
                    'kegiatan' => $keterangan['nm_rek'],
                    'keterangan' => $keterangan['nm_rek'].' '.$payload['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
                ]);
                
                if($query_jurnal_tindakan_ralan) {
                    // DEBET: Kas/Piutang Usaha
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_tindakan_ralan,
                        'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                        'arus_kas' => '1',
                        'debet' => $jumlah,
                        'kredit' => '0'
                    ]);
                    
                    // KREDIT: Pendapatan Tindakan
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_tindakan_ralan,
                        'kd_rek' => $this->settings('keuangan', 'akun_kredit_tindakan'),
                        'arus_kas' => '0',
                        'debet' => '0',
                        'kredit' => $jumlah
                    ]);
                }
            }
            // End jurnal_tindakan_ralan //

            // jurnal_obat_bhp //
            if(isset($payload['jurnal_obat_bhp']) && $payload['jurnal_obat_bhp'] != '0' && $payload['jurnal_obat_bhp'] != 0) {
                $no_jurnal_obat_bhp = $this->core->setNoJurnal();
                $keterangan = $this->db('mlite_rekening')
                    ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_obat_bhp'))
                    ->oneArray();
                $jumlah = $payload['jurnal_obat_bhp'];
                
                $query_jurnal_obat_bhp = $this->db('mlite_jurnal')->save([
                    'no_jurnal' => $no_jurnal_obat_bhp,
                    'no_bukti' => $payload['no_rawat'],
                    'tgl_jurnal' => date('Y-m-d'),
                    'jenis' => 'U',
                    'kegiatan' => $keterangan['nm_rek'],
                    'keterangan' => $keterangan['nm_rek'].' '.$payload['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
                ]);
                
                if($query_jurnal_obat_bhp) {
                    // DEBET: Kas/Piutang Usaha
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_obat_bhp,
                        'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                        'arus_kas' => '1',
                        'debet' => $jumlah,
                        'kredit' => '0'
                    ]);
                    
                    // KREDIT: Pendapatan Obat dan BHP
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_obat_bhp,
                        'kd_rek' => $this->settings('keuangan', 'akun_kredit_obat_bhp'),
                        'arus_kas' => '0',
                        'debet' => '0',
                        'kredit' => $jumlah
                    ]);
                }
            }
            // End jurnal_obat_bhp //

            // jurnal_laboratorium //
            if(isset($payload['jurnal_laboratorium']) && $payload['jurnal_laboratorium'] != '0' && $payload['jurnal_laboratorium'] != 0) {
                $no_jurnal_laboratorium = $this->core->setNoJurnal();
                $keterangan = $this->db('mlite_rekening')
                    ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_laboratorium'))
                    ->oneArray();
                $jumlah = $payload['jurnal_laboratorium'];
                
                $query_jurnal_laboratorium = $this->db('mlite_jurnal')->save([
                    'no_jurnal' => $no_jurnal_laboratorium,
                    'no_bukti' => $payload['no_rawat'],
                    'tgl_jurnal' => date('Y-m-d'),
                    'jenis' => 'U',
                    'kegiatan' => $keterangan['nm_rek'],
                    'keterangan' => $keterangan['nm_rek'].' '.$payload['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
                ]);
                
                if($query_jurnal_laboratorium) {
                    // DEBET: Kas/Piutang Usaha
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_laboratorium,
                        'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                        'arus_kas' => '1',
                        'debet' => $jumlah,
                        'kredit' => '0'
                    ]);
                    
                    // KREDIT: Pendapatan Laboratorium
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_laboratorium,
                        'kd_rek' => $this->settings('keuangan', 'akun_kredit_laboratorium'),
                        'arus_kas' => '0',
                        'debet' => '0',
                        'kredit' => $jumlah
                    ]);
                }
            }
            // End jurnal_laboratorium //

            // jurnal_radiologi//
            if(isset($payload['jurnal_radiologi']) && $payload['jurnal_radiologi'] != '0' && $payload['jurnal_radiologi'] != 0) {
                $no_jurnal_radiologi = $this->core->setNoJurnal();
                $keterangan = $this->db('mlite_rekening')
                    ->where('kd_rek', $this->settings('keuangan', 'akun_kredit_radiologi'))
                    ->oneArray();
                $jumlah = $payload['jurnal_radiologi'];
                
                $query_jurnal_radiologi = $this->db('mlite_jurnal')->save([
                    'no_jurnal' => $no_jurnal_radiologi,
                    'no_bukti' => $payload['no_rawat'],
                    'tgl_jurnal' => date('Y-m-d'),
                    'jenis' => 'U',
                    'kegiatan' => $keterangan['nm_rek'],
                    'keterangan' => $keterangan['nm_rek'].' '.$payload['no_rawat'].'. Diposting oleh '.$this->core->getUserInfo('fullname', null, true).'.'
                ]);
                
                if($query_jurnal_radiologi) {
                    // DEBET: Kas/Piutang Usaha
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_radiologi,
                        'kd_rek' => $this->settings('keuangan', 'akun_debet_kas'),
                        'arus_kas' => '1',
                        'debet' => $jumlah,
                        'kredit' => '0'
                    ]);
                    
                    // KREDIT: Pendapatan Radiologi
                    $this->db('mlite_detailjurnal')->save([
                        'no_jurnal' => $no_jurnal_radiologi,
                        'kd_rek' => $this->settings('keuangan', 'akun_kredit_radiologi'),
                        'arus_kas' => '0',
                        'debet' => '0',
                        'kredit' => $jumlah
                    ]);
                }
            }
            // End jurnal_radiologi //
        }

        unset($payload['jurnal_pendaftaran']);
        unset($payload['jurnal_tindakan_ralan']);
        unset($payload['jurnal_obat_bhp']);
        unset($payload['jurnal_laboratorium']);
        unset($payload['jurnal_radiologi']);

        // Pastikan tidak ada field lain yang tidak dikenali oleh tabel mlite_billing
        // Filter payload hanya untuk kolom yang ada (jika kita tahu strukturnya, atau biarkan DB wrapper menangani)
        // Namun, jika DB wrapper menghapus field unknown tanpa error, maka insert bisa berhasil tapi datanya kosong.
        
        // Cek apakah data sudah ada sebelumnya? (Mencegah duplikat jika no_rawat+kd_billing unik?)
        // kd_billing baru digenerate, jadi harusnya unik.

        // echo json_encode(['status' => 'error', 'message' => json_encode($payload)]);
        try {
            $query = $this->db('mlite_billing')->save([
                'kd_billing' => $payload['kd_billing'],
                'no_rawat' => $payload['no_rawat'],
                'jumlah_total' => $payload['jumlah_harus_bayar'],
                'potongan' => $payload['potongan'],
                'jumlah_harus_bayar' => $payload['jumlah_harus_bayar'] - $payload['potongan'],
                'jumlah_bayar' => $payload['bayar'],
                'tgl_billing' => $payload['tgl_billing'],
                'jam_billing' => $payload['jam_billing'], 
                'id_user' => $payload['id_user'],
            ]);
            if($query) {
                $this->db('reg_periksa')->where('no_rawat', $payload['no_rawat'])->update(['status_bayar' => 'Sudah Bayar']);
                echo json_encode(['status' => 'success', 'message' => 'Pembayaran berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pembayaran']);
            }
        } catch (\PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit();
    }

    public function apiHapusItem()
    {
        try {
            $payload = json_decode(file_get_contents('php://input'), true);
            $billingControl = $this->getBillingClosingState($payload['no_rawat'] ?? '');
            if ($billingControl['edit_locked']) {
                $this->respondBillingLock($billingControl, true);
            }

            $type = $payload['type'] ?? '';
            
            if ($type === 'tindakan') {
                if($payload['provider'] == 'rawat_jl_dr') {
                    $this->db('rawat_jl_dr')
                    ->where('no_rawat', $payload['no_rawat'])
                    ->where('kd_jenis_prw', $payload['kd_jenis_prw'])
                    ->where('tgl_perawatan', $payload['tgl_perawatan'])
                    ->where('jam_rawat', $payload['jam_rawat'])
                    ->delete();
                }
                if($payload['provider'] == 'rawat_jl_pr') {
                    $this->db('rawat_jl_pr')
                    ->where('no_rawat', $payload['no_rawat'])
                    ->where('kd_jenis_prw', $payload['kd_jenis_prw'])
                    ->where('tgl_perawatan', $payload['tgl_perawatan'])
                    ->where('jam_rawat', $payload['jam_rawat'])
                    ->delete();
                }
                if($payload['provider'] == 'rawat_jl_drpr') {
                    $this->db('rawat_jl_drpr')
                    ->where('no_rawat', $payload['no_rawat'])
                    ->where('kd_jenis_prw', $payload['kd_jenis_prw'])
                    ->where('tgl_perawatan', $payload['tgl_perawatan'])
                    ->where('jam_rawat', $payload['jam_rawat'])
                    ->delete();
                }
            }
            
            if ($type === 'obat') {
                $payload['jml'] = $payload['jml'] ?? $payload['jumlah'] ?? 0;
                $kd_bangsal = $payload['kd_bangsal'] ?? $this->settings->get('farmasi.deporalan');
                $get_gudangbarang = $this->db('gudangbarang')->where('kode_brng', $payload['kode_brng'])->where('kd_bangsal', $kd_bangsal)->oneArray();
                if (!$get_gudangbarang) { $get_gudangbarang = ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0']; }

                // Baca detail sebelum dihapus: kembalikan ke batch asal
                $detail_rows = $this->db('detail_pemberian_obat')
                    ->where('tgl_perawatan', $payload['tgl_peresepan'])
                    ->where('jam', $payload['jam_peresepan'])
                    ->where('no_rawat', $payload['no_rawat'])
                    ->where('kode_brng', $payload['kode_brng'])
                    ->where('status', 'Ralan')
                    ->where('kd_bangsal', $kd_bangsal)
                    ->toArray();
                foreach ($detail_rows as $detail_row) {
                    \Systems\PharmacyBatches::credit(
                        $this->db()->pdo(),
                        $payload['kode_brng'],
                        $kd_bangsal,
                        $detail_row['no_batch'],
                        $detail_row['no_faktur'],
                        $detail_row['jml'],
                        $detail_row['h_beli']
                    );
                }

                $this->db('gudangbarang')
                    ->where('kode_brng', $payload['kode_brng'])
                    ->where('kd_bangsal', $kd_bangsal)
                    ->update([
                        'stok' => $get_gudangbarang['stok'] + $payload['jml']
                    ]);

                // Riwayat Hapus per batch asal
                if (!empty($detail_rows)) {
                    foreach ($detail_rows as $detail_row) {
                        $this->db('riwayat_barang_medis')
                            ->save([
                                'kode_brng' => $payload['kode_brng'],
                                'stok_awal' => $get_gudangbarang['stok'],
                                'masuk' => $detail_row['jml'],
                                'keluar' => '0',
                                'stok_akhir' => $get_gudangbarang['stok'] + $payload['jml'],
                                'posisi' => 'Pemberian Obat',
                                'tanggal' => $payload['tgl_peresepan'],
                                'jam' => $payload['jam_peresepan'],
                                'petugas' => $this->core->getUserInfo('fullname', null, true),
                                'kd_bangsal' => $kd_bangsal,
                                'status' => 'Hapus',
                                'no_batch' => $detail_row['no_batch'],
                                'no_faktur' => $detail_row['no_faktur'],
                                'keterangan' => $payload['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']))
                            ]);
                    }
                } else {
                    \Systems\PharmacyBatches::credit(
                        $this->db()->pdo(),
                        $payload['kode_brng'],
                        $kd_bangsal,
                        $get_gudangbarang['no_batch'],
                        $get_gudangbarang['no_faktur'],
                        (float) $payload['jml']
                    );
                    $this->db('riwayat_barang_medis')
                        ->save([
                            'kode_brng' => $payload['kode_brng'],
                            'stok_awal' => $get_gudangbarang['stok'],
                            'masuk' => $payload['jml'],
                            'keluar' => '0',
                            'stok_akhir' => $get_gudangbarang['stok'] + $payload['jml'],
                            'posisi' => 'Pemberian Obat',
                            'tanggal' => $payload['tgl_peresepan'],
                            'jam' => $payload['jam_peresepan'],
                            'petugas' => $this->core->getUserInfo('fullname', null, true),
                            'kd_bangsal' => $kd_bangsal,
                            'status' => 'Hapus',
                            'no_batch' => $get_gudangbarang['no_batch'],
                            'no_faktur' => $get_gudangbarang['no_faktur'],
                            'keterangan' => $payload['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']))
                        ]);
                }

                $this->db('detail_pemberian_obat')
                    ->where('tgl_perawatan', $payload['tgl_peresepan'])
                    ->where('jam', $payload['jam_peresepan'])
                    ->where('no_rawat', $payload['no_rawat'])
                    ->where('kode_brng', $payload['kode_brng'])
                    ->where('jml', $payload['jml'])
                    ->where('status', 'Ralan')
                    ->where('kd_bangsal', $kd_bangsal)
                    ->delete();
            }
            
            if ($type === 'lab') {
                $this->db('periksa_lab')
                ->where('no_rawat', $payload['no_rawat'])
                ->where('kd_jenis_prw', $payload['kd_jenis_prw'])
                ->where('tgl_periksa', $payload['tgl_perawatan'])
                ->where('jam', $payload['jam_rawat'])
                ->where('status', 'Ralan')
                ->delete();
            }
            
            if ($type === 'rad') {
                $this->db('periksa_radiologi')
                ->where('no_rawat', $payload['no_rawat'])
                ->where('kd_jenis_prw', $payload['kd_jenis_prw'])
                ->where('tgl_periksa', $payload['tgl_perawatan'])
                ->where('jam', $payload['jam_rawat'])
                ->where('status', 'Ralan')
                ->delete();
            }

            echo json_encode(['status' => 'success', 'message' => 'Item berhasil dihapus ' . json_encode($payload)]);

        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function apiSimpanItem()
    {
        $payload = json_decode(file_get_contents('php://input'), true);
        $kat = $payload['kat'] ?? '';

        try {
            $billingControl = $this->getBillingClosingState($payload['no_rawat'] ?? '');
            if ($billingControl['edit_locked']) {
                $this->respondBillingLock($billingControl, true);
            }

            if($kat == 'tindakan') {
                $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $payload['kd_jenis_prw'])->oneArray();
                if($payload['provider'] == 'rawat_jl_dr') {
                    for ($i = 0; $i < $payload['jml_tindakan']; $i++) {
                        $this->db('rawat_jl_dr')->save([
                            'no_rawat' => $payload['no_rawat'],
                            'kd_jenis_prw' => $payload['kd_jenis_prw'],
                            'kd_dokter' => $payload['kode_provider'],
                            'tgl_perawatan' => $payload['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($payload['jam_rawat']. ' +'.$i.'0 seconds')),
                            'material' => $jns_perawatan['material'],
                            'bhp' => $jns_perawatan['bhp'],
                            'tarif_tindakandr' => $jns_perawatan['tarif_tindakandr'],
                            'kso' => $jns_perawatan['kso'],
                            'menejemen' => $jns_perawatan['menejemen'],
                            'biaya_rawat' => $jns_perawatan['total_byrdr'],
                            'stts_bayar' => 'Belum'
                        ]);
                    }
                }
                if($payload['provider'] == 'rawat_jl_pr') {
                    for ($i = 0; $i < $payload['jml_tindakan']; $i++) {
                        $this->db('rawat_jl_pr')->save([
                            'no_rawat' => $payload['no_rawat'],
                            'kd_jenis_prw' => $payload['kd_jenis_prw'],
                            'nip' => $payload['kode_provider2'],
                            'tgl_perawatan' => $payload['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($payload['jam_rawat']. ' +'.$i.'0 seconds')),
                            'material' => $jns_perawatan['material'],
                            'bhp' => $jns_perawatan['bhp'],
                            'tarif_tindakanpr' => $jns_perawatan['tarif_tindakanpr'],
                            'kso' => $jns_perawatan['kso'],
                            'menejemen' => $jns_perawatan['menejemen'],
                            'biaya_rawat' => $jns_perawatan['total_byrpr'],
                            'stts_bayar' => 'Belum'
                        ]);
                    }
                }
                if($payload['provider'] == 'rawat_jl_drpr') {
                    for ($i = 0; $i < $payload['jml_tindakan']; $i++) {
                        $this->db('rawat_jl_drpr')->save([
                            'no_rawat' => $payload['no_rawat'],
                            'kd_jenis_prw' => $payload['kd_jenis_prw'],
                            'kd_dokter' => $payload['kode_provider'],
                            'nip' => $payload['kode_provider2'],
                            'tgl_perawatan' => $payload['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($payload['jam_rawat']. ' +'.$i.'0 seconds')),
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
            }

            if($kat == 'obat') {
                $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $payload['kd_jenis_prw'])->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))->oneArray();
                $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
                $get_databarang = $this->db('databarang')->where('kode_brng', $payload['kd_jenis_prw'])->oneArray();

                // Alokasi FEFO per batch
                $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
                $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $payload['kd_jenis_prw'], $this->settings->get('farmasi.deporalan'), (float)$payload['jml']);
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
                        'jml' => (float) $payload['jml'],
                    ]];
                }
                $keluar = 0;
                foreach ($portions as $portion) {
                    $keluar += (float) $portion['jml'];
                }

                $this->db('gudangbarang')
                    ->where('kode_brng', $payload['kd_jenis_prw'])
                    ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
                    ->update([
                        'stok' => $get_gudangbarang['stok'] - $keluar
                    ]);

                foreach ($portions as $portion) {
                $this->db('riwayat_barang_medis')
                    ->save([
                        'kode_brng' => $payload['kd_jenis_prw'],
                        'stok_awal' => $get_gudangbarang['stok'],
                        'masuk' => '0',
                        'keluar' => $portion['jml'],
                        'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
                        'posisi' => 'Pemberian Obat',
                        'tanggal' => $payload['tgl_perawatan'],
                        'jam' => $payload['jam_rawat'],
                        'petugas' => $this->core->getUserInfo('fullname', null, true),
                        'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
                        'status' => 'Simpan',
                        'no_batch' => $portion['no_batch'],
                        'no_faktur' => $portion['no_faktur'],
                        'keterangan' => $payload['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']))
                    ]);

                $this->db('detail_pemberian_obat')
                    ->save([
                        'tgl_perawatan' => $payload['tgl_perawatan'],
                        'jam' => $payload['jam_rawat'],
                        'no_rawat' => $payload['no_rawat'],
                        'kode_brng' => $payload['kd_jenis_prw'],
                        'h_beli' => $portion['h_beli'],
                        'biaya_obat' => isset($payload['biaya']) ? $payload['biaya'] : $portion['h_beli'],
                        'jml' => $portion['jml'],
                        'embalase' => '0',
                        'tuslah' => '0',
                        'total' => (isset($payload['biaya']) ? $payload['biaya'] : $portion['h_beli']) * $portion['jml'],
                        'status' => 'Ralan',
                        'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
                        'no_batch' => $portion['no_batch'],
                        'no_faktur' => $portion['no_faktur']
                    ]);
                }

                if (isset($payload['aturan_pakai'])) {
                    $this->db('aturan_pakai')
                    ->save([
                        'tgl_perawatan' => $payload['tgl_perawatan'],
                        'jam' => $payload['jam_rawat'],
                        'no_rawat' => $payload['no_rawat'],
                        'kode_brng' => $payload['kd_jenis_prw'],
                        'aturan' => $payload['aturan_pakai']
                    ]);
                }
            }

            if($kat == 'racikan') {
                $no_racik = $this->db('obat_racikan')->where('no_rawat', $payload['no_rawat'])->where('tgl_perawatan', $payload['tgl_perawatan'])->count();
                $no_racik = $no_racik+1;
                $this->db('obat_racikan')
                  ->save([
                    'tgl_perawatan' => $payload['tgl_perawatan'],
                    'jam' => $payload['jam_rawat'],
                    'no_rawat' => $payload['no_rawat'],
                    'no_racik' => $no_racik,
                    'nama_racik' => $payload['nama_racik'],
                    'kd_racik' => $payload['kd_jenis_prw'],
                    'jml_dr' => $payload['jml'],
                    'aturan_pakai' => $payload['aturan_pakai'],
                    'keterangan' => $payload['keterangan']
                  ]);
                
                $items = $payload['items'] ?? [];
                
                foreach ($items as $item) {
                  $tmp_gudang = $this->db('gudangbarang')->where('kode_brng', $item['kode_brng'])->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))->oneArray();
                  $get_gudangbarang = $tmp_gudang ?: ['stok' => 0, 'no_batch' => '0', 'no_faktur' => '0'];
                  $kapasitas = $this->db('databarang')->where('kode_brng', $item['kode_brng'])->oneArray();
                  
                  // Calculate total quantity needed: (packets * content per packet) / capacity
                  $jml = $payload['jml'] * $item['kandungan'];
                  $jml = round(($jml / ($kapasitas['kapasitas'] > 0 ? $kapasitas['kapasitas'] : 1)), 1);

                  // Alokasi FEFO per batch
                  $terapkanBatch = trim((string)$this->settings->get('farmasi.terapkan_no_batch')) !== 'Tidak';
                  $portions = \Systems\PharmacyBatches::allocateWithFallback($this->db()->pdo(), $item['kode_brng'], $this->settings->get('farmasi.deporalan'), (float)$jml);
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
                  ->where('kode_brng', $item['kode_brng'])
                  ->where('kd_bangsal', $this->settings->get('farmasi.deporalan'))
                  ->update([
                    'stok' => $get_gudangbarang['stok'] - $keluar
                  ]);

                  foreach ($portions as $portion) {
                  $this->db('riwayat_barang_medis')
                    ->save([
                      'kode_brng' => $item['kode_brng'],
                      'stok_awal' => $get_gudangbarang['stok'],
                      'masuk' => '0',
                      'keluar' => $portion['jml'],
                      'stok_akhir' => $get_gudangbarang['stok'] - $keluar,
                      'posisi' => 'Pemberian Obat',
                      'tanggal' => $payload['tgl_perawatan'],
                      'jam' => $payload['jam_rawat'],
                      'petugas' => $this->core->getUserInfo('fullname', null, true),
                      'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
                      'status' => 'Simpan',
                      'no_batch' => $portion['no_batch'],
                      'no_faktur' => $portion['no_faktur'],
                      'keterangan' => $payload['no_rawat'] . ' ' . $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']) . ' ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $payload['no_rawat']))
                    ]);

                  $this->db('detail_pemberian_obat')
                    ->save([
                      'tgl_perawatan' => $payload['tgl_perawatan'],
                      'jam' => $payload['jam_rawat'],
                      'no_rawat' => $payload['no_rawat'],
                      'kode_brng' => $item['kode_brng'],
                      'h_beli' => $portion['h_beli'],
                      'biaya_obat' => $portion['h_beli'],
                      'jml' => $portion['jml'],
                      'embalase' => '0',
                      'tuslah' => '0',
                      'total' => $portion['h_beli'] * $portion['jml'],
                      'status' => 'Ralan',
                      'kd_bangsal' => $this->settings->get('farmasi.deporalan'),
                      'no_batch' => $portion['no_batch'],
                      'no_faktur' => $portion['no_faktur']
                    ]);
                  }

                  $this->db('detail_obat_racikan')
                    ->save([
                      'tgl_perawatan' => $payload['tgl_perawatan'],
                      'jam' => $payload['jam_rawat'],
                      'no_rawat' => $payload['no_rawat'],
                      'no_racik' => $no_racik,
                      'kode_brng' => $item['kode_brng']
                    ]);          
                }        
            }

            if($kat == 'laboratorium') {
                $jns_perawatan = $this->db('jns_perawatan_lab')->where('kd_jenis_prw', $payload['kd_jenis_prw'])->oneArray();
                $this->db('periksa_lab')
                  ->save([
                    'no_rawat' => $payload['no_rawat'],
                    'nip' => $payload['kode_provider2'],
                    'kd_jenis_prw' => $payload['kd_jenis_prw'],
                    'tgl_periksa' => $payload['tgl_perawatan'],
                    'jam' => $payload['jam_rawat'],
                    'dokter_perujuk' => $payload['kode_provider'],
                    'bagian_rs' => $jns_perawatan['bagian_rs'],
                    'bhp' => $jns_perawatan['bhp'],
                    'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
                    'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
                    'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
                    'kso' => $jns_perawatan['kso'],
                    'menejemen' => $jns_perawatan['menejemen'],
                    'biaya' => $jns_perawatan['total_byr'],
                    'kd_dokter' => $this->settings->get('settings.pj_laboratorium'),
                    'status' => 'Ralan'
                  ]);
            }

            if($kat == 'radiologi') {
                $jns_perawatan = $this->db('jns_perawatan_radiologi')->where('kd_jenis_prw', $payload['kd_jenis_prw'])->oneArray();
                $this->db('periksa_radiologi')
                  ->save([
                    'no_rawat' => $payload['no_rawat'],
                    'nip' => $payload['kode_provider2'],
                    'kd_jenis_prw' => $payload['kd_jenis_prw'],
                    'tgl_periksa' => $payload['tgl_perawatan'],
                    'jam' => $payload['jam_rawat'],
                    'dokter_perujuk' => $payload['kode_provider'],
                    'bagian_rs' => $jns_perawatan['bagian_rs'],
                    'bhp' => $jns_perawatan['bhp'],
                    'tarif_perujuk' => $jns_perawatan['tarif_perujuk'],
                    'tarif_tindakan_dokter' => $jns_perawatan['tarif_tindakan_dokter'],
                    'tarif_tindakan_petugas' => $jns_perawatan['tarif_tindakan_petugas'],
                    'kso' => $jns_perawatan['kso'],
                    'menejemen' => $jns_perawatan['menejemen'],
                    'biaya' => $jns_perawatan['total_byr'],
                    'kd_dokter' => $this->settings->get('settings.pj_radiologi'),
                    'status' => 'Ralan'
                  ]);
            }

            echo json_encode(['status' => 'success', 'message' => 'Item berhasil ditambahkan']);
        } catch (\PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Render halaman faktur rawat jalan (?show=besar) menjadi HTML dan
     * regenerate PDF invoices (uploads/invoices/<kd_billing>.pdf) +
     * cache konten esignature (admin/tmp/faktur.ralan.<ref>.html).
     * Dipanggil dari anyFaktur() (HTTP) maupun plugin esignature
     * agar PDF e-Signature identik dengan halaman cetak faktur.
     *
     * @param string $noRawat
     * @param bool   $throwOnError true = lempar exception (pemanggil internal),
     *                             false = perilaku lama (echo pesan + exit)
     * @return string HTML faktur
     */
    /**
     * Konfigurasi font mPDF khusus PDF faktur: mendaftarkan font Verdana bila
     * tersedia di sistem (macOS: /System/Library/Fonts/Supplemental, Windows:
     * C:/Windows/Fonts, Linux: paket msttcorefonts, atau assets/fonts).
     * Halaman faktur memakai font-family verdana; tanpa pendaftaran ini mPDF
     * mensubstitusi ke DejaVu Sans Condensed sehingga PDF beda dengan tampilan
     * browser. Jika Verdana tidak ditemukan, kembalikan [] — PDF tetap dibuat
     * dengan font bawaan mPDF seperti sebelumnya.
     *
     * @return array config Mpdf ('fontDir' + 'fontdata') atau []
     */
    private function fakturMpdfFontConfig()
    {
        $styles = [
            'R'  => 'Verdana.ttf',
            'B'  => 'Verdana Bold.ttf',
            'I'  => 'Verdana Italic.ttf',
            'BI' => 'Verdana Bold Italic.ttf',
        ];
        $candidates = [
            BASE_DIR . '/assets/fonts',
            '/System/Library/Fonts/Supplemental',
            '/System/Library/Fonts',
            '/Library/Fonts',
            'C:/Windows/Fonts',
            '/usr/share/fonts/truetype/msttcorefonts',
        ];

        $foundDirs = [];
        foreach ($candidates as $dir) {
            $lengkap = true;
            foreach ($styles as $file) {
                if (!is_file(rtrim($dir, '/\\') . '/' . $file)) {
                    $lengkap = false;
                    break;
                }
            }
            if ($lengkap) {
                $foundDirs[] = rtrim($dir, '/\\');
            }
        }
        if (empty($foundDirs)) {
            return [];
        }

        $fontdata = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
        $fontdata['verdana'] = $styles;

        $fontDirs = (new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'];
        if (!is_array($fontDirs)) {
            $fontDirs = [$fontDirs];
        }

        return [
            'fontDir'  => array_merge($fontDirs, $foundDirs),
            'fontdata' => $fontdata,
        ];
    }

    public function buildFakturBesar($noRawat, $throwOnError = false)
    {
      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
      $billingControl = $this->getBillingClosingState($noRawat);
      if (!$billingControl['billing_exists']) {
        if ($throwOnError) {
          throw new \RuntimeException('Data faktur belum disimpan. Silahkan simpan dulu sebelum mencetak.');
        }
        echo 'Data faktur belum disimpan. Silahkan simpan dulu sebelum mencetak.';
        exit();
      }
        $result = $this->db('mlite_billing')->where('no_rawat', $noRawat)->like('kd_billing', 'RJ%')->desc('id_billing')->oneArray();

        $result_detail['poliklinik'] = $this->db('poliklinik')
          ->join('reg_periksa', 'reg_periksa.kd_poli = poliklinik.kd_poli')
          ->where('reg_periksa.no_rawat', $noRawat)
          ->oneArray();

        $result_detail['rawat_jl_dr'] = $this->db('rawat_jl_dr')
          ->select('jns_perawatan.nm_perawatan')
          ->select(['biaya_rawat' => 'rawat_jl_dr.biaya_rawat'])
          ->select(['jml' => 'COUNT(rawat_jl_dr.kd_jenis_prw)'])
          ->select(['total_biaya_rawat_dr' => 'SUM(rawat_jl_dr.biaya_rawat)'])
          ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_dr.kd_jenis_prw')
          ->where('rawat_jl_dr.no_rawat', $noRawat)
          ->group('jns_perawatan.nm_perawatan')
          ->toArray();

        $total_rawat_jl_dr = 0;
        foreach ($result_detail['rawat_jl_dr'] as $row) {
          $total_rawat_jl_dr += $row['biaya_rawat'];
        }

        $result_detail['rawat_jl_pr'] = $this->db('rawat_jl_pr')
          ->select('jns_perawatan.nm_perawatan')
          ->select(['biaya_rawat' => 'rawat_jl_pr.biaya_rawat'])
          ->select(['jml' => 'COUNT(rawat_jl_pr.kd_jenis_prw)'])
          ->select(['total_biaya_rawat_pr' => 'SUM(rawat_jl_pr.biaya_rawat)'])
          ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_pr.kd_jenis_prw')
          ->where('rawat_jl_pr.no_rawat', $noRawat)
          ->group('jns_perawatan.nm_perawatan')
          ->toArray();

        $total_rawat_jl_pr = 0;
        foreach ($result_detail['rawat_jl_pr'] as $row) {
          $total_rawat_jl_pr += $row['biaya_rawat'];
        }

        $result_detail['rawat_jl_drpr'] = $this->db('rawat_jl_drpr')
          ->select('jns_perawatan.nm_perawatan')
          ->select(['biaya_rawat' => 'rawat_jl_drpr.biaya_rawat'])
          ->select(['jml' => 'COUNT(rawat_jl_drpr.kd_jenis_prw)'])
          ->select(['total_biaya_rawat_drpr' => 'SUM(rawat_jl_drpr.biaya_rawat)'])
          ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_drpr.kd_jenis_prw')
          ->where('rawat_jl_drpr.no_rawat', $noRawat)
          ->group('jns_perawatan.nm_perawatan')
          ->toArray();

        $total_rawat_jl_drpr = 0;
        foreach ($result_detail['rawat_jl_drpr'] as $row) {
          $total_rawat_jl_drpr += $row['biaya_rawat'];
        }

        // Exclude racikan items from detail_pemberian_obat
        $exclude_jams = [];
        $racikan_jams = $this->db('detail_obat_racikan')->where('no_rawat', $noRawat)->toArray();
        foreach($racikan_jams as $rj) {
            $exclude_jams[] = $rj['jam'];
        }

        $query_pemberian = $this->db('detail_pemberian_obat')
          ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
          ->where('no_rawat', $noRawat)
          ->where('detail_pemberian_obat.status', 'Ralan');
        
        if(!empty($exclude_jams)) {
            $query_pemberian->notIn('jam', $exclude_jams);
        }

        $result_detail['detail_pemberian_obat'] = $query_pemberian->toArray();

        // Fetch racikan items
        $rows_obat_racikan = $this->db('obat_racikan')
          ->where('no_rawat', $noRawat)
          ->toArray();

        foreach ($rows_obat_racikan as $header) {
          $ingredients_map = $this->db('detail_obat_racikan')
            ->where('no_rawat', $header['no_rawat'])
            ->where('no_racik', $header['no_racik'])
            ->toArray();

          $total_racikan = 0;
          $ingredient_rows = [];

          foreach ($ingredients_map as $map) {
            $row = $this->db('detail_pemberian_obat')
                ->join('databarang', 'databarang.kode_brng=detail_pemberian_obat.kode_brng')
                ->where('detail_pemberian_obat.no_rawat', $map['no_rawat'])
                ->where('detail_pemberian_obat.kode_brng', $map['kode_brng'])
                ->where('detail_pemberian_obat.tgl_perawatan', $map['tgl_perawatan'])
                ->where('detail_pemberian_obat.jam', $map['jam'])
                ->where('detail_pemberian_obat.status', 'Ralan')
                ->oneArray();

            if ($row) {
                $total_racikan += $row['total'];

                $row['nama_brng'] = str_repeat("\u{00A0}", 4) . ' - ' . $row['nama_brng'];
                $row['total'] = 0;
                $row['jml'] = 0;
                $row['biaya_obat'] = 0;
                $ingredient_rows[] = $row;
            }
          }

          $header_row = [];
          $header_row['nama_brng'] = ">> Racikan " . $header['no_racik'] . ": " . $header['nama_racik'] . " (" . $header['jml_dr'] . " Bungkus)";
          $header_row['jml'] = $header['jml_dr'];
          
          if ($header['jml_dr'] > 0) {
              $header_row['biaya_obat'] = $total_racikan / $header['jml_dr'];
          } else {
              $header_row['biaya_obat'] = $total_racikan;
          }

          $header_row['total'] = $total_racikan;
          
          $result_detail['detail_pemberian_obat'][] = $header_row;
          
          foreach ($ingredient_rows as $row) {
              $result_detail['detail_pemberian_obat'][] = $row;
          }
        }

        $total_detail_pemberian_obat = 0;
        foreach ($result_detail['detail_pemberian_obat'] as $row) {
          $total_detail_pemberian_obat += $row['total'];
        }

        $result_detail['periksa_lab'] = $this->db('periksa_lab')
          ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw=periksa_lab.kd_jenis_prw')
          ->where('no_rawat', $noRawat)
          ->where('periksa_lab.status', 'Ralan')
          ->toArray();

        $total_periksa_lab = 0;
        foreach ($result_detail['periksa_lab'] as $row) {
          $total_periksa_lab += $row['biaya'];
        }

        $result_detail['periksa_radiologi'] = $this->db('periksa_radiologi')
          ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw=periksa_radiologi.kd_jenis_prw')
          ->where('no_rawat', $noRawat)
          ->where('periksa_radiologi.status', 'Ralan')
          ->toArray();

        $total_periksa_radiologi = 0;
        foreach ($result_detail['periksa_radiologi'] as $row) {
          $total_periksa_radiologi += $row['biaya'];
        }

        $jumlah_total_operasi = 0;
        $operasis = $this->db('operasi')->join('paket_operasi', 'paket_operasi.kode_paket=operasi.kode_paket')->where('no_rawat', $noRawat)->where('operasi.status', 'Ralan')->toArray();
        $result_detail['operasi'] = [];
        foreach ($operasis as $operasi) {
          $operasi['jumlah'] = $operasi['biayaoperator1']+$operasi['biayaoperator2']+$operasi['biayaoperator3']+$operasi['biayaasisten_operator1']+$operasi['biayaasisten_operator2']+$operasi['biayadokter_anak']+$operasi['biayaperawaat_resusitas']+$operasi['biayadokter_anestesi']+$operasi['biayaasisten_anestesi']+$operasi['biayabidan']+$operasi['biayaperawat_luar'];
          $jumlah_total_operasi += $operasi['jumlah'];
          $result_detail['operasi'][] = $operasi;
        }
        $jumlah_total_obat_operasi = 0;
        $obat_operasis = $this->db('beri_obat_operasi')->join('obatbhp_ok', 'obatbhp_ok.kd_obat=beri_obat_operasi.kd_obat')->where('no_rawat', $noRawat)->toArray();
        $result_detail['obat_operasi'] = [];
        foreach ($obat_operasis as $obat_operasi) {
          $obat_operasi['harga'] = $obat_operasi['hargasatuan'] * $obat_operasi['jumlah'];
          $jumlah_total_obat_operasi += $obat_operasi['harga'];
          $result_detail['obat_operasi'][] = $obat_operasi;
        }

        $result_detail['resep_pulang'] = $this->db('resep_pulang')
          ->join('databarang', 'databarang.kode_brng=resep_pulang.kode_brng')
          ->where('resep_pulang.no_rawat', $noRawat)
          ->toArray();

        $result_detail['tambahan_biaya'] = $this->db('tambahan_biaya')
          ->where('no_rawat', $noRawat)
          ->toArray();

        $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $noRawat)->oneArray();
        $pasien = $this->db('pasien')->where('no_rkm_medis', $reg_periksa['no_rkm_medis'])->oneArray();


        /* ===============================
        * E-SIGNATURE (TTE) + QR VERIFIKASI
        * (QR umum admin/tmp/qrcode.png dihapus — baris tanda tangan
        * Kasir kini memakai QR verifikasi e-Signature, lihat $qrCodeEsign)
        * =============================== */
        $faktur_ref_id = convertNorawat($noRawat);
        $list_esignature = [];
        $sigs = $this->db('mlite_esignatures')
            ->where('ref_type', 'faktur.ralan')
            ->where('ref_id', $faktur_ref_id)
            ->toArray();
        // 1 (nama|jabatan) = 1 tampilan, ambil yang terbaru (urutan id ASC, overwrite)
        $uniqueSigs = [];
        foreach ($sigs as $s) {
            $sigKey = trim($s['signer_name'] ?? '').'|'.trim($s['signer_role'] ?? '');
            $uniqueSigs[$sigKey] = $s;
        }
        foreach ($uniqueSigs as $s) {
            // TTE berbasis passphrase tidak menyimpan file gambar tanda tangan;
            // cukup hash verifikasi + QR yang ditampilkan.
            $sigPath = WEBAPPS_PATH.'/berkas/esignature/'.$s['signature_path'];
            $verifyUrl = url(['esignature', 'verify', $s['signature_hash']]);
            $qrEsignFile = 'qrcode_esign_'.$s['signature_hash'].'.png';
            $qrEsignPath = BASE_DIR.'/'.ADMIN.'/tmp/'.$qrEsignFile;
            if (!is_file($qrEsignPath)) {
                $qrEsign = QRCode::getMinimumQRCode($verifyUrl, QR_ERROR_CORRECT_LEVEL_L);
                $imEsign = $qrEsign->createImage(4, 4);
                imagepng($imEsign, $qrEsignPath);
                imagedestroy($imEsign);
            }
            $list_esignature[] = [
                'gambar'  => (!empty($s['signature_path']) && file_exists($sigPath)) ? url().'/uploads/berkas/esignature/'.$s['signature_path'] : '',
                'qr'      => url()."/".ADMIN."/tmp/".$qrEsignFile,
                'verify'  => $verifyUrl,
                'nama'    => $s['signer_name'],
                'jabatan' => $s['signer_role'],
                'waktu'   => date('d-m-Y H:i', strtotime($s['signed_at'])),
            ];
        }

        // QR verifikasi e-Signature terbaru — menggantikan qrcode.png lama
        // pada baris tanda tangan Kasir (kosong bila belum ditandatangani)
        $qrCodeEsign = '';
        $verifyEsign = '';
        if (!empty($list_esignature)) {
            $lastSig = end($list_esignature);
            $qrCodeEsign = $lastSig['qr'];
            $verifyEsign = $lastSig['verify'];
        }

        /* ===============================
        * TOTAL SEMUA TAGIHAN KUNJUNGAN
        * Invoice lengkap mencetak total seluruh tagihan kunjungan,
        * bukan hanya nilai baris faktur terakhir.
        * =============================== */
        $result = $this->terapkanTotalKunjunganKeBilling($result, $noRawat);

        /* ===============================
        * PREPARE TEMPLATE DATA
        * =============================== */
        $this->tpl->set('billing_obat', $this->settings->get('settings.billing_obat'));
        $this->tpl->set('wagateway', $this->settings->get('wagateway'));
        $this->tpl->set('billing', $result);
        $this->tpl->set('total_billing_obat', $total_detail_pemberian_obat);
        $this->tpl->set('billing_besar_detail', $result_detail);
        $this->tpl->set('pasien', $pasien);
        $this->tpl->set('qrCodeEsign', $qrCodeEsign);
        $this->tpl->set('verifyEsign', $verifyEsign);
        $this->tpl->set('faktur_ref_id', $faktur_ref_id);
        $this->tpl->set('list_esignature', $list_esignature);
        $this->tpl->set('fullname', $this->core->getUserInfo('fullname', null, true));

        /* ===============================
        * RENDER HTML SEKALI
        * =============================== */
        $html = $this->draw('billing.besar.html');

        /* ===============================
        * CACHE KONTEN FAKTUR UNTUK PDF BER-TTE
        * (dipakai plugin esignature: generatepdf & kirim ke pasien)
        * =============================== */
        $fStart = strpos($html, '<div id="faktur">');
        $fEnd = strpos($html, '<!-- CTRL_START -->');
        if ($fStart !== false && $fEnd !== false && $fEnd > $fStart) {
            $fakturContent = substr($html, $fStart, $fEnd - $fStart);
            // Blok TTE tidak ikut di-cache agar di PDF esignature tidak duplikat
            // (esignature menambahkan blok TTE-nya sendiri di akhir dokumen)
            $fakturContent = preg_replace('#<!-- TTE_SIGNED_START -->.*?<!-- TTE_SIGNED_END -->#s', '', $fakturContent);
            @file_put_contents(BASE_DIR.'/'.ADMIN.'/tmp/faktur.ralan.'.$faktur_ref_id.'.html', $fakturContent);
        }

        /* ===============================
        * GENERATE PDF
        * =============================== */
        if (file_exists(UPLOADS.'/invoices/'.$result['kd_billing'].'.pdf')) {
            unlink(UPLOADS.'/invoices/'.$result['kd_billing'].'.pdf');
        }

        $mpdfFontConfig = $this->fakturMpdfFontConfig();
        $mpdf = new \Mpdf\Mpdf(array_merge([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 10,
            'margin_right' => 10,
        ], $mpdfFontConfig));

        // Footer PDF: pemberitahuan TTE di dasar SETIAP halaman (mPDF footer),
        // hanya untuk dokumen yang sudah ditandatangani elektronik.
        // Versi layar tetap ada sebagai footer konten (blok TTE_SIGNED_START/END),
        // blok itu dibuang dari $htmlPdf di bawah agar tidak dobel di PDF.
        if (!empty($list_esignature)) {
            $mpdf->SetHTMLFooter(
                '<div style="font-size:8px; color:#555; text-align:center; font-family:verdana, sans-serif;">'
                .'Dokumen ini telah ditandatangani secara elektronik sesuai UU ITE No 11 Tahun 2008. Pindai kode QR untuk memverifikasi keaslian tanda tangannya.'
                .'</div>'
            );
        }

        // CSS PDF faktur disamakan dengan halaman HTML. TANPA setPrintCss()
        // yang ternyata menambah: zebra tr:nth-child(even) #dddddd, pemaksaan
        // font arial (-> DejaVu Condensed), div/table width:100%, dan margin
        // @page 30mm — tidak ada satupun yang ada di halaman faktur.
        // Garis horizontal (rules='rows' di HTML) digambar ulang per baris:
        // mPDF tidak menggambar border <tr> dari CSS, dan border-collapse:
        // collapse membuat mPDF menstroke border sel dengan WARNA PUTIH
        // (parsial/tak terlihat). Kombinasi teruji: border-collapse: separate
        // + border-spacing: 0 -> tiap sel digambar border bawah HITAM yang
        // sambung menyambung, sama seperti rules=rows di Chrome.
        $printCss = 'table { border-collapse: separate; border-spacing: 0; }'
            . ' td, th { padding: 0px 0px 0px 10px; border-bottom: 1px solid #000; }';
        if ($mpdfFontConfig !== []) {
            $printCss = '* { font-family: verdana, sans-serif; } ' . $printCss;
        }
        $mpdf->WriteHTML($printCss, \Mpdf\HTMLParserMode::HEADER_CSS);

        // Hapus tombol kontrol & modal dari PDF (hanya konten faktur yang dicetak)
        $htmlPdf = preg_replace('#<!-- CTRL_START -->.*?<!-- CTRL_END -->#s', '', $html);
        $htmlPdf = preg_replace('#<div class="modal fade".*?<!-- \.modal -->#s', '', $htmlPdf);
        // Blok pemberitahuan TTE tidak ikut di konten PDF: teksnya sudah jadi
        // mPDF footer (di atas), sehingga tampil di dasar tiap halaman tanpa dobel.
        $htmlPdf = preg_replace('#<!-- TTE_SIGNED_START -->.*?<!-- TTE_SIGNED_END -->#s', '', $htmlPdf);

        // <head> dokumen memuat bootstrap.min.css; mPDF memakainya SETELAH
        // HEADER_CSS sehingga border-collapse/aturan font dari bootstrap
        // (normalize) menimpa printCss -> border sel jadi di-stroke putih
        // (tak terlihat). Sisipkan override SETELAH link bootstrap agar
        // menang urutan cascade; layout bootstrap (pull-right dll) tetap dipakai
        // agar PDF identik dengan tampilan Chrome.
        $overrideCss = '<style>'
            . ($mpdfFontConfig !== [] ? 'body, * { font-family: verdana, sans-serif; }' : '')
            . 'table { border-collapse: separate; border-spacing: 0; }'
            . 'td, th { padding: 0px 0px 0px 10px; border-bottom: 1px solid #000; }'
            . '</style>';
        if (stripos($htmlPdf, '</head>') !== false) {
            $htmlPdf = preg_replace('#</head>#', $overrideCss . '</head>', $htmlPdf, 1);
        } else {
            $htmlPdf = $overrideCss . $htmlPdf;
        }

        // QR halaman dirender client-side (jquery.qrcode, seperti surat).
        // mPDF tidak mengeksekusi JS → tukar div QR dengan gambar QR
        // verifikasi e-Signature agar isi PDF identik dengan tampilan layar.
        if ($qrCodeEsign !== '') {
            $htmlPdf = preg_replace(
                '#<div id="qrcode_faktur"[^>]*>\s*</div>#',
                '<img src="'.$qrCodeEsign.'" width="132" style="margin-top:10px;">',
                $htmlPdf
            );
        }

        $mpdf->WriteHTML($htmlPdf);

        $mpdf->Output(
            UPLOADS.'/invoices/'.$result['kd_billing'].'.pdf',
            'F'
        );

      return $html;
    }

    public function anyFaktur()
    {
      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
      $show = isset($_GET['show']) ? $_GET['show'] : "";
      $noRawat = isset($_GET['no_rawat']) ? $_GET['no_rawat'] : ($_POST['no_rawat'] ?? '');
      $billingControl = $this->getBillingClosingState($noRawat);
      switch($show){
       default:
        header('Content-Type: application/json');
        if ($billingControl['print_locked']) {
          echo json_encode([
            'status' => 'error',
            'message' => $billingControl['message']
          ]);
          exit();
        }

        if($billingControl['billing_exists']) {
          echo json_encode([
            'status' => 'success',
            'message' => 'OK'
          ]);
        } else {
          echo json_encode([
            'status' => 'error',
            'message' => 'Data faktur belum disimpan. Silahkan simpan dulu sebelum mencetak.'
          ]);
        }
        break;
        case "besar":
        echo $this->buildFakturBesar($noRawat);
        break;
        case "kecil":
        if (!$billingControl['billing_exists']) {
          echo 'Data faktur belum disimpan. Silahkan simpan dulu sebelum mencetak.';
          exit();
        }
        $result = $this->db('mlite_billing')->where('no_rawat', $_GET['no_rawat'])->like('kd_billing', 'RJ%')->desc('id_billing')->oneArray();
        // Nota (struk) mencetak total semua tagihan kunjungan, bukan baris faktur terakhir.
        $result = $this->terapkanTotalKunjunganKeBilling($result, $_GET['no_rawat']);
        $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_GET['no_rawat'])->oneArray();
        $pasien = $this->db('pasien')->where('no_rkm_medis', $reg_periksa['no_rkm_medis'])->oneArray();
        echo $this->draw('billing.kecil.html', ['billing' => htmlspecialchars_array($result), 'pasien' => htmlspecialchars_array($pasien), 'fullname' => htmlspecialchars_array($this->core->getUserInfo('fullname', null, true))]);
        break;
      }
      exit();
    }

    public function anyKuitansiSplit()
    {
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
      $billingControl = $this->getBillingClosingState($noRawat);
      if (!$billingControl['exists']) {
        $this->respondBillingLock($billingControl, false);
      }

      if (!$this->userIsAdmin() && !($billingControl['is_exam_closed'] ?? false)) {
        $this->respondBillingLock($billingControl, false);
      }

      try {
        $stmt = $pdo->prepare("SELECT kelompok, jumlah_alokasi FROM mlite_billing_pembayaran_detail WHERE pembayaran_id = ? ORDER BY id ASC");
        $stmt->execute([$pembayaranId]);
        $detail = $stmt->fetchAll(\PDO::FETCH_ASSOC);
      } catch (\Exception $e) {
        $detail = [];
      }

      $labelMap = [
        'ADMIN' => 'Administrasi/Registrasi',
        'TINDAKAN' => 'Tindakan',
        'OBAT' => 'Obat & BHP',
        'LAB' => 'Laboratorium',
        'RAD' => 'Radiologi',
        'OPERASI' => 'Operasi',
        'TAMBAHAN' => 'Tambahan/Lain-lain'
      ];

      $detailDisplay = [];
      $totalDetail = 0;
      foreach ($detail as $d) {
        $kelompok = strtoupper(trim((string) ($d['kelompok'] ?? '')));
        $jumlah = (float) ($d['jumlah_alokasi'] ?? 0);
        $totalDetail += $jumlah;
        $detailDisplay[] = [
          'kelompok' => $kelompok,
          'label' => $labelMap[$kelompok] ?? $kelompok,
          'jumlah_alokasi' => $jumlah
        ];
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
        echo $this->draw('kuitansi_split.besar.html', [
          'pembayaran' => htmlspecialchars_array($pembayaran),
          'detail' => htmlspecialchars_array($detailDisplay),
          'pasien' => htmlspecialchars_array($pasien),
          'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'total_detail' => $totalDetail
        ]);
      } else {
        echo $this->draw('kuitansi_split.kecil.html', [
          'pembayaran' => htmlspecialchars_array($pembayaran),
          'detail' => htmlspecialchars_array($detailDisplay),
          'pasien' => htmlspecialchars_array($pasien),
          'nama_kasir' => htmlspecialchars($namaKasir, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'total_detail' => $totalDetail
        ]);
      }
      exit();
    }

    public function postKirimEmail() {
      $email = $_POST['email'];
      $nama_lengkap = $_POST['receiver'];
      $file = $_POST['file'];
      $this->sendEmail($email, $nama_lengkap, $file);
      exit();
    }

    private function sendEmail($email, $receiver, $file)
    {
      $binary_content = file_get_contents($file);

      if ($binary_content === false) {
         throw new \Exception("Could not fetch remote content from: '$file'");
      }

	    $mail = new PHPMailer(true);
      $temp  = @file_get_contents(MODULES."/kasir_rawat_jalan/email/email.send.html");

      $temp  = str_replace("{SITENAME}", $this->core->settings->get('settings.nama_instansi'), $temp);
      $temp  = str_replace("{ADDRESS}", $this->core->settings->get('settings.alamat')." - ".$this->core->settings->get('settings.kota'), $temp);
      $temp  = str_replace("{TELP}", $this->core->settings->get('settings.nomor_telepon'), $temp);
      //$temp  = str_replace("{NUMBER}", $number, $temp);

	    //$mail->SMTPDebug = SMTP::DEBUG_SERVER; // for detailed debug output
      $mail->isSMTP();
      $mail->Host = $this->settings->get('api.apam_smtp_host');
      $mail->SMTPAuth = true;
      $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
      $mail->Port = $this->settings->get('api.apam_smtp_port');

      $mail->Username = $this->settings->get('api.apam_smtp_username');
      $mail->Password = $this->settings->get('api.apam_smtp_password');

      // Sender and recipient settings
      $mail->setFrom($this->core->settings->get('settings.email'), $this->core->settings->get('settings.nama_instansi'));
      $mail->addAddress($email, $receiver);
      $mail->AddStringAttachment($binary_content, "invoice.pdf", $encoding = 'base64', $type = 'application/pdf');

      // Setting the email content
      $mail->IsHTML(true);
      $mail->Subject = "Detail pembayaran anda di ".$this->core->settings->get('settings.nama_instansi');
      $mail->Body = $temp;

      $mail->send();
    }

    public function postCekWaktu()
    {
      echo date('H:i:s');
      exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/kasir_rawat_jalan/js/admin/kasir_rawat_jalan.js');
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
        $this->core->addJS(url([ADMIN, 'kasir_rawat_jalan', 'javascript']), 'footer');
    }

    public function anyShift()
    {
        $this->_addHeaderFiles();
        $user_id = $this->core->getUserInfo('id');
        $open_shift = $this->db('mlite_kasir_shift')->where('user_id', $user_id)->isNull('waktu_tutup')->desc('id_shift')->oneArray();
        return $this->draw('shift.html', ['open_shift' => htmlspecialchars_array($open_shift)]);
    }

    public function postOpenKasir()
    {
        $user_id = $this->core->getUserInfo('id');
        $cek = $this->db('mlite_kasir_shift')->where('user_id', $user_id)->isNull('waktu_tutup')->oneArray();
        if ($cek) {
            $this->notify('danger', 'Shift kasir masih terbuka');
            redirect(url([ADMIN, 'kasir_rawat_jalan', 'shift']));
        }
        $kas_awal = floatval($_POST['kas_awal'] ?? 0);
        $this->db('mlite_kasir_shift')->save([
            'user_id' => $user_id,
            'waktu_buka' => date('Y-m-d H:i:s'),
            'waktu_tutup' => null,
            'kas_awal' => $kas_awal,
            'keterangan' => $_POST['keterangan'] ?? ''
        ]);
        $this->notify('success', 'Shift kasir dibuka');
        redirect(url([ADMIN, 'kasir_rawat_jalan', 'shift']));
    }

    public function postCloseKasir()
    {
        $user_id = $this->core->getUserInfo('id');
        $shift = $this->db('mlite_kasir_shift')->where('user_id', $user_id)->isNull('waktu_tutup')->desc('id_shift')->oneArray();
        if (!$shift) {
            $this->notify('danger', 'Tidak ada shift terbuka');
            redirect(url([ADMIN, 'kasir_rawat_jalan', 'shift']));
        }
        $kas_akhir = floatval($_POST['kas_akhir'] ?? 0);
        $pdo = $this->db()->pdo();
        $stmt = $pdo->prepare("SELECT IFNULL(SUM(jumlah_harus_bayar),0) as total FROM mlite_billing WHERE id_user = ? AND CONCAT(tgl_billing,' ',jam_billing) BETWEEN ? AND ?");
        $stmt->execute([$user_id, $shift['waktu_buka'], date('Y-m-d H:i:s')]);
        $row = $stmt->fetch();
        $total = floatval($row[0] ?? 0);
        $selisih = $kas_akhir - ($shift['kas_awal'] + $total);
        $this->db('mlite_kasir_shift')->where('id_shift', $shift['id_shift'])->save([
            'waktu_tutup' => date('Y-m-d H:i:s'),
            'kas_akhir' => $kas_akhir,
            'total_transaksi' => $total,
            'selisih' => $selisih
        ]);
        $this->notify('success', 'Shift kasir ditutup');
        redirect(url([ADMIN, 'kasir_rawat_jalan', 'shift']));
    }

    private function fetchObatSalesData($awal, $akhir)
    {
        $pdo = $this->db()->pdo();

        // Rincian penjualan obat/BHP rawat jalan, termasuk komponen obat racikan
        $stmt = $pdo->prepare("SELECT p.tgl_perawatan, p.jam, p.no_rawat, rg.no_rkm_medis, ps.nm_pasien, p.kode_brng, b.nama_brng, b.h_beli AS db_h_beli, p.jml, p.biaya_obat, p.embalase, p.tuslah, p.total, p.h_beli, o.no_racik, o.nama_racik FROM detail_pemberian_obat p JOIN reg_periksa rg ON rg.no_rawat = p.no_rawat LEFT JOIN pasien ps ON ps.no_rkm_medis = rg.no_rkm_medis LEFT JOIN databarang b ON b.kode_brng = p.kode_brng LEFT JOIN detail_obat_racikan d ON d.no_rawat = p.no_rawat AND d.tgl_perawatan = p.tgl_perawatan AND d.jam = p.jam AND d.kode_brng = p.kode_brng LEFT JOIN obat_racikan o ON o.no_rawat = d.no_rawat AND o.tgl_perawatan = d.tgl_perawatan AND o.jam = d.jam AND o.no_racik = d.no_racik WHERE p.status = 'Ralan' AND CONCAT(p.tgl_perawatan, ' ', p.jam) BETWEEN ? AND ? ORDER BY CONCAT(p.tgl_perawatan, ' ', p.jam) ASC, p.no_rawat ASC");
        $stmt->execute([$awal, $akhir]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $groups = [];
        $group_index = [];
        $rekap = [];
        $total_qty = 0;
        $total_jual = 0;
        $total_beli = 0;
        $total_embalase = 0;
        $total_tuslah = 0;

        foreach ($rows as $row) {
            $is_racikan = !empty($row['nama_racik']);
            $jml = floatval($row['jml']);

            // Harga beli: nilai terekam saat pemberian obat, fallback ke master databarang
            $harga_beli = floatval($row['h_beli']);
            if ($harga_beli <= 0) {
                $harga_beli = floatval($row['db_h_beli'] ?? 0);
            }
            $sub_beli = $harga_beli * $jml;

            // Harga jual ke pasien (satuan): biaya_obat bila terisi, dihitung dari total bila kosong
            $harga_jual = floatval($row['biaya_obat']);
            if ($harga_jual <= 0 && $jml > 0) {
                $harga_jual = (floatval($row['total']) - floatval($row['embalase']) - floatval($row['tuslah'])) / $jml;
            }

            $row['is_racikan'] = $is_racikan ? 1 : 0;
            $row['racikan_label'] = $is_racikan ? ('Racikan ' . $row['no_racik'] . ': ' . $row['nama_racik']) : '';
            $row['harga_beli'] = $harga_beli;
            $row['sub_harga_beli'] = $sub_beli;
            $row['harga_jual'] = $harga_jual;
            $row['nama_brng'] = $row['nama_brng'] ?? '';
            $row['nm_pasien'] = $row['nm_pasien'] ?? '';

            // Kelompokkan per nomor rawat + pasien, pisahkan obat non-racikan dan racikan
            $gkey = $row['no_rawat'];
            if (!isset($group_index[$gkey])) {
                $group_index[$gkey] = count($groups);
                $groups[] = [
                    'no_rawat' => $row['no_rawat'],
                    'tgl_perawatan' => $row['tgl_perawatan'],
                    'jam' => $row['jam'],
                    'no_rkm_medis' => $row['no_rkm_medis'] ?? '',
                    'nm_pasien' => $row['nm_pasien'],
                    'non_racikan' => [],
                    'racikan' => [],
                    'subtotal_beli' => 0,
                    'subtotal_jual' => 0
                ];
            }
            $idx = $group_index[$gkey];
            if ($is_racikan) {
                $groups[$idx]['racikan'][] = $row;
            } else {
                $groups[$idx]['non_racikan'][] = $row;
            }
            $groups[$idx]['subtotal_beli'] += $sub_beli;
            $groups[$idx]['subtotal_jual'] += floatval($row['total']);

            $total_qty += $jml;
            $total_jual += floatval($row['total']);
            $total_beli += $sub_beli;
            $total_embalase += floatval($row['embalase']);
            $total_tuslah += floatval($row['tuslah']);

            $key = $row['kode_brng'];
            if (!isset($rekap[$key])) {
                $rekap[$key] = [
                    'kode_brng' => $row['kode_brng'],
                    'nama_brng' => $row['nama_brng'],
                    'jml' => 0,
                    'harga_beli' => $harga_beli,
                    'sub_harga_beli' => 0,
                    'total_jual' => 0
                ];
            }
            $rekap[$key]['jml'] += $jml;
            $rekap[$key]['sub_harga_beli'] += $sub_beli;
            $rekap[$key]['total_jual'] += floatval($row['total']);
        }

        usort($rekap, function ($a, $b) {
            return $b['total_jual'] <=> $a['total_jual'];
        });

        return [
            'groups' => $groups,
            'rekap' => array_values($rekap),
            'total_qty' => $total_qty,
            'total_jual' => $total_jual,
            'total_beli' => $total_beli,
            'total_embalase' => $total_embalase,
            'total_tuslah' => $total_tuslah,
            'total_margin' => $total_jual - $total_beli
        ];
    }

    public function anyObatSales()
    {
        $this->_addHeaderFiles();
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        $data = $this->fetchObatSalesData($awal, $akhir);

        return $this->draw('obat.sales.html', [
            'awal' => htmlspecialchars_array($awal),
            'akhir' => htmlspecialchars_array($akhir),
            'groups' => htmlspecialchars_array($data['groups']),
            'rekap' => htmlspecialchars_array($data['rekap']),
            'total_qty' => $data['total_qty'],
            'total_jual' => $data['total_jual'],
            'total_beli' => $data['total_beli'],
            'total_embalase' => $data['total_embalase'],
            'total_tuslah' => $data['total_tuslah'],
            'total_margin' => $data['total_margin'],
            'settings' => htmlspecialchars_array($this->settings('settings'))
        ]);
    }

    public function anyObatSalesExport()
    {
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        $data = $this->fetchObatSalesData($awal, $akhir);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="laporan_penjualan_obat.csv"');
        $fp = fopen('php://output', 'w');
        fputs($fp, "\xEF\xBB\xBF"); // BOM UTF-8 agar Excel membaca dengan benar
        fputcsv($fp, ['Laporan Penjualan Obat Rawat Jalan']);
        fputcsv($fp, ['Periode', $awal . ' s/d ' . $akhir]);
        fputcsv($fp, []);
        fputcsv($fp, ['RINCIAN PENJUALAN (dikelompokkan per No. Rawat & Pasien)']);
        foreach ($data['groups'] as $g) {
            fputcsv($fp, ['No. Rawat: ' . $g['no_rawat'], 'No. RM: ' . ($g['no_rkm_medis'] ?? ''), 'Pasien: ' . ($g['nm_pasien'] ?? ''), 'Tgl: ' . $g['tgl_perawatan'] . ' ' . $g['jam']]);
            fputcsv($fp, ['Jenis', 'Tgl', 'Jam', 'Kode Barang', 'Nama Obat/BHP', 'Racikan', 'Jml', 'Harga Beli', 'Subtotal Beli', 'Harga Jual', 'Embalase', 'Tuslah', 'Subtotal Jual']);
            foreach (['non_racikan' => 'Obat Non-Racikan', 'racikan' => 'Obat Racikan'] as $jenis_key => $jenis_label) {
                if (empty($g[$jenis_key])) {
                    continue;
                }
                fputcsv($fp, [$jenis_label]);
                foreach ($g[$jenis_key] as $d) {
                    fputcsv($fp, [
                        $jenis_label, $d['tgl_perawatan'], $d['jam'], $d['kode_brng'], ($d['nama_brng'] ?? ''), ($d['racikan_label'] ?? ''),
                        $d['jml'], $d['harga_beli'], $d['sub_harga_beli'], $d['harga_jual'], $d['embalase'], $d['tuslah'], $d['total']
                    ]);
                }
            }
            fputcsv($fp, ['Subtotal ' . $g['no_rawat'], '', '', '', '', '', '', '', $g['subtotal_beli'], '', '', '', $g['subtotal_jual']]);
            fputcsv($fp, []);
        }
        fputcsv($fp, []);
        fputcsv($fp, ['Rekap Per Obat']);
        fputcsv($fp, ['Kode Barang', 'Nama Obat/BHP', 'Jml Terjual', 'Harga Beli', 'Total Harga Beli', 'Total Penjualan']);
        foreach ($data['rekap'] as $r) {
            fputcsv($fp, [
                $r['kode_brng'], ($r['nama_brng'] ?? ''), $r['jml'], $r['harga_beli'], $r['sub_harga_beli'], $r['total_jual']
            ]);
        }
        fputcsv($fp, []);
        fputcsv($fp, ['Total Jumlah', 'Total Embalase', 'Total Tuslah', 'Total Harga Beli', 'Total Penjualan', 'Estimasi Margin']);
        fputcsv($fp, [$data['total_qty'], $data['total_embalase'], $data['total_tuslah'], $data['total_beli'], $data['total_jual'], $data['total_margin']]);
        fclose($fp);
        exit();
    }

    public function anyReport()
    {
        $this->_addHeaderFiles();
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        $pdo = $this->db()->pdo();
        $stmt = $pdo->prepare("SELECT b.id_user, COALESCE(p.nama, u.fullname) AS nama_kasir, COUNT(*) transaksi, IFNULL(SUM(b.jumlah_harus_bayar),0) total, MIN(CONCAT(b.tgl_billing,' ',b.jam_billing)) mulai, MAX(CONCAT(b.tgl_billing,' ',b.jam_billing)) selesai FROM mlite_billing b INNER JOIN ( SELECT no_rawat, MAX(CONCAT(tgl_billing,' ',jam_billing)) AS max_waktu FROM mlite_billing WHERE kd_billing LIKE 'RJ%' AND CONCAT(tgl_billing,' ',jam_billing) BETWEEN ? AND ? GROUP BY no_rawat ) latest ON latest.no_rawat=b.no_rawat AND CONCAT(b.tgl_billing,' ',b.jam_billing)=latest.max_waktu LEFT JOIN mlite_users u ON u.id=b.id_user LEFT JOIN pegawai p ON p.nik=u.username WHERE b.kd_billing LIKE 'RJ%' GROUP BY b.id_user, nama_kasir");
        $stmt->execute([$awal, $akhir]);
        $rows = $stmt->fetchAll();

        $detailStmt = $pdo->prepare("SELECT b.id_user, COALESCE(p.nama, u.fullname) AS nama_kasir, b.kd_billing, b.no_rawat, rp.no_rkm_medis, pas.nm_pasien, pol.nm_poli, dok.nm_dokter, pj.png_jawab, b.jumlah_bayar, b.jumlah_harus_bayar, CONCAT(b.tgl_billing,' ',b.jam_billing) AS waktu, b.keterangan FROM mlite_billing b INNER JOIN ( SELECT no_rawat, MAX(CONCAT(tgl_billing,' ',jam_billing)) AS max_waktu FROM mlite_billing WHERE kd_billing LIKE 'RJ%' AND CONCAT(tgl_billing,' ',jam_billing) BETWEEN ? AND ? GROUP BY no_rawat ) latest ON latest.no_rawat=b.no_rawat AND CONCAT(b.tgl_billing,' ',b.jam_billing)=latest.max_waktu LEFT JOIN reg_periksa rp ON rp.no_rawat=b.no_rawat LEFT JOIN pasien pas ON pas.no_rkm_medis=rp.no_rkm_medis LEFT JOIN poliklinik pol ON pol.kd_poli=rp.kd_poli LEFT JOIN dokter dok ON dok.kd_dokter=rp.kd_dokter LEFT JOIN penjab pj ON pj.kd_pj=rp.kd_pj LEFT JOIN mlite_users u ON u.id=b.id_user LEFT JOIN pegawai p ON p.nik=u.username WHERE b.kd_billing LIKE 'RJ%' ORDER BY waktu ASC");
        $detailStmt->execute([$awal, $akhir]);
        $details = $detailStmt->fetchAll();

        // Data tambahan untuk view laporan tema: penjamin, metode bayar, dan
        // alokasi layanan per faktur. View bawaan plugin tidak memakainya.
        $label_kelompok = [
            'ADMIN' => 'Administrasi/Registrasi',
            'TINDAKAN' => 'Tindakan',
            'OBAT' => 'Obat & BHP',
            'LAB' => 'Laboratorium',
            'RAD' => 'Radiologi',
            'OPERASI' => 'Operasi',
            'TAMBAHAN' => 'Tambahan/Lain-lain'
        ];

        $alokasi_map = [];
        try {
            $alokasiStmt = $pdo->prepare("SELECT h.no_rawat, h.tgl_bayar, h.jam_bayar, d.kelompok, d.jumlah_alokasi
                FROM mlite_billing_pembayaran h
                INNER JOIN mlite_billing_pembayaran_detail d ON d.pembayaran_id=h.id
                ORDER BY d.id ASC");
            $alokasiStmt->execute();
            while ($alokasi = $alokasiStmt->fetch(\PDO::FETCH_ASSOC)) {
                $kelompokAlokasi = strtoupper(trim((string) ($alokasi['kelompok'] ?? '')));
                $kunciAlokasi = ($alokasi['no_rawat'] ?? '') . '|' . ($alokasi['tgl_bayar'] ?? '') . ' ' . ($alokasi['jam_bayar'] ?? '');
                $alokasi_map[$kunciAlokasi][] = [
                    'kategori' => strtolower($kelompokAlokasi),
                    'nama' => $label_kelompok[$kelompokAlokasi] ?? $kelompokAlokasi,
                    'bayar' => floatval($alokasi['jumlah_alokasi'] ?? 0)
                ];
            }
        } catch (\Exception $e) {
            $alokasi_map = [];
        }

        foreach ($details as &$detailRow) {
            $ketDetail = trim((string) ($detailRow['keterangan'] ?? ''));
            if (preg_match('/non[\s_-]*tunai/i', $ketDetail) || preg_match('/transfer|debit|kredit|edc|qris|bank/i', $ketDetail)) {
                $detailRow['metode_bayar'] = 'Non Tunai';
            } elseif (preg_match('/tidak\s*di-?claim|coass/i', $ketDetail)) {
                $detailRow['metode_bayar'] = 'Tidak Di-claim';
            } else {
                $detailRow['metode_bayar'] = 'Tunai';
            }

            $kunciDetail = ($detailRow['no_rawat'] ?? '') . '|' . ($detailRow['waktu'] ?? '');
            $subRincian = isset($alokasi_map[$kunciDetail]) ? $alokasi_map[$kunciDetail] : [];
            if (!empty($subRincian)) {
                $bagianSub = [];
                foreach ($subRincian as $sr) {
                    $bagianSub[] = $sr['nama'] . ': Rp ' . number_format($sr['bayar'], 0, ',', '.');
                }
                $detailRow['sub_rincian_text'] = implode(', ', $bagianSub);
            } else {
                $ketBersih = ($ketDetail !== '') ? $ketDetail : 'Tunai';
                if (strpos($ketBersih, ' - ') !== false) {
                    $ketBersih = trim(explode(' - ', $ketBersih, 2)[1]);
                }
                $detailRow['sub_rincian_text'] = $ketBersih;
            }
            $detailRow['sub_rincian'] = $subRincian;
        }
        unset($detailRow);

        $penjamin = isset($_GET['penjamin']) ? $_GET['penjamin'] : '';

        return $this->draw('report.html', ['awal' => htmlspecialchars_array($awal), 'akhir' => htmlspecialchars_array($akhir), 'penjamin' => htmlspecialchars_array($penjamin), 'rows' => $rows, 'details' => $details, 'settings' => htmlspecialchars_array($this->settings('settings'))]);
    }

    public function anyCetakReport()
    {
        // View cetak hanya ada pada tema. Tanpa view tersebut, tampilkan pesan.
        $viewCetak = THEMES.'/'.admin_theme_dir().'/plugins/kasir_rawat_jalan/view/admin/cetak_report.html';
        if (!is_file($viewCetak)) {
            echo 'Tampilan cetak laporan belum tersedia pada tema yang aktif.';
            exit();
        }

        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        $penjamin = isset($_GET['penjamin']) ? $_GET['penjamin'] : '';

        $where_penjamin = '';
        if ($penjamin == 'UMU') {
            $where_penjamin = " AND rp.kd_pj IN ('UMU', '-')";
        } elseif ($penjamin == 'BPJ') {
            $where_penjamin = " AND rp.kd_pj = 'BPJ'";
        }

        $pdo = $this->db()->pdo();

        $sql = "SELECT
            b.kd_billing,
            b.no_rawat,
            rp.no_rkm_medis,
            pas.nm_pasien,
            pol.nm_poli,
            dok.nm_dokter,
            CASE
              WHEN LOWER(b.keterangan) LIKE '%non%tunai%' OR LOWER(b.keterangan) LIKE '%transfer%' OR LOWER(b.keterangan) LIKE '%edc%' OR LOWER(b.keterangan) LIKE '%debit%' OR LOWER(b.keterangan) LIKE '%qris%' THEN 'Non Tunai'
              WHEN LOWER(b.keterangan) LIKE '%tidak%di-claim%' OR LOWER(b.keterangan) LIKE '%coass%' THEN 'Tidak Di-claim'
              ELSE 'Tunai'
            END AS pembayaran,
            MIN(CONCAT(b.tgl_billing,' ',b.jam_billing)) AS tgl_kunjungan,
            MAX(CONCAT(b.tgl_billing,' ',b.jam_billing)) AS tgl_tagihan,
            b.jumlah_bayar AS tagihan,
            (
                (SELECT IFNULL(SUM(besar_biaya),0) FROM tambahan_biaya WHERE no_rawat=b.no_rawat AND (nama_biaya LIKE '%CSU%' OR nama_biaya LIKE '%CSSD%')) +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_pr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND (kd_jenis_prw LIKE 'SDD%' OR kd_jenis_prw LIKE 'SL%' OR kd_jenis_prw LIKE 'STD%' OR kd_jenis_prw LIKE 'STDU%' OR kd_jenis_prw LIKE 'STP%' OR kd_jenis_prw LIKE 'SB%')) +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_dr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND (kd_jenis_prw LIKE 'SDD%' OR kd_jenis_prw LIKE 'SL%' OR kd_jenis_prw LIKE 'STD%' OR kd_jenis_prw LIKE 'STDU%' OR kd_jenis_prw LIKE 'STP%' OR kd_jenis_prw LIKE 'SB%')) +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_drpr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND (kd_jenis_prw LIKE 'SDD%' OR kd_jenis_prw LIKE 'SL%' OR kd_jenis_prw LIKE 'STD%' OR kd_jenis_prw LIKE 'STDU%' OR kd_jenis_prw LIKE 'STP%' OR kd_jenis_prw LIKE 'SB%'))
            ) AS csu,
            (
                (SELECT IFNULL(SUM(besar_biaya),0) FROM tambahan_biaya WHERE no_rawat=b.no_rawat AND LOWER(nama_biaya) LIKE '%laundry%') +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_pr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'ULA%') +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_dr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'ULA%') +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_drpr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'ULA%')
            ) AS laundry,
            (SELECT IFNULL(SUM(biaya),0) FROM periksa_radiologi WHERE no_rawat=b.no_rawat AND status='Ralan') AS radiologi,
            (
                (SELECT IFNULL(SUM(total),0) FROM detail_pemberian_obat WHERE no_rawat=b.no_rawat AND status='Ralan') +
                (SELECT IFNULL(SUM(total),0) FROM resep_pulang WHERE no_rawat=b.no_rawat) +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_pr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'FART%') +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_dr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'FART%') +
                (SELECT IFNULL(SUM(biaya_rawat),0) FROM rawat_jl_drpr WHERE no_rawat=b.no_rawat AND stts_bayar != 'Suspen' AND kd_jenis_prw LIKE 'FART%')
            ) AS apotek,
            (SELECT IFNULL(SUM(pl.biaya),0) FROM periksa_lab pl WHERE pl.no_rawat=b.no_rawat AND pl.status='Ralan' AND pl.kd_jenis_prw LIKE 'LABK%') AS lab_klinik,
            (SELECT IFNULL(SUM(pl.biaya),0) FROM periksa_lab pl WHERE pl.no_rawat=b.no_rawat AND pl.status='Ralan' AND pl.kd_jenis_prw LIKE 'LABG%') AS lab_gigi
        FROM mlite_billing b
        LEFT JOIN reg_periksa rp ON rp.no_rawat = b.no_rawat
        LEFT JOIN pasien pas ON pas.no_rkm_medis = rp.no_rkm_medis
        LEFT JOIN poliklinik pol ON pol.kd_poli = rp.kd_poli
        LEFT JOIN dokter dok ON dok.kd_dokter = rp.kd_dokter
        WHERE b.kd_billing LIKE 'RJ%'
        AND CONCAT(b.tgl_billing,' ',b.jam_billing) BETWEEN ? AND ?
        $where_penjamin
        GROUP BY b.no_rawat, b.kd_billing, rp.no_rkm_medis, pas.nm_pasien, pol.nm_poli, dok.nm_dokter, b.keterangan
        ORDER BY tgl_tagihan ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$awal, $akhir]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $tot_tagihan = 0;
        $tot_csu = 0;
        $tot_laundry = 0;
        $tot_rad = 0;
        $tot_apt = 0;
        $tot_lab_klinik = 0;
        $tot_lab_gigi = 0;
        $tot_bersih = 0;

        foreach ($rows as &$row) {
            $bersih = floatval($row['tagihan']) - floatval($row['csu']) - floatval($row['laundry']) - floatval($row['radiologi']) - floatval($row['apotek']) - floatval($row['lab_klinik']) - floatval($row['lab_gigi']);
            $row['nilai_bersih'] = $bersih;

            $tot_tagihan += floatval($row['tagihan']);
            $tot_csu += floatval($row['csu']);
            $tot_laundry += floatval($row['laundry']);
            $tot_rad += floatval($row['radiologi']);
            $tot_apt += floatval($row['apotek']);
            $tot_lab_klinik += floatval($row['lab_klinik']);
            $tot_lab_gigi += floatval($row['lab_gigi']);
            $tot_bersih += $bersih;
        }
        unset($row);

        echo $this->draw('cetak_report.html', [
            'awal' => htmlspecialchars_array($awal),
            'akhir' => htmlspecialchars_array($akhir),
            'penjamin' => htmlspecialchars_array($penjamin),
            'rows' => $rows,
            'tot_tagihan' => $tot_tagihan,
            'tot_csu' => $tot_csu,
            'tot_laundry' => $tot_laundry,
            'tot_rad' => $tot_rad,
            'tot_apt' => $tot_apt,
            'tot_lab_klinik' => $tot_lab_klinik,
            'tot_lab_gigi' => $tot_lab_gigi,
            'tot_bersih' => $tot_bersih
        ]);
        exit();
    }

    public function anyReportExport()
    {
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="laporan_kasir.csv"');
        $pdo = $this->db()->pdo();
        $stmt = $pdo->prepare("SELECT b.id_user, COALESCE(p.nama, u.fullname) AS nama_kasir, b.kd_billing, b.jumlah_harus_bayar, CONCAT(b.tgl_billing,' ',b.jam_billing) waktu FROM mlite_billing b INNER JOIN ( SELECT no_rawat, MAX(CONCAT(tgl_billing,' ',jam_billing)) AS max_waktu FROM mlite_billing WHERE kd_billing LIKE 'RJ%' AND CONCAT(tgl_billing,' ',jam_billing) BETWEEN ? AND ? GROUP BY no_rawat ) latest ON latest.no_rawat=b.no_rawat AND CONCAT(b.tgl_billing,' ',b.jam_billing)=latest.max_waktu LEFT JOIN mlite_users u ON u.id=b.id_user LEFT JOIN pegawai p ON p.nik=u.username WHERE b.kd_billing LIKE 'RJ%' ORDER BY waktu ASC");
        $stmt->execute([$awal, $akhir]);
        echo "id_user,nama_kasir,kd_billing,jumlah_harus_bayar,waktu\n";
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            echo $row['id_user'].",".($row['nama_kasir'] ?? '').",".$row['kd_billing'].",".$row['jumlah_harus_bayar'].",".$row['waktu']."\n";
        }
        exit();
    }

    public function anyShiftReport()
    {
        $this->_addHeaderFiles();
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        $pdo = $this->db()->pdo();
        $stmt = $pdo->prepare("SELECT s.id_shift, s.user_id, COALESCE(p.nama, u.fullname) AS nama_kasir, s.waktu_buka, s.waktu_tutup, IFNULL(s.kas_awal,0) kas_awal, IFNULL(s.total_transaksi,0) total_transaksi, IFNULL(s.kas_akhir,0) kas_akhir, IFNULL(s.selisih,0) selisih, s.keterangan FROM mlite_kasir_shift s LEFT JOIN mlite_users u ON u.id=s.user_id LEFT JOIN pegawai p ON p.nik=u.username WHERE (s.waktu_buka BETWEEN ? AND ?) OR (s.waktu_tutup BETWEEN ? AND ?) OR (s.waktu_buka <= ? AND (s.waktu_tutup IS NULL OR s.waktu_tutup >= ?)) ORDER BY s.waktu_buka ASC, s.id_shift ASC");
        $stmt->execute([$awal, $akhir, $awal, $akhir, $awal, $akhir]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return $this->draw('shift.report.html', ['awal' => htmlspecialchars_array($awal), 'akhir' => htmlspecialchars_array($akhir), 'rows' => $rows, 'settings' => htmlspecialchars_array($this->settings('settings'))]);
    }

    public function anyShiftReportExport()
    {
        $awal = isset($_GET['awal']) ? $_GET['awal'] : date('Y-m-d').' 00:00:00';
        $akhir = isset($_GET['akhir']) ? $_GET['akhir'] : date('Y-m-d').' 23:59:59';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="rekap_shift_kasir.csv"');
        $pdo = $this->db()->pdo();
        $stmt = $pdo->prepare("SELECT s.id_shift, s.user_id, COALESCE(p.nama, u.fullname) AS nama_kasir, s.waktu_buka, s.waktu_tutup, IFNULL(s.kas_awal,0) kas_awal, IFNULL(s.total_transaksi,0) total_transaksi, IFNULL(s.kas_akhir,0) kas_akhir, IFNULL(s.selisih,0) selisih, s.keterangan FROM mlite_kasir_shift s LEFT JOIN mlite_users u ON u.id=s.user_id LEFT JOIN pegawai p ON p.nik=u.username WHERE (s.waktu_buka BETWEEN ? AND ?) OR (s.waktu_tutup BETWEEN ? AND ?) OR (s.waktu_buka <= ? AND (s.waktu_tutup IS NULL OR s.waktu_tutup >= ?)) ORDER BY s.waktu_buka ASC, s.id_shift ASC");
        $stmt->execute([$awal, $akhir, $awal, $akhir, $awal, $akhir]);
        echo "id_shift,user_id,nama_kasir,waktu_buka,waktu_tutup,kas_awal,total_transaksi,kas_akhir,selisih,keterangan\n";
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            echo ($row['id_shift'] ?? '').",".($row['user_id'] ?? '').",\"".str_replace('\"', '\"\"', (string)($row['nama_kasir'] ?? ''))."\",".($row['waktu_buka'] ?? '').",".($row['waktu_tutup'] ?? '').",".($row['kas_awal'] ?? 0).",".($row['total_transaksi'] ?? 0).",".($row['kas_akhir'] ?? 0).",".($row['selisih'] ?? 0).",\"".str_replace('\"', '\"\"', (string)($row['keterangan'] ?? ''))."\"\n";
        }
        exit();
    }

}
