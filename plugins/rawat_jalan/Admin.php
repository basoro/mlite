<?php
namespace Plugins\Rawat_Jalan;

use Systems\AdminModule;
use Systems\Lib\BpjsService;
use LZCompressor\LZString;

class Admin extends AdminModule
{

    protected $consid;
    protected $secretkey;
    protected $user_key;
    protected $api_url;
    protected array $assign = [];
    
    public function init()
    {
      $this->consid = $this->settings->get('settings.BpjsConsID');
      $this->secretkey = $this->settings->get('settings.BpjsSecretKey');
      $this->user_key = $this->settings->get('settings.BpjsUserKey');
      $this->api_url = $this->settings->get('settings.BpjsApiUrl');
    }
    private $_uploads = WEBAPPS_PATH.'/berkasrawat/pages/upload';
    public function navigation()
    {
        return [
            'Kelola'              => 'manage',
            'Rawat Jalan'         => 'data',
            'Booking Registrasi'  => 'booking',
            'Booking Periksa'     => 'bookingperiksa',
            'Jadwal Dokter'       => 'jadwal'
        ];
    }

    public function apiList()
    {

        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $draw = $_GET['draw'] ?? 0;
        $start = $_GET['start'] ?? 0;
        $length = $_GET['length'] ?? 10;
        $columnIndex = $_GET['order'][0]['column'] ?? 0;
        $columnName = $_GET['columns'][$columnIndex]['data'] ?? 'no_rawat';
        $columnSortOrder = strtolower($_GET['order'][0]['dir'] ?? 'asc');

        $allowedColumns = ['no_reg', 'jam_reg', 'no_rkm_medis', 'kd_poli', 'kd_dokter', 'stts', 'status_bayar', 'kd_pj', 'nm_pasien', 'nm_dokter', 'nm_poli', 'png_jawab', 'no_rawat'];
        if (!in_array($columnName, $allowedColumns)) {
            $columnName = 'no_rawat';
        }
        if (!in_array($columnSortOrder, ['asc', 'desc'])) {
            $columnSortOrder = 'asc';
        }

        $searchValue = is_array($_GET['search'] ?? null) ? ($_GET['search']['value'] ?? '') : ($_GET['search'] ?? '');

        $tgl_awal = $_GET['tgl_awal'] ?? date('Y-m-d');
        $tgl_akhir = $_GET['tgl_akhir'] ?? date('Y-m-d');
        $status_periksa = $_GET['status_periksa'] ?? '';
        $status_bayar = $_GET['status_bayar'] ?? '';
        $rujukan_internal = $_GET['rujukan_internal'] ?? false;
        $semua_poli = $_GET['semua_poli'] ?? false;

        $user_id = $this->db('mlite_users')->where('username', $username)->oneArray()['id'];
        $poliklinik = str_replace(",","','", (string)$this->core->getUserInfo('cap', $user_id, true));
        $igd = $this->settings('settings', 'igd');

        // Base Query
        $params = [];
        if ($tgl_awal > date('Y-m-d')) {
            $sql = "SELECT booking_registrasi.no_reg, booking_registrasi.jam_booking as jam_reg, 
                booking_registrasi.no_rkm_medis, booking_registrasi.kd_poli, booking_registrasi.kd_dokter,
                booking_registrasi.status as stts, 'Belum Bayar' as status_bayar, booking_registrasi.kd_pj,
                pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab,
                concat(date_format(booking_registrasi.tanggal_periksa, '%Y/%m/%d'), '/', lpad(booking_registrasi.no_reg, 6, '0')) as no_rawat 
                FROM booking_registrasi 
                JOIN pasien ON booking_registrasi.no_rkm_medis = pasien.no_rkm_medis 
                JOIN dokter ON booking_registrasi.kd_dokter = dokter.kd_dokter 
                JOIN poliklinik ON booking_registrasi.kd_poli = poliklinik.kd_poli 
                JOIN penjab ON booking_registrasi.kd_pj = penjab.kd_pj 
                WHERE booking_registrasi.kd_poli != ? 
                AND booking_registrasi.tanggal_periksa BETWEEN ? AND ?";
            $params[] = $igd;
            $params[] = $tgl_awal;
            $params[] = $tgl_akhir;

            if ($this->core->getUserInfo('role', $user_id, true) != 'admin' && !$semua_poli) {
                $sql .= " AND booking_registrasi.kd_poli IN ('$poliklinik')";
            }
            if($status_periksa == 'belum') {
                $sql .= " AND booking_registrasi.status = 'Belum'";
            }
            if($status_periksa == 'selesai') {
                $sql .= " AND booking_registrasi.status = 'Sudah'";
            }

            // Search
            if (!empty($searchValue)) {
                $sql .= " AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
            }
        } else {
            $sql = "SELECT reg_periksa.*, pasien.nm_pasien, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab 
                    FROM reg_periksa 
                    JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis 
                    JOIN dokter ON reg_periksa.kd_dokter = dokter.kd_dokter 
                    JOIN poliklinik ON reg_periksa.kd_poli = poliklinik.kd_poli 
                    JOIN penjab ON reg_periksa.kd_pj = penjab.kd_pj ";

            if($rujukan_internal) {
                $sql .= " JOIN mlite_rujukan_internal_poli ON reg_periksa.no_rawat = mlite_rujukan_internal_poli.no_rawat ";
            }
            
            $sql .= " WHERE reg_periksa.kd_poli != ? 
                    AND reg_periksa.tgl_registrasi BETWEEN ? AND ?";
            $params[] = $igd;
            $params[] = $tgl_awal;
            $params[] = $tgl_akhir;

            if ($this->core->getUserInfo('role', $user_id, true) != 'admin' && !$semua_poli) {
                $sql .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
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

            // Search
            if (!empty($searchValue)) {
                $sql .= " AND (reg_periksa.no_rawat LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
                $params[] = "%$searchValue%";
            }
        }

        // Count Total (filtered)
        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $totalRecords = $stmt->rowCount();

        // Order and Limit
        $sql .= " ORDER BY $columnName $columnSortOrder LIMIT $start, $length";

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // XSS Prevention: Sanitize output
        foreach ($rows as &$row) {
            foreach ($row as $key => $value) {
                if (is_string($value)) {
                    $row[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                }
            }
        }
        unset($row);

        $data = [];
        foreach ($rows as $row) {
            $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $row['no_rawat'])->oneArray();
            $row['no_sep'] = isset_or($bridging_sep['no_sep']);
            $data[] = $row;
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

    public function apiShow($no_rawat = null)
    {

        $username = $this->core->checkAuth('GET');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
             return ['status' => 'error', 'message' => 'No rawat missing'];
        }
        $no_rawat = revertNoRawat($no_rawat);
        $row = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
            ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
            ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
            ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
            ->where('no_rawat', $no_rawat)
            ->oneArray();
            
        if($row) {
            return ['status' => 'success', 'data' => $row];
        } else {
            return ['status' => 'error', 'message' => 'Not found'];
        }
    }

    public function apiCreate()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        if (empty($input['no_rkm_medis']) || empty($input['kd_poli']) || empty($input['kd_dokter'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        $input['tgl_registrasi'] = $input['tgl_registrasi'] ?? date('Y-m-d');
        $input['jam_reg'] = $input['jam_reg'] ?? date('H:i:s');
        $input['kd_pj'] = $input['kd_pj'] ?? '-';

        // Validasi master data dulu agar tidak menghasilkan warning/fatal dan JSON tetap bersih.
        $pasien = $this->db('pasien')->where('no_rkm_medis', $input['no_rkm_medis'])->oneArray();
        if (!$pasien) {
            return ['status' => 'error', 'message' => 'No. RM tidak ditemukan'];
        }

        $poliklinik = $this->db('poliklinik')->where('kd_poli', $input['kd_poli'])->oneArray();
        if (!$poliklinik) {
            return ['status' => 'error', 'message' => 'Kode poli tidak valid'];
        }

        $dokter = $this->db('dokter')->where('kd_dokter', $input['kd_dokter'])->oneArray();
        if (!$dokter) {
            return ['status' => 'error', 'message' => 'Kode dokter tidak valid'];
        }

        $maxRetries = 5;
        $retryCount = 0;
        $success = false;
        $lastError = '';

        while ($retryCount < $maxRetries && !$success) {
            $this->db()->pdo()->beginTransaction();
            try {
                if ($input['tgl_registrasi'] > date('Y-m-d')) {
                    $input['no_reg'] = $this->core->setNoBooking($input['kd_dokter'], $input['tgl_registrasi'], $input['kd_poli']);
                    $booking = [
                        'tanggal_booking' => date('Y-m-d'),
                        'jam_booking' => date('H:i:s'),
                        'no_rkm_medis' => $input['no_rkm_medis'],
                        'tanggal_periksa' => $input['tgl_registrasi'],
                        'kd_dokter' => $input['kd_dokter'],
                        'kd_poli' => $input['kd_poli'],
                        'no_reg' => $input['no_reg'],
                        'kd_pj' => $input['kd_pj'],
                        'limit_reg' => '0',
                        'waktu_kunjungan' => $input['tgl_registrasi'] . ' ' . $input['jam_reg'],
                        'status' => 'Belum'
                    ];
                    $this->db('booking_registrasi')->save($booking);
                    $this->db()->pdo()->commit();
                    return ['status' => 'success', 'result' => 'created', 'data' => $booking];
                }

                $input['no_rawat'] = $this->setNoRawat($input['tgl_registrasi']);
                
                // Calculate No Reg (Queue Number)
                $tgl_registrasi = $input['tgl_registrasi'];
                $q = $this->db('reg_periksa')
                    ->where('kd_poli', $input['kd_poli'])
                    ->where('tgl_registrasi', $tgl_registrasi);

                if ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true') {
                    $q->where('kd_dokter', $input['kd_dokter']);
                }

                $urut = $q->nextRightNumber('no_reg', 3);
                $input['no_reg'] = sprintf('%03d', $urut);

                $input['status_lanjut'] = 'Ralan';
                $input['stts'] = 'Belum';
                $input['status_bayar'] = 'Belum Bayar';
                $input['p_jawab'] = $input['p_jawab'] ?? '-';
                $input['almt_pj'] = $input['almt_pj'] ?? '-';
                $input['hubunganpj'] = $input['hubunganpj'] ?? '-';

                $input['biaya_reg'] = $poliklinik['registrasi'] ?? 0;

                // Calculate Age
                $birthDate = new \DateTime($pasien['tgl_lahir']);
                $today = new \DateTime("today");
                $y = $today->diff($birthDate)->y;
                $m = $today->diff($birthDate)->m;
                $d = $today->diff($birthDate)->d;
                $input['umurdaftar'] = $d;
                $input['sttsumur'] = "Hr";
                if($y !='0'){
                    $input['umurdaftar'] = $y;
                    $input['sttsumur'] = "Th";
                }
                if($y =='0' && $m !='0'){
                    $input['umurdaftar'] = $m;
                    $input['sttsumur'] = "Bl";
                }
                $existingVisit = $this->db('reg_periksa')
                    ->where('no_rkm_medis', $input['no_rkm_medis'])
                    ->oneArray();
                $input['stts_daftar'] = $existingVisit ? 'Lama' : 'Baru';
                $input['status_poli'] = 'Lama';

                $this->db('reg_periksa')->save($input);
                $this->db()->pdo()->commit();
                $success = true;
                return ['status' => 'success', 'result' => 'created', 'data' => $input];

            } catch (\Throwable $e) {
                $this->db()->pdo()->rollBack();
                if ($e->getCode() == '23000') {
                    $errMsg = strtolower((string) $e->getMessage());
                    $rawErr = trim((string) $e->getMessage());
                    if (strpos($errMsg, 'foreign key') !== false) {
                        $lastError = 'Validasi referensi gagal (pasien/poli/dokter/penjamin tidak valid). Detail: ' . $rawErr;
                    } elseif (strpos($errMsg, 'booking_registrasi.no_rkm_medis') !== false && strpos($errMsg, 'booking_registrasi.tanggal_periksa') !== false) {
                        $lastError = 'Booking pasien pada tanggal tersebut sudah ada. Detail: ' . $rawErr;
                    } elseif (strpos($errMsg, 'unique') !== false || strpos($errMsg, 'primary') !== false) {
                        $lastError = 'Data duplikat atau bentrok nomor registrasi. Detail: ' . $rawErr;
                    } else {
                        $lastError = 'Constraint database gagal saat membuat booking. Detail: ' . $rawErr;
                    }
                    $retryCount++;
                    usleep(100000);
                    continue;
                }
                $lastError = $e->getMessage();
                break;
            }
        }

        if (trim((string) $lastError) === '') {
            $lastError = 'Gagal membuat rawat jalan. Periksa no_rkm_medis, kd_poli, kd_dokter, kd_pj, dan konflik nomor registrasi.';
        }
        return ['status' => 'error', 'message' => htmlspecialchars($lastError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')];
    }

    public function apiUpdate($no_rawat = null)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_update', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
             return ['status' => 'error', 'message' => 'No rawat missing'];
        }
        
        $no_rawat = revertNoRawat($no_rawat);
        
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $parts = explode('/', $no_rawat);
        if (count($parts) == 4) {
            $date = $parts[0] . '-' . $parts[1] . '-' . $parts[2];
            if ($date > date('Y-m-d')) {
                 $no_reg = substr($parts[3], -3);
                 $booking = $this->db('booking_registrasi')
                    ->where('tanggal_periksa', $date)
                    ->where('no_reg', $no_reg)
                    ->oneArray();
                 
                 if ($booking) {
                     if(isset($input['stts'])) {
                        $input['status'] = $input['stts'];
                        unset($input['stts']);
                     }

                     if ($input['status'] == 'Terdaftar') {
                        $pasien = $this->db('pasien')->where('no_rkm_medis', $booking['no_rkm_medis'])->oneArray();
                        $poliklinik = $this->db('poliklinik')->where('kd_poli', $booking['kd_poli'])->oneArray();
                        
                        $birthDate = new \DateTime($pasien['tgl_lahir']);
                        $today = new \DateTime($booking['tanggal_periksa']);
                        $y = $today->diff($birthDate)->y;
                        $m = $today->diff($birthDate)->m;
                        $d = $today->diff($birthDate)->d;
                        $umurdaftar = $d;
                        $sttsumur = "Hr";
                        if($y !='0'){
                            $umurdaftar = $y;
                            $sttsumur = "Th";
                        }
                        if($y =='0' && $m !='0'){
                            $umurdaftar = $m;
                            $sttsumur = "Bl";
                        }

                        $reg_data = [
                            'no_reg' => $booking['no_reg'],
                            'no_rawat' => $this->setNoRawat($booking['tanggal_periksa']),
                            'tgl_registrasi' => $booking['tanggal_periksa'],
                            'jam_reg' => date('H:i:s'),
                            'kd_dokter' => $booking['kd_dokter'],
                            'no_rkm_medis' => $booking['no_rkm_medis'],
                            'kd_poli' => $booking['kd_poli'],
                            'p_jawab' => $pasien['namakeluarga'] ?? '-',
                            'almt_pj' => $pasien['alamatpj'] ?? '-',
                            'hubunganpj' => $pasien['keluarga'] ?? '-',
                            'biaya_reg' => $poliklinik['registrasi'] ?? 0,
                            'stts' => 'Belum',
                            'status_lanjut' => 'Ralan',
                            'kd_pj' => $booking['kd_pj'],
                            'umurdaftar' => $umurdaftar,
                            'sttsumur' => $sttsumur,
                            'status_bayar' => 'Belum Bayar',
                            'status_poli' => 'Lama',
                            'stts_daftar' => $this->db('reg_periksa')
                                ->where('no_rkm_medis', $booking['no_rkm_medis'])
                                ->oneArray() ? 'Lama' : 'Baru'
                        ];
                        
                        if(!$this->db('reg_periksa')->where('no_rkm_medis', $booking['no_rkm_medis'])->where('tgl_registrasi', $booking['tanggal_periksa'])->oneArray()) {
                            $this->db('reg_periksa')->save($reg_data);
                        }
                     }

                     try {
                        $this->db('booking_registrasi')
                            ->where('tanggal_periksa', $date)
                            ->where('no_reg', $no_reg)
                            ->save($input);
                        return ['status' => 'updated', 'data' => $input];
                     } catch (\PDOException $e) {
                        $message = $e->getMessage();
                        $message = preg_replace('/`[^`]+`\./', '', $message);
                        return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
                     }
                 }
            }
        }

        try {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->save($input);
            return ['status' => 'updated', 'data' => $input];
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiDelete($no_rawat = null)
    {
        $username = $this->core->checkAuth('DELETE');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        if(!$no_rawat) {
             return ['status' => 'error', 'message' => 'No rawat missing'];
        }
        $no_rawat = revertNoRawat($no_rawat);

        $parts = explode('/', $no_rawat);
        if (count($parts) == 4) {
            $date = $parts[0] . '-' . $parts[1] . '-' . $parts[2];
            if ($date > date('Y-m-d')) {
                 $no_reg = substr($parts[3], -3);
                 $booking = $this->db('booking_registrasi')
                    ->where('tanggal_periksa', $date)
                    ->where('no_reg', $no_reg)
                    ->oneArray();
                 
                 if ($booking) {
                     $this->db('booking_registrasi')
                        ->where('tanggal_periksa', $date)
                        ->where('no_reg', $no_reg)
                        ->delete();
                     return ['status' => 'deleted', 'no_rawat' => $no_rawat];
                 }
            }
        }

        if(!$this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray()) {
            return ['status' => 'error', 'message' => 'No rawat not found'];
        }

        try {
            $this->db('reg_periksa')->where('no_rawat', $no_rawat)->delete();
            return ['status' => 'deleted', 'no_rawat' => $no_rawat];
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiSaveDetail()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        
        $kategori = trim($input['kat']);

        if (empty($kategori) || empty($input['no_rawat']) || empty($input['kd_jenis_prw'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        try {
            if($kategori == 'tindakan') {
                if (empty($input['provider'])) {
                    return ['status' => 'error', 'message' => 'Provider missing for tindakan'];
                }
                $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $input['kd_jenis_prw'])->oneArray();
                if(!$jns_perawatan) {
                    return ['status' => 'error', 'message' => 'Jenis perawatan not found'];
                }

                if($input['provider'] == 'rawat_jl_dr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $this->db('rawat_jl_dr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'kd_dokter' => $input['kode_provider'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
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
                if($input['provider'] == 'rawat_jl_pr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $this->db('rawat_jl_pr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'nip' => $input['kode_provider2'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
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
                if($input['provider'] == 'rawat_jl_drpr') {
                    for ($i = 0; $i < $input['jml_tindakan']; $i++) {          
                        $this->db('rawat_jl_drpr')->save([
                            'no_rawat' => $input['no_rawat'],
                            'kd_jenis_prw' => $input['kd_jenis_prw'],
                            'kd_dokter' => $input['kode_provider'],
                            'nip' => $input['kode_provider2'],
                            'tgl_perawatan' => $input['tgl_perawatan'],
                            'jam_rawat' => date('H:i:s', strtotime($input['jam_rawat']. ' +'.$i.'0 seconds')),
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
                
                return ['status' => 'success', 'message' => 'Detail saved'];
            } elseif ($kategori == 'obat') {
                $no_resep = $this->core->setNoResep($input['tgl_perawatan']);
                $cek_resep = $this->db('resep_obat')->where('no_rawat', $input['no_rawat'])->where('tgl_peresepan', $input['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();

                if (empty($cek_resep)) {
                    $this->db('resep_obat')
                        ->save([
                            'no_resep' => $no_resep,
                            'tgl_perawatan' => '0000-00-00',
                            'jam' => '00:00:00',
                            'no_rawat' => $input['no_rawat'],
                            'kd_dokter' => $input['kode_provider'] ?? $username,
                            'tgl_peresepan' => $input['tgl_perawatan'],
                            'jam_peresepan' => $input['jam_rawat'],
                            'status' => 'ralan',
                            'tgl_penyerahan' => '0000-00-00',
                            'jam_penyerahan' => '00:00:00'
                        ]);

                    if ($this->db('resep_obat')->where('no_resep', $no_resep)->oneArray()) {
                        $this->db('resep_dokter')
                            ->save([
                                'no_resep' => $no_resep,
                                'kode_brng' => $input['kd_jenis_prw'],
                                'jml' => $input['jml'],
                                'aturan_pakai' => $input['aturan_pakai']
                            ]);
                    }
                } else {
                    $no_resep = $cek_resep['no_resep'];
                    $this->db('resep_dokter')
                        ->save([
                            'no_resep' => $no_resep,
                            'kode_brng' => $input['kd_jenis_prw'],
                            'jml' => $input['jml'],
                            'aturan_pakai' => $input['aturan_pakai']
                        ]);
                }
                return ['status' => 'success', 'message' => 'Obat saved'];
            } elseif ($kategori == 'racikan') {
                $no_resep = $this->core->setNoResep($input['tgl_perawatan']);
                $cek_resep = $this->db('resep_obat')->where('no_rawat', $input['no_rawat'])->where('tgl_peresepan', $input['tgl_perawatan'])->where('tgl_perawatan', '0000-00-00')->where('status', 'ralan')->oneArray();
                
                $jam_rawat = $input['jam_rawat'] ?? date('H:i:s');

                if (empty($cek_resep)) {
                    $this->db('resep_obat')
                        ->save([
                            'no_resep' => $no_resep,
                            'tgl_perawatan' => '0000-00-00',
                            'jam' => '00:00:00',
                            'no_rawat' => $input['no_rawat'],
                            'kd_dokter' => $input['kode_provider'] ?? $username,
                            'tgl_peresepan' => $input['tgl_perawatan'],
                            'jam_peresepan' => $jam_rawat,
                            'status' => 'ralan',
                            'tgl_penyerahan' => '0000-00-00',
                            'jam_penyerahan' => '00:00:00'
                        ]);

                    if ($this->db('resep_obat')->where('no_resep', $no_resep)->oneArray()) {
                        $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
                        $no_racik = $no_racik + 1;
                        $this->db('resep_dokter_racikan')
                            ->save([
                                'no_resep' => $no_resep,
                                'no_racik' => $no_racik,
                                'nama_racik' => $input['nama_racik'],
                                'kd_racik' => $input['kd_jenis_prw'],
                                'jml_dr' => $input['jml'],
                                'aturan_pakai' => $input['aturan_pakai'],
                                'keterangan' => $input['keterangan']
                            ]);
                        
                        $kode_brng_list = is_string($input['kode_brng']) ? json_decode($input['kode_brng'], true) : $input['kode_brng'];
                        $kandungan_list = is_string($input['kandungan']) ? json_decode($input['kandungan'], true) : $input['kandungan'];
                        
                        $kode_brng_count = count($kode_brng_list);
                        for ($i = 0; $i < $kode_brng_count; $i++) {
                            $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_list[$i]['value'])->oneArray();
                            $jml = $input['jml'] * $kandungan_list[$i]['value'];
                            if ($kapasitas['kapasitas'] > 0) {
                                $jml = round(($jml / $kapasitas['kapasitas']), 1);
                            }
                            $this->db('resep_dokter_racikan_detail')
                                ->save([
                                    'no_resep' => $no_resep,
                                    'no_racik' => $no_racik,
                                    'kode_brng' => $kode_brng_list[$i]['value'],
                                    'p1' => '1',
                                    'p2' => '1',
                                    'kandungan' => $kandungan_list[$i]['value'],
                                    'jml' => $jml
                                ]);
                        }
                    }
                } else {
                    $no_resep = $cek_resep['no_resep'];
                    $no_racik = $this->db('resep_dokter_racikan')->where('no_resep', $no_resep)->count();
                    $no_racik = $no_racik + 1;
                    $this->db('resep_dokter_racikan')
                        ->save([
                            'no_resep' => $no_resep,
                            'no_racik' => $no_racik,
                            'nama_racik' => $input['nama_racik'],
                            'kd_racik' => $input['kd_jenis_prw'],
                            'jml_dr' => $input['jml'],
                            'aturan_pakai' => $input['aturan_pakai'],
                            'keterangan' => $input['keterangan']
                        ]);

                    $kode_brng_list = is_string($input['kode_brng']) ? json_decode($input['kode_brng'], true) : $input['kode_brng'];
                    $kandungan_list = is_string($input['kandungan']) ? json_decode($input['kandungan'], true) : $input['kandungan'];

                    $kode_brng_count = count($kode_brng_list);
                    for ($i = 0; $i < $kode_brng_count; $i++) {
                        $kapasitas = $this->db('databarang')->where('kode_brng', $kode_brng_list[$i]['value'])->oneArray();
                        $jml = $input['jml'] * $kandungan_list[$i]['value'];
                        if ($kapasitas['kapasitas'] > 0) {
                             $jml = round(($jml / $kapasitas['kapasitas']), 1);
                        }
                        $this->db('resep_dokter_racikan_detail')
                            ->save([
                                'no_resep' => $no_resep,
                                'no_racik' => $no_racik,
                                'kode_brng' => $kode_brng_list[$i]['value'],
                                'p1' => '1',
                                'p2' => '1',
                                'kandungan' => $kandungan_list[$i]['value'],
                                'jml' => $jml
                            ]);
                    }
                }
                return ['status' => 'success', 'message' => 'Racikan saved'];
            } else {
                return ['status' => 'error', 'message' => 'Category not supported'];
            }
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiDeleteDetail()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        
        $kategori = trim($input['kat']);

        if (empty($kategori) || empty($input['no_rawat']) || empty($input['kd_jenis_prw']) || empty($input['provider']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
            return ['status' => 'error', 'message' => 'Data incomplete'];
        }

        try {
            if($kategori == 'tindakan') {
                if($input['provider'] == 'rawat_jl_dr') {
                    $this->db('rawat_jl_dr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                if($input['provider'] == 'rawat_jl_pr') {
                    $this->db('rawat_jl_pr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                if($input['provider'] == 'rawat_jl_drpr') {
                    $this->db('rawat_jl_drpr')
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('kd_jenis_prw', $input['kd_jenis_prw'])
                        ->where('tgl_perawatan', $input['tgl_perawatan'])
                        ->where('jam_rawat', $input['jam_rawat'])
                        ->delete();
                }
                
                return ['status' => 'success', 'message' => 'Detail deleted'];
            } elseif ($kategori == 'obat') {
                if(isset($input['kd_jenis_prw'])) {
                    $this->db('resep_dokter')
                        ->where('no_resep', $input['no_resep'])
                        ->where('kode_brng', $input['kd_jenis_prw'])
                        ->delete();
                } else {
                    $this->db('resep_obat')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_rawat', $input['no_rawat'])
                        ->where('tgl_peresepan', $input['tgl_peresepan'])
                        ->where('jam_peresepan', $input['jam_peresepan'])
                        ->delete();
                }
                return ['status' => 'success', 'message' => 'Resep deleted'];
            } elseif ($kategori == 'racikan') {
                if(isset($input['kd_jenis_prw']) && isset($input['no_racik'])) {
                    $this->db('resep_dokter_racikan_detail')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->where('kode_brng', $input['kd_jenis_prw'])
                        ->delete();
                } elseif (isset($input['no_racik'])) {
                    $this->db('resep_dokter_racikan')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->delete();
                    $this->db('resep_dokter_racikan_detail')
                        ->where('no_resep', $input['no_resep'])
                        ->where('no_racik', $input['no_racik'])
                        ->delete();
                }
                return ['status' => 'success', 'message' => 'Racikan deleted'];
            } else {
                return ['status' => 'error', 'message' => 'Category not supported'];
            }
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiShowDetail($kategori, $no_rawat)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $no_rawat = revertNorawat($no_rawat);
        $kategori = trim($kategori);
        $no_resep = isset($_GET['no_resep']) ? $_GET['no_resep'] : null;

        $pasien = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
            ->where('no_rawat', $no_rawat)
            ->oneArray();

        $patient_info = [
            'nm_pasien' => $pasien['nm_pasien'] ?? '',
            'no_rkm_medis' => $pasien['no_rkm_medis'] ?? ''
        ];

        try {
            if ($kategori == 'tindakan') {
                $rawat_jl_dr = $this->db('rawat_jl_dr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_dr.kd_jenis_prw')
                    ->join('dokter', 'dokter.kd_dokter = rawat_jl_dr.kd_dokter')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                $rawat_jl_pr = $this->db('rawat_jl_pr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_pr.kd_jenis_prw')
                    ->join('petugas', 'petugas.nip = rawat_jl_pr.nip')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                $rawat_jl_drpr = $this->db('rawat_jl_drpr')
                    ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = rawat_jl_drpr.kd_jenis_prw')
                    ->join('dokter', 'dokter.kd_dokter = rawat_jl_drpr.kd_dokter')
                    ->join('petugas', 'petugas.nip = rawat_jl_drpr.nip')
                    ->where('no_rawat', $no_rawat)
                    ->toArray();

                return [
                    'status' => 'success',
                    'patient' => $patient_info,
                    'data' => [
                        'rawat_jl_dr' => $rawat_jl_dr,
                        'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr),
                        'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr)
                    ]
                ];
            } elseif ($kategori == 'obat') {
                $query = $this->db('resep_dokter')
                    ->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')
                    ->join('databarang', 'databarang.kode_brng = resep_dokter.kode_brng')
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where('resep_obat.status', 'ralan');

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
                    ->where('resep_obat.no_rawat', $no_rawat)
                    ->where('resep_obat.status', 'ralan');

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

    public function apiShowSoap($no_rawat)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_read', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $no_rawat = revertNorawat($no_rawat);

        try {
            $pemeriksaan = $this->db('pemeriksaan_ralan')
                ->where('no_rawat', $no_rawat)
                ->toArray();

            return ['status' => 'success', 'data' => $pemeriksaan];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Rawat Jalan', 'url' => url([ADMIN, 'rawat_jalan', 'data']), 'icon' => 'wheelchair', 'desc' => 'Pendaftaran pasien rawat jalan'],
        ['name' => 'Booking Registrasi', 'url' => url([ADMIN, 'rawat_jalan', 'booking']), 'icon' => 'file-o', 'desc' => 'Pendaftaran pasien booking rawat jalan'],
        ['name' => 'Booking Periksa', 'url' => url([ADMIN, 'rawat_jalan', 'bookingperiksa']), 'icon' => 'file-o', 'desc' => 'Booking periksa pasien rawat jalan via Online'],
        ['name' => 'Jadwal Dokter', 'url' => url([ADMIN, 'rawat_jalan', 'jadwal']), 'icon' => 'user-md', 'desc' => 'Jadwal dokter rawat jalan'],
      ];
      return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function anyIndex()
    {
        redirect(url([ADMIN, 'rawat_jalan', 'data']));
    }

    public function anyData()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';
        $status_bayar = '';

        $waapitoken =  $this->settings->get('wagateway.token');
        $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
        $nama_instansi =  $this->settings->get('settings.nama_instansi');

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
        $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();
        $master_berkas_digital = $this->db('master_berkas_digital')->toArray();
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
        // Halaman berikutnya dari paginasi dibuka lewat tautan manage?tgl_awal=...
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

        // Tautan dari modul lain dapat membawa ?no_rawat=... agar data pasien
        // tersebut langsung dibuka tanpa mencarinya di daftar.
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

        return $this->draw('manage.html',
          [
            'rawat_jalan' => htmlspecialchars_array($this->assign),
            'cek_vclaim' => htmlspecialchars_array($cek_vclaim),
            'cek_pcare' => $cek_pcare,
            'master_berkas_digital' => htmlspecialchars_array($master_berkas_digital),
            'responsivevoice' => $responsivevoice,
            'admin_mode' => $this->settings->get('settings.admin_mode'),
            'waapitoken' => $waapitoken,
            'waapiphonenumber' => $waapiphonenumber,
            'nama_instansi' => $nama_instansi, 
            'username_fp' => $this->settings->get('settings.username_fp'), 
            'password_fp' => $this->settings->get('settings.password_fp'), 
            'username_frista' => $this->settings->get('settings.username_frista'), 
            'password_frista' => $this->settings->get('settings.password_frista')
          ]
        );
    }

    public function anyDisplay()
    {
        $tgl_kunjungan = date('Y-m-d');
        $tgl_kunjungan_akhir = date('Y-m-d');
        $status_periksa = '';
        $status_bayar = '';

        $waapitoken =  $this->settings->get('wagateway.token');
        $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
        $nama_instansi =  $this->settings->get('settings.nama_instansi');

        if (isset($_POST['periode_rawat_jalan']) && trim((string) $_POST['periode_rawat_jalan']) !== '') {
          $tgl_kunjungan = $_POST['periode_rawat_jalan'];
        }
        if (isset($_POST['periode_rawat_jalan_akhir']) && trim((string) $_POST['periode_rawat_jalan_akhir']) !== '') {
          $tgl_kunjungan_akhir = $_POST['periode_rawat_jalan_akhir'];
        }
        if(isset($_POST['status_periksa'])) {
          $status_periksa = $_POST['status_periksa'];
        }
        if(isset($_POST['status_bayar'])) {
          $status_bayar = $_POST['status_bayar'];
        }
        $cek_vclaim = $this->db('mlite_modules')->where('dir', 'vclaim')->oneArray();
        $cek_pcare = $this->db('mlite_modules')->where('dir', 'pcare')->oneArray();
        $responsivevoice =  $this->settings->get('settings.responsivevoice');
        $page = isset($_POST['page']) ? (int) $_POST['page'] : (isset($_GET['page']) ? (int) $_GET['page'] : 1);
        $q = isset($_POST['q']) ? (string) $_POST['q'] : (isset($_GET['q']) ? (string) $_GET['q'] : '');
        $this->_Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa, $status_bayar, $page, $q);
        echo $this->draw('display.html', ['rawat_jalan' => htmlspecialchars_array($this->assign), 'cek_vclaim' => htmlspecialchars_array($cek_vclaim), 'cek_pcare' => $cek_pcare, 'responsivevoice' => $responsivevoice, 'admin_mode' => $this->settings->get('settings.admin_mode'), 'waapitoken' => $waapitoken, 'waapiphonenumber' => $waapiphonenumber, 'nama_instansi' => $nama_instansi]);
        exit();
    }

    public function _Display($tgl_kunjungan, $tgl_kunjungan_akhir, $status_periksa='', $status_bayar='', $page=1, $q='')
    {
        // Hanya satu halaman daftar yang dirender agar filter periode lebar
        // tidak lagi menghabiskan memori.
        ini_set('memory_limit', '512M');

        if($this->settings->get('settings.responsivevoice') == 'true') {
          $this->core->addJS(url('assets/jscripts/responsivevoice.js'));
        }
        $this->_addHeaderFiles();

        $this->assign['poliklinik']     = $this->db('poliklinik')->where('status', '1')->where('kd_poli', '<>', $this->settings->get('settings.igd'))->toArray();
        $this->assign['dokter']         = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['penjab']       = $this->db('penjab')->where('status', '1')->toArray();
        $this->assign['no_rawat'] = '';
        $this->assign['no_reg']     = '';
        $this->assign['tgl_registrasi']= date('Y-m-d');
        $this->assign['jam_reg']= date('H:i:s');

        $poliklinik = str_replace(",","','", (string)$this->core->getUserInfo('cap', null, true));
        $igd = $this->settings('settings', 'igd');

        // Tanggal dan status ikut menyusun SQL; batasi formatnya.
        $tgl_kunjungan = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $tgl_kunjungan) ? $tgl_kunjungan : date('Y-m-d');
        $tgl_kunjungan_akhir = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $tgl_kunjungan_akhir) ? $tgl_kunjungan_akhir : $tgl_kunjungan;
        if (!in_array($status_periksa, ['belum', 'selesai', 'lunas'], true)) {
          $status_periksa = '';
        }

        // Hanya kolom yang dipakai tampilan yang diambil; SELECT * dari lima
        // tabel membuat memori per baris membengkak saat filter periode lebar.
        $select = "SELECT reg_periksa.no_rawat,
            reg_periksa.no_reg,
            reg_periksa.no_rkm_medis,
            reg_periksa.tgl_registrasi,
            reg_periksa.jam_reg,
            reg_periksa.kd_dokter,
            reg_periksa.kd_poli,
            reg_periksa.kd_pj,
            reg_periksa.stts,
            reg_periksa.stts_daftar,
            reg_periksa.status_lanjut,
            reg_periksa.status_bayar,
            reg_periksa.umurdaftar,
            reg_periksa.sttsumur,
            pasien.nm_pasien,
            pasien.no_ktp,
            pasien.no_tlp,
            pasien.no_peserta,
            pasien.tgl_lahir as umur_kunjungan,
            dokter.nm_dokter,
            poliklinik.nm_poli,
            penjab.png_jawab";
        $from = " FROM reg_periksa, pasien, dokter, poliklinik, penjab";
        $where = " WHERE reg_periksa.no_rkm_medis = pasien.no_rkm_medis
          AND reg_periksa.kd_poli != '$igd'
          AND reg_periksa.tgl_registrasi BETWEEN '$tgl_kunjungan' AND '$tgl_kunjungan_akhir'
          AND reg_periksa.kd_dokter = dokter.kd_dokter
          AND reg_periksa.kd_poli = poliklinik.kd_poli
          AND reg_periksa.kd_pj = penjab.kd_pj";

        if ($this->core->getUserInfo('role') != 'admin') {
          $where .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
        }
        if($status_periksa == 'belum') {
          $where .= " AND reg_periksa.stts = 'Belum'";
        }
        if($status_periksa == 'selesai') {
          $where .= " AND reg_periksa.stts = 'Sudah'";
        }
        if($status_periksa == 'lunas') {
          $where .= " AND reg_periksa.status_bayar = 'Sudah Bayar'";
        }

        // Pencarian dikerjakan di SQL agar mencakup seluruh halaman, bukan
        // hanya baris yang sedang tampil.
        $q = trim((string) $q);
        if (mb_strlen($q) > 50) {
          $q = mb_substr($q, 0, 50);
        }
        $qParams = [];
        if ($q !== '') {
          $where .= " AND (pasien.nm_pasien LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR reg_periksa.no_rawat LIKE ? OR dokter.nm_dokter LIKE ? OR poliklinik.nm_poli LIKE ?)";
          $qParams = array_fill(0, 5, '%' . $q . '%');
        }

        $page = max(1, (int) $page);
        $perpage = 50;

        $countStmt = $this->db()->pdo()->prepare('SELECT COUNT(*)' . $from . $where);
        $countStmt->execute($qParams);
        $totalRows = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalRows / $perpage));
        if ($page > $totalPages) {
          $page = $totalPages;
        }
        $offset = ($page - 1) * $perpage;

        $sql = $select . $from . $where
          . ' ORDER BY reg_periksa.tgl_registrasi DESC, reg_periksa.jam_reg DESC, reg_periksa.no_rawat DESC'
          . ' LIMIT ' . $perpage . ' OFFSET ' . $offset;

        $stmt = $this->db()->pdo()->prepare($sql);
        $stmt->execute($qParams);
        $rows = $stmt->fetchAll();

        $this->assign['total_rows'] = $totalRows;
        $this->assign['page'] = $page;
        $this->assign['perpage'] = $perpage;
        $this->assign['total_pages'] = $totalPages;
        $this->assign['q'] = $q;
        $this->assign['status_periksa'] = $status_periksa;

        $pageBase = url([ADMIN, 'rawat_jalan', 'data']);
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

        $sql_rujukan_internal = "SELECT 
            reg_periksa.no_rkm_medis,
            pasien.nm_pasien,
            reg_periksa.no_rawat,
            p1.nm_poli as poli_asal,
            reg_periksa.kd_poli as kd_poli_asal,
            p2.nm_poli as poli_tujuan,
            mlite_rujukan_internal_poli.kd_poli as kd_poli_tujuan, 
            d1.nm_dokter as dokter_perujuk,
            reg_periksa.kd_dokter as kd_dokter_perujuk, 
            d2.nm_dokter as dokter_tujuan,
            mlite_rujukan_internal_poli.kd_dokter as kd_dokter_tujuan, 
            reg_periksa.tgl_registrasi as tgl_rujukan,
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
          WHERE reg_periksa.kd_poli != '$igd'
          AND reg_periksa.tgl_registrasi BETWEEN '$tgl_kunjungan' AND '$tgl_kunjungan_akhir'";

        if ($this->core->getUserInfo('role') != 'admin') {
          $sql_rujukan_internal .= " AND reg_periksa.kd_poli IN ('$poliklinik')";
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

        // Kata kunci yang sama juga menyaring daftar rujukan internal agar
        // pencarian di tab tersebut mencakup seluruh baris, bukan hanya yang
        // sedang tampil.
        $rujukanParams = [];
        if ($q !== '') {
          $sql_rujukan_internal .= " AND (pasien.nm_pasien LIKE ? OR reg_periksa.no_rkm_medis LIKE ? OR reg_periksa.no_rawat LIKE ? OR p1.nm_poli LIKE ? OR p2.nm_poli LIKE ? OR d1.nm_dokter LIKE ? OR d2.nm_dokter LIKE ?)";
          $rujukanParams = array_fill(0, 7, '%' . $q . '%');
        }

        $stmt = $this->db()->pdo()->prepare($sql_rujukan_internal);
        $stmt->execute($rujukanParams);
        $rows = $stmt->fetchAll();

        // Daftar rujukan internal tidak dipaginasi, jadi SEP diambil per potongan
        // no_rawat (satu query per potongan, bukan per baris).
        $sepMap = [];
        foreach (array_chunk(array_column($rows, 'no_rawat'), 500) as $noRawatChunk) {
          foreach ($this->db('bridging_sep')->where('no_rawat', 'IN', $noRawatChunk)->toArray() as $sep) {
            if (!isset($sepMap[$sep['no_rawat']])) {
              $sepMap[$sep['no_rawat']] = $sep;
            }
          }
        }

        $this->assign['list_rujukan_internal'] = [];
        foreach ($rows as $row) {
          $row['no_sep'] = isset($sepMap[$row['no_rawat']]['no_sep']) ? $sepMap[$row['no_rawat']]['no_sep'] : null;
          $this->assign['list_rujukan_internal'][] = $row;  
        }

        if (isset($_POST['no_rawat'])){
          $this->assign['reg_periksa'] = $this->db('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
            ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
            ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
            ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
            ->where('no_rawat', $_POST['no_rawat'])
            ->oneArray();
        } else {
          $this->assign['reg_periksa'] = [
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

      $this->assign['poliklinik'] = $this->db('poliklinik')->where('kd_poli', '<>', $this->settings->get('settings.igd'))->where('status', '1')->toArray();
      $this->assign['dokter'] = $this->db('dokter')->where('status', '1')->toArray();
      $this->assign['penjab'] = $this->db('penjab')->where('status', '1')->toArray();
      $date = date('Y-m-d');
      $jam = date('H:i:s');
      if (isset($_POST['no_rawat'])){
        $this->assign['reg_periksa'] = $this->db('reg_periksa')
          ->select('pasien.no_rkm_medis')
          ->select('pasien.nm_pasien')
          ->select('pasien.tgl_lahir')
          ->select('pasien.jk')
          ->select('pasien.no_tlp')
          ->select('reg_periksa.tgl_registrasi')
          ->select('reg_periksa.jam_reg')
          ->select('reg_periksa.no_rawat')
          ->select('reg_periksa.no_reg')
          ->select('poliklinik.kd_poli')
          ->select('dokter.kd_dokter')
          ->select('penjab.kd_pj')
          ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
          ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
          ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
          ->join('penjab', 'penjab.kd_pj=reg_periksa.kd_pj')
          ->where('no_rawat', $_POST['no_rawat'])
          ->oneArray();
        echo $this->draw('form.html', [
          'rawat_jalan' => htmlspecialchars_array($this->assign)
        ]);
      } else {
        $this->assign['reg_periksa'] = [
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
        $rawat = $this->db('reg_periksa')
          ->where('no_rkm_medis', $_POST['no_rkm_medis'])
          ->where('status_bayar', 'Belum Bayar')
          ->limit(1)
          ->oneArray();
          if($rawat) {
            $stts_daftar = "Transaksi tanggal ".date('Y-m-d', strtotime($rawat['tgl_registrasi']))." belum diselesaikan" ;
            $stts_daftar_hidden = $stts_daftar;
            if($this->settings->get('settings.cekstatusbayar') == 'false'){
              $stts_daftar_hidden = 'Lama';
            }
            $bg_status = 'has-error';
          } else {
            $result = $this->db('reg_periksa')->where('no_rkm_medis', $_POST['no_rkm_medis'])->oneArray();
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
        $rawat = $this->db('reg_periksa')
          ->where('no_rawat', $_POST['no_rawat'])
          ->oneArray();
        echo $this->draw('stts.daftar.html', [
          'stts_daftar' => htmlspecialchars($rawat['stts_daftar'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'stts_daftar_hidden' => htmlspecialchars($rawat['stts_daftar'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'bg_status' => ''
        ]);
      }
      exit();
    }

    public function postSave()
    {
      $maxRetries = 5;
      $retryCount = 0;
      $success = false;
      $lastError = '';

      while ($retryCount < $maxRetries && !$success) {
        $this->db()->pdo()->beginTransaction();
        try {
          if ($_POST['tgl_registrasi'] > date('Y-m-d')) {
            $_POST['no_reg'] = $this->core->setNoBooking($_POST['kd_dokter'], $_POST['tgl_registrasi'], $_POST['kd_poli']);
            $this->db('booking_registrasi')->save([
              'tanggal_booking' => date('Y-m-d'),
              'jam_booking' => date('H:i:s'),
              'no_rkm_medis' => $_POST['no_rkm_medis'],
              'tanggal_periksa' => $_POST['tgl_registrasi'],
              'kd_dokter' => $_POST['kd_dokter'],
              'kd_poli' => $_POST['kd_poli'],
              'no_reg' => $_POST['no_reg'],
              'kd_pj' => $_POST['kd_pj'],
              'limit_reg' => '0',
              'waktu_kunjungan' => $_POST['tgl_registrasi'] . ' ' . $_POST['jam_reg'],
              'status' => 'Belum'
            ]);
            $this->db()->pdo()->commit();
            $success = true;
            $query = true;
          } else if (!$this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {
            $_POST['no_rawat'] = $this->setNoRawat($_POST['tgl_registrasi']);
            
            $q = $this->db('reg_periksa')
                ->where('kd_poli', $_POST['kd_poli'])
                ->where('tgl_registrasi', $_POST['tgl_registrasi']);

            if ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true') {
                $q->where('kd_dokter', $_POST['kd_dokter']);
            }

            $urut = $q->nextRightNumber('no_reg', 3);
            $_POST['no_reg'] = sprintf('%03d', $urut);

            $_POST['status_lanjut'] = 'Ralan';
            $_POST['stts'] = 'Belum';
            $_POST['status_bayar'] = 'Belum Bayar';
            $_POST['p_jawab'] = '-';
            $_POST['almt_pj'] = '-';
            $_POST['hubunganpj'] = '-';

            $poliklinik = $this->db('poliklinik')->where('kd_poli', $_POST['kd_poli'])->oneArray();
            $_POST['biaya_reg'] = $poliklinik['registrasi'] ?? 0;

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

            $query = $this->db('reg_periksa')->save($_POST);
            $this->db()->pdo()->commit();
            $success = true;
          } else {
            $query = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
              'kd_poli' => $_POST['kd_poli'],
              'kd_dokter' => $_POST['kd_dokter'],
              'kd_pj' => $_POST['kd_pj']
            ]);
            $this->db()->pdo()->commit();
            $success = true;
          }
        } catch (\Exception $e) {
          $this->db()->pdo()->rollBack();
          if ($e->getCode() == '23000') {
            $retryCount++;
            usleep(100000);
            continue;
          }
          $lastError = $e->getMessage();
          break;
        }
      }

      if($query) {
        $data['status'] = 'success';
        echo json_encode(htmlspecialchars_array($data));
      } else {
        $data['status'] = 'error';
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }
      exit();
    }

    public function anyBooking($page = 1)
    {

      $this->core->addCSS(url('assets/css/jquery-ui.css'));
      $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

      // JS
      $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
      $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');

      $waapitoken =  $this->settings->get('wagateway.token');
      $waapiphonenumber =  $this->settings->get('wagateway.phonenumber');
      $nama_instansi =  $this->settings->get('settings.nama_instansi');

      if (isset($_POST['valid'])) {
          if (isset($_POST['no_rkm_medis']) && !empty($_POST['no_rkm_medis'])) {
              foreach ($_POST['no_rkm_medis'] as $item) {

                  $row = $this->db('booking_registrasi')->where('no_rkm_medis', $item)->where('tanggal_periksa', date('Y-m-d'))->oneArray();

                  $cek_stts_daftar = $this->db('reg_periksa')->where('no_rkm_medis', $item)->count();
                  $_POST['stts_daftar'] = 'Baru';
                  if($cek_stts_daftar > 0) {
                    $_POST['stts_daftar'] = 'Lama';
                  }

                  $biaya_reg = $this->db('poliklinik')->where('kd_poli', $row['kd_poli'])->oneArray();
                  $_POST['biaya_reg'] = $biaya_reg['registrasi'] ?? 0;
                  if($_POST['stts_daftar'] == 'Lama') {
                    $_POST['biaya_reg'] = $biaya_reg['registrasilama'];
                  }

                  $cek_status_poli = $this->db('reg_periksa')->where('no_rkm_medis', $item)->where('kd_poli', $row['kd_poli'])->count();
                  $_POST['status_poli'] = 'Baru';
                  if($cek_status_poli > 0) {
                    $_POST['status_poli'] = 'Lama';
                  }

                  // set umur
                  $tanggal = new \DateTime($this->getPasienInfo('tgl_lahir', $item));
                  $today = new \DateTime(date('Y-m-d'));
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

                  if($row['status'] == 'Belum') {
                    $maxRetriesInner = 5;
                    $retryCountInner = 0;
                    $successInner = false;
                    while ($retryCountInner < $maxRetriesInner && !$successInner) {
                      $this->db()->pdo()->beginTransaction();
                      try {
                        $no_rawat = $this->setNoRawat();
                        $insert = $this->db('reg_periksa')
                          ->save([
                            'no_reg' => $row['no_reg'],
                            'no_rawat' => $no_rawat,
                            'tgl_registrasi' => date('Y-m-d'),
                            'jam_reg' => date('H:i:s'),
                            'kd_dokter' => $row['kd_dokter'],
                            'no_rkm_medis' => $item,
                            'kd_poli' => $row['kd_poli'],
                            'p_jawab' => $this->getPasienInfo('namakeluarga', $item),
                            'almt_pj' => $this->getPasienInfo('alamatpj', $item),
                            'hubunganpj' => $this->getPasienInfo('keluarga', $item),
                            'biaya_reg' => $_POST['biaya_reg'],
                            'stts' => 'Belum',
                            'stts_daftar' => $_POST['stts_daftar'],
                            'status_lanjut' => 'Ralan',
                            'kd_pj' => $row['kd_pj'],
                            'umurdaftar' => $umur,
                            'sttsumur' => $sttsumur,
                            'status_bayar' => 'Belum Bayar',
                            'status_poli' => $_POST['status_poli']
                          ]);

                        if ($insert) {
                          $this->db('booking_registrasi')->where('no_rkm_medis', $item)->where('tanggal_periksa', date('Y-m-d'))->update('status', 'Terdaftar');
                        }
                        $this->db()->pdo()->commit();
                        $successInner = true;
                      } catch (\Exception $e) {
                        $this->db()->pdo()->rollBack();
                        if ($e->getCode() == '23000') {
                          $retryCountInner++;
                          usleep(100000);
                          continue;
                        }
                        break;
                      }
                    }

                    if ($successInner) {
                        $this->notify('success', 'Validasi sukses');
                    } else {
                        $this->notify('failure', 'Validasi gagal');
                    }
                  }
              }

              redirect(url([ADMIN, 'rawat_jalan', 'booking']));
          }
      }

      $this->_addHeaderFiles();
      $start_date = date('Y-m-d');
      if(isset($_GET['start_date']) && $_GET['start_date'] !='')
        $start_date = $_GET['start_date'];
      $end_date = date('Y-m-d');
      if(isset($_GET['end_date']) && $_GET['end_date'] !='')
        $end_date = $_GET['end_date'];
      $perpage = '10';
      $phrase = '';
      if(isset($_GET['s']))
        $phrase = $_GET['s'];

      // pagination
      $totalRecords = $this->db()->pdo()->prepare("SELECT booking_registrasi.no_rkm_medis FROM booking_registrasi, pasien WHERE booking_registrasi.no_rkm_medis = pasien.no_rkm_medis AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ?) AND booking_registrasi.tanggal_periksa BETWEEN ? AND ?");
      $totalRecords->execute(['%'.$phrase.'%', '%'.$phrase.'%', $start_date, $end_date]);
      $totalRecords = $totalRecords->fetchAll();

      $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'rawat_jalan', 'booking', '%d?s='.$phrase.'&start_date='.$start_date.'&end_date='.$end_date]));
      $this->assign['pagination'] = $pagination->nav('pagination','5');
      $this->assign['totalRecords'] = $totalRecords;

      $offset = $pagination->offset();
      $query = $this->db()->pdo()->prepare("SELECT booking_registrasi.*, pasien.nm_pasien, pasien.alamat, pasien.no_tlp, dokter.nm_dokter, poliklinik.nm_poli, penjab.png_jawab, pasien.no_peserta FROM booking_registrasi, pasien, dokter, poliklinik, penjab WHERE booking_registrasi.no_rkm_medis = pasien.no_rkm_medis AND booking_registrasi.kd_dokter = dokter.kd_dokter AND booking_registrasi.kd_poli = poliklinik.kd_poli AND booking_registrasi.kd_pj = penjab.kd_pj AND (booking_registrasi.no_rkm_medis LIKE ? OR pasien.nm_pasien LIKE ?) AND booking_registrasi.tanggal_periksa BETWEEN ? AND ? LIMIT ".(int)$perpage." OFFSET ".(int)$offset);
      $query->execute(['%'.$phrase.'%', '%'.$phrase.'%', $start_date, $end_date]);
      $rows = $query->fetchAll();

      $this->assign['list'] = [];
      if (count($rows)) {
          foreach ($rows as $row) {
              $row = htmlspecialchars_array($row);
              $this->assign['list'][] = $row;
          }
      }

      $this->assign['searchUrl'] =  url([ADMIN, 'rawat_jalan', 'booking', $page.'?s='.$phrase.'&start_date='.$start_date.'&end_date='.$end_date]);
      return $this->draw('booking.html', ['booking' => htmlspecialchars_array($this->assign), 'waapitoken' => htmlspecialchars_array($waapitoken), 'waapiphonenumber' => htmlspecialchars_array($waapiphonenumber), 'nama_instansi' => htmlspecialchars_array($nama_instansi)]);

    }

    public function getBookingPeriksa()
    {
        $date = date('Y-m-d');
        $text = 'Booking Periksa';

        // CSS
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'), 'footer');

        return $this->draw('booking.periksa.html',
          [
            'text' => $text,
            'waapitoken' => $this->settings->get('wagateway.token'),
            'waapiphonenumber' => $this->settings->get('wagateway.phonenumber'),
            'nama_instansi' => $this->settings->get('settings.nama_instansi'),
            'booking' => $this->db('booking_periksa')
              ->select([
                'no_booking' => 'booking_periksa.no_booking',
                'tanggal' => 'booking_periksa.tanggal',
                'nama' => 'booking_periksa.nama',
                'no_telp' => 'booking_periksa.no_telp',
                'alamat' => 'booking_periksa.alamat',
                'email' => 'booking_periksa.email',
                'nm_poli' => 'poliklinik.nm_poli',
                'status' => 'booking_periksa.status',
                'tanggal_booking' => 'booking_periksa.tanggal_booking'
              ])
              ->join('poliklinik', 'poliklinik.kd_poli = booking_periksa.kd_poli')
              //->where('tambahan_pesan', 'jkn_mobile')
              ->toArray()
          ]
        );
    }

    public function postSaveBookingPeriksa()
    {
      $this->db('booking_periksa')->where('no_booking', $_POST['no_booking'])->save(['status' => $_POST['status']]);
      $this->db('booking_periksa_balasan')
      ->save([
        'no_booking' => $_POST['no_booking'],
        'balasan' => $_POST['message']
      ]);
      exit();
    }

    public function anyKontrol()
    {
      $rows = $this->db('booking_registrasi')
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
        'kd_dokter' => $this->core->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
        'status' => 'Menunggu'
      ]);

      if ($query) {
        $this->db('booking_registrasi')
          ->save([
            'tanggal_booking' => date('Y-m-d'),
            'jam_booking' => date('H:i:s'),
            'no_rkm_medis' => $_POST['no_rkm_medis'],
            'tanggal_periksa' => $_POST['tanggal_datang'],
            'kd_dokter' => $this->core->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']),
            'kd_poli' => $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']),
            'no_reg' => $this->core->setNoBooking($this->core->getRegPeriksaInfo('kd_dokter', $_POST['no_rawat']), $_POST['tanggal_datang'], $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat'])),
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
      $maping_poli_bpjs = $this->db('maping_poli_bpjs')->where('kd_poli_rs', $this->core->getRegPeriksaInfo('kd_poli', $_POST['no_rawat']))->oneArray();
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
      $statusUrl = 'insert';
      $method = 'post';

      $data = json_encode($data);

      $url = $this->api_url . 'RencanaKontrol/' . $statusUrl;
      $output = BpjsService::$method($url, $data, $this->consid, $this->secretkey, $this->user_key, $tStamp);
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
      $this->db('booking_registrasi')->where('kd_dokter', $_POST['kd_dokter'])->where('no_rkm_medis', $_POST['no_rkm_medis'])->where('tanggal_periksa', $_POST['tanggal_periksa'])->where('status', 'Belum')->delete();
      $this->db('skdp_bpjs')->where('kd_dokter', $_POST['kd_dokter'])->where('no_rkm_medis', $_POST['no_rkm_medis'])->where('tanggal_datang', $_POST['tanggal_periksa'])->where('status', 'Menunggu')->delete();
      exit();
    }


    public function getPersetujuanUmum($no_rkm_medis)
    {
      $settings = $this->settings('settings');
      $this->tpl->set('settings', $this->tpl->noParse_array(htmlspecialchars_array($settings)));
      $pasien = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
      echo $this->draw('persetujuan.umum.html', ['pasien' => htmlspecialchars_array($pasien)]);
      echo \Systems\Lib\Event::render('rawat_jalan.persetujuan_umum_link', [$no_rkm_medis]);
      exit();
    }

    public function getJadwal()
    {
        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        $rows = $this->db('jadwal')->join('dokter', 'dokter.kd_dokter = jadwal.kd_dokter')->join('poliklinik', 'poliklinik.kd_poli = jadwal.kd_poli')->toArray();
        $this->assign['jadwal'] = [];
        foreach ($rows as $row) {
            $row['delURL'] = url([ADMIN, 'rawat_jalan', 'jadwaldel', $row['kd_dokter'], $row['hari_kerja']]);
            $row['editURL'] = url([ADMIN, 'rawat_jalan', 'jadwaledit', $row['kd_dokter'], $row['hari_kerja']]);
            $this->assign['jadwal'][] = $row;
        }

        return $this->draw('jadwal.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
    }

    public function getJadwalDel($kd_dokter, $hari_kerja)
    {
        if ($pendaftaran = $this->db('jadwal')->where('kd_dokter', $kd_dokter)->where('hari_kerja', $hari_kerja)->oneArray()) {
            if ($this->db('jadwal')->where('kd_dokter', $kd_dokter)->where('hari_kerja', $hari_kerja)->delete()) {
                $this->notify('success', 'Hapus sukses');
            } else {
                $this->notify('failure', 'Hapus gagal');
            }
        }
        redirect(url([ADMIN, 'rawat_jalan', 'jadwal']));
    }

    public function getJadwalAdd()
    {
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        } else {
            $this->assign['form'] = [
              'kd_dokter' => '',
              'hari_kerja' => '',
              'jam_mulai' => '',
              'jam_selesai' => '',
              'kd_poli' => '',
              'kuota' => ''
            ];
        }
        $this->assign['title'] = 'Tambah Jadwal Dokter';
        $this->assign['dokter'] = $this->db('dokter')->toArray();
        $this->assign['poliklinik'] = $this->db('poliklinik')->toArray();
        $this->assign['hari_kerja'] = $this->core->getEnum('jadwal', 'hari_kerja');
        $this->assign['postUrl'] = url([ADMIN, 'rawat_jalan', 'jadwalsave', $this->assign['form']['kd_dokter'], $this->assign['form']['hari_kerja']]);
        return $this->draw('jadwal.form.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
    }

    public function getJadwalEdit($id, $hari_kerja)
    {
        $this->core->addCSS(url('assets/css/jquery-ui.css'));
        $this->core->addCSS(url('assets/css/jquery.timepicker.css'));

        // JS
        $this->core->addJS(url('assets/jscripts/jquery-ui.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/jquery.timepicker.js'), 'footer');
        $this->_addHeaderFiles();
        $row = $this->db('jadwal')->where('kd_dokter', $id)->where('hari_kerja', $hari_kerja)->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['title'] = 'Edit Jadwal';
            $this->assign['hari_kerja'] = $this->core->getEnum('jadwal', 'hari_kerja');
            $this->assign['dokter'] = $this->db('dokter')->toArray();
            $this->assign['poliklinik'] = $this->db('poliklinik')->toArray();

            $this->assign['postUrl'] = url([ADMIN, 'rawat_jalan', 'jadwalsave', $this->assign['form']['kd_dokter'], $this->assign['form']['hari_kerja']]);
            return $this->draw('jadwal.form.html', ['pendaftaran' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'rawat_jalan', 'jadwal']));
        }
    }

    public function postJadwalSave($id = null, $hari_kerja = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'rawat_jalan', 'jadwal']);
        } else {
            $location = url([ADMIN, 'rawat_jalan', 'jadwaledit', $_POST['kd_dokter'], $_POST['hari_kerja']]);
        }

        if (checkEmptyFields(['kd_dokter', 'hari_kerja', 'kd_poli'], $_POST)) {
            $this->notify('failure', 'Isian kosong');
            redirect($location, $_POST);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (!$id) {    // new
                $query = $this->db('jadwal')->save($_POST);
            } else {        // edit
                $query = $this->db('jadwal')->where('kd_dokter', $id)->where('hari_kerja', $hari_kerja)->save($_POST);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location);
        }

        redirect($location, $_POST);
    }

    public function postStatusRawat()
    {
      $datetime = date('Y-m-d H:i:s');
      $cek = $this->db('mutasi_berkas')->where('no_rawat', $_POST['no_rawat'])->oneArray();
      if($_POST['stts'] == 'Berkas Dikirim') {
          if(!$this->db('mutasi_berkas')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {
            $this->db('mutasi_berkas')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
              'status' => 'Sudah Dikirim',
              'dikirim' => $datetime,
              'diterima' => '0000-00-00 00:00:00',
              'kembali' => '0000-00-00 00:00:00',
              'tidakada' => '0000-00-00 00:00:00',
              'ranap' => '0000-00-00 00:00:00'
            ]);
          }
      } else if ($_POST['stts'] == 'Berkas Diterima') {
          if(!$this->db('mutasi_berkas')->where('no_rawat', $_POST['no_rawat'])->oneArray()) {
            $this->db('mutasi_berkas')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
              'status' => 'Sudah Diterima',
              'dikirim' => $datetime,
              'diterima' => $datetime,
              'kembali' => '0000-00-00 00:00:00',
              'tidakada' => '0000-00-00 00:00:00',
              'ranap' => '0000-00-00 00:00:00'
            ]);
          } else {
            $this->db('mutasi_berkas')->where('no_rawat', $_POST['no_rawat'])->save([
              'status' => 'Sudah Diterima',
              'diterima' => $datetime
            ]);
          }
          $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save($_POST);
      } else {
          $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save($_POST);
      }
      exit();
    }

    public function postStatusLanjut()
    {
      $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->save([
        'status_lanjut' => $_POST['status_lanjut']
      ]);
      exit();
    }

    public function anyPasien()
    {
      if(isset($_POST['cari'])) {
        $pasien = $this->db('pasien')
          ->like('no_rkm_medis', '%'.htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
          ->orLike('nm_pasien', '%'.htmlspecialchars($_POST['cari'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'%')
          ->asc('no_rkm_medis')
          ->limit(5)
          ->toArray();
      }
      echo $this->draw('pasien.html', ['pasien' => htmlspecialchars_array($pasien ?? [])]);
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
        ->where('no_rawat', $_GET['no_rawat'])
        ->oneArray();
      echo $this->draw('antrian.html', ['rawat_jalan' => htmlspecialchars_array($rawat_jalan)]);
      exit();
    }

    public function postHapus()
    {
      $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->delete();
      exit();
    }

    public function postSaveDetail()
    {
      if($_POST['kat'] == 'tindakan') {
        $jns_perawatan = $this->db('jns_perawatan')->where('kd_jenis_prw', $_POST['kd_jenis_prw'])->oneArray();
        if($_POST['provider'] == 'rawat_jl_dr') {
          for ($i = 0; $i < $_POST['jml_tindakan']; $i++) {          
            $this->db('rawat_jl_dr')->save([
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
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
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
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
              'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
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

      echo $this->draw('rincian.html', ['rawat_jl_dr' => htmlspecialchars_array($rawat_jl_dr), 'rawat_jl_pr' => htmlspecialchars_array($rawat_jl_pr), 'rawat_jl_drpr' => htmlspecialchars_array($rawat_jl_drpr), 'jumlah_total' => $jumlah_total, 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]);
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
      $void_ranap_count = count($result_ranap_void);

      $mapping_snomeds = $this->db('mlite_mapping_snomed_icd')
        ->where('no_rawat', $_POST['no_rawat'])
        ->toArray();
      $mapping_snomed = [];
      foreach ($mapping_snomeds as $row_mapping_snomed) {
        $penyakit = $this->db('penyakit')->where('kd_penyakit', $row_mapping_snomed['kd_penyakit'])->oneArray();
        $row_mapping_snomed['nm_penyakit'] = $penyakit ? $penyakit['nm_penyakit'] : '';
        $mapping_snomed[] = $row_mapping_snomed;
      }

      $mapping_snomeds_icd9 = $this->db('mlite_mapping_snomed_icd9')
        ->where('no_rawat', $_POST['no_rawat'])
        ->toArray();
      $mapping_snomed_icd9 = [];
      foreach ($mapping_snomeds_icd9 as $row_mapping_snomed_icd9) {
        $tindakan = $this->db('icd9')->where('kode', $row_mapping_snomed_icd9['kd_tindakan'])->oneArray();
        $row_mapping_snomed_icd9['nm_tindakan'] = $tindakan ? $tindakan['deskripsi_panjang'] : '';
        $mapping_snomed_icd9[] = $row_mapping_snomed_icd9;
      }

      echo $this->draw('soap.html', ['pemeriksaan' => htmlspecialchars_array($result), 'pemeriksaan_ranap' => htmlspecialchars_array($result_ranap), 'pemeriksaan_aktif' => htmlspecialchars_array($result_aktif), 'pemeriksaan_ranap_aktif' => htmlspecialchars_array($result_ranap_aktif), 'pemeriksaan_void' => htmlspecialchars_array($result_void), 'pemeriksaan_ranap_void' => htmlspecialchars_array($result_ranap_void), 'void_count' => $void_count, 'void_ranap_count' => $void_ranap_count, 'current_user' => $current_user, 'diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur), 'mapping_snomed' => htmlspecialchars_array($mapping_snomed), 'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9), 'admin_mode' => $this->settings->get('settings.admin_mode')]);
      exit();
    }

    public function anySoapHistory()
    {
      \Systems\Lib\SoapRevision::outputHistoryJson($this->core);
    }

    public function apiSaveSOAP()
    {
        $username = $this->core->checkAuth('POST');

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $required = ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'suhu_tubuh', 'tensi', 'nadi', 'respirasi', 'tinggi', 'berat', 'gcs', 'keluhan', 'pemeriksaan', 'alergi', 'lingkar_perut', 'rtl', 'penilaian', 'instruksi', 'evaluasi', 'nip'];
        
        foreach($required as $field) {
            if(!isset($input[$field])) {
                return ['status' => 'error', 'message' => 'Field '.$field.' missing'];
            }
        }

        try {
            if(!$this->db('pemeriksaan_ralan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tgl_perawatan', $input['tgl_perawatan'])
                ->where('jam_rawat', $input['jam_rawat'])
                ->where('nip', $input['nip'])
                ->oneArray()) {

                if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
                    return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
                }

                $this->db('pemeriksaan_ralan')->save($input);
            } else {

                if (!$this->core->checkPermission($username, 'can_update', 'rawat_jalan')) {
                    return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
                }

                $this->db('pemeriksaan_ralan')
                    ->where('no_rawat', $input['no_rawat'])
                    ->where('tgl_perawatan', $input['tgl_perawatan'])
                    ->where('jam_rawat', $input['jam_rawat'])
                    ->where('nip', $input['nip'])
                    ->save($input);
            }
            return ['status' => 'success', 'message' => 'SOAP saved'];
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function apiDeleteSOAP()
    {
        $username = $this->core->checkAuth('DELETE');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_REQUEST;

        if(empty($input['no_rawat']) || empty($input['tgl_perawatan']) || empty($input['jam_rawat'])) {
            return ['status' => 'error', 'message' => 'Parameters incomplete'];
        }

        try {
            $this->db('pemeriksaan_ralan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tgl_perawatan', $input['tgl_perawatan'])
                ->where('jam_rawat', $input['jam_rawat'])
                ->delete();
            return ['status' => 'success', 'message' => 'SOAP deleted'];
        } catch (\PDOException $e) {
            $message = $e->getMessage();
            $message = preg_replace('/`[^`]+`\./', '', $message);
            return ['status' => 'error', 'message' => htmlspecialchars_array($message)];
        }
    }

    public function postSaveSOAP()
    {
      $_POST['nip'] = $this->core->getUserInfo('username', null, true);

      // Lewat SoapRevision agar koreksi tercatat sebagai revisi berjejak audit
      // (termasuk permintaan alasan saat melewati masa tenggang 15 menit).
      $res = \Systems\Lib\SoapRevision::saveSoap($this->core, 'rawat_jalan', 'pemeriksaan_ralan', $_POST);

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
        'rawat_jalan',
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
        ->like('nm_perawatan', '%'.$_POST['layanan'].'%')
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
        $filePath = isset($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : '';
        if (empty($filePath) || !file_exists($filePath)) {
          echo 'Gagal menambahkan gambar: berkas tidak ditemukan';
          exit();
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
          CURLOPT_POSTFIELDS => array('file'=> new \CURLFILE($filePath),'token' => $this->settings->get('api.berkasdigital_key'), 'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'kode' => $_POST['kode']),
          CURLOPT_HTTPHEADER => array(),
        ));

        $response = curl_exec($curl);
        $curlError = curl_error($curl);

        curl_close($curl);
        $json = is_string($response) ? json_decode($response, true) : null;
        if(is_array($json) && isset($json['status']) && $json['status'] == 'Success' && isset($json['msg'])) {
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
            $query = $this->db('berkas_digital_perawatan')->save(['no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'kode' => $_POST['kode'], 'lokasi_file' => $lokasi_file]);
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
            $output .= '<li class="list-group-item link-class">'.$row["kd_dokter"].': '.$row["nm_dokter"].'</li>';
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
            $output .= '<li class="list-group-item link-class">'.$row["nip"].': '.$row["nama"].'</li>';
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

      $q = $this->db('reg_periksa')
          ->where('kd_poli', $_POST['kd_poli'])
          ->where('tgl_registrasi', $tgl_registrasi);

      if ($this->settings->get('settings.dokter_ralan_per_dokter') == 'true') {
          $q->where('kd_dokter', $_POST['kd_dokter']);
      }

      $urut = $q->nextRightNumber('no_reg', 3);

      $_next_no_reg = sprintf('%03d', $urut);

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

      $jadwal_dokter = $this->db('jadwal')->where('kd_poli', $_POST['kd_poli'])->where('kd_dokter', $_POST['kd_dokter'])->where('hari_kerja', $hari)->oneArray();
      $jadwal_poli = $this->db('jadwal')->where('kd_poli', $_POST['kd_poli'])->where('hari_kerja', $hari)->toArray();
      $kuota_poli = 0;
      foreach ($jadwal_poli as $row) {
        $kuota_poli += $row['kuota'];
      }
      if($this->settings->get('settings.dokter_ralan_per_dokter') == 'true' && $this->settings->get('settings.ceklimit') == 'true' && $_next_no_reg > $jadwal_dokter['kuota']) {
        $_next_no_reg = '888888';
      }
      if($this->settings->get('settings.dokter_ralan_per_dokter') == 'false' && $this->settings->get('settings.ceklimit') == 'true' && $_next_no_reg > $kuota_poli) {
        $_next_no_reg = '999999';
      }
      echo $_next_no_reg;
      exit();
    }

    public function getPasienInfo($field, $no_rkm_medis)
    {
        $row = $this->db('pasien')->where('no_rkm_medis', $no_rkm_medis)->oneArray();
        return $row[$field];
    }

    public function getRegPeriksaInfo($field, $no_rawat)
    {
        $row = $this->db('reg_periksa')->where('no_rawat', $no_rawat)->oneArray();
        return $row[$field];
    }

    public function setNoRawat($date = null)
    {
        $date = $date ?? date('Y-m-d');
        $urut = $this->db('reg_periksa')
            ->where('tgl_registrasi', $date)
            ->nextRightNumber('no_rawat', 6);
        if(empty($urut)) {
          $urut = '000000';
        }
        $next_no_rawat = sprintf('%06s', $urut);
        $next_no_rawat = str_replace('-', '/', $date).'/'.$next_no_rawat;

        return $next_no_rawat;
    }

    public function postCetak()
    {
        $this->db()->pdo()->exec("DELETE FROM mlite_temporary");

        $cari      = $_POST['cari'];
        $tgl_awal  = $_POST['tgl_awal'];
        $tgl_akhir = $_POST['tgl_akhir'];
        $igd       = $this->settings->get('settings.igd');

        $this->db()->pdo()->exec("
            INSERT INTO mlite_temporary (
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
              `temp19`
            )
            SELECT *
            FROM reg_periksa
            WHERE kd_poli <> '$igd'
            AND tgl_registrasi BETWEEN '$tgl_awal' AND '$tgl_akhir'
        ");

        exit;
    }


    public function getCetakPdf()
    {
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'orientation' => 'L'
        ]);

        $mpdf->SetHTMLHeader($this->core->setPrintHeader());
        $mpdf->SetHTMLFooter($this->core->setPrintFooter());

        // ambil data
        $cetak = $this->db('mlite_temporary')->toArray();

        // inject ke template
        $this->tpl->set('cetak', $cetak);

        // render template (PATH BENAR)
        $html = $this->draw('cetak.rawat_jalan.html');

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

    public function getExcel()
    {
      $file = "data.pasien.rawat.jalan.xls";
      $html = file_get_contents(url(ADMIN.'/tmp/cetak.rawat_jalan.html'));
      header("Content-type: application/vnd-ms-excel");
      header("Content-Disposition: attachment; filename=$file");
      echo "<!DOCTYPE html><html><head></head><body>";
      echo $html;
      echo "</body></html>";
      exit();
    }
    
    public function postObatKronis()
    {
      if (isset($_POST['no_rawat']) && $_POST['no_rawat'] !='') {
        $reg_periksa = $this->db('reg_periksa')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        $bridging_sep = $this->db('bridging_sep')->where('no_rawat', $_POST['no_rawat'])->oneArray();
        if(!$bridging_sep) {
          $bridging_sep['no_sep'] = '';
        }
        $this->db('mlite_veronisa')->save([
          'tanggal' => date('Y-m-d'),
          'no_rkm_medis' => $reg_periksa['no_rkm_medis'],
          'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'tgl_registrasi' => $reg_periksa['tgl_registrasi'],
          'nosep' => $bridging_sep['no_sep'],
          'status' => 'Belum',
          'username' => $this->core->getUserInfo('username', null, true)
        ]);
      }
      exit();
    }

    public function postKPS()
    {
      if (isset($_POST['no_rawat']) && $_POST['no_rawat'] !='') {
        $this->db('catatan_perawatan')->save([
          'tanggal' => date('Y-m-d'),
          'jam' => date('H:i:s'),
          'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
          'kd_dokter' => $_POST['kd_dokter'],
          'catatan' => 'KPS'
        ]);
      }
      exit();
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

    public function getSepDetail($no_sep)
    {
      $sep = $this->db('bridging_sep')->where('no_sep', $no_sep)->oneArray();
      $this->tpl->set('sep', $this->tpl->noParse_array(htmlspecialchars_array($sep)));

      $potensi_prb = $this->db('bpjs_prb')->where('no_sep', $no_sep)->oneArray();
      $data_sep['potensi_prb'] = $potensi_prb['prb'] ?? null;
      echo $this->draw('sep.detail.html', ['data_sep' => htmlspecialchars_array($data_sep)]);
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
        $this->tpl->set('nomor_surat', $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'));
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.rujukan.html', true);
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
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.sehat.html', true);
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
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.sakit.html', true);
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
        echo $this->tpl->draw(MODULES.'/rawat_jalan/view/admin/surat.perawatan.html', true);
        exit();
    }

    public function postSimpanSuratSakit()
    {
      $query = $this->db('mlite_surat_sakit')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratSehat()
    {
      $query = $this->db('mlite_surat_sehat')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratRujukan()
    {
      $query = $this->db('mlite_surat_rujukan')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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
        $data['msg'] = $query->errorInfo()['2'];
        echo json_encode(htmlspecialchars_array($data));
      }

      exit();
    }

    public function postSimpanSuratPerawatan()
    {
      $query = $this->db('mlite_surat_perawatan')->save([
        'nomor_surat' => $_POST['nomor_surat'], 
        'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 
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
        $data['msg'] = $query->errorInfo()['2'];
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
      if ($snomed_concept_id !== '' && $snomed_term !== '' && $this->isValidSnomedConceptId($snomed_concept_id)) {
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
            $output .= '<li class="list-group-item link-class">'.$row["kode"].': '.$row["deskripsi_panjang"].'</li>';
          }
        } else {
          $output .= '<li class="list-group-item link-class">Tidak ada yang cocok.</li>';
        }
        echo $output;
      }
  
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
      $status_penyakit = in_array($status_penyakit, ['Baru', 'Lama'], true) ? $status_penyakit : 'Baru';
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

    public function getAjax()
    {
      header('Content-type: application/json');
      $show = isset($_GET['show']) ? $_GET['show'] : '';
      switch($show){
        default:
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
          $array = [];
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
        ->toArray();
      $mapping_snomed = [];
      foreach ($mapping_snomeds as $row_mapping_snomed) {
        $penyakit = $this->db('penyakit')->where('kd_penyakit', $row_mapping_snomed['kd_penyakit'])->oneArray();
        $row_mapping_snomed['nm_penyakit'] = $penyakit ? $penyakit['nm_penyakit'] : '';
        $mapping_snomed[] = $row_mapping_snomed;
      }

      $mapping_snomeds_icd9 = $this->db('mlite_mapping_snomed_icd9')
        ->where('no_rawat', $no_rawat)
        ->toArray();
      $mapping_snomed_icd9 = [];
      foreach ($mapping_snomeds_icd9 as $row_mapping_snomed_icd9) {
        $tindakan = $this->db('icd9')->where('kode', $row_mapping_snomed_icd9['kd_tindakan'])->oneArray();
        $row_mapping_snomed_icd9['nm_tindakan'] = $tindakan ? $tindakan['deskripsi_panjang'] : '';
        $mapping_snomed_icd9[] = $row_mapping_snomed_icd9;
      }

      echo $this->draw('display.icd.html', ['diagnosa' => htmlspecialchars_array($diagnosa), 'prosedur' => htmlspecialchars_array($prosedur), 'mapping_snomed' => htmlspecialchars_array($mapping_snomed), 'mapping_snomed_icd9' => htmlspecialchars_array($mapping_snomed_icd9)]);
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
        $data_petugas = $this->db('petugas')->select('nip, nama')->where('status', '1')->toArray();
        echo $this->draw('assesment.html', [
            'reg_periksa' => htmlspecialchars_array($this->db('reg_periksa')->where('no_rawat', $no_rawat_reverted)->oneArray()),
            'penilaian_awal_keperawatan_ralan' => htmlspecialchars_array($penilaian_awal_keperawatan_ralan),
            'pasien' => $this->db('pasien')->where('no_rawat', $no_rawat_reverted)->join('reg_periksa','pasien.no_rkm_medis=reg_periksa.no_rkm_medis')->oneArray(),
            'petugas' => $existing_assessment ? $this->db('petugas')->where('no_rawat', $no_rawat_reverted)->join('penilaian_awal_keperawatan_ralan','petugas.nip=penilaian_awal_keperawatan_ralan.nip')->oneArray() : [],
            'data_assessment' => $data_assessment, 
            'petugas_list' => htmlspecialchars_array($data_petugas) 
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
                    'message' => 'Field ' . $field . ' harus diisi',
                    'field' => $field,
                    'value' => $value,
                    'trimmed_value' => $trimmed_value,
                    'debug_info' => [
                        'isset' => isset($_POST[$field]),
                        'original_value' => $value,
                        'trimmed_value' => $trimmed_value,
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
            'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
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

    public function postRujukanInternal()
    {
        try {
            $query = $this->db('mlite_rujukan_internal_poli')
                ->save([
                    'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'kd_poli' => $_POST['kd_poli'],
                    'kd_dokter' => $_POST['kd_dokter'], 
                    'isi_rujukan' => $_POST['isi_rujukan']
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
        $poliklinik = $this->db('poliklinik')->where('status', '1')->toArray();
        $dokter = $this->db('dokter')->where('status', '1')->toArray();
        $this->assign['poliklinik'] = $poliklinik;
        $this->assign['dokter'] = $dokter;
        $this->assign['websocket'] = $this->settings->get('settings.websocket');
        $this->assign['websocket_proxy'] = $this->settings->get('settings.websocket_proxy');
        echo $this->draw(MODULES.'/rawat_jalan/js/admin/rawat_jalan.js', ['cek_role' => $cek_role, 'mlite' => htmlspecialchars_array($this->assign)]);
        exit();
    }

    public function anyDataTb()
    {
        try {
            // Add debugging
            error_log('anyDataTb called with POST: ' . print_r($_POST, true));
            
            // Validate POST data
            if(empty($_POST['no_rawat'])) {
                throw new \Exception('No rawat tidak ditemukan');
            }
            
            $no_rawat = $_POST['no_rawat'];
            $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
            $nm_pasien = $_POST['nm_pasien'] ?? '';
            
            // Get patient data from reg_periksa and pasien tables
            $patient_data = $this->db('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                ->where('reg_periksa.no_rawat', $no_rawat)
                ->oneArray();
            
            $tgl_lahir = '';
            $jk = '';
            $alamat = '';
            $no_tlp = '';
            $umur = '';
            
            if($patient_data) {
                $tgl_lahir = $patient_data['tgl_lahir'] ?? '';
                $jk = $patient_data['jk'] ?? '';
                $alamat = $patient_data['alamat'] ?? '';
                $no_tlp = $patient_data['no_tlp'] ?? '';
                
                // Calculate age
                if(!empty($patient_data['tgl_lahir'])) {
                    $birth_date = new \DateTime($patient_data['tgl_lahir']);
                    $current_date = new \DateTime();
                    $age = $current_date->diff($birth_date)->y;
                    $umur = $age;
                }
            }
            
            try {
                $data_tb = $this->db('data_tb')->where('no_rawat', $no_rawat)->oneArray();
                if(!$data_tb) {
                    $data_tb = $this->getDefaultDataTb($no_rawat);
                }
            } catch(\Exception $e) {
                error_log('Error querying data_tb: ' . $e->getMessage());
                $data_tb = $this->getDefaultDataTb($no_rawat);
            }
            
            // Add patient data to data_tb array for template access
            $data_tb['tgl_lahir'] = $tgl_lahir;
            $data_tb['jk'] = $jk;
            $data_tb['alamat'] = $alamat;
            $data_tb['no_tlp'] = $no_tlp;
            $data_tb['umur'] = $umur;
            
            $html = $this->draw('form.data_tb.html', [
                'data_tb' => htmlspecialchars_array($data_tb),
                'no_rawat' => htmlspecialchars_array($no_rawat),
                'no_rkm_medis' => $no_rkm_medis,
                'nm_pasien' => $nm_pasien
            ]);
            
            error_log('anyDataTb HTML length: ' . strlen($html));
            echo $html;
            
        } catch(\Exception $e) {
            error_log('anyDataTb error: ' . $e->getMessage());
            echo '<div class="modal-header">';
            echo '<button type="button" class="close" data-dismiss="modal">&times;</button>';
            echo '<h4 class="modal-title">Error - Data TB</h4>';
            echo '</div>';
            echo '<div class="modal-body">';
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            echo '<p>Silakan hubungi administrator sistem.</p>';
            echo '</div>';
        }
        exit();
    }

    private function getDefaultDataTb($no_rawat) {
        return [
            'no_rawat' => $no_rawat,
            'id_tb_03' => '',
            'id_periode_laporan' => '',
            'tanggal_buat_laporan' => '',
            'tahun_buat_laporan' => date('Y'),
            'kd_wasor' => '',
            'noregkab' => '',
            'id_propinsi' => '',
            'kd_kabupaten' => '',
            'id_kecamatan' => '',
            'id_kelurahan' => '',
            'nama_rujukan' => '',
            'sebutkan1' => '',
            'tipe_diagnosis' => '',
            'klasifikasi_lokasi_anatomi' => '',
            'klasifikasi_riwayat_pengobatan' => '',
            'klasifikasi_status_hiv' => '',
            'total_skoring_anak' => '',
            'konfirmasiSkoring5' => '',
            'konfirmasiSkoring6' => '',
            'tanggal_mulai_pengobatan' => '',
            'paduan_oat' => '',
            'sumber_obat' => '',
            'sebutkan' => '',
            'sebelum_pengobatan_hasil_mikroskopis' => '',
            'sebelum_pengobatan_hasil_tes_cepat' => '',
            'sebelum_pengobatan_hasil_biakan' => '',
            'noreglab_bulan_2' => '',
            'hasil_mikroskopis_bulan_2' => '',
            'noreglab_bulan_3' => '',
            'hasil_mikroskopis_bulan_3' => '',
            'noreglab_bulan_5' => '',
            'hasil_mikroskopis_bulan_5' => '',
            'akhir_pengobatan_noreglab' => '',
            'akhir_pengobatan_hasil_mikroskopis' => '',
            'tanggal_hasil_akhir_pengobatan' => '',
            'hasil_akhir_pengobatan' => '',
            'tanggal_dianjurkan_tes' => '',
            'tanggal_tes_hiv' => '',
            'hasil_tes_hiv' => '',
            'ppk' => '',
            'art' => '',
            'tb_dm' => '',
            'terapi_dm' => '',
            'pindah_ro' => '',
            'status_pengobatan' => '',
            'foto_toraks' => '',
            'toraks_tdk_dilakukan' => '',
            'keterangan' => '',
            'kode_icd_x' => '',
            // Additional fields found in template
            'tanggal_daftar' => '',
            'tanggal_mulai_berobat' => '',
            'tipe_diagnosis_tb' => '',
            'lokasi_anatomi' => '',
            'klasifikasi_tb' => '',
            'klasifikasi_kasus' => '',
            'sebutkan2' => '',
            'skoring_kontak_tb' => '',
            'skoring_uji_tuberkulin' => '',
            'skoring_status_gizi' => '',
            'skoring_demam_tanpa_sebab' => '',
            'skoring_batuk_kronik' => '',
            'skoring_pembesaran_kelenjar_limfe' => '',
            'skoring_pembengkakan_tulang_sendi' => '',
            'skoring_foto_toraks' => '',
            'skoring_total_skor' => ''
        ];
    }

    public function postDataTbSave()
    {
        try {
            // Validasi input
            if(empty($_POST['no_rawat'])) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            // Cek apakah data sudah ada
            $existing = $this->db('data_tb')->where('no_rawat', $_POST['no_rawat'])->oneArray();

            // Siapkan data untuk disimpan
            $data = [
                'no_rawat' => htmlspecialchars($_POST['no_rawat'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'id_tb_03' => isset($_POST['id_tb_03']) ? $_POST['id_tb_03'] : null,
                'id_periode_laporan' => isset($_POST['id_periode_laporan']) ? $_POST['id_periode_laporan'] : null,
                'tanggal_buat_laporan' => isset($_POST['tanggal_buat_laporan']) && !empty($_POST['tanggal_buat_laporan']) ? $_POST['tanggal_buat_laporan'] : null,
                'tahun_buat_laporan' => isset($_POST['tahun_buat_laporan']) && !empty($_POST['tahun_buat_laporan']) ? (int)$_POST['tahun_buat_laporan'] : null,
                'kd_wasor' => isset($_POST['kd_wasor']) && !empty($_POST['kd_wasor']) ? (int)$_POST['kd_wasor'] : null,
                'noregkab' => isset($_POST['noregkab']) && !empty($_POST['noregkab']) ? (int)$_POST['noregkab'] : null,
                'id_propinsi' => isset($_POST['id_propinsi']) ? $_POST['id_propinsi'] : null,
                'kd_kabupaten' => isset($_POST['kd_kabupaten']) ? $_POST['kd_kabupaten'] : null,
                'id_kecamatan' => isset($_POST['id_kecamatan']) ? $_POST['id_kecamatan'] : null,
                'id_kelurahan' => isset($_POST['id_kelurahan']) ? $_POST['id_kelurahan'] : null,
                'nama_rujukan' => isset($_POST['nama_rujukan']) ? $_POST['nama_rujukan'] : null,
                'sebutkan1' => isset($_POST['sebutkan1']) ? $_POST['sebutkan1'] : null,
                'tipe_diagnosis' => isset($_POST['tipe_diagnosis']) ? $_POST['tipe_diagnosis'] : null,
                'klasifikasi_lokasi_anatomi' => isset($_POST['klasifikasi_lokasi_anatomi']) ? $_POST['klasifikasi_lokasi_anatomi'] : null,
                'klasifikasi_riwayat_pengobatan' => isset($_POST['klasifikasi_riwayat_pengobatan']) ? $_POST['klasifikasi_riwayat_pengobatan'] : null,
                'klasifikasi_status_hiv' => isset($_POST['klasifikasi_status_hiv']) ? $_POST['klasifikasi_status_hiv'] : null,
                'total_skoring_anak' => isset($_POST['total_skoring_anak']) ? $_POST['total_skoring_anak'] : null,
                'konfirmasiSkoring5' => isset($_POST['konfirmasiSkoring5']) ? $_POST['konfirmasiSkoring5'] : null,
                'konfirmasiSkoring6' => isset($_POST['konfirmasiSkoring6']) ? $_POST['konfirmasiSkoring6'] : null,
                'tanggal_mulai_pengobatan' => isset($_POST['tanggal_mulai_pengobatan']) && !empty($_POST['tanggal_mulai_pengobatan']) ? $_POST['tanggal_mulai_pengobatan'] : null,
                'paduan_oat' => isset($_POST['paduan_oat']) ? $_POST['paduan_oat'] : null,
                'sumber_obat' => isset($_POST['sumber_obat']) ? $_POST['sumber_obat'] : null,
                'sebutkan' => isset($_POST['sebutkan']) ? $_POST['sebutkan'] : null,
                'sebelum_pengobatan_hasil_mikroskopis' => isset($_POST['sebelum_pengobatan_hasil_mikroskopis']) ? $_POST['sebelum_pengobatan_hasil_mikroskopis'] : null,
                'sebelum_pengobatan_hasil_tes_cepat' => isset($_POST['sebelum_pengobatan_hasil_tes_cepat']) ? $_POST['sebelum_pengobatan_hasil_tes_cepat'] : null,
                'sebelum_pengobatan_hasil_biakan' => isset($_POST['sebelum_pengobatan_hasil_biakan']) ? $_POST['sebelum_pengobatan_hasil_biakan'] : null,
                'noreglab_bulan_2' => isset($_POST['noreglab_bulan_2']) ? $_POST['noreglab_bulan_2'] : null,
                'hasil_mikroskopis_bulan_2' => isset($_POST['hasil_mikroskopis_bulan_2']) ? $_POST['hasil_mikroskopis_bulan_2'] : null,
                'noreglab_bulan_3' => isset($_POST['noreglab_bulan_3']) ? $_POST['noreglab_bulan_3'] : null,
                'hasil_mikroskopis_bulan_3' => isset($_POST['hasil_mikroskopis_bulan_3']) ? $_POST['hasil_mikroskopis_bulan_3'] : null,
                'noreglab_bulan_5' => isset($_POST['noreglab_bulan_5']) ? $_POST['noreglab_bulan_5'] : null,
                'hasil_mikroskopis_bulan_5' => isset($_POST['hasil_mikroskopis_bulan_5']) ? $_POST['hasil_mikroskopis_bulan_5'] : null,
                'akhir_pengobatan_noreglab' => isset($_POST['akhir_pengobatan_noreglab']) ? $_POST['akhir_pengobatan_noreglab'] : null,
                'akhir_pengobatan_hasil_mikroskopis' => isset($_POST['akhir_pengobatan_hasil_mikroskopis']) ? $_POST['akhir_pengobatan_hasil_mikroskopis'] : null,
                'tanggal_hasil_akhir_pengobatan' => isset($_POST['tanggal_hasil_akhir_pengobatan']) && !empty($_POST['tanggal_hasil_akhir_pengobatan']) ? $_POST['tanggal_hasil_akhir_pengobatan'] : null,
                'hasil_akhir_pengobatan' => isset($_POST['hasil_akhir_pengobatan']) ? $_POST['hasil_akhir_pengobatan'] : null,
                'tanggal_dianjurkan_tes' => isset($_POST['tanggal_dianjurkan_tes']) && !empty($_POST['tanggal_dianjurkan_tes']) ? $_POST['tanggal_dianjurkan_tes'] : null,
                'tanggal_tes_hiv' => isset($_POST['tanggal_tes_hiv']) && !empty($_POST['tanggal_tes_hiv']) ? $_POST['tanggal_tes_hiv'] : null,
                'hasil_tes_hiv' => isset($_POST['hasil_tes_hiv']) ? $_POST['hasil_tes_hiv'] : null,
                'ppk' => isset($_POST['ppk']) ? $_POST['ppk'] : null,
                'art' => isset($_POST['art']) ? $_POST['art'] : null,
                'tb_dm' => isset($_POST['tb_dm']) ? $_POST['tb_dm'] : null,
                'terapi_dm' => isset($_POST['terapi_dm']) ? $_POST['terapi_dm'] : null,
                'pindah_ro' => isset($_POST['pindah_ro']) ? $_POST['pindah_ro'] : null,
                'status_pengobatan' => isset($_POST['status_pengobatan']) ? $_POST['status_pengobatan'] : null,
                'foto_toraks' => isset($_POST['foto_toraks']) ? $_POST['foto_toraks'] : null,
                'toraks_tdk_dilakukan' => isset($_POST['toraks_tdk_dilakukan']) ? $_POST['toraks_tdk_dilakukan'] : null,
                'keterangan' => isset($_POST['keterangan']) ? $_POST['keterangan'] : null,
                'kode_icd_x' => isset($_POST['kode_icd_x']) ? $_POST['kode_icd_x'] : null
            ];

            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('data_tb')
                    ->where('no_rawat', $_POST['no_rawat'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('data_tb')->save($data);
            }

            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data TB berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data TB']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function getDataTbView($no_rawat)
    {
        $no_rawat = revertNorawat($no_rawat);
        $data_tb = $this->db('data_tb')
            ->where('no_rawat', $no_rawat)
            ->oneArray();
        
        if(!$data_tb) {
            echo json_encode(['status' => 'error', 'message' => 'Data TB tidak ditemukan']);
            exit();
        }
        
        // Format tanggal untuk tampilan
        if($data_tb['tanggal_buat_laporan']) {
            $data_tb['tanggal_buat_laporan_formatted'] = date('d/m/Y H:i', strtotime($data_tb['tanggal_buat_laporan']));
        }
        if($data_tb['tanggal_mulai_pengobatan']) {
            $data_tb['tanggal_mulai_pengobatan_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_mulai_pengobatan']));
        }
        if($data_tb['tanggal_hasil_akhir_pengobatan']) {
            $data_tb['tanggal_hasil_akhir_pengobatan_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_hasil_akhir_pengobatan']));
        }
        if($data_tb['tanggal_dianjurkan_tes']) {
            $data_tb['tanggal_dianjurkan_tes_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_dianjurkan_tes']));
        }
        if($data_tb['tanggal_tes_hiv']) {
            $data_tb['tanggal_tes_hiv_formatted'] = date('d/m/Y', strtotime($data_tb['tanggal_tes_hiv']));
        }
        
        echo $this->draw('view.data_tb.html', ['data_tb' => htmlspecialchars_array($data_tb)]);
        exit();
    }

    public function postDataTbHapus()
    {
        try {
            if(empty($_POST['no_rawat'])) {
                echo json_encode(['status' => 'error', 'message' => 'No rawat tidak boleh kosong']);
                exit();
            }

            $query = $this->db('data_tb')
                ->where('no_rawat', $_POST['no_rawat'])
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data TB berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data TB atau data tidak ditemukan']);
            }
        } catch(\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        exit();
    }

    public function apiSaveDiagnosa()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_penyakit' => $input['kd_penyakit'],
            'status' => $input['status'] ?? 'Ralan',
            'prioritas' => $input['prioritas'],
            'status_penyakit' => 'Baru'
        ];

        try {
            $this->db('diagnosa_pasien')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteDiagnosa()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('diagnosa_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_penyakit', $input['kd_penyakit'])
                ->where('prioritas', $input['prioritas'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveProsedur()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kode' => $input['kode'],
            'status' => $input['status'] ?? 'Ralan',
            'prioritas' => $input['prioritas']
        ];

        try {
            $this->db('prosedur_pasien')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteProsedur()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('prosedur_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kode', $input['kode'])
                ->where('prioritas', $input['prioritas'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveCatatan()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $input['no_rawat']);

        $data = [
            'tanggal' => date('Y-m-d'),
            'jam' => date('H:i:s'),
            'no_rawat' => $input['no_rawat'],
            'kd_dokter' => $kd_dokter,
            'catatan' => $input['catatan']
        ];

        try {
            $this->db('catatan_perawatan')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteCatatan()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('catatan_perawatan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tanggal', $input['tanggal'])
                ->where('jam', $input['jam'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveBerkas()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kode' => $input['judul'] ?? '',
            'lokasi_file' => $input['deskripsi'] ?? ''
        ];

        try {
            $this->db('berkas_digital_perawatan')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteBerkas()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('berkas_digital_perawatan')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kode', $input['judul'] ?? $input['kode'])
                ->where('lokasi_file', $input['deskripsi'] ?? $input['lokasi_file'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveResume()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $input['no_rawat']);

        // Check if exists
        $exists = $this->db('resume_pasien')->where('no_rawat', $input['no_rawat'])->oneArray();

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_dokter' => $kd_dokter,
            'diagnosa_utama' => $input['diagnosa_utama'] ?? '',
            'diagnosa_sekunder' => $input['diagnosa_sekunder'] ?? '',
            'jalannya_penyakit' => $input['jalannya_penyakit'] ?? '',
            'obat_pulang' => $input['terapi'] ?? '',
            'kondisi_pulang' => $input['kondisi_pulang'] ?? 'Hidup',
            // Default required fields
            'keluhan_utama' => '',
            'pemeriksaan_penunjang' => '',
            'hasil_laborat' => '',
            'kd_diagnosa_utama' => '',
            'kd_diagnosa_sekunder' => '',
            'diagnosa_sekunder2' => '',
            'kd_diagnosa_sekunder2' => '',
            'diagnosa_sekunder3' => '',
            'kd_diagnosa_sekunder3' => '',
            'diagnosa_sekunder4' => '',
            'kd_diagnosa_sekunder4' => '',
            'prosedur_utama' => '',
            'kd_prosedur_utama' => '',
            'prosedur_sekunder' => '',
            'kd_prosedur_sekunder' => '',
            'prosedur_sekunder2' => '',
            'kd_prosedur_sekunder2' => '',
            'prosedur_sekunder3' => '',
            'kd_prosedur_sekunder3' => ''
        ];

        try {
            if ($exists) {
                $this->db('resume_pasien')->where('no_rawat', $input['no_rawat'])->save($data);
            } else {
                $this->db('resume_pasien')->save($data);
            }
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteResume()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            if (!isset($input['no_rawat']) || !isset($input['kd_dokter'])) {
                return ['status' => 'error', 'message' => 'Missing required parameters: no_rawat or kd_dokter'];
            }

            $this->db('resume_pasien')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_dokter', $input['kd_dokter'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveRujukanInternal()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'kd_poli' => $input['kd_poli'],
            'kd_dokter' => $input['kd_dokter'],
            'isi_rujukan' => $input['catatan'] ?? ''
        ];

        try {
            $this->db('mlite_rujukan_internal_poli')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteRujukanInternal()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_inap')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $this->db('mlite_rujukan_internal_poli')
                ->where('no_rawat', $input['no_rawat'])
                ->where('kd_poli', $input['kd_poli'])
                ->where('kd_dokter', $input['kd_dokter'])
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiSaveLaporanOperasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_create', 'rawat_jalan')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        $data = [
            'no_rawat' => $input['no_rawat'],
            'tanggal' => $input['tanggal'] . ' ' . $input['jam'],
            'operator' => $input['operator'],
            'laporan_operasi' => $input['laporan'] ?? '',
            // Defaults
            'operator2' => '-', 'operator3' => '-', 'asisten_operator1' => '-', 'asisten_operator2' => '-', 'asisten_operator3' => '-',
            'instrumen' => '-', 'dokter_anak' => '-', 'perawat_resusitas' => '-', 'dokter_anestesi' => '-', 'asisten_anestesi' => '-',
            'bidan' => '-', 'perawat_luar' => '-', 'omloop' => '-', 'omloop2' => '-', 'omloop3' => '-', 'omloop4' => '-', 'omloop5' => '-'
        ];

        try {
            $this->db('laporan_operasi')->save($data);
            return ['status' => 'success', 'data' => $data];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function apiDeleteLaporanOperasi()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_delete', 'rawat_inap')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;

        try {
            $tanggal = $input['tanggal'];
            if(isset($input['jam'])) {
                $tanggal .= ' ' . $input['jam'];
            }

            $this->db('laporan_operasi')
                ->where('no_rawat', $input['no_rawat'])
                ->where('tanggal', $tanggal)
                ->delete();
            return ['status' => 'success'];
        } catch (\PDOException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }    

    // ADIME Gizi Methods
    public function postSaveadimegizi()
    {
        $data = [
            'no_rawat' => $_POST['no_rawat'],
            'tanggal' => $_POST['tanggal'],
            'asesmen' => $_POST['asesmen'] ?? null,
            'diagnosis' => $_POST['diagnosis'] ?? null,
            'intervensi' => $_POST['intervensi'] ?? null,
            'monitoring' => $_POST['monitoring'] ?? null,
            'evaluasi' => $_POST['evaluasi'] ?? null,
            'instruksi' => $_POST['instruksi'] ?? null,
            'nip' => $this->core->getUserInfo('username', null, true)
        ];
        
        // Cek apakah sudah ada data dengan no_rawat dan tanggal yang sama
        $existing = $this->db('catatan_adime_gizi')
            ->where('no_rawat', $data['no_rawat'])
            ->where('tanggal', $data['tanggal'])
            ->oneArray();
        
        try {
            if($existing) {
                // Update data yang sudah ada
                $query = $this->db('catatan_adime_gizi')
                    ->where('no_rawat', $data['no_rawat'])
                    ->where('tanggal', $data['tanggal'])
                    ->save($data);
            } else {
                // Insert data baru
                $query = $this->db('catatan_adime_gizi')->save($data);
            }
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data ADIME Gizi berhasil disimpan']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data ADIME Gizi']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        
        exit();
    }
    
    public function postGetadimegizi()
    {
        $no_rawat = $_POST['no_rawat'];
        
        try {
            $data = $this->db('catatan_adime_gizi')
                ->join('petugas', 'petugas.nip=catatan_adime_gizi.nip')
                ->select([
                    'catatan_adime_gizi.no_rawat',
                    'catatan_adime_gizi.tanggal',
                    'catatan_adime_gizi.asesmen',
                    'catatan_adime_gizi.diagnosis',
                    'catatan_adime_gizi.intervensi',
                    'catatan_adime_gizi.monitoring',
                    'catatan_adime_gizi.evaluasi',
                    'catatan_adime_gizi.instruksi',
                    'petugas.nama as nama_petugas'
                ])
                ->where('catatan_adime_gizi.no_rawat', $no_rawat)
                ->desc('catatan_adime_gizi.tanggal')
                ->toArray();
            
            echo json_encode(htmlspecialchars_array($data));
        } catch (\Exception $e) {
            echo json_encode([]);
        }
        
        exit();
    }
    
    public function postGetadimegizidetail()
    {
        $no_rawat = $_POST['no_rawat'];
        $tanggal = $_POST['tanggal'];
        
        try {
            $data = $this->db('catatan_adime_gizi')
                ->where('no_rawat', $no_rawat)
                ->where('tanggal', $tanggal)
                ->oneArray();
            
            echo json_encode(htmlspecialchars_array($data));
        } catch (\Exception $e) {
            echo json_encode(null);
        }
        
        exit();
    }
    
    public function postDeleteadimegizi()
    {
        $no_rawat = $_POST['no_rawat'];
        $tanggal = $_POST['tanggal'];
        
        try {
            $query = $this->db('catatan_adime_gizi')
                ->where('no_rawat', $no_rawat)
                ->where('tanggal', $tanggal)
                ->delete();
            
            if($query) {
                echo json_encode(['status' => 'success', 'message' => 'Data ADIME Gizi berhasil dihapus']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data ADIME Gizi']);
            }
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
        }
        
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
        $this->core->addJS(url([ADMIN, 'rawat_jalan', 'javascript']), 'footer');
    }

}
