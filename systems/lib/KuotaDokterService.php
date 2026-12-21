<?php

namespace Systems\Lib;

/**
 * Layanan Perhitungan, Penguncian & Audit Kuota Dokter Terpadu (Single Source of Truth).
 *
 * - Menggabungkan 6 sumber slot aktif dengan deduplikasi per No. RM.
 * - Menyediakan pessimistic distributed lock (MySQL GET_LOCK / RELEASE_LOCK)
 *   untuk mencegah race condition saat pendaftaran/surat kontrol paralel.
 * - Menyediakan penomoran antrean no_reg terpadu lintas reg_periksa,
 *   booking_registrasi, dan mlite_jkn_booking_baru.
 */
class KuotaDokterService
{
    /** @var bool */
    private static $logTableChecked = false;

    /** @var bool */
    private static $lastLockTimedOut = false;

    /**
     * Pastikan tabel audit log override cito/darurat tersedia (idempoten).
     * PENTING: Selalu panggil di LUAR transaksi database aktif agar DDL tidak memicu implicit commit!
     */
    public static function ensureLogTable(\PDO $pdo): void
    {
        if (self::$logTableChecked) {
            return;
        }
        self::$logTableChecked = true;
        try {
            $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `mlite_kuota_override_log` (
                    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `modul` TEXT NOT NULL DEFAULT '',
                    `aksi` TEXT NOT NULL DEFAULT '',
                    `tanggal_periksa` TEXT NOT NULL,
                    `kd_poli` TEXT NOT NULL DEFAULT '',
                    `kd_dokter` TEXT NOT NULL DEFAULT '',
                    `no_rawat` TEXT NOT NULL DEFAULT '',
                    `no_rkm_medis` TEXT NOT NULL DEFAULT '',
                    `kuota_jadwal` INTEGER NOT NULL DEFAULT 0,
                    `terpakai_sebelumnya` INTEGER NOT NULL DEFAULT 0,
                    `alasan` TEXT NOT NULL,
                    `username` TEXT NOT NULL DEFAULT '',
                    `created_at` TEXT NOT NULL
                )");
            } else {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `mlite_kuota_override_log` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `modul` varchar(50) NOT NULL DEFAULT '',
                    `aksi` varchar(50) NOT NULL DEFAULT '',
                    `tanggal_periksa` date NOT NULL,
                    `kd_poli` varchar(15) NOT NULL DEFAULT '',
                    `kd_dokter` varchar(25) NOT NULL DEFAULT '',
                    `no_rawat` varchar(25) NOT NULL DEFAULT '',
                    `no_rkm_medis` varchar(20) NOT NULL DEFAULT '',
                    `kuota_jadwal` int(11) NOT NULL DEFAULT 0,
                    `terpakai_sebelumnya` int(11) NOT NULL DEFAULT 0,
                    `alasan` text NOT NULL,
                    `username` varchar(100) NOT NULL DEFAULT '',
                    `created_at` datetime NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_tgl_dokter` (`tanggal_periksa`, `kd_dokter`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
        } catch (\Throwable $e) {
            // Abaikan jika gagal membuat tabel log agar tidak memblokir layanan utama
        }
    }

    /**
     * Periksa apakah role user berhak melakukan Override Kuota Cito/Darurat.
     */
    public static function canOverrideRole(?string $role): bool
    {
        $r = strtolower(trim((string)$role));
        return in_array($r, ['admin', 'medis'], true);
    }

    /**
     * Bangun nama lock deterministik untuk dokter/poli & tanggal tertentu.
     */
    public static function buildLockKey(\PDO $pdo, array $params): string
    {
        $tanggal = trim((string)($params['tanggal'] ?? date('Y-m-d')));
        $ctx = self::resolveMapping($pdo, $params);
        $perDokter = array_key_exists('per_dokter', $params)
            ? (bool)$params['per_dokter']
            : ($ctx['kd_dokter'] !== '');

        $scope = $perDokter
            ? ('D_' . ($ctx['kd_dokter'] ?: 'NONE') . '_P_' . ($ctx['kd_poli'] ?: 'ALL'))
            : ('P_' . ($ctx['kd_poli'] ?: 'NONE'));

        return 'mlite_kuota_' . substr(md5($tanggal . '|' . $scope), 0, 24);
    }

    /**
     * Ambil lock eksklusif pada MySQL sebelum memulai transaksi (SELECT GET_LOCK).
     * Mengembalikan nama key jika lock berhasil diambil, atau null jika timeout / driver non-MySQL.
     */
    public static function acquireLock(\PDO $pdo, string $lockKey, int $timeoutSec = 12): ?string
    {
        self::$lastLockTimedOut = false;
        try {
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return null;
            }
            $stmt = $pdo->prepare("SELECT GET_LOCK(?, ?)");
            $stmt->execute([$lockKey, $timeoutSec]);
            $res = $stmt->fetchColumn();
            if ((int)$res === 1) {
                return $lockKey;
            }
            if ($res !== false && $res !== null && (int)$res === 0) {
                self::$lastLockTimedOut = true;
            }
        } catch (\Throwable $e) {
            // Fallback lanjut tanpa lock jika driver tidak mendukung
        }
        return null;
    }

    /**
     * Apakah pemanggilan acquireLock() terakhir gagal karena lock timeout (antrean paralel sibuk)?
     */
    public static function wasLockTimedOut(): bool
    {
        return self::$lastLockTimedOut;
    }

    /**
     * Lepas lock eksklusif pada MySQL setelah commit/rollBack.
     */
    public static function releaseLock(\PDO $pdo, ?string $lockKey): void
    {
        if (empty($lockKey)) {
            return;
        }
        try {
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return;
            }
            $stmt = $pdo->prepare("SELECT RELEASE_LOCK(?)");
            $stmt->execute([$lockKey]);
        } catch (\Throwable $e) {
            // Abaikan error release
        }
    }

    /**
     * Catat penggunaan override darurat/cito saat kuota dokter penuh.
     * Jangan panggil ensureLogTable di dalam transaksi aktif; panggil ensureLogTable sebelum beginTransaction().
     */
    public static function logOverride(\PDO $pdo, array $data): void
    {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO `mlite_kuota_override_log`
                 (`modul`, `aksi`, `tanggal_periksa`, `kd_poli`, `kd_dokter`, `no_rawat`, `no_rkm_medis`, `kuota_jadwal`, `terpakai_sebelumnya`, `alasan`, `username`, `created_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                (string)($data['modul'] ?? ''),
                (string)($data['aksi'] ?? ''),
                (string)($data['tanggal_periksa'] ?? date('Y-m-d')),
                (string)($data['kd_poli'] ?? ''),
                (string)($data['kd_dokter'] ?? ''),
                (string)($data['no_rawat'] ?? ''),
                (string)($data['no_rkm_medis'] ?? ''),
                (int)($data['kuota_jadwal'] ?? 0),
                (int)($data['terpakai_sebelumnya'] ?? 0),
                trim((string)($data['alasan'] ?? '')),
                (string)($data['username'] ?? ''),
                date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Jika tabel belum ada dan kita tidak sedang di dalam transaksi aktif, buat lalu coba lagi
            if (!$pdo->inTransaction()) {
                self::$logTableChecked = false;
                self::ensureLogTable($pdo);
                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO `mlite_kuota_override_log`
                         (`modul`, `aksi`, `tanggal_periksa`, `kd_poli`, `kd_dokter`, `no_rawat`, `no_rkm_medis`, `kuota_jadwal`, `terpakai_sebelumnya`, `alasan`, `username`, `created_at`)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->execute([
                        (string)($data['modul'] ?? ''),
                        (string)($data['aksi'] ?? ''),
                        (string)($data['tanggal_periksa'] ?? date('Y-m-d')),
                        (string)($data['kd_poli'] ?? ''),
                        (string)($data['kd_dokter'] ?? ''),
                        (string)($data['no_rawat'] ?? ''),
                        (string)($data['no_rkm_medis'] ?? ''),
                        (int)($data['kuota_jadwal'] ?? 0),
                        (int)($data['terpakai_sebelumnya'] ?? 0),
                        trim((string)($data['alasan'] ?? '')),
                        (string)($data['username'] ?? ''),
                        date('Y-m-d H:i:s'),
                    ]);
                } catch (\Throwable $e2) {
                }
            }
        }
    }

    /**
     * Konversi tanggal (YYYY-MM-DD) ke nama hari kerja pada tabel `jadwal`.
     */
    public static function hariIndonesia(string $tanggal): string
    {
        $ts = strtotime($tanggal);
        if ($ts === false) {
            return '';
        }
        $map = [
            'Sun' => 'AKHAD',
            'Mon' => 'SENIN',
            'Tue' => 'SELASA',
            'Wed' => 'RABU',
            'Thu' => 'KAMIS',
            'Fri' => 'JUMAT',
            'Sat' => 'SABTU',
        ];
        return $map[date('D', $ts)] ?? '';
    }

    /**
     * Ambil pengaturan boolean `dokter_ralan_per_dokter` dari `mlite_settings`.
     */
    public static function getPerDokterSetting(\PDO $pdo, bool $default = true): bool
    {
        try {
            $stmt = $pdo->prepare("SELECT `value` FROM `mlite_settings` WHERE `module` = 'settings' AND `field` = 'dokter_ralan_per_dokter' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val === false || $val === null || $val === '') {
                return $default;
            }
            return $val === 'true';
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * Cari No. RM dari Nomor SEP pada `bridging_sep` atau `bridging_sep_internal`.
     */
    public static function resolveNoRmFromSep(\PDO $pdo, string $noSep): ?string
    {
        $noSep = trim($noSep);
        if ($noSep === '') {
            return null;
        }
        foreach (['bridging_sep', 'bridging_sep_internal'] as $tbl) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT s.nomr, s.no_rawat, s.no_kartu, r.no_rkm_medis AS reg_rm, p.no_rkm_medis AS pst_rm
                     FROM `{$tbl}` s
                     LEFT JOIN `reg_periksa` r ON r.no_rawat = s.no_rawat
                     LEFT JOIN `pasien` p ON p.no_peserta = s.no_kartu AND s.no_kartu != '' AND s.no_kartu != '-'
                     WHERE s.no_sep = ?
                     LIMIT 1"
                );
                $stmt->execute([$noSep]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($row) {
                    foreach ([$row['nomr'] ?? '', $row['reg_rm'] ?? '', $row['pst_rm'] ?? ''] as $cand) {
                        $cand = trim((string)$cand);
                        if ($cand !== '' && $cand !== '-') {
                            return $cand;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        return null;
    }

    /**
     * Petakan kode dokter/poli RS dan BPJS secara dua arah.
     */
    public static function resolveMapping(\PDO $pdo, array $params): array
    {
        $kdDokterRs   = trim((string)($params['kd_dokter'] ?? ''));
        $kdPoliRs     = trim((string)($params['kd_poli'] ?? ''));
        $kdDokterBpjs = trim((string)($params['kd_dokter_bpjs'] ?? ''));
        $kdPoliBpjs   = trim((string)($params['kd_poli_bpjs'] ?? ''));

        $dokterBpjsList = $kdDokterBpjs !== '' ? [$kdDokterBpjs] : [];
        $poliBpjsList   = $kdPoliBpjs !== '' ? [$kdPoliBpjs] : [];
        $nmDokter = '';
        $nmPoli   = '';

        if ($kdDokterRs === '' && $kdDokterBpjs !== '') {
            $stmt = $pdo->prepare("SELECT kd_dokter, nm_dokter_bpjs FROM maping_dokter_dpjpvclaim WHERE kd_dokter_bpjs = ? LIMIT 1");
            $stmt->execute([$kdDokterBpjs]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                $kdDokterRs = trim((string)($row['kd_dokter'] ?? ''));
                $nmDokter = trim((string)($row['nm_dokter_bpjs'] ?? ''));
            }
        }
        if ($kdDokterRs !== '') {
            $stmt = $pdo->prepare("SELECT kd_dokter_bpjs, nm_dokter_bpjs FROM maping_dokter_dpjpvclaim WHERE kd_dokter = ?");
            $stmt->execute([$kdDokterRs]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $bpjs = trim((string)($r['kd_dokter_bpjs'] ?? ''));
                if ($bpjs !== '' && !in_array($bpjs, $dokterBpjsList, true)) {
                    $dokterBpjsList[] = $bpjs;
                }
                if ($nmDokter === '' && !empty($r['nm_dokter_bpjs'])) {
                    $nmDokter = trim((string)$r['nm_dokter_bpjs']);
                }
            }
            $stmtD = $pdo->prepare("SELECT nm_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
            $stmtD->execute([$kdDokterRs]);
            $dName = $stmtD->fetchColumn();
            if ($dName !== false && trim((string)$dName) !== '') {
                $nmDokter = trim((string)$dName);
            }
        }

        if ($kdPoliRs === '' && $kdPoliBpjs !== '') {
            $stmt = $pdo->prepare("SELECT kd_poli_rs, nm_poli_bpjs FROM maping_poli_bpjs WHERE kd_poli_bpjs = ? LIMIT 1");
            $stmt->execute([$kdPoliBpjs]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                $kdPoliRs = trim((string)($row['kd_poli_rs'] ?? ''));
                $nmPoli = trim((string)($row['nm_poli_bpjs'] ?? ''));
            }
        }
        if ($kdPoliRs !== '') {
            $stmt = $pdo->prepare("SELECT kd_poli_bpjs, nm_poli_bpjs FROM maping_poli_bpjs WHERE kd_poli_rs = ?");
            $stmt->execute([$kdPoliRs]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $bpjs = trim((string)($r['kd_poli_bpjs'] ?? ''));
                if ($bpjs !== '' && !in_array($bpjs, $poliBpjsList, true)) {
                    $poliBpjsList[] = $bpjs;
                }
                if ($nmPoli === '' && !empty($r['nm_poli_bpjs'])) {
                    $nmPoli = trim((string)$r['nm_poli_bpjs']);
                }
            }
            $stmtP = $pdo->prepare("SELECT nm_poli FROM poliklinik WHERE kd_poli = ? LIMIT 1");
            $stmtP->execute([$kdPoliRs]);
            $pName = $stmtP->fetchColumn();
            if ($pName !== false && trim((string)$pName) !== '') {
                $nmPoli = trim((string)$pName);
            }
        }

        return [
            'kd_dokter'        => $kdDokterRs,
            'kd_poli'          => $kdPoliRs,
            'dokter_bpjs_list' => $dokterBpjsList,
            'poli_bpjs_list'   => $poliBpjsList,
            'nm_dokter'        => $nmDokter !== '' ? $nmDokter : ($kdDokterRs !== '' ? $kdDokterRs : $kdDokterBpjs),
            'nm_poli'          => $nmPoli !== '' ? $nmPoli : ($kdPoliRs !== '' ? $kdPoliRs : $kdPoliBpjs),
        ];
    }

    /**
     * Cek apakah penjamin (`kd_pj`) termasuk kategori BPJS / JKN.
     * Pasien Umum & asuransi non-BPJS mengembalikan false agar tidak terikat kuota/jadwal HFIS BPJS.
     */
    public static function isPasienBpjs(\PDO $pdo, string $kdPj): bool
    {
        $kdPj = trim($kdPj);
        if ($kdPj === '') {
            return false;
        }

        $kdPjBpjs = 'BPJ';
        try {
            $stSet = $pdo->prepare("SELECT `value` FROM `mlite_settings` WHERE `module` = 'jkn_mobile' AND `field` = 'kd_pj_bpjs' LIMIT 1");
            $stSet->execute();
            $val = trim((string)($stSet->fetchColumn() ?: ''));
            if ($val !== '') {
                $kdPjBpjs = $val;
            }
        } catch (\Throwable $e) {
        }

        if (strcasecmp($kdPj, $kdPjBpjs) === 0 || strcasecmp($kdPj, 'BPJ') === 0) {
            return true;
        }

        try {
            $stPenjab = $pdo->prepare("SELECT `png_jawab` FROM `penjab` WHERE `kd_pj` = ? LIMIT 1");
            $stPenjab->execute([$kdPj]);
            $pngJawab = (string)($stPenjab->fetchColumn() ?: '');
            if ($pngJawab !== '' && (stripos($pngJawab, 'BPJS') !== false || stripos($pngJawab, 'JKN') !== false)) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    /**
     * Cek apakah poliklinik termasuk Poli Integrasi (tidak terikat jadwal/kuota HFIS BPJS).
     */
    public static function isPoliIntegrasi(\PDO $pdo, string $kdPoli, string $nmPoli = ''): bool
    {
        $nm = trim($nmPoli);
        if ($nm === '' && $kdPoli !== '') {
            try {
                $st = $pdo->prepare("SELECT `nm_poli` FROM `poliklinik` WHERE `kd_poli` = ? LIMIT 1");
                $st->execute([$kdPoli]);
                $nm = trim((string)($st->fetchColumn() ?: ''));
            } catch (\Throwable $e) {
            }
        }

        return ($nm !== '' && stripos($nm, 'integrasi') !== false);
    }

    /**
     * Ambil status jadwal & kuota dokter/poli pada tanggal tertentu.
     * Membedakan antara unit non-jadwal (mis. IGD / Poli Integrasi / unit tanpa entri jadwal) vs
     * dokter/poli yang memakai jadwal HFIS tetapi tidak praktek hari itu atau kuota = 0.
     *
     * @return array{status:string, kuota:?int} status: 'ok'|'closed'|'no_schedule'|'unconfigured'
     */
    public static function getJadwalStatus(\PDO $pdo, string $kdDokter, string $kdPoli, string $tanggal, bool $perDokter = true): array
    {
        $hari = self::hariIndonesia($tanggal);
        if ($hari === '') {
            return ['status' => 'unconfigured', 'kuota' => null];
        }

        // Unit IGD (24 jam) & Poli Integrasi tidak terikat jadwal praktik HFIS BPJS
        if ($kdPoli !== '') {
            try {
                $stIgd = $pdo->prepare("SELECT `value` FROM `mlite_settings` WHERE `module` = 'settings' AND `field` = 'igd' LIMIT 1");
                $stIgd->execute();
                $igdCode = trim((string)($stIgd->fetchColumn() ?: ''));
                if ($igdCode !== '' && strcasecmp($kdPoli, $igdCode) === 0) {
                    return ['status' => 'unconfigured', 'kuota' => null];
                }
            } catch (\Throwable $e) {
            }
            if (self::isPoliIntegrasi($pdo, $kdPoli)) {
                return ['status' => 'unconfigured', 'kuota' => null];
            }
        }

        $row = null;
        if ($perDokter) {
            if ($kdDokter === '') {
                return ['status' => 'unconfigured', 'kuota' => null];
            }
            if ($kdPoli !== '') {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(kuota), 0) AS total_kuota, COUNT(*) AS jml
                     FROM jadwal
                     WHERE kd_dokter = ? AND kd_poli = ? AND hari_kerja = ?"
                );
                $stmt->execute([$kdDokter, $kdPoli, $hari]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            } else {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(kuota), 0) AS total_kuota, COUNT(*) AS jml
                     FROM jadwal
                     WHERE kd_dokter = ? AND hari_kerja = ?"
                );
                $stmt->execute([$kdDokter, $hari]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            }
        } else {
            if ($kdPoli === '') {
                return ['status' => 'unconfigured', 'kuota' => null];
            }
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(kuota), 0) AS total_kuota, COUNT(*) AS jml
                 FROM jadwal
                 WHERE kd_poli = ? AND hari_kerja = ?"
            );
            $stmt->execute([$kdPoli, $hari]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        }

        $jml = (int)($row['jml'] ?? 0);
        $totalKuota = (int)($row['total_kuota'] ?? 0);

        if ($jml > 0 && $totalKuota > 0) {
            return ['status' => 'ok', 'kuota' => $totalKuota];
        }
        if ($jml > 0 && $totalKuota <= 0) {
            return ['status' => 'closed', 'kuota' => 0];
        }

        // jml === 0: tidak ada jadwal di hari tersebut.
        // Cek apakah dokter atau poli ini memang menggunakan tabel jadwal di hari lain (jadwal HFIS).
        $hasAnySchedule = false;
        try {
            if ($perDokter && $kdPoli !== '') {
                $stAny = $pdo->prepare("SELECT 1 FROM jadwal WHERE (kd_dokter = ? OR kd_poli = ?) LIMIT 1");
                $stAny->execute([$kdDokter, $kdPoli]);
                $hasAnySchedule = (bool)$stAny->fetchColumn();
            } elseif ($perDokter) {
                $stAny = $pdo->prepare("SELECT 1 FROM jadwal WHERE kd_dokter = ? LIMIT 1");
                $stAny->execute([$kdDokter]);
                $hasAnySchedule = (bool)$stAny->fetchColumn();
            } else {
                $stAny = $pdo->prepare("SELECT 1 FROM jadwal WHERE kd_poli = ? LIMIT 1");
                $stAny->execute([$kdPoli]);
                $hasAnySchedule = (bool)$stAny->fetchColumn();
            }
        } catch (\Throwable $e) {
        }

        if ($hasAnySchedule) {
            return ['status' => 'no_schedule', 'kuota' => 0];
        }

        return ['status' => 'unconfigured', 'kuota' => null];
    }

    /**
     * Ambil kuota jadwal dokter/poli untuk tanggal tertentu.
     * Jika $kdPoli diberikan, hanya cek jadwal tepat di poli tersebut (tidak fallback ke poli lain).
     */
    public static function getKuotaJadwal(\PDO $pdo, string $kdDokter, string $kdPoli, string $tanggal, bool $perDokter = true): ?int
    {
        $st = self::getJadwalStatus($pdo, $kdDokter, $kdPoli, $tanggal, $perDokter);
        return ($st['status'] === 'ok') ? $st['kuota'] : null;
    }

    /**
     * Hitung seluruh slot pasien unik yang sudah tercatat pada dokter/poli & tanggal tertentu.
     */
    public static function collectTerpakai(\PDO $pdo, array $ctx, string $tanggal, bool $perDokter = true, string $excludeNoSurat = '', string $excludeNoRawat = ''): array
    {
        $kdDokter       = $ctx['kd_dokter'];
        $kdPoli         = $ctx['kd_poli'];
        $dokterBpjsList = $ctx['dokter_bpjs_list'];
        $poliBpjsList   = $ctx['poli_bpjs_list'];

        $total      = 0;
        $trackedRms = [];
        $trackedNorms = [];
        $trackedKbs = [];
        $slots      = [];

        $normRmKey = static function (string $val): string {
            $trim = trim($val);
            if ($trim === '' || $trim === '-') {
                return '';
            }
            $unpadded = ltrim($trim, '0');
            return $unpadded !== '' ? $unpadded : $trim;
        };

        $registerAliasRms = static function (array $aliases, string $sumber) use (&$trackedRms, &$trackedNorms, $normRmKey): void {
            foreach ($aliases as $al) {
                $al = trim((string)$al);
                if ($al === '' || $al === '-') {
                    continue;
                }
                if (!isset($trackedRms[$al])) {
                    $trackedRms[$al] = $sumber;
                }
                $nk = $normRmKey($al);
                if ($nk !== '') {
                    $trackedNorms[$nk] = $sumber;
                }
            }
        };

        $addSlot = function (?string $rm, ?string $kb = null, string $sumber = '', string $ref = '', array $extraRms = []) use (&$total, &$trackedRms, &$trackedKbs, &$slots, $registerAliasRms) {
            $rm = trim((string)$rm);
            $kb = trim((string)$kb);
            $allRms = array_values(array_filter(array_merge([$rm], $extraRms), static fn($v) => trim((string)$v) !== '' && trim((string)$v) !== '-'));
            if (!empty($allRms)) {
                $already = false;
                foreach ($allRms as $cand) {
                    if (isset($trackedRms[trim((string)$cand)])) {
                        $already = true;
                        break;
                    }
                }
                if ($already) {
                    $registerAliasRms($allRms, $sumber);
                    if ($kb !== '') {
                        $trackedKbs[$kb] = true;
                    }
                    return;
                }
                $primaryRm = trim((string)$allRms[0]);
                $registerAliasRms($allRms, $sumber);
                if ($kb !== '') {
                    $trackedKbs[$kb] = true;
                }
                $slots[] = ['no_rkm_medis' => $primaryRm, 'sumber' => $sumber, 'ref' => $ref ?: $kb];
                $total++;
                return;
            }
            if ($kb !== '') {
                if (isset($trackedKbs[$kb])) {
                    return;
                }
                $trackedKbs[$kb] = true;
            }
            $slots[] = ['no_rkm_medis' => '-', 'sumber' => $sumber, 'ref' => $ref ?: $kb];
            $total++;
        };

        $poliCandidates = array_values(array_unique(array_filter(array_merge([$kdPoli], $poliBpjsList))));
        $dokterCandidates = array_values(array_unique(array_filter(array_merge([$kdDokter], $dokterBpjsList))));

        // 1. booking_registrasi (status aktif: bukan Batal / Dokter Berhalangan)
        if (!empty($poliCandidates) || ($perDokter && !empty($dokterCandidates))) {
            $sql = "SELECT no_rkm_medis, no_reg FROM booking_registrasi WHERE tanggal_periksa = ? AND status NOT IN ('Batal', 'Dokter Berhalangan')";
            $bind = [$tanggal];
            if (!empty($poliCandidates)) {
                $phP = implode(',', array_fill(0, count($poliCandidates), '?'));
                $sql .= " AND kd_poli IN ($phP)";
                $bind = array_merge($bind, $poliCandidates);
            }
            if ($perDokter && !empty($dokterCandidates)) {
                $phD = implode(',', array_fill(0, count($dokterCandidates), '?'));
                $sql .= " AND kd_dokter IN ($phD)";
                $bind = array_merge($bind, $dokterCandidates);
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($bind);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $addSlot($row['no_rkm_medis'] ?? '', null, 'booking_registrasi', (string)($row['no_reg'] ?? ''));
            }
        }

        // 2. reg_periksa (pasien hari H / sudah terdaftar, bukan Batal)
        if ($kdPoli !== '' || ($perDokter && $kdDokter !== '')) {
            $sql = "SELECT no_rkm_medis, no_rawat, no_reg FROM reg_periksa WHERE tgl_registrasi = ? AND stts != 'Batal'";
            $bind = [$tanggal];
            if ($kdPoli !== '') {
                $sql .= " AND kd_poli = ?";
                $bind[] = $kdPoli;
            }
            if ($perDokter && $kdDokter !== '') {
                $sql .= " AND kd_dokter = ?";
                $bind[] = $kdDokter;
            }
            if ($excludeNoRawat !== '') {
                $sql .= " AND no_rawat != ?";
                $bind[] = $excludeNoRawat;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($bind);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $addSlot($row['no_rkm_medis'] ?? '', null, 'reg_periksa', (string)($row['no_rawat'] ?? ''));
            }
        }

        // Catatan: bridging_surat_kontrol_bpjs & skdp_bpjs (Surat Kontrol Mandiri yang belum daftar antrean)
        // TIDAK lagi mengunci kuota dokter. Pasien Surat Kontrol mode "Otomatis" sudah tercatat
        // di booking_registrasi (#1) & mlite_antrian_referensi (#6) sehingga tetap terhitung.

        // 5. mlite_jkn_booking_baru (staging pasien baru JKN Mobile, sekaligus tautkan No. RM resmi tanpa JOIN lintas collation ke pasien)
        $resolvePasienRmByNokaOrNik = static function (string $noka, string $nik) use ($pdo): string {
            $noka = trim($noka);
            $nik = trim($nik);
            if ($noka !== '' && $noka !== '0' && $noka !== '-' && !preg_match('/^0+$/', $noka)) {
                try {
                    $stP = $pdo->prepare("SELECT no_rkm_medis FROM pasien WHERE no_peserta = ? LIMIT 1");
                    $stP->execute([$noka]);
                    $found = trim((string)($stP->fetchColumn() ?: ''));
                    if ($found !== '') {
                        return $found;
                    }
                } catch (\Throwable $e) {
                }
            }
            if ($nik !== '' && $nik !== '-' && strlen($nik) >= 8 && !preg_match('/^0+$/', $nik)) {
                try {
                    $stP = $pdo->prepare("SELECT no_rkm_medis FROM pasien WHERE no_ktp = ? LIMIT 1");
                    $stP->execute([$nik]);
                    $found = trim((string)($stP->fetchColumn() ?: ''));
                    if ($found !== '') {
                        return $found;
                    }
                } catch (\Throwable $e) {
                }
            }
            return '';
        };

        if (!empty($poliCandidates) || ($perDokter && !empty($dokterCandidates))) {
            $whereStg = "b.tanggal_periksa = ? AND b.status = 'Belum'";
            $bindStg = [$tanggal];
            if (!empty($poliCandidates)) {
                $phP = implode(',', array_fill(0, count($poliCandidates), '?'));
                $whereStg .= " AND b.kd_poli IN ($phP)";
                $bindStg = array_merge($bindStg, $poliCandidates);
            }
            if ($perDokter && !empty($dokterCandidates)) {
                $phD = implode(',', array_fill(0, count($dokterCandidates), '?'));
                $whereStg .= " AND b.kd_dokter IN ($phD)";
                $bindStg = array_merge($bindStg, $dokterCandidates);
            }
            $stgRows = [];
            try {
                $sql = "SELECT b.kodebooking, b.temp_norm, jp.no_rkm_medis_resmi, jp.no_peserta, jp.no_ktp
                        FROM mlite_jkn_booking_baru b
                        LEFT JOIN mlite_jkn_pasien_baru jp ON jp.temp_norm = b.temp_norm
                        WHERE " . $whereStg;
                $stmt = $pdo->prepare($sql);
                $stmt->execute($bindStg);
                $stgRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                try {
                    $stmt = $pdo->prepare("SELECT b.kodebooking, b.temp_norm FROM mlite_jkn_booking_baru b WHERE " . $whereStg);
                    $stmt->execute($bindStg);
                    $stgRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                } catch (\Throwable $e2) {
                }
            }
            foreach ($stgRows as $row) {
                $officialRm = trim((string)($row['no_rkm_medis_resmi'] ?? ''));
                $pasienRm = trim((string)($row['pasien_rm'] ?? ''));
                if ($pasienRm === '') {
                    $pasienRm = $resolvePasienRmByNokaOrNik(
                        (string)($row['no_peserta'] ?? ''),
                        (string)($row['no_ktp'] ?? '')
                    );
                }
                $extras = array_filter([
                    $officialRm,
                    $pasienRm,
                ], static fn($v) => $v !== '' && $v !== '-');
                $addSlot($row['temp_norm'] ?? '', $row['kodebooking'] ?? '', 'jkn_booking_baru', (string)($row['kodebooking'] ?? ''), $extras);
            }
        }

        // 6. mlite_antrian_referensi (antrean Mobile JKN / bridging lain yang belum terhitung)
        try {
            $batalList = [];
            try {
                $stmtB = $pdo->query("SELECT kodebooking FROM mlite_antrian_referensi_batal");
                if ($stmtB) {
                    $batalList = array_flip($stmtB->fetchAll(\PDO::FETCH_COLUMN));
                }
            } catch (\Throwable $e) {
            }

            $allBpjsPoliCodes = [];
            try {
                $stmtAllP = $pdo->query("SELECT DISTINCT kd_poli_bpjs FROM maping_poli_bpjs WHERE kd_poli_bpjs != ''");
                if ($stmtAllP) {
                    foreach ($stmtAllP->fetchAll(\PDO::FETCH_COLUMN) as $bpCode) {
                        $bpCode = trim((string)$bpCode);
                        if ($bpCode !== '') {
                            $allBpjsPoliCodes[$bpCode] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }

            $otherDoctorRms = [];
            $otherDoctorKbs = [];
            if ($perDokter && ($kdDokter !== '' || $kdPoli !== '')) {
                $stmtOB = $pdo->prepare(
                    "SELECT no_rkm_medis FROM booking_registrasi
                     WHERE tanggal_periksa = ? AND (kd_dokter != ? OR (? != '' AND kd_poli != ?)) AND status NOT IN ('Batal', 'Dokter Berhalangan')"
                );
                $stmtOB->execute([$tanggal, $kdDokter, $kdPoli, $kdPoli]);
                foreach ($stmtOB->fetchAll(\PDO::FETCH_COLUMN) as $orm) {
                    $orm = trim((string)$orm);
                    if ($orm !== '' && $orm !== '-') {
                        $otherDoctorRms[$orm] = true;
                        $otherDoctorRms[$normRmKey($orm)] = true;
                    }
                }
                try {
                    $stmtOS = $pdo->prepare(
                        "SELECT kodebooking, temp_norm FROM mlite_jkn_booking_baru
                         WHERE tanggal_periksa = ? AND (kd_dokter != ? OR (? != '' AND kd_poli != ?)) AND status != 'Batal'"
                    );
                    $stmtOS->execute([$tanggal, $kdDokter, $kdPoli, $kdPoli]);
                    foreach ($stmtOS->fetchAll(\PDO::FETCH_ASSOC) as $os) {
                        $okb = trim((string)($os['kodebooking'] ?? ''));
                        $otmp = trim((string)($os['temp_norm'] ?? ''));
                        if ($okb !== '') {
                            $otherDoctorKbs[$okb] = true;
                        }
                        if ($otmp !== '') {
                            $otherDoctorRms[$otmp] = true;
                            $otherDoctorRms[$normRmKey($otmp)] = true;
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            $refRows = [];
            try {
                $stmtRef = $pdo->prepare(
                    "SELECT r.kodebooking, r.no_rkm_medis, r.nomor_kartu
                     FROM mlite_antrian_referensi r
                     WHERE r.tanggal_periksa = ? AND (r.status_kirim IS NULL OR r.status_kirim != 'Batal')"
                );
                $stmtRef->execute([$tanggal]);
                $refRows = $stmtRef->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
            }

            foreach ($refRows as $row) {
                $kb = trim((string)($row['kodebooking'] ?? ''));
                $rm = trim((string)($row['no_rkm_medis'] ?? ''));
                $nokaRef = trim((string)($row['nomor_kartu'] ?? ''));
                $pasienRm = trim((string)($row['pasien_rm'] ?? ''));
                $officialRm = trim((string)($row['official_rm'] ?? ''));
                if ($pasienRm === '' && $nokaRef !== '' && $nokaRef !== '0' && $nokaRef !== '-') {
                    $pasienRm = $resolvePasienRmByNokaOrNik($nokaRef, '');
                }
                if ($officialRm === '' && $rm !== '' && stripos($rm, 'TMP') === 0) {
                    try {
                        $stJp = $pdo->prepare("SELECT no_rkm_medis_resmi, no_peserta, no_ktp FROM mlite_jkn_pasien_baru WHERE temp_norm = ? LIMIT 1");
                        $stJp->execute([$rm]);
                        $jpRow = $stJp->fetch(\PDO::FETCH_ASSOC);
                        if ($jpRow) {
                            $officialRm = trim((string)($jpRow['no_rkm_medis_resmi'] ?? ''));
                            if ($pasienRm === '') {
                                $pasienRm = $resolvePasienRmByNokaOrNik((string)($jpRow['no_peserta'] ?? ''), (string)($jpRow['no_ktp'] ?? ''));
                            }
                        }
                    } catch (\Throwable $eJp) {
                    }
                }
                if ($rm === '' || $rm === '-') {
                    $rm = $pasienRm !== '' ? $pasienRm : $officialRm;
                }
                if ($kb !== '' && (isset($batalList[$kb]) || isset($trackedKbs[$kb]) || isset($otherDoctorKbs[$kb]))) {
                    continue;
                }
                $cands = array_values(array_filter([$rm, $pasienRm, $officialRm], static fn($v) => $v !== '' && $v !== '-'));
                $skipRm = false;
                foreach ($cands as $cRm) {
                    if (isset($trackedRms[$cRm]) || isset($otherDoctorRms[$cRm]) || isset($otherDoctorRms[$normRmKey($cRm)])) {
                        $skipRm = true;
                        break;
                    }
                }
                if ($skipRm) {
                    continue;
                }
                if (!empty($poliBpjsList)) {
                    $matchPoli = false;
                    foreach ($poliBpjsList as $pBpjs) {
                        if ($pBpjs !== '' && strpos($kb, $pBpjs) !== false) {
                            $matchPoli = true;
                            break;
                        }
                    }
                    if (!$matchPoli) {
                        // Kodebooking numerik (mis. 17952570331 dari Mobile JKN langsung) tidak memuat kode poli.
                        // Hanya lewati jika kodebooking secara eksplisit memuat kode poli BPJS milik poli lain.
                        $belongsToOtherPoli = false;
                        foreach ($allBpjsPoliCodes as $otherBp => $_unused) {
                            if (!in_array($otherBp, $poliBpjsList, true) && strpos($kb, $otherBp) !== false) {
                                $belongsToOtherPoli = true;
                                break;
                            }
                        }
                        if ($belongsToOtherPoli || ($kb !== '' && !ctype_digit($kb))) {
                            continue;
                        }
                    }
                }
                $extraAliases = array_values(array_filter([$pasienRm, $officialRm], static fn($v) => $v !== '' && $v !== '-' && $v !== $rm));
                $addSlot($rm, $kb, 'antrian_referensi', $kb, $extraAliases);
            }
        } catch (\Throwable $e) {
        }

        return [
            'total'         => $total,
            'tracked_rms'   => $trackedRms,
            'tracked_norms' => $trackedNorms,
            'tracked_kbs'   => $trackedKbs,
            'slots'         => $slots,
        ];
    }

    /**
     * Hitung nomor urut `no_reg` berikutnya (3+ digit) secara terpadu lintas reg_periksa,
     * booking_registrasi, dan mlite_jkn_booking_baru agar loket & Mobile JKN tidak bentrok.
     */
    public static function nextNoRegTerpadu(\PDO $pdo, string $kdDokter, string $kdPoli, string $tanggal, bool $perDokter = true): string
    {
        $maxNum = 0;
        $queries = [
            "SELECT no_reg FROM reg_periksa WHERE tgl_registrasi = ? AND stts != 'Batal'",
            "SELECT no_reg FROM booking_registrasi WHERE tanggal_periksa = ? AND status NOT IN ('Batal', 'Dokter Berhalangan')",
        ];
        foreach ($queries as $baseSql) {
            $bind = [$tanggal];
            $sql = $baseSql;
            if ($kdPoli !== '') {
                $sql .= " AND kd_poli = ?";
                $bind[] = $kdPoli;
            }
            if ($perDokter && $kdDokter !== '') {
                $sql .= " AND kd_dokter = ?";
                $bind[] = $kdDokter;
            }
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($bind);
                foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                    $n = (int)preg_replace('/\D/', '', (string)$nr);
                    if ($n > $maxNum) {
                        $maxNum = $n;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        try {
            $sql3 = "SELECT no_reg FROM mlite_jkn_booking_baru WHERE tanggal_periksa = ? AND status = 'Belum'";
            $bind3 = [$tanggal];
            if ($kdPoli !== '') {
                $sql3 .= " AND kd_poli = ?";
                $bind3[] = $kdPoli;
            }
            if ($perDokter && $kdDokter !== '') {
                $sql3 .= " AND kd_dokter = ?";
                $bind3[] = $kdDokter;
            }
            $stmt3 = $pdo->prepare($sql3);
            $stmt3->execute($bind3);
            foreach ($stmt3->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                $n = (int)preg_replace('/\D/', '', (string)$nr);
                if ($n > $maxNum) {
                    $maxNum = $n;
                }
            }
        } catch (\Throwable $e) {
        }

        if (!empty(self::$bpjsAntreanCache[$tanggal])) {
            $ctxNr = self::resolveMapping($pdo, ['kd_dokter' => $kdDokter, 'kd_poli' => $kdPoli]);
            $poliBpjsNr = $ctxNr['poli_bpjs_list'] ?? [];
            $dokBpjsSet = [];
            foreach (($ctxNr['dokter_bpjs_list'] ?? []) as $dBp) {
                $dBp = trim((string)$dBp);
                if ($dBp !== '') {
                    $dokBpjsSet[$dBp] = true;
                    $dokBpjsSet[ltrim($dBp, '0') ?: $dBp] = true;
                }
            }
            foreach (self::$bpjsAntreanCache[$tanggal] as $ba) {
                $stText = strtolower(trim((string)($ba['status'] ?? '')));
                if ($stText !== '' && (strpos($stText, 'batal') !== false || strpos($stText, 'cancel') !== false)) {
                    continue;
                }
                $baPoli = trim((string)($ba['kodepoli'] ?? ''));
                if (!empty($poliBpjsNr) && $baPoli !== '' && !in_array($baPoli, $poliBpjsNr, true)) {
                    continue;
                }
                $baDok = trim((string)($ba['kodedokter'] ?? ''));
                $baDokNorm = ltrim($baDok, '0') ?: $baDok;
                if ($perDokter && !empty($dokBpjsSet) && $baDok !== '' && !isset($dokBpjsSet[$baDok]) && !isset($dokBpjsSet[$baDokNorm])) {
                    continue;
                }
                $rawNr = trim((string)($ba['angkaantrean'] ?? ($ba['noantrean'] ?? '')));
                $n = (int)preg_replace('/\D/', '', $rawNr);
                if ($n > $maxNum && $n < 1000) {
                    $maxNum = $n;
                }
            }
        }

        return sprintf('%03d', $maxNum + 1);
    }

    /**
     * Tentukan `no_reg` saat perubahan dokter/poli pada kunjungan yang sudah terdaftar.
     * Jika poli berubah, mode antrean per-dokter aktif dan dokter berubah, atau `no_reg` saat ini
     * bentrok dengan pasien lain pada target tujuan, hitung nomor baru via `nextNoRegTerpadu()`.
     */
    public static function resolveNoRegOnUpdate(
        \PDO $pdo,
        string $oldDokter,
        string $oldPoli,
        string $newDokter,
        string $newPoli,
        string $tanggal,
        string $currentNoReg,
        bool $perDokter = true,
        string $excludeNoRawat = '',
        string $excludeNoRm = ''
    ): string {
        $currNum = (int)preg_replace('/\D/', '', $currentNoReg);
        if (
            $currNum <= 0
            || ($newPoli !== '' && strcasecmp($oldPoli, $newPoli) !== 0)
            || ($perDokter && $newDokter !== '' && strcasecmp($oldDokter, $newDokter) !== 0)
        ) {
            return self::nextNoRegTerpadu($pdo, $newDokter, $newPoli, $tanggal, $perDokter);
        }

        $scopeCond = '';
        $scopeBind = [];
        if ($newPoli !== '') {
            $scopeCond .= ' AND kd_poli = ?';
            $scopeBind[] = $newPoli;
        }
        if ($perDokter && $newDokter !== '') {
            $scopeCond .= ' AND kd_dokter = ?';
            $scopeBind[] = $newDokter;
        }

        $checks = [
            [
                "SELECT no_reg FROM reg_periksa WHERE tgl_registrasi = ? AND stts != 'Batal'" . $scopeCond . ($excludeNoRawat !== '' ? " AND no_rawat != ?" : ''),
                array_merge([$tanggal], $scopeBind, $excludeNoRawat !== '' ? [$excludeNoRawat] : []),
            ],
            [
                "SELECT no_reg FROM booking_registrasi WHERE tanggal_periksa = ? AND status NOT IN ('Batal', 'Dokter Berhalangan')" . $scopeCond . ($excludeNoRm !== '' ? " AND no_rkm_medis != ?" : ''),
                array_merge([$tanggal], $scopeBind, $excludeNoRm !== '' ? [$excludeNoRm] : []),
            ],
            [
                "SELECT no_reg FROM mlite_jkn_booking_baru WHERE tanggal_periksa = ? AND status = 'Belum'" . $scopeCond,
                array_merge([$tanggal], $scopeBind),
            ],
        ];

        foreach ($checks as [$sql, $bind]) {
            try {
                $st = $pdo->prepare($sql);
                $st->execute($bind);
                foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $nr) {
                    if ((int)preg_replace('/\D/', '', (string)$nr) === $currNum) {
                        return self::nextNoRegTerpadu($pdo, $newDokter, $newPoli, $tanggal, $perDokter);
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return $currentNoReg;
    }

    /**
     * Periksa apakah pasien diizinkan mendaftar/kontrol pada dokter, poli, dan tanggal tujuan.
     */
    public static function cek(\PDO $pdo, array $params): array
    {
        $tanggal = trim((string)($params['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return [
                'dibatasi'          => false,
                'boleh'             => true,
                'pasien_punya_slot' => false,
                'kuota'             => null,
                'terpakai'          => 0,
                'sisa'              => 0,
                'kd_dokter'         => '',
                'kd_poli'           => '',
                'nm_dokter'         => '',
                'nm_poli'           => '',
                'hari'              => '',
                'tanggal'           => $tanggal,
                'pesan'             => '',
            ];
        }

        $ctx = self::resolveMapping($pdo, $params);
        // Kuota dokter selalu dihitung per dokter DPJP apabila dokter dipilih (tidak boleh terakumulasi 1 poli penuh)
        $perDokter = array_key_exists('per_dokter', $params)
            ? (bool)$params['per_dokter']
            : ($ctx['kd_dokter'] !== '');
        $hari = self::hariIndonesia($tanggal);
        $kdPj = trim((string)($params['kd_pj'] ?? ''));
        $isNonBpjs = ($kdPj !== '' && empty($params['no_sep']) && !self::isPasienBpjs($pdo, $kdPj));
        $isIntegrasi = self::isPoliIntegrasi($pdo, $ctx['kd_poli'], $ctx['nm_poli']);
        $jadwalStatus = ($isNonBpjs || $isIntegrasi)
            ? ['status' => 'unconfigured', 'kuota' => null]
            : self::getJadwalStatus($pdo, $ctx['kd_dokter'], $ctx['kd_poli'], $tanggal, $perDokter);
        $kuota = $jadwalStatus['kuota'];

        $noRm = trim((string)($params['no_rkm_medis'] ?? ''));
        if ($noRm === '' && !empty($params['no_sep'])) {
            $noRm = (string)(self::resolveNoRmFromSep($pdo, (string)$params['no_sep']) ?? '');
        }

        $excludeNoSurat = trim((string)($params['exclude_no_surat'] ?? ''));
        $excludeNoRawat = trim((string)($params['exclude_no_rawat'] ?? ''));

        $collected = self::collectTerpakai($pdo, $ctx, $tanggal, $perDokter, $excludeNoSurat, $excludeNoRawat);
        $terpakai = (int)$collected['total'];
        $includeBpjsMode = $params['include_bpjs_antrean'] ?? false;
        $bpjsCacheOnly = ($includeBpjsMode === 'cache_only');
        if (!empty($includeBpjsMode) && $jadwalStatus['status'] !== 'unconfigured') {
            $terpakai += self::countBpjsAntreanExtraSlots($pdo, $ctx, $tanggal, $collected, $perDokter, $bpjsCacheOnly);
        }
        $noRmNorm = ($noRm !== '' && $noRm !== '-') ? (ltrim($noRm, '0') ?: $noRm) : '';
        $pasienPunyaSlot = ($noRm !== '' && $noRm !== '-' && (
            isset($collected['tracked_rms'][$noRm])
            || ($noRmNorm !== '' && isset($collected['tracked_norms'][$noRmNorm]))
        ));

        if ($jadwalStatus['status'] === 'unconfigured') {
            return [
                'dibatasi'          => false,
                'boleh'             => true,
                'pasien_punya_slot' => $pasienPunyaSlot,
                'kuota'             => null,
                'terpakai'          => $terpakai,
                'sisa'              => 0,
                'kd_dokter'         => $ctx['kd_dokter'],
                'kd_poli'           => $ctx['kd_poli'],
                'nm_dokter'         => $ctx['nm_dokter'],
                'nm_poli'           => $ctx['nm_poli'],
                'hari'              => $hari,
                'tanggal'           => $tanggal,
                'pesan'             => '',
            ];
        }

        // Fallback: jika di database lokal slot belum terbaca namun kuota terlihat penuh/tutup,
        // cek apakah pasien memiliki booking M-JKN / Surat Kontrol / SEP hari itu di poli tujuan
        // (termasuk lintas dokter pada poli yang sama atau di server Antrean BPJS).
        if (!$pasienPunyaSlot && $noRm !== '' && $noRm !== '-') {
            $needsFallback = ($jadwalStatus['status'] === 'closed' || $jadwalStatus['status'] === 'no_schedule' || max(0, (int)$kuota - $terpakai) <= 0);
            if ($needsFallback && self::hasActivePatientReservation($pdo, $ctx, $tanggal, $noRm, $perDokter, $bpjsCacheOnly)) {
                $pasienPunyaSlot = true;
            }
        }

        $labelDokter = $perDokter ? $ctx['nm_dokter'] : ('Poli ' . $ctx['nm_poli']);
        if ($jadwalStatus['status'] === 'closed' || $jadwalStatus['status'] === 'no_schedule') {
            $boleh = $pasienPunyaSlot;
            $pesan = '';
            if (!$boleh) {
                $pesan = ($jadwalStatus['status'] === 'closed')
                    ? sprintf('Kuota %s pada %s (%s) bernilai 0 / sedang ditutup. Silakan pilih tanggal atau dokter lain.', $labelDokter, $tanggal, $hari)
                    : sprintf('%s tidak memiliki jadwal praktik aktif di %s pada %s (%s) sesuai tabel jadwal / HFIS. Silakan pilih tanggal atau dokter lain.', $ctx['nm_dokter'], $ctx['nm_poli'], $tanggal, $hari);
            }
            return [
                'dibatasi'          => true,
                'boleh'             => $boleh,
                'pasien_punya_slot' => $pasienPunyaSlot,
                'kuota'             => 0,
                'terpakai'          => $terpakai,
                'sisa'              => 0,
                'kd_dokter'         => $ctx['kd_dokter'],
                'kd_poli'           => $ctx['kd_poli'],
                'nm_dokter'         => $ctx['nm_dokter'],
                'nm_poli'           => $ctx['nm_poli'],
                'hari'              => $hari,
                'tanggal'           => $tanggal,
                'pesan'             => $pesan,
            ];
        }

        $sisa = max(0, $kuota - $terpakai);
        $boleh = ($sisa > 0) || $pasienPunyaSlot;
        $pesan = '';
        if (!$boleh) {
            $pesan = sprintf(
                'Kuota %s pada %s (%s) sudah PENUH (Terpakai %d / Kuota %d). Silakan pilih tanggal atau dokter lain.',
                $labelDokter,
                $tanggal,
                $hari,
                $terpakai,
                $kuota
            );
        }

        return [
            'dibatasi'          => true,
            'boleh'             => $boleh,
            'pasien_punya_slot' => $pasienPunyaSlot,
            'kuota'             => $kuota,
            'terpakai'          => $terpakai,
            'sisa'              => $sisa,
            'kd_dokter'         => $ctx['kd_dokter'],
            'kd_poli'           => $ctx['kd_poli'],
            'nm_dokter'         => $ctx['nm_dokter'],
            'nm_poli'           => $ctx['nm_poli'],
            'hari'              => $hari,
            'tanggal'           => $tanggal,
            'pesan'             => $pesan,
        ];
    }

    /** Cache per-request untuk daftar antrean pendaftaran BPJS per tanggal */
    private static array $bpjsAntreanCache = [];

    /** Sumber cache per-request ('live'|'disk') agar mode cache_only tidak menghalangi fetch live berikutnya */
    private static array $bpjsAntreanCacheSource = [];

    /** Masa berlaku default file cache antrean BPJS di disk untuk mode live (detik) */
    public const BPJS_ANTREAN_CACHE_TTL = 600;

    /** Masa berlaku file cache antrean BPJS di disk untuk mode cache_only tanpa cron (detik, 2 jam) */
    public const BPJS_ANTREAN_CACHE_ONLY_TTL = 7200;

    /** Jeda minimal antar refresh otomatis ke API BPJS per tanggal (detik, 5 menit) agar tidak spam BPJS */
    public const BPJS_ANTREAN_REFRESH_COOLDOWN = 300;

    /**
     * Cek apakah pasien ($noRm) memiliki reservasi M-JKN, booking, surat kontrol, atau SEP aktif
     * pada tanggal & poliklinik tujuan (meski dokter pemeriksa di SIMRS berbeda atau data ada di server BPJS).
     */
    public static function hasActivePatientReservation(\PDO $pdo, array $ctx, string $tanggal, string $noRm, bool $perDokter = true, bool $bpjsCacheOnly = false): bool
    {
        $noRm = trim($noRm);
        if ($noRm === '' || $noRm === '-' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return false;
        }

        $noRmNorm = ltrim($noRm, '0') ?: $noRm;
        $kdPoli = trim((string)($ctx['kd_poli'] ?? ''));
        $poliBpjsList = $ctx['poli_bpjs_list'] ?? [];

        // Kumpulkan semua kd_poli_rs yang satu mapping BPJS dengan poli tujuan
        $siblingPoliRs = [];
        if (!empty($poliBpjsList)) {
            try {
                $ph = implode(',', array_fill(0, count($poliBpjsList), '?'));
                $stSib = $pdo->prepare("SELECT DISTINCT kd_poli_rs FROM maping_poli_bpjs WHERE kd_poli_bpjs IN ($ph) AND kd_poli_rs != ''");
                $stSib->execute($poliBpjsList);
                $siblingPoliRs = array_values(array_filter($stSib->fetchAll(\PDO::FETCH_COLUMN)));
            } catch (\Throwable $e) {
            }
        }
        $poliCands = array_values(array_unique(array_filter(array_merge([$kdPoli], $siblingPoliRs, $poliBpjsList))));

        $nokaPasien = '';
        $nikPasien = '';
        try {
            $stP = $pdo->prepare("SELECT no_peserta, no_ktp FROM pasien WHERE no_rkm_medis = ? LIMIT 1");
            $stP->execute([$noRm]);
            $pRow = $stP->fetch(\PDO::FETCH_ASSOC);
            if ($pRow) {
                $nokaPasien = trim((string)($pRow['no_peserta'] ?? ''));
                $nikPasien = trim((string)($pRow['no_ktp'] ?? ''));
            }
        } catch (\Throwable $e) {
        }

        $rmMatches = static function (string $candRm) use ($noRm, $noRmNorm): bool {
            $candRm = trim($candRm);
            if ($candRm === '' || $candRm === '-') {
                return false;
            }
            $candNorm = ltrim($candRm, '0') ?: $candRm;
            return ($candRm === $noRm || $candNorm === $noRmNorm);
        };

        // 1. booking_registrasi aktif di tanggal & poli tujuan (lintas dokter di poli yang sama)
        try {
            $sql = "SELECT no_rkm_medis FROM booking_registrasi WHERE tanggal_periksa = ? AND status NOT IN ('Batal', 'Dokter Berhalangan')";
            $bind = [$tanggal];
            if (!empty($poliCands)) {
                $phP = implode(',', array_fill(0, count($poliCands), '?'));
                $sql .= " AND kd_poli IN ($phP)";
                $bind = array_merge($bind, $poliCands);
            }
            $st = $pdo->prepare($sql);
            $st->execute($bind);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $bRm) {
                if ($rmMatches((string)$bRm)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }

        // 2. mlite_jkn_booking_baru (pasien baru M-JKN yang baru dibuatkan RM resmi, lintas dokter di poli sama)
        try {
            $sql = "SELECT b.temp_norm, jp.no_rkm_medis_resmi, jp.no_peserta, jp.no_ktp
                    FROM mlite_jkn_booking_baru b
                    LEFT JOIN mlite_jkn_pasien_baru jp ON jp.temp_norm = b.temp_norm
                    WHERE b.tanggal_periksa = ? AND b.status != 'Batal'";
            $bind = [$tanggal];
            if (!empty($poliCands)) {
                $phP = implode(',', array_fill(0, count($poliCands), '?'));
                $sql .= " AND b.kd_poli IN ($phP)";
                $bind = array_merge($bind, $poliCands);
            }
            $st = $pdo->prepare($sql);
            $st->execute($bind);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                if ($rmMatches((string)($r['temp_norm'] ?? '')) || $rmMatches((string)($r['no_rkm_medis_resmi'] ?? ''))) {
                    return true;
                }
                if ($nokaPasien !== '' && $nokaPasien !== '0' && $nokaPasien !== '-' && trim((string)($r['no_peserta'] ?? '')) === $nokaPasien) {
                    return true;
                }
                if ($nikPasien !== '' && $nikPasien !== '0' && $nikPasien !== '-' && trim((string)($r['no_ktp'] ?? '')) === $nikPasien) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }

        // Surat Kontrol Mandiri (bridging_surat_kontrol_bpjs tanpa booking/M-JKN) tidak mengunci slot kuota.
        // 3. mlite_antrian_referensi aktif pada tanggal tersebut
        try {
            $batalList = [];
            try {
                $stB = $pdo->query("SELECT kodebooking FROM mlite_antrian_referensi_batal");
                if ($stB) {
                    $batalList = array_flip($stB->fetchAll(\PDO::FETCH_COLUMN));
                }
            } catch (\Throwable $e) {
            }
            $stRef = $pdo->prepare(
                "SELECT kodebooking, no_rkm_medis, nomor_kartu
                 FROM mlite_antrian_referensi
                 WHERE tanggal_periksa = ? AND (status_kirim IS NULL OR status_kirim != 'Batal')"
            );
            $stRef->execute([$tanggal]);
            foreach ($stRef->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $kb = trim((string)($r['kodebooking'] ?? ''));
                if ($kb !== '' && isset($batalList[$kb])) {
                    continue;
                }
                if ($rmMatches((string)($r['no_rkm_medis'] ?? ''))) {
                    return true;
                }
                if ($nokaPasien !== '' && $nokaPasien !== '0' && $nokaPasien !== '-' && trim((string)($r['nomor_kartu'] ?? '')) === $nokaPasien) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
        }

        // 5. SEP BPJS aktif pada tanggal kunjungan (bridging_sep / bridging_sep_internal)
        foreach (['bridging_sep', 'bridging_sep_internal'] as $sepTbl) {
            try {
                $sql = "SELECT nomr, no_kartu, kdpolitujuan FROM `{$sepTbl}` WHERE tglsep = ?";
                $st = $pdo->prepare($sql);
                $st->execute([$tanggal]);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $sepPoli = trim((string)($r['kdpolitujuan'] ?? ''));
                    if (!empty($poliBpjsList) && $sepPoli !== '' && !in_array($sepPoli, $poliBpjsList, true)) {
                        continue;
                    }
                    if ($rmMatches((string)($r['nomr'] ?? ''))) {
                        return true;
                    }
                    if ($nokaPasien !== '' && $nokaPasien !== '0' && $nokaPasien !== '-' && trim((string)($r['no_kartu'] ?? '')) === $nokaPasien) {
                        return true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 6. Server Antrean BPJS (antrean/pendaftaran/tanggal/...), izinkan lintas dokter pada poli yang sama
        if (self::findBpjsAntreanServerSlot($pdo, $ctx, $tanggal, $noRm, false, '', $bpjsCacheOnly) !== null) {
            return true;
        }

        return false;
    }

    /**
     * Direktori file cache lokal antrean BPJS (non-publik, terproteksi .htaccess).
     */
    public static function getBpjsAntreanCacheDir(): string
    {
        $baseDir = defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__, 2);
        return rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR . 'bpjs_antrean_cache';
    }

    /**
     * Path file cache antrean BPJS untuk tanggal tertentu (YYYY-MM-DD).
     */
    public static function getBpjsAntreanCachePath(string $tanggal): string
    {
        return self::getBpjsAntreanCacheDir() . DIRECTORY_SEPARATOR . 'antrean_' . $tanggal . '.json';
    }

    /**
     * Simpan daftar antrean BPJS ke cache disk & memori lokal secara atomik.
     *
     * @param array<int, array<string, mixed>> $list
     */
    public static function saveBpjsAntreanCache(string $tanggal, array $list): void
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return;
        }
        $normalized = array_values($list);
        self::$bpjsAntreanCache[$tanggal] = $normalized;
        self::$bpjsAntreanCacheSource[$tanggal] = 'live';

        try {
            $dir = self::getBpjsAntreanCacheDir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_dir($dir) || !is_writable($dir)) {
                return;
            }
            $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
            if (!file_exists($htaccess)) {
                @file_put_contents($htaccess, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
            }
            $indexHtml = $dir . DIRECTORY_SEPARATOR . 'index.html';
            if (!file_exists($indexHtml)) {
                @file_put_contents($indexHtml, '');
            }

            $payload = json_encode([
                'tanggal'    => $tanggal,
                'updated_at' => time(),
                'data'       => $normalized,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                return;
            }
            $path = self::getBpjsAntreanCachePath($tanggal);
            $tmpPath = $path . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';
            if (@file_put_contents($tmpPath, $payload, LOCK_EX) !== false) {
                if (!@rename($tmpPath, $path)) {
                    @file_put_contents($path, $payload, LOCK_EX);
                    @unlink($tmpPath);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Muat daftar antrean BPJS dari cache disk lokal bila masih dalam batas TTL.
     *
     * @return ?array<int, array<string, mixed>>
     */
    public static function loadBpjsAntreanCache(string $tanggal, int $ttlSeconds = self::BPJS_ANTREAN_CACHE_TTL): ?array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return null;
        }
        $path = self::getBpjsAntreanCachePath($tanggal);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        try {
            $raw = @file_get_contents($path);
            if ($raw === false || $raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || !isset($decoded['updated_at']) || !isset($decoded['data']) || !is_array($decoded['data'])) {
                return null;
            }
            $age = time() - (int)$decoded['updated_at'];
            if ($ttlSeconds > 0 && ($age < 0 || $age > $ttlSeconds)) {
                return null;
            }
            return $decoded['data'];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Hapus kodebooking yang baru dibatalkan dari cache lokal (memori & disk) agar slot langsung terbuka.
     */
    public static function removeFromBpjsAntreanCache(string $tanggal, string $kodebooking): void
    {
        $kodebooking = trim($kodebooking);
        if ($kodebooking === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return;
        }
        $filterList = static function (array $rows) use ($kodebooking): array {
            $out = [];
            foreach ($rows as $row) {
                $kb = trim((string)($row['kodebooking'] ?? ''));
                if ($kb !== '' && strcasecmp($kb, $kodebooking) === 0) {
                    continue;
                }
                $out[] = $row;
            }
            return $out;
        };

        if (isset(self::$bpjsAntreanCache[$tanggal]) && is_array(self::$bpjsAntreanCache[$tanggal])) {
            self::$bpjsAntreanCache[$tanggal] = $filterList(self::$bpjsAntreanCache[$tanggal]);
        }

        $disk = self::loadBpjsAntreanCache($tanggal, 86400);
        if (is_array($disk)) {
            $filtered = $filterList($disk);
            if (count($filtered) !== count($disk)) {
                self::saveBpjsAntreanCache($tanggal, $filtered);
            }
        }
    }

    /**
     * Bersihkan file cache antrean BPJS yang sudah lampau (> $keepDays hari sebelumnya).
     */
    public static function cleanupOldBpjsAntreanCache(int $keepDays = 2): void
    {
        try {
            $dir = self::getBpjsAntreanCacheDir();
            if (!is_dir($dir)) {
                return;
            }
            $cutoff = date('Y-m-d', strtotime('-' . max(1, $keepDays) . ' days'));
            foreach (glob($dir . DIRECTORY_SEPARATOR . 'antrean_*.json') ?: [] as $file) {
                if (preg_match('/antrean_(\d{4}-\d{2}-\d{2})\.json$/', basename($file), $m)) {
                    if ($m[1] < $cutoff) {
                        @unlink($file);
                    }
                }
            }
            foreach (glob($dir . DIRECTORY_SEPARATOR . 'refresh_*.lock') ?: [] as $lock) {
                if (preg_match('/refresh_(\d{4}-\d{2}-\d{2})\.lock$/', basename($lock), $m)) {
                    if ($m[1] < $cutoff) {
                        @unlink($lock);
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Segarkan cache lokal antrean BPJS untuk satu tanggal secara aktif (dipakai CLI cron / admin sync).
     *
     * @return array{ok:bool, tanggal:string, count:int, message:string}
     */
    public static function refreshBpjsAntreanCache(\PDO $pdo, string $tanggal, int $timeoutSec = 6): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => 'Format tanggal tidak valid'];
        }
        if (!class_exists(__NAMESPACE__ . '\BpjsService') || !function_exists('stringDecrypt') || !class_exists('\LZCompressor\LZString')) {
            return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => 'Dependensi BpjsService/LZString tidak tersedia'];
        }

        $settings = [];
        try {
            $st = $pdo->prepare("SELECT `field`, `value` FROM `mlite_settings` WHERE `module` = 'jkn_mobile' AND `field` IN ('BpjsConsID','BpjsSecretKey','BpjsAntrianUrl','BpjsUserKey')");
            $st->execute();
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $settings[$r['field']] = trim((string)($r['value'] ?? ''));
            }
        } catch (\Throwable $e) {
        }
        $consId = $settings['BpjsConsID'] ?? '';
        $secretKey = $settings['BpjsSecretKey'] ?? '';
        $bpjsUrl = $settings['BpjsAntrianUrl'] ?? '';
        $userKey = $settings['BpjsUserKey'] ?? '';
        if ($consId === '' || $secretKey === '' || $bpjsUrl === '') {
            return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => 'Konfigurasi kredensial Antrean BPJS belum lengkap'];
        }

        $origTz = date_default_timezone_get();
        try {
            date_default_timezone_set('UTC');
            $tStamp = strval(time() - strtotime('1970-01-01 00:00:00'));
            $key = $consId . $secretKey . $tStamp;
            date_default_timezone_set($origTz ?: 'Asia/Makassar');

            $out = BpjsService::get(
                rtrim($bpjsUrl, '/') . '/antrean/pendaftaran/tanggal/' . $tanggal,
                null,
                $consId,
                $secretKey,
                $userKey,
                $tStamp,
                max(2, $timeoutSec)
            );
            $json = json_decode((string)$out, true);
            if (!is_array($json)) {
                $err = method_exists(__NAMESPACE__ . '\BpjsService', 'getStatus') ? (string)BpjsService::getStatus() : '';
                return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => 'Gagal konek/JSON tidak valid dari BPJS' . ($err !== '' ? ': ' . $err : '')];
            }

            $metaCode = (int)($json['metadata']['code'] ?? ($json['metaData']['code'] ?? 0));
            $metaMsg = (string)($json['metadata']['message'] ?? ($json['metaData']['message'] ?? ''));
            if (!empty($json['response'])) {
                $list = null;
                if (is_string($json['response'])) {
                    $dec = stringDecrypt($key, $json['response']);
                    if (!empty($dec)) {
                        $decomp = \LZCompressor\LZString::decompressFromEncodedURIComponent($dec);
                        $decoded = json_decode((string)$decomp, true);
                        if (is_array($decoded)) {
                            $list = isset($decoded['kodebooking']) ? [$decoded] : $decoded;
                        }
                    }
                } elseif (is_array($json['response'])) {
                    $list = isset($json['response']['kodebooking']) ? [$json['response']] : $json['response'];
                }
                if (is_array($list)) {
                    self::saveBpjsAntreanCache($tanggal, $list);
                    self::cleanupOldBpjsAntreanCache();
                    return ['ok' => true, 'tanggal' => $tanggal, 'count' => count($list), 'message' => 'Ok'];
                }
            } elseif (in_array($metaCode, [200, 204], true) || stripos($metaMsg, 'tidak ditemukan') !== false || stripos($metaMsg, 'kosong') !== false || stripos($metaMsg, 'no content') !== false) {
                self::saveBpjsAntreanCache($tanggal, []);
                self::cleanupOldBpjsAntreanCache();
                return ['ok' => true, 'tanggal' => $tanggal, 'count' => 0, 'message' => $metaMsg ?: 'Kosong'];
            }

            return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => $metaMsg ?: ('BPJS code ' . $metaCode)];
        } catch (\Throwable $e) {
            date_default_timezone_set($origTz ?: 'Asia/Makassar');
            return ['ok' => false, 'tanggal' => $tanggal, 'count' => 0, 'message' => $e->getMessage()];
        }
    }

    /**
     * Cek apakah cache tanggal tertentu sudah perlu disegarkan ulang (belum ada atau lebih tua dari $maxAgeSec)
     * dan belum melewati throttle cooldown agar tidak membanjiri API BPJS.
     */
    public static function needsBpjsAntreanCacheRefresh(string $tanggal, int $maxAgeSec = self::BPJS_ANTREAN_REFRESH_COOLDOWN): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return false;
        }
        if (self::loadBpjsAntreanCache($tanggal, max(30, $maxAgeSec)) !== null) {
            return false;
        }
        $lockFile = self::getBpjsAntreanCacheDir() . DIRECTORY_SEPARATOR . 'refresh_' . $tanggal . '.lock';
        if (is_file($lockFile)) {
            $mtime = @filemtime($lockFile);
            if ($mtime !== false && (time() - $mtime) < max(30, $maxAgeSec)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Segarkan cache lokal BPJS secara aman setelah respons HTTP selesai dikirim ke klien
     * (tanpa cron/terminal, hanya aktif bila `fastcgi_finish_request()` tersedia agar 0 ms dampak ke Mobile JKN).
     */
    public static function refreshBpjsAntreanCacheAfterResponse(\PDO $pdo, string $tanggal, int $cooldownSec = self::BPJS_ANTREAN_REFRESH_COOLDOWN): void
    {
        if (!function_exists('fastcgi_finish_request') || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return;
        }
        if (!self::needsBpjsAntreanCacheRefresh($tanggal, $cooldownSec)) {
            return;
        }
        try {
            $dir = self::getBpjsAntreanCacheDir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $lockFile = $dir . DIRECTORY_SEPARATOR . 'refresh_' . $tanggal . '.lock';
            $fp = @fopen($lockFile, 'c+');
            if (!$fp) {
                return;
            }
            if (!@flock($fp, LOCK_EX | LOCK_NB)) {
                @fclose($fp);
                return;
            }
            // Cek ulang setelah pegang lock agar hanya 1 request yang menyegarkan per cooldown
            if (self::loadBpjsAntreanCache($tanggal, max(30, $cooldownSec)) !== null) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
                return;
            }
            @touch($lockFile);
            // Pastikan respons JSON sudah benar-benar terkirim ke BPJS sebelum memanggil API keluar
            @fastcgi_finish_request();
            @ignore_user_abort(true);
            self::refreshBpjsAntreanCache($pdo, $tanggal, 5);
            @flock($fp, LOCK_UN);
            @fclose($fp);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Ambil daftar antrean pendaftaran dari server BPJS Antrean (`antrean/pendaftaran/tanggal/...`)
     * dengan cache memori per-request dan cache disk lokal per tanggal.
     * Jika `$cacheOnly = true`, TIDAK PERNAH melakukan panggilan HTTP keluar ke server BPJS
     * (aman untuk jalur real-time Web Service Mobile JKN agar tidak memicu timeout).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function fetchBpjsAntreanList(\PDO $pdo, string $tanggal, bool $cacheOnly = false, ?int $ttlSeconds = null): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return [];
        }
        $effectiveTtl = $ttlSeconds ?? ($cacheOnly ? self::BPJS_ANTREAN_CACHE_ONLY_TTL : self::BPJS_ANTREAN_CACHE_TTL);
        if (array_key_exists($tanggal, self::$bpjsAntreanCache)) {
            $src = self::$bpjsAntreanCacheSource[$tanggal] ?? 'live';
            if ($cacheOnly || $src === 'live' || $src === 'disk') {
                return self::$bpjsAntreanCache[$tanggal];
            }
        }

        // Cek cache file lokal terlebih dahulu (0 ms HTTP call ke BPJS)
        $diskCached = self::loadBpjsAntreanCache($tanggal, $effectiveTtl);
        if (is_array($diskCached)) {
            self::$bpjsAntreanCache[$tanggal] = $diskCached;
            self::$bpjsAntreanCacheSource[$tanggal] = 'disk';
            return $diskCached;
        }

        if ($cacheOnly) {
            // Jalur real-time Mobile JKN: jangan pernah menembak HTTP keluar ke BPJS
            return [];
        }

        $res = self::refreshBpjsAntreanCache($pdo, $tanggal, 6);
        if (!empty($res['ok']) && isset(self::$bpjsAntreanCache[$tanggal])) {
            return self::$bpjsAntreanCache[$tanggal];
        }

        // Fallback graceful: bila server BPJS sedang lambat/timeout, pakai cache agak lama (maks 30 menit) bila ada
        $staleCached = self::loadBpjsAntreanCache($tanggal, 1800);
        if (is_array($staleCached)) {
            self::$bpjsAntreanCache[$tanggal] = $staleCached;
            self::$bpjsAntreanCacheSource[$tanggal] = 'disk';
            return $staleCached;
        }

        self::$bpjsAntreanCache[$tanggal] = [];
        self::$bpjsAntreanCacheSource[$tanggal] = 'live';
        return [];
    }

    /**
     * Hitung slot aktif pada server Antrean BPJS yang belum tercatat di DB lokal SIMRS
     * agar booking BPJS lama (misal sebelum update staging/kuota) tetap dihitung dan tidak jebol.
     */
    public static function countBpjsAntreanExtraSlots(\PDO $pdo, array $ctx, string $tanggal, array $collected, bool $perDokter = true, bool $cacheOnly = false): int
    {
        $listAntrean = self::fetchBpjsAntreanList($pdo, $tanggal, $cacheOnly);
        if (empty($listAntrean)) {
            return 0;
        }

        $batalList = [];
        try {
            $stB = $pdo->query("SELECT kodebooking FROM mlite_antrian_referensi_batal");
            if ($stB) {
                $batalList = array_flip($stB->fetchAll(\PDO::FETCH_COLUMN));
            }
        } catch (\Throwable $e) {
        }

        $poliBpjsList = $ctx['poli_bpjs_list'] ?? [];
        $dokterBpjsSet = [];
        foreach (($ctx['dokter_bpjs_list'] ?? []) as $dBp) {
            $dBp = trim((string)$dBp);
            if ($dBp !== '') {
                $dokterBpjsSet[$dBp] = true;
                $dokterBpjsSet[ltrim($dBp, '0') ?: $dBp] = true;
            }
        }

        $trackedRms = $collected['tracked_rms'] ?? [];
        $trackedNorms = $collected['tracked_norms'] ?? [];
        $trackedKbs = $collected['tracked_kbs'] ?? [];
        $seenExtra = [];
        $extra = 0;

        foreach ($listAntrean as $ba) {
            $kb = trim((string)($ba['kodebooking'] ?? ''));
            if ($kb !== '' && (isset($batalList[$kb]) || isset($trackedKbs[$kb]) || isset($seenExtra['KB:' . $kb]))) {
                continue;
            }
            $stText = strtolower(trim((string)($ba['status'] ?? '')));
            if ($stText !== '' && (strpos($stText, 'batal') !== false || strpos($stText, 'cancel') !== false)) {
                continue;
            }
            $baPoli = trim((string)($ba['kodepoli'] ?? ''));
            if (!empty($poliBpjsList) && $baPoli !== '' && !in_array($baPoli, $poliBpjsList, true)) {
                continue;
            }
            $baDok = trim((string)($ba['kodedokter'] ?? ''));
            $baDokNorm = ltrim($baDok, '0') ?: $baDok;
            if ($perDokter && !empty($dokterBpjsSet) && $baDok !== '' && !isset($dokterBpjsSet[$baDok]) && !isset($dokterBpjsSet[$baDokNorm])) {
                continue;
            }

            $baRm = trim((string)($ba['norekammedis'] ?? ''));
            $baRmNorm = ($baRm !== '' && $baRm !== '-') ? (ltrim($baRm, '0') ?: $baRm) : '';
            if ($baRm !== '' && $baRm !== '-' && (isset($trackedRms[$baRm]) || ($baRmNorm !== '' && isset($trackedNorms[$baRmNorm])))) {
                continue;
            }

            $baNoka = trim((string)($ba['nokapst'] ?? ''));
            if ($baRmNorm === '' && $baNoka !== '' && $baNoka !== '0' && $baNoka !== '-') {
                try {
                    $stP = $pdo->prepare("SELECT no_rkm_medis FROM pasien WHERE no_peserta = ? LIMIT 1");
                    $stP->execute([$baNoka]);
                    $resolvedRm = trim((string)($stP->fetchColumn() ?: ''));
                    if ($resolvedRm === '') {
                        try {
                            $stJknP = $pdo->prepare("SELECT temp_norm FROM mlite_jkn_pasien_baru WHERE no_peserta = ? AND status_verifikasi != 'Batal' LIMIT 1");
                            $stJknP->execute([$baNoka]);
                            $resolvedRm = trim((string)($stJknP->fetchColumn() ?: ''));
                        } catch (\Throwable $eJkn) {
                        }
                    }
                    if ($resolvedRm !== '') {
                        $resolvedNorm = ltrim($resolvedRm, '0') ?: $resolvedRm;
                        if (isset($trackedRms[$resolvedRm]) || isset($trackedNorms[$resolvedNorm])) {
                            continue;
                        }
                    }
                } catch (\Throwable $e) {
                }
            }

            if ($kb !== '') {
                $seenExtra['KB:' . $kb] = true;
            }
            if ($baNoka !== '' && $baNoka !== '0' && $baNoka !== '-') {
                if (isset($seenExtra['NOKA:' . $baNoka])) {
                    continue;
                }
                $seenExtra['NOKA:' . $baNoka] = true;
            }
            $extra++;
        }

        return $extra;
    }

    /**
     * Cek apakah pasien ($noRm) memiliki antrean Mobile JKN aktif pada server Antrean BPJS
     * untuk tanggal, poliklinik, dan dokter tujuan.
     *
     * @return ?array Entri antrean BPJS jika ditemukan, atau null
     */
    public static function findBpjsAntreanServerSlot(\PDO $pdo, array $ctx, string $tanggal, string $noRm, bool $perDokter = true, string $noKartuHint = '', bool $cacheOnly = false): ?array
    {
        $noRm = trim($noRm);
        $noKartuHint = trim($noKartuHint);
        if ((($noRm === '' || $noRm === '-') && ($noKartuHint === '' || $noKartuHint === '0' || $noKartuHint === '-')) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return null;
        }
        $listAntrean = self::fetchBpjsAntreanList($pdo, $tanggal, $cacheOnly);
        if (empty($listAntrean)) {
            return null;
        }

        $nokaPasien = ($noKartuHint !== '' && $noKartuHint !== '0' && $noKartuHint !== '-') ? $noKartuHint : '';
        $nikPasien = '';
        if ($noRm !== '' && $noRm !== '-') {
            try {
                $stP = $pdo->prepare("SELECT no_peserta, no_ktp FROM pasien WHERE no_rkm_medis = ? LIMIT 1");
                $stP->execute([$noRm]);
                $pRow = $stP->fetch(\PDO::FETCH_ASSOC);
                if ($pRow) {
                    if ($nokaPasien === '') {
                        $nokaPasien = trim((string)($pRow['no_peserta'] ?? ''));
                    }
                    $nikPasien = trim((string)($pRow['no_ktp'] ?? ''));
                }
            } catch (\Throwable $e) {
            }
        }

        $batalList = [];
        try {
            $stB = $pdo->query("SELECT kodebooking FROM mlite_antrian_referensi_batal");
            if ($stB) {
                $batalList = array_flip($stB->fetchAll(\PDO::FETCH_COLUMN));
            }
        } catch (\Throwable $e) {
        }

        $noRmNorm = ($noRm !== '' && $noRm !== '-') ? (ltrim($noRm, '0') ?: $noRm) : '';
        $poliBpjsList = $ctx['poli_bpjs_list'] ?? [];
        $dokterBpjsSet = [];
        foreach (($ctx['dokter_bpjs_list'] ?? []) as $dBp) {
            $dBp = trim((string)$dBp);
            if ($dBp !== '') {
                $dokterBpjsSet[$dBp] = true;
                $dokterBpjsSet[ltrim($dBp, '0') ?: $dBp] = true;
            }
        }

        foreach ($listAntrean as $ba) {
            $kb = trim((string)($ba['kodebooking'] ?? ''));
            if ($kb !== '' && isset($batalList[$kb])) {
                continue;
            }
            $stText = strtolower(trim((string)($ba['status'] ?? '')));
            if ($stText !== '' && (strpos($stText, 'batal') !== false || strpos($stText, 'cancel') !== false)) {
                continue;
            }
            $baPoli = trim((string)($ba['kodepoli'] ?? ''));
            if (!empty($poliBpjsList) && $baPoli !== '' && !in_array($baPoli, $poliBpjsList, true)) {
                continue;
            }
            $baDok = trim((string)($ba['kodedokter'] ?? ''));
            $baDokNorm = ltrim($baDok, '0') ?: $baDok;
            if ($perDokter && !empty($dokterBpjsSet) && $baDok !== '' && !isset($dokterBpjsSet[$baDok]) && !isset($dokterBpjsSet[$baDokNorm])) {
                continue;
            }

            $baRm = trim((string)($ba['norekammedis'] ?? ''));
            $baRmNorm = $baRm !== '' ? (ltrim($baRm, '0') ?: $baRm) : '';
            $baNoka = trim((string)($ba['nokapst'] ?? ''));
            $baNik = trim((string)($ba['nik'] ?? ''));

            $matchRm = ($baRm !== '' && ($baRm === $noRm || $baRmNorm === $noRmNorm));
            $matchNoka = ($nokaPasien !== '' && $nokaPasien !== '0' && $nokaPasien !== '-' && $baNoka === $nokaPasien);
            $matchNik = ($nikPasien !== '' && $nikPasien !== '0' && $nikPasien !== '-' && $baNik === $nikPasien);
            if ($matchRm || $matchNoka || $matchNik) {
                return $ba;
            }
        }

        return null;
    }

    /**
     * Ambil `no_reg` reservasi M-JKN/booking milik pasien yang sudah ada pada target jadwal,
     * selama nomor tersebut belum terpakai pasien lain di `reg_periksa`.
     */
    public static function resolveExistingPatientNoReg(\PDO $pdo, string $kdDokter, string $kdPoli, string $tanggal, string $noRm, bool $perDokter = true): ?string
    {
        $noRm = trim($noRm);
        if ($noRm === '' || $noRm === '-' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return null;
        }

        $ctx = self::resolveMapping($pdo, ['kd_dokter' => $kdDokter, 'kd_poli' => $kdPoli]);
        $poliCands = array_values(array_unique(array_filter(array_merge([$kdPoli], $ctx['poli_bpjs_list'] ?? []))));
        $dokCands = array_values(array_unique(array_filter(array_merge([$kdDokter], $ctx['dokter_bpjs_list'] ?? []))));

        $candNoReg = '';
        // 1. Cek booking_registrasi aktif
        try {
            $sql = "SELECT no_reg FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status NOT IN ('Batal', 'Dokter Berhalangan')";
            $bind = [$noRm, $tanggal];
            if (!empty($poliCands)) {
                $phP = implode(',', array_fill(0, count($poliCands), '?'));
                $sql .= " AND kd_poli IN ($phP)";
                $bind = array_merge($bind, $poliCands);
            }
            if ($perDokter && !empty($dokCands)) {
                $phD = implode(',', array_fill(0, count($dokCands), '?'));
                $sql .= " AND kd_dokter IN ($phD)";
                $bind = array_merge($bind, $dokCands);
            }
            $sql .= " ORDER BY no_reg ASC LIMIT 1";
            $st = $pdo->prepare($sql);
            $st->execute($bind);
            $candNoReg = trim((string)($st->fetchColumn() ?: ''));
        } catch (\Throwable $e) {
        }

        // 2. Cek mlite_jkn_booking_baru jika pasien baru M-JKN baru saja dibuatkan RM resmi (bebas error JOIN lintas collation)
        if ($candNoReg === '') {
            try {
                $pNoPeserta = '';
                $pNoKtp = '';
                try {
                    $stPat = $pdo->prepare("SELECT no_peserta, no_ktp FROM pasien WHERE no_rkm_medis = ? LIMIT 1");
                    $stPat->execute([$noRm]);
                    $pInfo = $stPat->fetch(\PDO::FETCH_ASSOC);
                    if ($pInfo) {
                        $pNoPeserta = trim((string)($pInfo['no_peserta'] ?? ''));
                        $pNoKtp = trim((string)($pInfo['no_ktp'] ?? ''));
                    }
                } catch (\Throwable $eP) {
                }

                $matchConds = ["jp.no_rkm_medis_resmi = ?"];
                $matchBinds = [$noRm];
                if ($pNoPeserta !== '' && $pNoPeserta !== '-' && !preg_match('/^0+$/', $pNoPeserta)) {
                    $matchConds[] = "jp.no_peserta = ?";
                    $matchBinds[] = $pNoPeserta;
                }
                if ($pNoKtp !== '' && $pNoKtp !== '-' && strlen($pNoKtp) >= 8 && !preg_match('/^0+$/', $pNoKtp)) {
                    $matchConds[] = "jp.no_ktp = ?";
                    $matchBinds[] = $pNoKtp;
                }

                $sql = "SELECT b.no_reg FROM mlite_jkn_booking_baru b
                        INNER JOIN mlite_jkn_pasien_baru jp ON jp.temp_norm = b.temp_norm
                        WHERE b.tanggal_periksa = ? AND b.status = 'Belum'
                          AND (" . implode(' OR ', $matchConds) . ")";
                $bind = array_merge([$tanggal], $matchBinds);
                if (!empty($poliCands)) {
                    $phP = implode(',', array_fill(0, count($poliCands), '?'));
                    $sql .= " AND b.kd_poli IN ($phP)";
                    $bind = array_merge($bind, $poliCands);
                }
                if ($perDokter && !empty($dokCands)) {
                    $phD = implode(',', array_fill(0, count($dokCands), '?'));
                    $sql .= " AND b.kd_dokter IN ($phD)";
                    $bind = array_merge($bind, $dokCands);
                }
                $sql .= " LIMIT 1";
                $st = $pdo->prepare($sql);
                $st->execute($bind);
                $candNoReg = trim((string)($st->fetchColumn() ?: ''));
            } catch (\Throwable $e) {
            }
        }

        // 3. Fallback ke angkaantrean / noantrean dari server BPJS jika slot ditemukan di BPJS Antrol
        if ($candNoReg === '') {
            $ba = self::findBpjsAntreanServerSlot($pdo, $ctx, $tanggal, $noRm, $perDokter);
            if ($ba) {
                $candNoReg = trim((string)($ba['angkaantrean'] ?? ($ba['noantrean'] ?? '')));
            }
        }

        $num = (int)preg_replace('/\D/', '', $candNoReg);
        if ($num <= 0) {
            return null;
        }
        $formatted = sprintf('%03d', $num);

        // Pastikan nomor tersebut belum terpakai oleh pasien lain di reg_periksa
        try {
            $sqlChk = "SELECT no_reg FROM reg_periksa WHERE tgl_registrasi = ? AND stts != 'Batal' AND no_rkm_medis != ?";
            $bindChk = [$tanggal, $noRm];
            if ($kdPoli !== '') {
                $sqlChk .= " AND kd_poli = ?";
                $bindChk[] = $kdPoli;
            }
            if ($perDokter && $kdDokter !== '') {
                $sqlChk .= " AND kd_dokter = ?";
                $bindChk[] = $kdDokter;
            }
            $stChk = $pdo->prepare($sqlChk);
            $stChk->execute($bindChk);
            foreach ($stChk->fetchAll(\PDO::FETCH_COLUMN) as $usedNr) {
                if ((int)preg_replace('/\D/', '', (string)$usedNr) === $num) {
                    return null;
                }
            }
        } catch (\Throwable $e) {
        }

        return $formatted;
    }

    /**
     * Periksa sisa kuota dokter berdasarkan no_rawat kunjungan asal (untuk Form Kontrol poli).
     */
    public static function cekByNoRawat(\PDO $pdo, string $noRawat, string $tanggal, string $noRkmMedis = '', string $fallbackKdDokter = ''): array
    {
        $kdDokter = trim($fallbackKdDokter);
        $kdPoli = '';
        $noRm = trim($noRkmMedis);

        $noRawat = trim($noRawat);
        if ($noRawat !== '') {
            try {
                $stmt = $pdo->prepare("SELECT kd_dokter, kd_poli, no_rkm_medis FROM reg_periksa WHERE no_rawat = ? LIMIT 1");
                $stmt->execute([$noRawat]);
                $reg = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($reg) {
                    if (!empty($reg['kd_dokter'])) {
                        $kdDokter = trim((string)$reg['kd_dokter']);
                    }
                    if (!empty($reg['kd_poli'])) {
                        $kdPoli = trim((string)$reg['kd_poli']);
                    }
                    if ($noRm === '' && !empty($reg['no_rkm_medis'])) {
                        $noRm = trim((string)$reg['no_rkm_medis']);
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return self::cek($pdo, [
            'kd_dokter'    => $kdDokter,
            'kd_poli'      => $kdPoli,
            'tanggal'      => $tanggal,
            'no_rkm_medis' => $noRm,
            'per_dokter'   => true,
        ]);
    }

    /**
     * Ambil ringkasan data kunjungan (diagnosa, tindakan/terapi, RTL) untuk auto-fill Form Kontrol.
     * Dibatasi 50 karakter agar aman dengan skema skdp_bpjs (VARCHAR(50)).
     */
    public static function getAutofillKontrol(\PDO $pdo, string $noRawat): array
    {
        $noRawat = trim($noRawat);
        $out = [
            'diagnosa'  => '',
            'terapi'    => '',
            'rtl1'      => '',
            'alasan1'   => '',
            'sources'   => [],
            'kd_pj'     => '',
            'png_jawab' => '',
            'is_bpjs'   => false,
        ];
        if ($noRawat === '') {
            return $out;
        }

        // Deteksi penjamin kunjungan (BPJS vs Non-BPJS) untuk memandu tombol aksi form kontrol
        try {
            $stPj = $pdo->prepare(
                "SELECT r.kd_pj, COALESCE(pj.png_jawab, '') AS png_jawab
                 FROM reg_periksa r
                 LEFT JOIN penjab pj ON pj.kd_pj = r.kd_pj
                 WHERE r.no_rawat = ?
                 LIMIT 1"
            );
            $stPj->execute([$noRawat]);
            $pjRow = $stPj->fetch(\PDO::FETCH_ASSOC);
            if ($pjRow) {
                $out['kd_pj'] = trim((string)($pjRow['kd_pj'] ?? ''));
                $out['png_jawab'] = trim((string)($pjRow['png_jawab'] ?? ''));
                $out['is_bpjs'] = (strtoupper($out['kd_pj']) === 'BPJ' || stripos($out['png_jawab'], 'BPJS') !== false);
            }
        } catch (\Throwable $e) {
        }

        $clean = static function ($text): string {
            $s = trim(preg_replace('/\s+/', ' ', (string)$text));
            return ($s === '-' || $s === '') ? '' : $s;
        };
        $fit50 = static function (string $text): string {
            if ($text === '') {
                return '';
            }
            if (mb_strlen($text, 'UTF-8') <= 50) {
                return $text;
            }
            return rtrim(mb_substr($text, 0, 47, 'UTF-8')) . '...';
        };

        // Ambil SOAP terakhir kunjungan ini (jika ada)
        $soap = null;
        try {
            $stmtSoap = $pdo->prepare(
                "SELECT penilaian, rtl, instruksi
                 FROM pemeriksaan_ralan
                 WHERE no_rawat = ?
                 ORDER BY tgl_perawatan DESC, jam_rawat DESC
                 LIMIT 1"
            );
            $stmtSoap->execute([$noRawat]);
            $soap = $stmtSoap->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
        }

        // Ambil Penilaian Awal Medis sebagai fallback jika belum ada SOAP / diagnosa ICD
        $medis = null;
        try {
            $stmtMedis = $pdo->prepare(
                "SELECT diagnosis, tata
                 FROM penilaian_medis_ralan
                 WHERE no_rawat = ?
                 ORDER BY tanggal DESC
                 LIMIT 1"
            );
            $stmtMedis->execute([$noRawat]);
            $medis = $stmtMedis->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
        }

        // 1. Diagnosa: prioritas ICD-10 (diagnosa_pasien) -> SOAP penilaian -> penilaian_medis_ralan
        $diagParts = [];
        try {
            $stmtDiag = $pdo->prepare(
                "SELECT dp.kd_penyakit, p.nm_penyakit
                 FROM diagnosa_pasien dp
                 LEFT JOIN penyakit p ON p.kd_penyakit = dp.kd_penyakit
                 WHERE dp.no_rawat = ?
                 ORDER BY dp.prioritas ASC"
            );
            $stmtDiag->execute([$noRawat]);
            foreach ($stmtDiag->fetchAll(\PDO::FETCH_ASSOC) as $dr) {
                $kd = $clean($dr['kd_penyakit'] ?? '');
                $nm = $clean($dr['nm_penyakit'] ?? '');
                if ($kd !== '' && $nm !== '') {
                    $diagParts[] = $kd . ' ' . $nm;
                } elseif ($kd !== '') {
                    $diagParts[] = $kd;
                } elseif ($nm !== '') {
                    $diagParts[] = $nm;
                }
            }
        } catch (\Throwable $e) {
        }

        if (!empty($diagParts)) {
            $out['diagnosa'] = $fit50(implode(', ', $diagParts));
            $out['sources'][] = 'ICD-10';
        } elseif ($soap && $clean($soap['penilaian'] ?? '') !== '') {
            $out['diagnosa'] = $fit50($clean($soap['penilaian']));
            $out['sources'][] = 'SOAP Assessment';
        } elseif ($medis && $clean($medis['diagnosis'] ?? '') !== '') {
            $out['diagnosa'] = $fit50($clean($medis['diagnosis']));
            $out['sources'][] = 'Asesmen Medis';
        }

        // 2. Tindakan / Terapi: tindakan poli -> prosedur ICD-9 -> resep dokter -> SOAP instruksi
        $terapiParts = [];
        foreach (['rawat_jl_dr', 'rawat_jl_drpr', 'rawat_jl_pr'] as $tblTindakan) {
            try {
                $stmtT = $pdo->prepare(
                    "SELECT jp.nm_perawatan
                     FROM {$tblTindakan} t
                     INNER JOIN jns_perawatan jp ON jp.kd_jenis_prw = t.kd_jenis_prw
                     WHERE t.no_rawat = ?"
                );
                $stmtT->execute([$noRawat]);
                foreach ($stmtT->fetchAll(\PDO::FETCH_COLUMN) as $nmPrw) {
                    $v = $clean($nmPrw);
                    if ($v !== '' && !in_array($v, $terapiParts, true)) {
                        $terapiParts[] = $v;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($terapiParts)) {
            try {
                $stmtProc = $pdo->prepare(
                    "SELECT COALESCE(NULLIF(i.deskripsi_pendek, ''), i.deskripsi_panjang) AS nm_proc
                     FROM prosedur_pasien pp
                     LEFT JOIN icd9 i ON i.kode = pp.kode
                     WHERE pp.no_rawat = ?
                     ORDER BY pp.prioritas ASC"
                );
                $stmtProc->execute([$noRawat]);
                foreach ($stmtProc->fetchAll(\PDO::FETCH_COLUMN) as $nmProc) {
                    $v = $clean($nmProc);
                    if ($v !== '' && !in_array($v, $terapiParts, true)) {
                        $terapiParts[] = $v;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($terapiParts)) {
            try {
                $stmtObat = $pdo->prepare(
                    "SELECT db.nama_brng
                     FROM resep_obat ro
                     INNER JOIN resep_dokter rd ON rd.no_resep = ro.no_resep
                     INNER JOIN databarang db ON db.kode_brng = rd.kode_brng
                     WHERE ro.no_rawat = ?"
                );
                $stmtObat->execute([$noRawat]);
                foreach ($stmtObat->fetchAll(\PDO::FETCH_COLUMN) as $nmBrg) {
                    $v = $clean($nmBrg);
                    if ($v !== '' && !in_array($v, $terapiParts, true)) {
                        $terapiParts[] = $v;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (!empty($terapiParts)) {
            $out['terapi'] = $fit50(implode(', ', $terapiParts));
            $out['sources'][] = 'Tindakan/Terapi';
        } elseif ($soap && $clean($soap['instruksi'] ?? '') !== '') {
            $out['terapi'] = $fit50($clean($soap['instruksi']));
            $out['sources'][] = 'SOAP Instruksi';
        } elseif ($medis && $clean($medis['tata'] ?? '') !== '') {
            $out['terapi'] = $fit50($clean($medis['tata']));
            $out['sources'][] = 'Tata Laksana';
        }

        // 3. Rencana Tindak Lanjut: SOAP rtl -> Asesmen Medis tata
        if ($soap && $clean($soap['rtl'] ?? '') !== '') {
            $out['rtl1'] = $fit50($clean($soap['rtl']));
            $out['sources'][] = 'SOAP Plan/RTL';
        } elseif ($medis && $clean($medis['tata'] ?? '') !== '') {
            $out['rtl1'] = $fit50($clean($medis['tata']));
        }

        return $out;
    }

    /**
     * Simpan / perbarui catatan kontrol internal ke tabel skdp_bpjs secara idempoten (anti-dobel)
     * agar penerbitan Surat Kontrol BPJS otomatis tampil di tabel Rincian Kontrol juga.
     */
    public static function simpanSkdpInternalIdempoten(\PDO $pdo, array $data): void
    {
        $noRm = trim((string)($data['no_rkm_medis'] ?? ''));
        $tglDatang = trim((string)($data['tanggal_datang'] ?? ''));
        $kdDokter = trim((string)($data['kd_dokter'] ?? ''));
        if ($noRm === '' || $tglDatang === '') {
            return;
        }

        $diagnosa = mb_substr(trim((string)($data['diagnosa'] ?? '-')) ?: '-', 0, 50, 'UTF-8');
        $terapi = mb_substr(trim((string)($data['terapi'] ?? '-')) ?: '-', 0, 50, 'UTF-8');
        $alasan1 = mb_substr(trim((string)($data['alasan1'] ?? '-')) ?: '-', 0, 50, 'UTF-8');
        $rtl1 = mb_substr(trim((string)($data['rtl1'] ?? '-')) ?: '-', 0, 50, 'UTF-8');
        $tglRujukan = trim((string)($data['tanggal_rujukan'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $noAntrian = trim((string)($data['no_antrian'] ?? '000001')) ?: '000001';
        $tahun = date('Y', strtotime($tglDatang) ?: time());

        try {
            $stChk = $pdo->prepare(
                "SELECT no_antrian FROM skdp_bpjs
                 WHERE no_rkm_medis = ? AND DATE(tanggal_datang) = ? AND kd_dokter = ? AND status = 'Menunggu'
                 LIMIT 1"
            );
            $stChk->execute([$noRm, $tglDatang, $kdDokter]);
            $existingNo = $stChk->fetchColumn();

            if ($existingNo !== false) {
                $stUpd = $pdo->prepare(
                    "UPDATE skdp_bpjs
                     SET diagnosa = ?, terapi = ?, alasan1 = ?, rtl1 = ?, tanggal_rujukan = ?
                     WHERE no_rkm_medis = ? AND DATE(tanggal_datang) = ? AND kd_dokter = ? AND status = 'Menunggu'"
                );
                $stUpd->execute([$diagnosa, $terapi, $alasan1, $rtl1, $tglRujukan, $noRm, $tglDatang, $kdDokter]);
            } else {
                $stIns = $pdo->prepare(
                    "INSERT INTO skdp_bpjs
                        (tahun, no_rkm_medis, diagnosa, terapi, alasan1, alasan2, rtl1, rtl2, tanggal_datang, tanggal_rujukan, no_antrian, kd_dokter, status)
                     VALUES (?, ?, ?, ?, ?, '', ?, '', ?, ?, ?, ?, 'Menunggu')"
                );
                $stIns->execute([$tahun, $noRm, $diagnosa, $terapi, $alasan1, $rtl1, $tglDatang, $tglRujukan, $noAntrian, $kdDokter]);
            }
        } catch (\Throwable $e) {
            error_log('[KuotaDokterService::simpanSkdpInternalIdempoten] ' . $e->getMessage());
        }
    }

    /**
     * Daftar ringkasan (read-only) jadwal tanggal tertentu yang jumlah terdaftarnya > kuota,
     * beserta daftar pasien unik yang tercatat pada jadwal tersebut.
     */
    public static function getDaftarOverKuota(\PDO $pdo, string $startDate, string $endDate, bool $includePatients = true): array
    {
        $results = [];
        $start = strtotime($startDate);
        $end = strtotime($endDate);
        if ($start === false || $end === false || $end < $start) {
            return $results;
        }

        $stmtJadwal = $pdo->query(
            "SELECT j.kd_dokter, j.kd_poli, j.hari_kerja, SUM(j.kuota) AS total_kuota,
                    d.nm_dokter, p.nm_poli
             FROM jadwal j
             LEFT JOIN dokter d ON d.kd_dokter = j.kd_dokter
             LEFT JOIN poliklinik p ON p.kd_poli = j.kd_poli
             WHERE j.kuota > 0
             GROUP BY j.kd_dokter, j.kd_poli, j.hari_kerja, d.nm_dokter, p.nm_poli"
        );
        $jadwalRows = $stmtJadwal ? $stmtJadwal->fetchAll(\PDO::FETCH_ASSOC) : [];
        if (empty($jadwalRows)) {
            return $results;
        }

        $byHari = [];
        foreach ($jadwalRows as $jr) {
            $byHari[$jr['hari_kerja']][] = $jr;
        }

        $curr = $start;
        $daysChecked = 0;
        while ($curr <= $end && $daysChecked < 62) {
            $tgl = date('Y-m-d', $curr);
            $hari = self::hariIndonesia($tgl);
            if (!empty($byHari[$hari])) {
                foreach ($byHari[$hari] as $jr) {
                    $kuota = (int)$jr['total_kuota'];
                    $ctx = self::resolveMapping($pdo, [
                        'kd_dokter' => $jr['kd_dokter'],
                        'kd_poli'   => $jr['kd_poli'],
                    ]);
                    $collected = self::collectTerpakai($pdo, $ctx, $tgl, true);
                    $terpakai = (int)$collected['total'];
                    if ($terpakai > $kuota) {
                        $pasienDetail = [];
                        if ($includePatients && !empty($collected['slots'])) {
                            $rms = array_values(array_unique(array_filter(array_column($collected['slots'], 'no_rkm_medis'), function ($r) {
                                return $r !== '' && $r !== '-';
                            })));
                            $namaMap = [];
                            if (!empty($rms)) {
                                $ph = implode(',', array_fill(0, count($rms), '?'));
                                try {
                                    $stmtNm = $pdo->prepare("SELECT no_rkm_medis, nm_pasien, no_tlp FROM pasien WHERE no_rkm_medis IN ($ph)");
                                    $stmtNm->execute($rms);
                                    foreach ($stmtNm->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
                                        $namaMap[$pr['no_rkm_medis']] = $pr;
                                    }
                                } catch (\Throwable $e) {
                                }
                            }
                            foreach ($collected['slots'] as $sl) {
                                $rm = $sl['no_rkm_medis'];
                                $pasienDetail[] = [
                                    'no_rkm_medis' => $rm,
                                    'nm_pasien'    => $namaMap[$rm]['nm_pasien'] ?? '-',
                                    'no_tlp'       => $namaMap[$rm]['no_tlp'] ?? '-',
                                    'sumber'       => $sl['sumber'],
                                    'ref'          => $sl['ref'],
                                ];
                            }
                        }
                        $results[] = [
                            'tanggal'   => $tgl,
                            'hari'      => $hari,
                            'kd_dokter' => $jr['kd_dokter'],
                            'nm_dokter' => $jr['nm_dokter'] ?: $jr['kd_dokter'],
                            'kd_poli'   => $jr['kd_poli'],
                            'nm_poli'   => $jr['nm_poli'] ?: $jr['kd_poli'],
                            'kuota'     => $kuota,
                            'terpakai'  => $terpakai,
                            'selisih'   => $terpakai - $kuota,
                            'pasien'    => $pasienDetail,
                        ];
                    }
                }
            }
            $curr = strtotime('+1 day', $curr);
            $daysChecked++;
        }

        return $results;
    }

    /**
     * Ambil daftar riwayat override Cito (read-only) untuk audit.
     */
    public static function getOverrideLogs(\PDO $pdo, int $limit = 100): array
    {
        self::ensureLogTable($pdo);
        $limit = max(1, min(500, $limit));
        try {
            $stmt = $pdo->prepare(
                "SELECT l.*, p.nm_pasien, d.nm_dokter, pol.nm_poli
                 FROM mlite_kuota_override_log l
                 LEFT JOIN pasien p ON p.no_rkm_medis = l.no_rkm_medis
                 LEFT JOIN dokter d ON d.kd_dokter = l.kd_dokter
                 LEFT JOIN poliklinik pol ON pol.kd_poli = l.kd_poli
                 ORDER BY l.id DESC
                 LIMIT {$limit}"
            );
            $stmt->execute();
            return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil peta prefix kode poli (kd_poli_rs => kd_poli_bpjs) untuk penyeragaman tampilan antrean.
     */
    public static function getPoliPrefixMap(\PDO $pdo): array
    {
        static $cachedMap = null;
        if (is_array($cachedMap)) {
            return $cachedMap;
        }
        $map = [];
        try {
            $stmt = $pdo->query("SELECT kd_poli_rs, kd_poli_bpjs FROM maping_poli_bpjs");
            if ($stmt) {
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $rs = trim((string)($r['kd_poli_rs'] ?? ''));
                    $bpjs = strtoupper(trim((string)($r['kd_poli_bpjs'] ?? '')));
                    if ($rs !== '' && $bpjs !== '') {
                        $map[$rs] = $bpjs;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        $cachedMap = $map;
        return $map;
    }

    /**
     * Seragamkan format tampilan nomor antrean antara Komputer RS & Mobile JKN (misal: KON-001).
     * Database tetap menyimpan 3 digit ('001'), sedangkan layar/bridging memakai format '{KODE_POLI}-{001}'.
     */
    public static function formatNomorAntrean(\PDO $pdo, string $kdPoli, string $noReg, string $kdPoliBpjs = ''): string
    {
        $raw = trim((string)$noReg);
        if ($raw === '') {
            return '';
        }
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return $raw;
        }
        $numPadded = sprintf('%03d', intval($digits));

        $prefix = strtoupper(trim((string)$kdPoliBpjs));
        $kdPoliClean = trim((string)$kdPoli);
        if ($prefix === '' && $kdPoliClean !== '') {
            $map = self::getPoliPrefixMap($pdo);
            if (isset($map[$kdPoliClean])) {
                $prefix = $map[$kdPoliClean];
            } else {
                // Jika yang dikirim sudah kode BPJS (3 huruf), cek apakah ada di value map
                $upperPoli = strtoupper($kdPoliClean);
                if (in_array($upperPoli, $map, true)) {
                    $prefix = $upperPoli;
                } else {
                    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kdPoliClean));
                }
            }
        }

        return $prefix !== '' ? ($prefix . '-' . $numPadded) : $numPadded;
    }

    /**
     * Daftarkan antrean BPJS (/antrean/add) dan booking SIMRS secara otomatis setelah Surat Kontrol terbit.
     */
    public static function daftarkanAntreanKontrolBPJS(\PDO $pdo, $settings, array $params): array
    {
        $noSurat = trim((string)($params['no_surat'] ?? ''));
        $tanggal = trim((string)($params['tanggal'] ?? ''));
        if ($noSurat === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return ['ok' => false, 'skipped' => true, 'message' => 'Parameter nomor surat atau tanggal kontrol tidak valid.'];
        }

        $ctx = self::resolveMapping($pdo, $params);
        $kdDokter = $ctx['kd_dokter'];
        $kdPoli = $ctx['kd_poli'];
        $kdDokterBpjs = $ctx['kd_dokter_bpjs'];
        $kdPoliBpjs = $ctx['kd_poli_bpjs'];

        $noRm = trim((string)($params['no_rkm_medis'] ?? ''));
        $noSep = trim((string)($params['no_sep'] ?? ''));
        $noKartu = trim((string)($params['no_kartu'] ?? ''));

        if ($noRm === '' && $noSep !== '') {
            $noRm = (string)(self::resolveNoRmFromSep($pdo, $noSep) ?? '');
        }
        if ($noRm === '' && $noKartu !== '') {
            try {
                $stRm = $pdo->prepare("SELECT no_rkm_medis FROM pasien WHERE no_peserta = ? LIMIT 1");
                $stRm->execute([$noKartu]);
                $noRm = (string)($stRm->fetchColumn() ?: '');
            } catch (\Throwable $e) {
            }
        }

        if ($noRm === '') {
            return ['ok' => false, 'skipped' => true, 'message' => 'Nomor rekam medis pasien tidak ditemukan untuk antrean otomatis.'];
        }

        // Ambil data pasien lengkap
        $pasien = [];
        try {
            $stPas = $pdo->prepare("SELECT no_rkm_medis, nm_pasien, no_ktp, no_peserta, no_tlp, tgl_daftar FROM pasien WHERE no_rkm_medis = ? LIMIT 1");
            $stPas->execute([$noRm]);
            $pasien = $stPas->fetch(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
        }

        if ($noKartu === '' && !empty($pasien['no_peserta'])) {
            $noKartu = trim((string)$pasien['no_peserta']);
        }
        $nik = trim((string)($pasien['no_ktp'] ?? ''));
        $noHp = trim((string)($pasien['no_tlp'] ?? ''));
        if ($noHp === '' || $noHp === '-') {
            $noHp = '081234567890';
        }
        $noHp = preg_replace('/[^0-9]/', '', $noHp);
        if (strlen($noHp) < 8) {
            $noHp = '081234567890';
        }
        $noHp = substr($noHp, 0, 13);

        // Cek jadwal dokter
        $hari = self::hariIndonesia($tanggal);
        $jamMulai = '08:00:00';
        $jamSelesai = '14:00:00';
        $kuotaJadwal = 0;
        try {
            $stJad = $pdo->prepare("SELECT jam_mulai, jam_selesai, kuota FROM jadwal WHERE kd_dokter = ? AND kd_poli = ? AND hari_kerja = ? LIMIT 1");
            $stJad->execute([$kdDokter, $kdPoli, $hari]);
            $jad = $stJad->fetch(\PDO::FETCH_ASSOC);
            if ($jad) {
                $jamMulai = !empty($jad['jam_mulai']) ? $jad['jam_mulai'] : $jamMulai;
                $jamSelesai = !empty($jad['jam_selesai']) ? $jad['jam_selesai'] : $jamSelesai;
                $kuotaJadwal = (int)($jad['kuota'] ?? 0);
            }
        } catch (\Throwable $e) {
        }

        // Cek apakah sudah ada booking_registrasi aktif untuk pasien & tanggal ini
        $existingBook = null;
        try {
            $stBk = $pdo->prepare("SELECT * FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status != 'Batal' LIMIT 1");
            $stBk->execute([$noRm, $tanggal]);
            $existingBook = $stBk->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
        }

        $kdPjBpjs = '';
        if ($settings) {
            $kdPjBpjs = trim((string)$settings->get('jkn_mobile.kd_pj_bpjs'));
        }
        if ($kdPjBpjs === '') {
            $kdPjBpjs = 'BPJ';
        }

        if ($existingBook && !empty($existingBook['no_reg'])) {
            $noReg = sprintf('%03d', intval(preg_replace('/\D/', '', (string)$existingBook['no_reg'])));
            // Update dokter/poli jika booking sebelumnya berbeda dokter/poli
            if (($existingBook['kd_dokter'] ?? '') !== $kdDokter || ($existingBook['kd_poli'] ?? '') !== $kdPoli) {
                $noReg = self::nextNoRegTerpadu($pdo, $kdDokter, $kdPoli, $tanggal, true);
                try {
                    $stUpdBk = $pdo->prepare("UPDATE booking_registrasi SET kd_dokter = ?, kd_poli = ?, no_reg = ?, kd_pj = ?, limit_reg = 1 WHERE no_rkm_medis = ? AND tanggal_periksa = ?");
                    $stUpdBk->execute([$kdDokter, $kdPoli, $noReg, $kdPjBpjs, $noRm, $tanggal]);
                } catch (\Throwable $e) {
                }
            }
        } else {
            $noReg = self::nextNoRegTerpadu($pdo, $kdDokter, $kdPoli, $tanggal, true);
            $noUrutInt = max(1, intval(preg_replace('/\D/', '', (string)$noReg)));
            $estBookInfo = self::hitungEstimasiDokter($pdo, $kdDokter, $kdPoli, $tanggal, $jamMulai, $jamSelesai, $kuotaJadwal, $noUrutInt, false);
            $jamEstBook = $estBookInfo['jam_est'];
            try {
                // Bersihkan baris Batal di tanggal sama agar PK (no_rkm_medis, tanggal_periksa) tidak bentrok
                $stDelBatal = $pdo->prepare("DELETE FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Batal'");
                $stDelBatal->execute([$noRm, $tanggal]);

                $stInsBk = $pdo->prepare(
                    "INSERT INTO booking_registrasi
                     (tanggal_booking, jam_booking, no_rkm_medis, tanggal_periksa, kd_dokter, kd_poli, no_reg, kd_pj, limit_reg, waktu_kunjungan, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'Belum')"
                );
                $stInsBk->execute([
                    date('Y-m-d'),
                    date('H:i:s'),
                    $noRm,
                    $tanggal,
                    $kdDokter,
                    $kdPoli,
                    $noReg,
                    $kdPjBpjs,
                    $tanggal . ' ' . $jamEstBook,
                ]);
            } catch (\Throwable $e) {
                error_log("daftarkanAntreanKontrolBPJS booking_registrasi error: " . $e->getMessage());
            }
        }

        $noUrutInt = max(1, intval(preg_replace('/\D/', '', (string)$noReg)));
        $estInfo = self::hitungEstimasiDokter($pdo, $kdDokter, $kdPoli, $tanggal, $jamMulai, $jamSelesai, $kuotaJadwal, $noUrutInt, false);
        $jamEst = $estInfo['jam_est'];
        $nomorAntrean = self::formatNomorAntrean($pdo, $kdPoli, $noReg, $kdPoliBpjs);

        $ppk = $settings ? trim((string)$settings->get('settings.ppk_bpjs')) : '';
        $poliCodeForKb = $kdPoliBpjs !== '' ? $kdPoliBpjs : $kdPoli;
        $kodebooking = $ppk . date('Ymd', strtotime($tanggal)) . $poliCodeForKb . $noReg . 'SK';

        // Cek apakah sudah ada kodebooking aktif di mlite_antrian_referensi
        $existingRef = null;
        try {
            $stRef = $pdo->prepare("SELECT * FROM mlite_antrian_referensi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND (status_kirim IS NULL OR status_kirim != 'Batal') LIMIT 1");
            $stRef->execute([$noRm, $tanggal]);
            $existingRef = $stRef->fetch(\PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
        }
        if ($existingRef && !empty($existingRef['kodebooking'])) {
            $kodebooking = $existingRef['kodebooking'];
        }

        // Hitung sisa kuota riil terkini
        $cekKuotaLatest = self::cek($pdo, [
            'kd_dokter'      => $kdDokter,
            'kd_poli'        => $kdPoli,
            'kd_dokter_bpjs' => $kdDokterBpjs,
            'kd_poli_bpjs'   => $kdPoliBpjs,
            'tanggal'        => $tanggal,
            'no_rkm_medis'   => $noRm,
            'per_dokter'     => true,
        ]);
        $kuotaTotal = !empty($cekKuotaLatest['kuota']) ? (int)$cekKuotaLatest['kuota'] : ($kuotaJadwal > 0 ? $kuotaJadwal : 30);
        $sisaKuotaRiil = !empty($cekKuotaLatest['dibatasi']) ? (int)$cekKuotaLatest['sisa'] : max(0, $kuotaTotal - $noUrutInt);

        $antrianBaseUrl = $settings ? trim((string)$settings->get('jkn_mobile.BpjsAntrianUrl')) : '';
        $consId = $settings ? trim((string)$settings->get('jkn_mobile.BpjsConsID')) : '';
        $secKey = $settings ? trim((string)$settings->get('jkn_mobile.BpjsSecretKey')) : '';
        $userKey = $settings ? trim((string)$settings->get('jkn_mobile.BpjsUserKey')) : '';

        $bpjsCode = null;
        $bpjsMsg = 'Konfigurasi Antrean BPJS belum lengkap';
        $statusKirim = 'Gagal';

        if ($antrianBaseUrl !== '' && $consId !== '' && $secKey !== '' && $kdDokterBpjs !== '' && $kdPoliBpjs !== '' && $noKartu !== '') {
            $nmPoliBpjs = $ctx['nm_poli'];
            $nmDokterBpjs = $ctx['nm_dokter'];
            try {
                $stNmP = $pdo->prepare("SELECT nm_poli_bpjs FROM maping_poli_bpjs WHERE kd_poli_bpjs = ? LIMIT 1");
                $stNmP->execute([$kdPoliBpjs]);
                $valP = $stNmP->fetchColumn();
                if ($valP) $nmPoliBpjs = $valP;

                $stNmD = $pdo->prepare("SELECT nm_dokter_bpjs FROM maping_dokter_dpjpvclaim WHERE kd_dokter_bpjs = ? LIMIT 1");
                $stNmD->execute([$kdDokterBpjs]);
                $valD = $stNmD->fetchColumn();
                if ($valD) $nmDokterBpjs = $valD;
            } catch (\Throwable $e) {
            }

            $payloadArr = [
                'kodebooking'      => $kodebooking,
                'jenispasien'      => 'JKN',
                'nomorkartu'       => $noKartu,
                'nik'              => $nik,
                'nohp'             => $noHp,
                'kodepoli'         => $kdPoliBpjs,
                'namapoli'         => $nmPoliBpjs,
                'pasienbaru'       => (!empty($pasien['tgl_daftar']) && $pasien['tgl_daftar'] === $tanggal) ? 1 : 0,
                'norm'             => $noRm,
                'tanggalperiksa'   => $tanggal,
                'kodedokter'       => (int)$kdDokterBpjs ?: $kdDokterBpjs,
                'namadokter'       => $nmDokterBpjs,
                'jampraktek'       => substr($jamMulai, 0, 5) . '-' . substr($jamSelesai, 0, 5),
                'jeniskunjungan'   => 3,
                'nomorreferensi'   => $noSurat,
                'nomorantrean'     => $nomorAntrean,
                'angkaantrean'     => $noUrutInt,
                'estimasidilayani' => strtotime($tanggal . ' ' . $jamEst) * 1000,
                'sisakuotajkn'     => $sisaKuotaRiil,
                'kuotajkn'         => $kuotaTotal,
                'sisakuotanonjkn'  => $sisaKuotaRiil,
                'kuotanonjkn'      => $kuotaTotal,
                'keterangan'       => 'Peserta harap hadir 30 menit lebih awal guna pencatatan administrasi.',
            ];

            $origTz = date_default_timezone_get();
            date_default_timezone_set('UTC');
            try {
                $tStamp = strval(time() - strtotime('1970-01-01 00:00:00'));
                $sig = base64_encode(hash_hmac('sha256', $consId . '&' . $tStamp, $secKey, true));
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, rtrim($antrianBaseUrl, '/') . '/antrean/add');
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payloadArr));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'X-cons-id: ' . $consId,
                    'X-timestamp: ' . $tStamp,
                    'X-signature: ' . $sig,
                    'user_key: ' . $userKey,
                    'Content-Type: application/json',
                ]);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
                curl_setopt($ch, CURLOPT_TIMEOUT, 12);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                $resp = curl_exec($ch);
                curl_close($ch);

                $resJson = json_decode((string)$resp, true);
                $bpjsCode = $resJson['metadata']['code'] ?? ($resJson['metaData']['code'] ?? null);
                $bpjsMsg = $resJson['metadata']['message'] ?? ($resJson['metaData']['message'] ?? 'Tidak ada respon dari server Antrean BPJS');
                if ($bpjsCode == 200 || $bpjsCode == 208) {
                    $statusKirim = 'Sudah';
                }
            } catch (\Throwable $e) {
                $bpjsMsg = $e->getMessage();
            } finally {
                date_default_timezone_set($origTz);
            }
        }

        // Simpan / perbarui mlite_antrian_referensi
        try {
            if ($existingRef) {
                $stUpdRef = $pdo->prepare(
                    "UPDATE mlite_antrian_referensi
                     SET nomor_referensi = ?, jenis_kunjungan = 3, status_kirim = ?, keterangan = ?
                     WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND kodebooking = ?"
                );
                $stUpdRef->execute([$noSurat, $statusKirim, ($bpjsCode . ': ' . $bpjsMsg), $noRm, $tanggal, $kodebooking]);
            } else {
                $stInsRef = $pdo->prepare(
                    "INSERT INTO mlite_antrian_referensi
                     (tanggal_periksa, no_rkm_medis, nomor_kartu, nomor_referensi, kodebooking, jenis_kunjungan, status_kirim, keterangan)
                     VALUES (?, ?, ?, ?, ?, 3, ?, ?)"
                );
                $stInsRef->execute([$tanggal, $noRm, $noKartu, $noSurat, $kodebooking, $statusKirim, ($bpjsCode . ': ' . $bpjsMsg)]);
            }
        } catch (\Throwable $e) {
            error_log("daftarkanAntreanKontrolBPJS referensi error: " . $e->getMessage());
        }

        return [
            'ok'           => ($statusKirim === 'Sudah'),
            'no_reg'       => $noReg,
            'nomorantrean' => $nomorAntrean,
            'kodebooking'  => $kodebooking,
            'bpjs_code'    => $bpjsCode,
            'bpjs_msg'     => $bpjsMsg,
        ];
    }

    /**
     * Batalkan antrean Mobile JKN & booking SIMRS terkait ketika Surat Kontrol BPJS dihapus.
     */
    public static function batalkanAntreanKontrolBPJS(\PDO $pdo, $settings, string $noSurat, string $alasan = 'Surat kontrol dibatalkan oleh petugas'): void
    {
        $noSurat = trim($noSurat);
        if ($noSurat === '') {
            return;
        }
        try {
            $stRef = $pdo->prepare("SELECT * FROM mlite_antrian_referensi WHERE nomor_referensi = ? AND (status_kirim IS NULL OR status_kirim != 'Batal')");
            $stRef->execute([$noSurat]);
            $refs = $stRef->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $antrianBaseUrl = $settings ? trim((string)$settings->get('jkn_mobile.BpjsAntrianUrl')) : '';
            $consId = $settings ? trim((string)$settings->get('jkn_mobile.BpjsConsID')) : '';
            $secKey = $settings ? trim((string)$settings->get('jkn_mobile.BpjsSecretKey')) : '';
            $userKey = $settings ? trim((string)$settings->get('jkn_mobile.BpjsUserKey')) : '';

            foreach ($refs as $ref) {
                $kb = trim((string)($ref['kodebooking'] ?? ''));
                if ($kb !== '' && $antrianBaseUrl !== '' && $consId !== '' && $secKey !== '') {
                    $origTz = date_default_timezone_get();
                    date_default_timezone_set('UTC');
                    try {
                        $tStamp = strval(time() - strtotime('1970-01-01 00:00:00'));
                        $sig = base64_encode(hash_hmac('sha256', $consId . '&' . $tStamp, $secKey, true));
                        $ch = curl_init();
                        curl_setopt($ch, CURLOPT_URL, rtrim($antrianBaseUrl, '/') . '/antrean/batal');
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['kodebooking' => $kb, 'keterangan' => $alasan]));
                        curl_setopt($ch, CURLOPT_HTTPHEADER, [
                            'X-cons-id: ' . $consId,
                            'X-timestamp: ' . $tStamp,
                            'X-signature: ' . $sig,
                            'user_key: ' . $userKey,
                            'Content-Type: application/json',
                        ]);
                        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_exec($ch);
                        curl_close($ch);
                    } catch (\Throwable $e) {
                    } finally {
                        date_default_timezone_set($origTz);
                    }
                }

                $pdo->prepare("UPDATE mlite_antrian_referensi SET status_kirim = 'Batal', keterangan = ? WHERE kodebooking = ?")
                    ->execute([$alasan, $kb]);

                if (!empty($ref['no_rkm_medis']) && !empty($ref['tanggal_periksa'])) {
                    $pdo->prepare("UPDATE booking_registrasi SET status = 'Batal' WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Belum'")
                        ->execute([$ref['no_rkm_medis'], $ref['tanggal_periksa']]);
                }
            }
        } catch (\Throwable $e) {
            error_log("batalkanAntreanKontrolBPJS error: " . $e->getMessage());
        }
    }

    /**
     * Bersihkan sisa booking_registrasi internal (status 'Belum' tanpa kodebooking M-JKN aktif)
     * saat petugas memilih mode 'mandiri' agar pasien dapat mendaftar mandiri via Mobile JKN.
     */
    public static function bersihkanBookingMandiri(\PDO $pdo, string $noRm, string $tanggal): void
    {
        $noRm = trim($noRm);
        $tanggal = trim($tanggal);
        if ($noRm === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return;
        }
        try {
            $stBk = $pdo->prepare("SELECT no_rkm_medis FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Belum' LIMIT 1");
            $stBk->execute([$noRm, $tanggal]);
            if (!$stBk->fetchColumn()) {
                return;
            }
            $stRef = $pdo->prepare("SELECT kodebooking FROM mlite_antrian_referensi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND (status_kirim IS NULL OR status_kirim != 'Batal') LIMIT 1");
            $stRef->execute([$noRm, $tanggal]);
            $kb = trim((string)($stRef->fetchColumn() ?: ''));
            if ($kb === '') {
                $pdo->prepare("DELETE FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Belum'")
                    ->execute([$noRm, $tanggal]);
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Cari dan batalkan Surat Kontrol BPJS (VClaim + tabel lokal) dan SKDP internal
     * milik pasien pada tanggal kontrol tertentu (mis. saat dibatalkan dari menu Jadwal Dokter HFIS).
     */
    public static function batalkanKontrolTerkaitPasien(
        \PDO $pdo,
        $settings,
        string $noRm,
        string $tanggal,
        string $kodebooking = '',
        string $noSuratHint = '',
        string $userName = 'Admin'
    ): array {
        $deletedSurkon = [];
        $cancelledSkdp = 0;
        $warnings = [];

        $noRm = trim($noRm);
        $tanggal = trim($tanggal);
        $kodebooking = trim($kodebooking);
        $noSuratHint = trim($noSuratHint);

        $surkonCandidates = [];
        if ($noSuratHint !== '') {
            $surkonCandidates[$noSuratHint] = true;
        }
        if ($kodebooking !== '') {
            try {
                $stRef = $pdo->prepare("SELECT nomor_referensi FROM mlite_antrian_referensi WHERE kodebooking = ? LIMIT 1");
                $stRef->execute([$kodebooking]);
                $noRef = trim((string)($stRef->fetchColumn() ?: ''));
                if ($noRef !== '' && stripos($noRef, 'K') !== false) {
                    $chkSk = $pdo->prepare("SELECT no_surat FROM bridging_surat_kontrol_bpjs WHERE no_surat = ? LIMIT 1");
                    $chkSk->execute([$noRef]);
                    if ($chkSk->fetchColumn()) {
                        $surkonCandidates[$noRef] = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($noRm !== '' && $noRm !== '-' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            try {
                $stSk = $pdo->prepare(
                    "SELECT DISTINCT k.no_surat
                     FROM bridging_surat_kontrol_bpjs k
                     LEFT JOIN bridging_sep s ON s.no_sep = k.no_sep
                     LEFT JOIN reg_periksa r ON r.no_rawat = s.no_rawat
                     LEFT JOIN pasien p ON p.no_peserta = s.no_kartu AND s.no_kartu != '' AND s.no_kartu != '-'
                     LEFT JOIN bridging_sep_internal si ON si.no_sep = k.no_sep
                     LEFT JOIN reg_periksa ri ON ri.no_rawat = si.no_rawat
                     LEFT JOIN pasien pi ON pi.no_peserta = si.no_kartu AND si.no_kartu != '' AND si.no_kartu != '-'
                     WHERE k.tgl_rencana = ?
                       AND ? IN (
                         NULLIF(NULLIF(s.nomr,''),'-'),
                         NULLIF(NULLIF(si.nomr,''),'-'),
                         NULLIF(r.no_rkm_medis,''),
                         NULLIF(ri.no_rkm_medis,''),
                         p.no_rkm_medis,
                         pi.no_rkm_medis
                       )"
                );
                $stSk->execute([$tanggal, $noRm]);
                foreach ($stSk->fetchAll(\PDO::FETCH_COLUMN) as $ns) {
                    $ns = trim((string)$ns);
                    if ($ns !== '') {
                        $surkonCandidates[$ns] = true;
                    }
                }
            } catch (\Throwable $e) {
            }

            // Batalkan juga SKDP internal (jika ada) pada tanggal kontrol tersebut
            try {
                $stUpdSkdp = $pdo->prepare(
                    "UPDATE skdp_bpjs SET status = 'Batal Periksa'
                     WHERE no_rkm_medis = ? AND DATE(tanggal_datang) = ? AND status = 'Menunggu'"
                );
                $stUpdSkdp->execute([$noRm, $tanggal]);
                $cancelledSkdp = $stUpdSkdp->rowCount();
            } catch (\Throwable $e) {
            }
        }

        if (!empty($surkonCandidates)) {
            $consId = $settings ? trim((string)$settings->get('settings.BpjsConsID')) : '';
            $secKey = $settings ? trim((string)$settings->get('settings.BpjsSecretKey')) : '';
            $userKey = $settings ? trim((string)$settings->get('settings.BpjsUserKey')) : '';
            $apiUrl = $settings ? trim((string)$settings->get('settings.BpjsApiUrl')) : '';

            foreach (array_keys($surkonCandidates) as $noSurat) {
                $canDeleteLocal = false;
                if ($consId !== '' && $secKey !== '' && $apiUrl !== '' && class_exists('\Systems\Lib\BpjsService')) {
                    $origTz = date_default_timezone_get();
                    date_default_timezone_set('UTC');
                    try {
                        $tStamp = strval(time());
                        $payload = json_encode([
                            'request' => [
                                't_suratkontrol' => [
                                    'noSuratKontrol' => $noSurat,
                                    'user'           => $userName ?: 'Admin',
                                ]
                            ]
                        ]);
                        $out = \Systems\Lib\BpjsService::delete(
                            rtrim($apiUrl, '/') . '/RencanaKontrol/Delete',
                            $payload,
                            $consId,
                            $secKey,
                            $userKey,
                            $tStamp
                        );
                        $json = json_decode((string)$out, true);
                        $bpCode = $json['metaData']['code'] ?? ($json['metadata']['code'] ?? null);
                        $bpMsg = (string)($json['metaData']['message'] ?? ($json['metadata']['message'] ?? ''));
                        if ($bpCode == 200 || stripos($bpMsg, 'tidak ditemukan') !== false || stripos($bpMsg, 'sudah') !== false) {
                            $canDeleteLocal = true;
                        } else {
                            $warnings[] = 'Surat Kontrol ' . $noSurat . ' BPJS: ' . ($bpMsg ?: 'Gagal hapus VClaim');
                        }
                    } catch (\Throwable $e) {
                        $warnings[] = 'Surat Kontrol ' . $noSurat . ': ' . $e->getMessage();
                    } finally {
                        date_default_timezone_set($origTz);
                    }
                } else {
                    $canDeleteLocal = true;
                }

                if ($canDeleteLocal) {
                    try {
                        $pdo->prepare("DELETE FROM bridging_surat_kontrol_bpjs WHERE no_surat = ?")->execute([$noSurat]);
                        $deletedSurkon[] = $noSurat;
                    } catch (\Throwable $e) {
                    }
                }
            }
        }

        return [
            'deleted_surkon' => $deletedSurkon,
            'cancelled_skdp' => $cancelledSkdp,
            'warnings'       => $warnings,
        ];
    }

    /** Flag per-request agar CREATE TABLE mlite_pendaftaran_log cukup dijalankan sekali */
    private static bool $pendaftaranLogReady = false;

    /**
     * Cek sebelum menembak POST `antrean/add` ke BPJS apakah pasien sudah memiliki antrean aktif
     * (baik di `mlite_antrian_referensi` lokal maupun di server BPJS `antrean/pendaftaran/tanggal/...`)
     * agar tidak tercipta kodebooking ganda (Mobile JKN + Loket Hari H) untuk pasien yang sama.
     */
    public static function findExistingActiveBookingForAntreanAdd(
        \PDO $pdo,
        string $tanggal,
        string $noRm,
        string $noKartu = '',
        string $kdPoliBpjs = ''
    ): ?array {
        $tanggal = trim($tanggal);
        $noRm = trim($noRm);
        $noKartu = trim($noKartu);
        $kdPoliBpjs = strtoupper(trim($kdPoliBpjs));
        $hasRm = ($noRm !== '' && $noRm !== '-');
        $hasNoka = ($noKartu !== '' && $noKartu !== '0' && $noKartu !== '-');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || (!$hasRm && !$hasNoka)) {
            return null;
        }

        $noRmNorm = $hasRm ? (ltrim($noRm, '0') ?: $noRm) : '';

        $batalList = [];
        try {
            $stB = $pdo->query("SELECT kodebooking FROM mlite_antrian_referensi_batal");
            if ($stB) {
                $batalList = array_flip($stB->fetchAll(\PDO::FETCH_COLUMN));
            }
        } catch (\Throwable $e) {
        }

        $allBpjsPoliCodes = [];
        if ($kdPoliBpjs !== '') {
            try {
                $stAllP = $pdo->query("SELECT DISTINCT kd_poli_bpjs FROM maping_poli_bpjs WHERE kd_poli_bpjs != ''");
                if ($stAllP) {
                    foreach ($stAllP->fetchAll(\PDO::FETCH_COLUMN) as $bpCode) {
                        $bpCode = strtoupper(trim((string)$bpCode));
                        if ($bpCode !== '') {
                            $allBpjsPoliCodes[$bpCode] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        // 1. Cek di mlite_antrian_referensi lokal pada tanggal yang sama (dengan isolasi poli)
        try {
            $stRef = $pdo->prepare(
                "SELECT kodebooking, no_rkm_medis, nomor_kartu, nomor_referensi, jenis_kunjungan, status_kirim
                 FROM mlite_antrian_referensi
                 WHERE tanggal_periksa = ? AND (status_kirim IS NULL OR status_kirim != 'Batal')"
            );
            $stRef->execute([$tanggal]);
            $bpjsKbPoliMap = null;
            foreach ($stRef->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $kb = trim((string)($r['kodebooking'] ?? ''));
                if ($kb === '' || isset($batalList[$kb])) {
                    continue;
                }
                $rRm = trim((string)($r['no_rkm_medis'] ?? ''));
                $rRmNorm = ($rRm !== '' && $rRm !== '-') ? (ltrim($rRm, '0') ?: $rRm) : '';
                $rNoka = trim((string)($r['nomor_kartu'] ?? ''));
                $matchRm = ($hasRm && ($rRm === $noRm || ($rRmNorm !== '' && $rRmNorm === $noRmNorm)));
                $matchNoka = ($hasNoka && $rNoka === $noKartu);
                if (!$matchRm && !$matchNoka) {
                    continue;
                }

                // Pastikan kodebooking lokal tidak milik poli lain pada kunjungan rujukan internal hari yang sama
                if ($kdPoliBpjs !== '') {
                    $kbUpper = strtoupper($kb);
                    if (strpos($kbUpper, $kdPoliBpjs) === false) {
                        $belongsOtherPoli = false;
                        foreach ($allBpjsPoliCodes as $otherBp => $_u) {
                            if ($otherBp !== $kdPoliBpjs && strpos($kbUpper, $otherBp) !== false) {
                                $belongsOtherPoli = true;
                                break;
                            }
                        }
                        if (!$belongsOtherPoli && ctype_digit($kb)) {
                            if ($bpjsKbPoliMap === null) {
                                $bpjsKbPoliMap = [];
                                foreach (self::fetchBpjsAntreanList($pdo, $tanggal) as $baRow) {
                                    $bKb = trim((string)($baRow['kodebooking'] ?? ''));
                                    $bPol = strtoupper(trim((string)($baRow['kodepoli'] ?? '')));
                                    if ($bKb !== '' && $bPol !== '') {
                                        $bpjsKbPoliMap[$bKb] = $bPol;
                                    }
                                }
                            }
                            if (isset($bpjsKbPoliMap[$kb]) && $bpjsKbPoliMap[$kb] !== $kdPoliBpjs) {
                                $belongsOtherPoli = true;
                            }
                        }
                        if ($belongsOtherPoli) {
                            continue;
                        }
                    }
                }

                return [
                    'source'          => 'local',
                    'kodebooking'     => $kb,
                    'nomor_referensi' => trim((string)($r['nomor_referensi'] ?? '')),
                    'jenis_kunjungan' => (string)($r['jenis_kunjungan'] ?? '1'),
                    'sumberdata'      => 'SIMRS / Mobile JKN',
                    'noantrean'       => '',
                ];
            }
        } catch (\Throwable $e) {
        }

        // 2. Cek langsung ke server BPJS (antrean/pendaftaran/tanggal/...)
        if ($hasRm || $hasNoka) {
            $ctxCheck = [
                'poli_bpjs_list'   => $kdPoliBpjs !== '' ? [$kdPoliBpjs] : [],
                'dokter_bpjs_list' => [],
            ];
            $ba = self::findBpjsAntreanServerSlot($pdo, $ctxCheck, $tanggal, $hasRm ? $noRm : '', false, $hasNoka ? $noKartu : '');
            if ($ba && !empty($ba['kodebooking'])) {
                return [
                    'source'          => 'bpjs',
                    'kodebooking'     => trim((string)$ba['kodebooking']),
                    'nomor_referensi' => trim((string)($ba['nomorreferensi'] ?? '')),
                    'jenis_kunjungan' => (string)($ba['jeniskunjungan'] ?? '1'),
                    'sumberdata'      => trim((string)($ba['sumberdata'] ?? 'Mobile JKN')),
                    'noantrean'       => trim((string)($ba['noantrean'] ?? '')),
                ];
            }
        }

        return null;
    }

    /**
     * Pastikan tabel audit pendaftar (`mlite_pendaftaran_log`) tersedia untuk melacak user/petugas
     * yang mendaftarkan pasien di setiap jalur pendaftaran.
     */
    public static function ensurePendaftaranLogTable(\PDO $pdo): void
    {
        if (self::$pendaftaranLogReady) {
            return;
        }
        // Jangan jalankan DDL (CREATE TABLE) di dalam transaksi MySQL aktif karena memicu implicit commit
        try {
            if ($pdo->inTransaction()) {
                return;
            }
        } catch (\Throwable $e) {
        }
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `mlite_pendaftaran_log` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `created_at` DATETIME NOT NULL,
                    `tanggal_periksa` DATE NOT NULL,
                    `no_rawat` VARCHAR(30) DEFAULT '',
                    `no_rkm_medis` VARCHAR(20) DEFAULT '',
                    `kodebooking` VARCHAR(60) DEFAULT '',
                    `kd_poli` VARCHAR(20) DEFAULT '',
                    `kd_dokter` VARCHAR(30) DEFAULT '',
                    `sumber` VARCHAR(60) NOT NULL,
                    `username` VARCHAR(60) DEFAULT '',
                    `nama_user` VARCHAR(120) DEFAULT '',
                    `keterangan` VARCHAR(255) DEFAULT '',
                    INDEX `idx_tgl_rm` (`tanggal_periksa`, `no_rkm_medis`),
                    INDEX `idx_kb` (`kodebooking`),
                    INDEX `idx_norawat` (`no_rawat`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            self::$pendaftaranLogReady = true;
        } catch (\Throwable $e) {
        }
    }

    /**
     * Catat user/petugas atau jalur yang mendaftarkan pasien (tidak akan melempar error ke caller).
     */
    public static function logPendaftaran(\PDO $pdo, array $data): void
    {
        try {
            self::ensurePendaftaranLogTable($pdo);
            $username = trim((string)($data['username'] ?? ''));
            $namaUser = trim((string)($data['nama_user'] ?? ''));
            if ($namaUser === '' && $username !== '' && !in_array($username, ['mobile_jkn', 'anjungan', 'apam'], true)) {
                try {
                    $stU = $pdo->prepare("SELECT fullname FROM mlite_users WHERE username = ? LIMIT 1");
                    $stU->execute([$username]);
                    $fn = trim((string)($stU->fetchColumn() ?: ''));
                    if ($fn !== '') {
                        $namaUser = $fn;
                    }
                } catch (\Throwable $eU) {
                }
            }
            $st = $pdo->prepare(
                "INSERT INTO `mlite_pendaftaran_log`
                 (`created_at`, `tanggal_periksa`, `no_rawat`, `no_rkm_medis`, `kodebooking`, `kd_poli`, `kd_dokter`, `sumber`, `username`, `nama_user`, `keterangan`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $st->execute([
                date('Y-m-d H:i:s'),
                substr(trim((string)($data['tanggal_periksa'] ?? date('Y-m-d'))), 0, 10),
                substr(trim((string)($data['no_rawat'] ?? '')), 0, 30),
                substr(trim((string)($data['no_rkm_medis'] ?? '')), 0, 20),
                substr(trim((string)($data['kodebooking'] ?? '')), 0, 60),
                substr(trim((string)($data['kd_poli'] ?? '')), 0, 20),
                substr(trim((string)($data['kd_dokter'] ?? '')), 0, 30),
                substr(trim((string)($data['sumber'] ?? 'SIMRS')), 0, 60),
                substr($username, 0, 60),
                substr($namaUser !== '' ? $namaUser : $username, 0, 120),
                substr(trim((string)($data['keterangan'] ?? '')), 0, 255),
            ]);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Ambil peta informasi petugas/user pendaftar pada tanggal tertentu dari `mlite_pendaftaran_log`
     * dengan fallback ke `bridging_sep.user` dan `mlite_kuota_override_log` untuk data lama.
     */
    public static function getPendaftaranUsersByDate(\PDO $pdo, string $tanggal): array
    {
        $byKb = [];
        $bySurkon = [];
        $byRawat = [];
        $byRm = [];

        $usersMap = [];
        $usersMapLower = [];
        try {
            $stUsers = $pdo->query("SELECT username, fullname FROM mlite_users");
            if ($stUsers) {
                foreach ($stUsers->fetchAll(\PDO::FETCH_ASSOC) as $u) {
                    $un = trim((string)($u['username'] ?? ''));
                    if ($un !== '') {
                        $full = trim((string)($u['fullname'] ?? '')) ?: $un;
                        $usersMap[$un] = $full;
                        $usersMapLower[strtolower($un)] = $full;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $classifyRole = static function (string $sumber): string {
            if (
                stripos($sumber, 'Ubah Dokter') !== false
                || stripos($sumber, 'Edit Rawat Jalan') !== false
                || stripos($sumber, 'Rujuk Poli') !== false
            ) {
                return 'transfer';
            }
            if (
                stripos($sumber, 'Tandai Hadir') !== false
                || stripos($sumber, 'SEP VClaim') !== false
                || stripos($sumber, 'VClaim Kirim Antrean') !== false
                || stripos($sumber, 'SEP Mandiri') !== false
            ) {
                return 'followup';
            }
            return 'primary';
        };

        $stripTrailingNip = static function (string $name): string {
            $clean = preg_replace('/\s*\(\d{8,}\)\s*$/', '', trim($name));
            return $clean !== null ? trim($clean) : trim($name);
        };

        $registerEntry = static function (array &$target, string $key, array $entry, string $role = 'primary'): void {
            $key = trim($key);
            if ($key === '' || $key === '-') {
                return;
            }
            if (!isset($target[$key])) {
                $target[$key] = $entry + ['_role' => $role];
                return;
            }
            $existing = $target[$key];
            $existingRole = $existing['_role'] ?? 'followup';
            if ($role === 'transfer') {
                // Pemindahan dokter/poli menimpa pendaftar utama agar jelas siapa yang memindahkan ke dokter tujuan
                if ($existingRole !== 'transfer' && !empty($existing['label']) && strcasecmp($existing['username'] ?? '', $entry['username'] ?? '') !== 0) {
                    $entry['sumber'] .= ' (Awal: ' . $existing['label'] . ')';
                }
                $target[$key] = $entry + ['_role' => 'transfer'];
                return;
            }
            if ($role === 'primary' && $existingRole === 'followup') {
                $target[$key] = $entry + ['_role' => 'primary'];
                return;
            }
            if ($role === 'followup' && $existingRole !== 'followup') {
                // Jangan timpa pendaftar awal (Loket/Mobile JKN/Booking); cukup tempel info tindak lanjut jika user berbeda
                $tag = stripos($entry['sumber'] ?? '', 'Hadir') !== false ? 'Hadir' : 'SEP';
                $lbl = trim((string)($entry['label'] ?? ''));
                if ($lbl !== '' && strcasecmp((string)($existing['username'] ?? ''), (string)($entry['username'] ?? '')) !== 0) {
                    $note = $tag . ': ' . $lbl;
                    if (stripos((string)($existing['sumber'] ?? ''), $note) === false) {
                        $target[$key]['sumber'] = trim($existing['sumber'] . ' • ' . $note, ' •');
                    }
                }
            }
        };

        // 1. Data audit utama dari mlite_pendaftaran_log
        try {
            $stLog = $pdo->prepare(
                "SELECT no_rawat, no_rkm_medis, kodebooking, sumber, username, nama_user, created_at
                 FROM mlite_pendaftaran_log
                 WHERE tanggal_periksa = ?
                 ORDER BY id ASC"
            );
            $stLog->execute([$tanggal]);
            foreach ($stLog->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $un = trim((string)($r['username'] ?? ''));
                $nm = trim((string)($r['nama_user'] ?? ''));
                if ($nm === '' && $un !== '') {
                    $nm = $usersMap[$un] ?? ($usersMapLower[strtolower($un)] ?? '');
                }
                $sumberStr = trim((string)($r['sumber'] ?? ''));
                $label = $nm !== '' ? $nm : ($un !== '' ? $un : ($sumberStr !== '' ? $sumberStr : '-'));
                if ($nm !== '' || (!in_array($un, ['mobile_jkn', 'anjungan', 'apam'], true) && !ctype_digit($un))) {
                    $label = $stripTrailingNip($label);
                }
                if ($label === '') {
                    $label = $un !== '' ? $un : ($sumberStr !== '' ? $sumberStr : '-');
                }
                $kbVal = trim((string)($r['kodebooking'] ?? ''));
                $entry = [
                    'label'      => $label,
                    'sumber'     => $sumberStr,
                    'username'   => $un,
                    'waktu'      => substr((string)($r['created_at'] ?? ''), 11, 5),
                    'created_at' => trim((string)($r['created_at'] ?? '')),
                ];

                // Surat Kontrol Mandiri (belum menjadi antrean) disimpan di by_surkon agar tidak mengotori by_rm kunjungan aktual
                $isSurkonOnly = (
                    (stripos($sumberStr, 'Mandiri') !== false && stripos($sumberStr, 'Anjungan') === false)
                    || (
                        stripos($sumberStr, 'Surat Kontrol') !== false
                        && stripos($sumberStr, 'Otomatis') === false
                        && $kbVal !== ''
                        && stripos($kbVal, 'MJKN') === false
                        && !preg_match('/SK$/i', $kbVal)
                    )
                );
                if ($isSurkonOnly) {
                    $registerEntry($bySurkon, $kbVal, $entry, 'primary');
                    continue;
                }

                $role = $classifyRole($sumberStr);
                $registerEntry($byKb, $kbVal, $entry, $role);
                $registerEntry($byRawat, (string)($r['no_rawat'] ?? ''), $entry, $role);
                $rm = trim((string)($r['no_rkm_medis'] ?? ''));
                if ($rm !== '' && $rm !== '-') {
                    $registerEntry($byRm, $rm, $entry, $role);
                    $registerEntry($byRm, ltrim($rm, '0') ?: $rm, $entry, $role);
                }
            }
        } catch (\Throwable $e) {
        }

        // 2. Fallback: mlite_kuota_override_log
        try {
            $stOv = $pdo->prepare(
                "SELECT no_rawat, no_rkm_medis, username, modul, created_at
                 FROM mlite_kuota_override_log
                 WHERE tanggal_periksa = ?
                 ORDER BY id DESC"
            );
            $stOv->execute([$tanggal]);
            foreach ($stOv->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $un = trim((string)($r['username'] ?? ''));
                if ($un === '') {
                    continue;
                }
                $nm = $usersMap[$un] ?? ($usersMapLower[strtolower($un)] ?? $un);
                $labelOv = $stripTrailingNip((string)$nm) ?: $un;
                $entry = [
                    'label'      => $labelOv,
                    'sumber'     => 'Override Cito (' . ($r['modul'] ?? '') . ')',
                    'username'   => $un,
                    'waktu'      => substr((string)($r['created_at'] ?? ''), 11, 5),
                    'created_at' => trim((string)($r['created_at'] ?? '')),
                ];
                $registerEntry($byRawat, (string)($r['no_rawat'] ?? ''), $entry, 'primary');
                $rm = trim((string)($r['no_rkm_medis'] ?? ''));
                if ($rm !== '' && $rm !== '-') {
                    $registerEntry($byRm, $rm, $entry, 'primary');
                    $registerEntry($byRm, ltrim($rm, '0') ?: $rm, $entry, 'primary');
                }
            }
        } catch (\Throwable $e) {
        }

        // 3. Fallback untuk data yang sudah ada sebelumnya: user pembuat SEP pada bridging_sep
        foreach (['bridging_sep', 'bridging_sep_internal'] as $sepTbl) {
            try {
                $stSep = $pdo->prepare("SELECT no_rawat, nomr, `user` FROM `{$sepTbl}` WHERE tglsep = ?");
                $stSep->execute([$tanggal]);
                foreach ($stSep->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $usr = trim((string)($r['user'] ?? ''));
                    if ($usr === '' || $usr === '-') {
                        continue;
                    }
                    $nm = $usersMap[$usr] ?? ($usersMapLower[strtolower($usr)] ?? $usr);
                    $labelSep = $stripTrailingNip((string)$nm) ?: $usr;
                    $entry = [
                        'label'      => $labelSep,
                        'sumber'     => 'SEP VClaim',
                        'username'   => $usr,
                        'waktu'      => '',
                        'created_at' => '',
                    ];
                    $registerEntry($byRawat, (string)($r['no_rawat'] ?? ''), $entry, 'followup');
                    $rm = trim((string)($r['nomr'] ?? ''));
                    if ($rm !== '' && $rm !== '-') {
                        $registerEntry($byRm, $rm, $entry, 'followup');
                        $registerEntry($byRm, ltrim($rm, '0') ?: $rm, $entry, 'followup');
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return [
            'by_kb'     => $byKb,
            'by_surkon' => $bySurkon,
            'by_rawat'  => $byRawat,
            'by_rm'     => $byRm,
        ];
    }

    /**
     * Tautkan otomatis calon pasien baru Mobile JKN (staging `TMP...`) dengan No. RM resmi
     * saat petugas menerbitkan No. RM dari menu Pasien atau mendaftarkan di Rawat Jalan/OD.
     */
    public static function syncStagingPasienBaruByOfficialRm(
        \PDO $pdo,
        string $noRmResmi,
        string $noPeserta = '',
        string $noKtp = '',
        string $verifiedBy = '',
        bool $createBookingReg = true
    ): array {
        $result = [
            'matched'          => false,
            'temp_norm'        => '',
            'bookings_linked'  => 0,
            'no_reg_inherited' => '',
            'kd_poli'          => '',
            'tanggal_periksa'  => '',
        ];

        $noRmResmi = trim($noRmResmi);
        if ($noRmResmi === '' || $noRmResmi === '-' || stripos($noRmResmi, 'TMP') === 0) {
            return $result;
        }

        $noPeserta = trim($noPeserta);
        $noKtp = trim($noKtp);

        if ($noPeserta === '' || $noPeserta === '-' || $noKtp === '' || $noKtp === '-') {
            try {
                $stPat = $pdo->prepare("SELECT no_peserta, no_ktp FROM pasien WHERE no_rkm_medis = ? LIMIT 1");
                $stPat->execute([$noRmResmi]);
                $pat = $stPat->fetch(\PDO::FETCH_ASSOC);
                if ($pat) {
                    if ($noPeserta === '' || $noPeserta === '-') {
                        $noPeserta = trim((string)($pat['no_peserta'] ?? ''));
                    }
                    if ($noKtp === '' || $noKtp === '-') {
                        $noKtp = trim((string)($pat['no_ktp'] ?? ''));
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $validNoka = ($noPeserta !== '' && $noPeserta !== '-' && !preg_match('/^0+$/', $noPeserta) && strlen($noPeserta) >= 8);
        $validNik = ($noKtp !== '' && $noKtp !== '-' && !preg_match('/^0+$/', $noKtp) && strlen($noKtp) >= 8);
        if (!$validNoka && !$validNik) {
            return $result;
        }

        try {
            $conds = [];
            $binds = [];
            if ($validNoka) {
                $conds[] = "no_peserta = ?";
                $binds[] = $noPeserta;
            }
            if ($validNik) {
                $conds[] = "no_ktp = ?";
                $binds[] = $noKtp;
            }
            $stFind = $pdo->prepare(
                "SELECT * FROM mlite_jkn_pasien_baru
                 WHERE status_verifikasi != 'Batal' AND (" . implode(' OR ', $conds) . ")
                 ORDER BY id DESC LIMIT 1"
            );
            $stFind->execute($binds);
            $staging = $stFind->fetch(\PDO::FETCH_ASSOC);
            if (!$staging || empty($staging['temp_norm'])) {
                return $result;
            }

            $existingResmi = trim((string)($staging['no_rkm_medis_resmi'] ?? ''));
            if ($existingResmi !== '' && $existingResmi !== '-' && $existingResmi !== $noRmResmi) {
                return $result;
            }

            $tempNorm = trim((string)$staging['temp_norm']);
            $result['matched'] = true;
            $result['temp_norm'] = $tempNorm;

            if (($staging['status_verifikasi'] ?? '') !== 'Terverifikasi' || $existingResmi === '' || $existingResmi === '-') {
                $verUser = trim($verifiedBy) ?: 'auto_sync';
                $pdo->prepare(
                    "UPDATE mlite_jkn_pasien_baru
                     SET status_verifikasi = 'Terverifikasi',
                         no_rkm_medis_resmi = ?,
                         verified_by = COALESCE(NULLIF(verified_by, ''), ?),
                         verified_at = COALESCE(verified_at, NOW())
                     WHERE id = ?"
                )->execute([$noRmResmi, $verUser, $staging['id']]);
            }

            try {
                $pdo->prepare("UPDATE mlite_antrian_referensi SET no_rkm_medis = ? WHERE no_rkm_medis = ?")
                    ->execute([$noRmResmi, $tempNorm]);
            } catch (\Throwable $eRef) {
            }
            try {
                $pdo->prepare("UPDATE mlite_pendaftaran_log SET no_rkm_medis = ? WHERE no_rkm_medis = ?")
                    ->execute([$noRmResmi, $tempNorm]);
            } catch (\Throwable $eLog) {
            }

            try {
                $stBk = $pdo->prepare("SELECT * FROM mlite_jkn_booking_baru WHERE temp_norm = ? AND status = 'Belum' ORDER BY id ASC");
                $stBk->execute([$tempNorm]);
                $bkRows = $stBk->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($bkRows as $bk) {
                    $tglPeriksa = trim((string)($bk['tanggal_periksa'] ?? ''));
                    if ($tglPeriksa === '') {
                        continue;
                    }
                    $hasReg = false;
                    try {
                        $stRegChk = $pdo->prepare(
                            "SELECT no_reg FROM reg_periksa WHERE no_rkm_medis = ? AND tgl_registrasi = ? AND stts != 'Batal' LIMIT 1"
                        );
                        $stRegChk->execute([$noRmResmi, $tglPeriksa]);
                        $hasReg = (bool)$stRegChk->fetchColumn();
                    } catch (\Throwable $eR) {
                    }

                    $linkedNow = false;
                    if ($createBookingReg) {
                        try {
                            $stDelBatal = $pdo->prepare("DELETE FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Batal'");
                            $stDelBatal->execute([$noRmResmi, $tglPeriksa]);

                            $stBkChk = $pdo->prepare("SELECT no_reg FROM booking_registrasi WHERE no_rkm_medis = ? AND tanggal_periksa = ? LIMIT 1");
                            $stBkChk->execute([$noRmResmi, $tglPeriksa]);
                            $bkExists = $stBkChk->fetchColumn();
                            if (!$bkExists) {
                                $pdo->prepare(
                                    "INSERT INTO booking_registrasi
                                     (tanggal_booking, jam_booking, no_rkm_medis, tanggal_periksa, kd_dokter, kd_poli, no_reg, kd_pj, limit_reg, waktu_kunjungan, status)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)"
                                )->execute([
                                    $bk['tanggal_booking'] ?: date('Y-m-d'),
                                    $bk['jam_booking'] ?: date('H:i:s'),
                                    $noRmResmi,
                                    $tglPeriksa,
                                    $bk['kd_dokter'],
                                    $bk['kd_poli'],
                                    $bk['no_reg'],
                                    $bk['kd_pj'] ?: 'BPJ',
                                    $bk['waktu_kunjungan'] ?: ($tglPeriksa . ' 08:00:00'),
                                    $hasReg ? 'Terdaftar' : 'Belum',
                                ]);
                            } elseif ($hasReg) {
                                $pdo->prepare("UPDATE booking_registrasi SET status = 'Terdaftar' WHERE no_rkm_medis = ? AND tanggal_periksa = ? AND status = 'Belum'")
                                    ->execute([$noRmResmi, $tglPeriksa]);
                            }
                            $pdo->prepare("UPDATE mlite_jkn_booking_baru SET status = 'Terdaftar' WHERE id = ?")->execute([$bk['id']]);
                            $linkedNow = true;
                        } catch (\Throwable $eB) {
                        }
                    } elseif ($hasReg) {
                        $pdo->prepare("UPDATE mlite_jkn_booking_baru SET status = 'Terdaftar' WHERE id = ?")->execute([$bk['id']]);
                        $linkedNow = true;
                    }

                    if ($linkedNow) {
                        $result['bookings_linked']++;
                        if ($result['no_reg_inherited'] === '') {
                            $dispNr = self::formatNomorAntrean($pdo, (string)($bk['kd_poli'] ?? ''), (string)($bk['no_reg'] ?? ''));
                            $result['no_reg_inherited'] = $dispNr ?: (string)($bk['no_reg'] ?? '');
                            $result['kd_poli'] = (string)($bk['kd_poli'] ?? '');
                            $result['tanggal_periksa'] = $tglPeriksa;
                        }
                    }
                }
            } catch (\Throwable $eBkAll) {
            }
        } catch (\Throwable $eMain) {
        }

        return $result;
    }

    /**
     * Hitung estimasi waktu pelayanan pasien sesuai jam praktik HFIS dokter (`jam_mulai`, `jam_selesai`, `kuota`)
     * dan/atau durasi layanan per pasien dokter (`$slotMenitOverride`), serta dijamin tidak pernah
     * melebihi batas jam selesai dokter.
     *
     * @return array{jam_est:string, timestamp_ms:int, slot_menit:int}
     */
    public static function hitungEstimasiPelayanan(
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        int $kuota,
        int $noUrut,
        bool $clampTodayNow = false,
        ?int $nowEpoch = null,
        ?int $slotMenitOverride = null
    ): array {
        $tanggal = trim($tanggal);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }

        $normJam = static function (string $j): string {
            $j = str_replace('.', ':', trim($j));
            if ($j !== '' && preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', $j, $m)) {
                return sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
            }
            return '';
        };

        $jmStr = $normJam($jamMulai) ?: '08:00:00';
        $jsStr = $normJam($jamSelesai);
        $startTs = strtotime($tanggal . ' ' . $jmStr);
        if ($startTs === false) {
            $startTs = strtotime($tanggal . ' 08:00:00');
        }
        $endTs = ($jsStr !== '') ? strtotime($tanggal . ' ' . $jsStr) : false;
        if ($endTs !== false && $endTs <= $startTs) {
            $endTs = false;
        }

        $idx = max(0, $noUrut - 1);
        $slotMenit = ($slotMenitOverride !== null && $slotMenitOverride > 0) ? $slotMenitOverride : 10;
        $maxTs = null;

        if ($endTs !== false) {
            $durasiDetik = $endTs - $startTs;
            $durasiMenit = (int)floor($durasiDetik / 60);
            if ($kuota > 0) {
                $slotCalc = (int)floor($durasiMenit / $kuota);
                if ($slotCalc >= 1) {
                    $slotMenit = ($slotMenitOverride !== null && $slotMenitOverride > 0)
                        ? min($slotMenitOverride, $slotCalc)
                        : $slotCalc;
                    $offsetDetik = $idx * ($slotMenit * 60);
                    $maxTs = max($startTs, $endTs - ($slotMenit * 60));
                } else {
                    $slotMenit = 1;
                    $perSlotDetik = max(1, (int)floor($durasiDetik / $kuota));
                    $offsetDetik = $idx * $perSlotDetik;
                    $maxTs = max($startTs, $endTs - $perSlotDetik);
                }
            } else {
                $offsetDetik = $idx * ($slotMenit * 60);
                $maxTs = max($startTs, $endTs - ($slotMenit * 60));
            }
        } else {
            $offsetDetik = $idx * ($slotMenit * 60);
        }

        $estTs = $startTs + $offsetDetik;
        if ($maxTs !== null && $estTs > $maxTs) {
            $estTs = $maxTs;
        }

        $nowTs = $nowEpoch ?? time();
        if ($clampTodayNow && $tanggal === date('Y-m-d', $nowTs)) {
            $nowMinTs = strtotime(date('Y-m-d H:i:00', $nowTs));
            if ($nowMinTs !== false && $estTs < $nowMinTs) {
                $estTs = ($maxTs !== null) ? min($maxTs, $nowMinTs) : $nowMinTs;
            }
        }

        return [
            'jam_est'      => date('H:i:s', $estTs),
            'timestamp_ms' => (int)($estTs * 1000),
            'slot_menit'   => $slotMenit,
        ];
    }

    /**
     * Tentukan durasi pelayanan per pasien (menit) untuk dokter RS sesuai rekap HFIS RSGM
     * (atau konfigurasi `jkn_mobile.waktu_pelayanan_dokter`). Mengembalikan null bila perlu fallback ke durasi/kuota.
     */
    public static function resolveWaktuPelayananMenit(\PDO $pdo, string $kdDokter, string $namaDokterHint = ''): ?int
    {
        $kdDokter = trim($kdDokter);

        try {
            $stSet = $pdo->prepare(
                "SELECT `value` FROM `mlite_settings` WHERE `module` = 'jkn_mobile' AND `field` = 'waktu_pelayanan_dokter' LIMIT 1"
            );
            $stSet->execute();
            $rawJson = trim((string)($stSet->fetchColumn() ?: ''));
            if ($rawJson !== '') {
                $customMap = json_decode($rawJson, true);
                if (is_array($customMap) && $kdDokter !== '' && isset($customMap[$kdDokter]) && (int)$customMap[$kdDokter] > 0) {
                    return (int)$customMap[$kdDokter];
                }
            }
        } catch (\Throwable $e) {
        }

        $names = [];
        if (trim($namaDokterHint) !== '') {
            $names[] = trim($namaDokterHint);
        }
        if ($kdDokter !== '') {
            try {
                $stD = $pdo->prepare("SELECT nm_dokter FROM dokter WHERE kd_dokter = ? LIMIT 1");
                $stD->execute([$kdDokter]);
                $nm = trim((string)($stD->fetchColumn() ?: ''));
                if ($nm !== '') {
                    $names[] = $nm;
                }
            } catch (\Throwable $e) {
            }
            try {
                $stM = $pdo->prepare("SELECT nm_dokter_bpjs FROM maping_dokter_dpjpvclaim WHERE kd_dokter = ? OR kd_dokter_bpjs = ? LIMIT 1");
                $stM->execute([$kdDokter, $kdDokter]);
                $nmBp = trim((string)($stM->fetchColumn() ?: ''));
                if ($nmBp !== '') {
                    $names[] = $nmBp;
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($names)) {
            return null;
        }

        // Tabel Rekap Jadwal & Waktu Pelayanan HFIS RSGM (menit per pasien)
        $rekapMap = [
            // BMM
            'TEGUH HADIANTO'   => 6,
            'HERI YANTO'       => 7,
            'HERIYANTO'        => 7,
            'VAN ARLES'        => 7,
            'AGNESTHESIA'      => 7,
            'RIZNASYARIELIA'   => 7,
            'ANINDITYA'        => 15,
            // KGA (Pedodonti) - tertulis 6 menit di Rekap RS
            'RIZKI AMALIA'     => 6,
            'YUNNY MAHRIANI'   => 6,
            'RENIE KUMALA'     => 6,
            'RINI KUMALA'      => 6,
            // Penyakit Mulut (PM)
            'MAHARANI LAILLYZA'=> 15,
            'MAHARANI'         => 15,
            // Prosthodonti
            'IQBAL BAIHAQI'    => 20,
            'DEBBY SAPUTERA'   => 20,
            'GENADI'           => 20,
            // Periodonti
            'FRANSISKA'        => 10,
            'NIDA UL'          => 10,
            // Konservasi / KG & Ortodonti
            'SHERLI DIANA'     => 6,
            'SHERLY DIANA'     => 6,
            'ICHROM'           => 6,
            'NOOR BINTANG'     => 6,
            'ROSSABELLA'       => 6,
            'YUNIAR ELSA'      => 6,
            'PATRICIA ISKANDAR'=> 6,
        ];

        $haystack = strtoupper(implode(' ', $names));
        foreach ($rekapMap as $needle => $menit) {
            if (strpos($haystack, $needle) !== false) {
                return $menit;
            }
        }

        return null;
    }

    /**
     * Hitung estimasi waktu pelayanan dokter dengan mengutamakan waktu pelayanan spesifik dokter RSGM
     * dan tetap menjaga batas maksimal agar tidak melewati jam selesai HFIS.
     *
     * @return array{jam_est:string, timestamp_ms:int, slot_menit:int}
     */
    public static function hitungEstimasiDokter(
        \PDO $pdo,
        string $kdDokter,
        string $kdPoli,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        int $kuota,
        int $noUrut,
        bool $clampTodayNow = false,
        ?int $nowEpoch = null,
        string $namaDokterHint = ''
    ): array {
        $overrideMenit = self::resolveWaktuPelayananMenit($pdo, $kdDokter, $namaDokterHint);
        return self::hitungEstimasiPelayanan(
            $tanggal,
            $jamMulai,
            $jamSelesai,
            $kuota,
            $noUrut,
            $clampTodayNow,
            $nowEpoch,
            $overrideMenit
        );
    }

    /**
     * Ambil durasi layanan per pasien (menit) berdasarkan tabel `jadwal` dan profil waktu pelayanan dokter RSGM.
     */
    public static function hitungSlotMenitJadwal(\PDO $pdo, string $kdDokter, string $kdPoli, string $tanggal): int
    {
        $hari = self::hariIndonesia($tanggal);
        $kdDokter = trim($kdDokter);
        $kdPoli = trim($kdPoli);
        $overrideMenit = self::resolveWaktuPelayananMenit($pdo, $kdDokter);
        if ($hari === '' || $kdDokter === '') {
            return $overrideMenit ?: 10;
        }

        $jad = null;
        try {
            if ($kdPoli !== '') {
                $st = $pdo->prepare(
                    "SELECT jam_mulai, jam_selesai, kuota FROM jadwal
                     WHERE kd_dokter = ? AND kd_poli = ? AND hari_kerja = ?
                     ORDER BY jam_mulai ASC LIMIT 1"
                );
                $st->execute([$kdDokter, $kdPoli, $hari]);
                $jad = $st->fetch(\PDO::FETCH_ASSOC) ?: null;
            }
            if (!$jad) {
                $st = $pdo->prepare(
                    "SELECT jam_mulai, jam_selesai, kuota FROM jadwal
                     WHERE kd_dokter = ? AND hari_kerja = ?
                     ORDER BY jam_mulai ASC LIMIT 1"
                );
                $st->execute([$kdDokter, $hari]);
                $jad = $st->fetch(\PDO::FETCH_ASSOC) ?: null;
            }
        } catch (\Throwable $e) {
            return $overrideMenit ?: 10;
        }

        if (!$jad || empty($jad['jam_mulai']) || empty($jad['jam_selesai'])) {
            return $overrideMenit ?: 10;
        }

        $est = self::hitungEstimasiPelayanan(
            $tanggal,
            (string)$jad['jam_mulai'],
            (string)$jad['jam_selesai'],
            (int)($jad['kuota'] ?? 0),
            1,
            false,
            null,
            $overrideMenit
        );
        return (int)$est['slot_menit'];
    }
}
