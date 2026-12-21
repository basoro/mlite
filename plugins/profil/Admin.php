<?php

namespace Plugins\Profil;

use Systems\AdminModule;
use Systems\Lib\AdminTheme;
use Systems\Lib\License;

class Admin extends AdminModule
{
    // Pembatasan percobaan passphrase saat mengganti passphrase lama.
    const PASSPHRASE_MAX_ATTEMPTS = 5;
    const PASSPHRASE_LOCK_SECONDS = 900; // 15 menit

    private static $passphraseTableReady = false;
    private static $attemptTablesReady = [];

    // Property declarations to fix PHP 8.3 deprecation warnings
    public $assign;

    public function navigation()
    {
        $navigation = [
            'Kelola' => 'manage',
            'Biodata' => 'biodata',
            'Presensi Masuk' => 'presensi',
            'Rekap Presensi' => 'rekap_presensi',
            'Jadwal Pegawai' => 'jadwal',
            'Ganti Password' => 'ganti_pass',
            'Pengaturan Aplikasi' => 'pengaturan'
        ];

        // Submodul passphrase hanya relevan bila plugin eSignature aktif.
        if ($this->core->ActiveModule('esignature')) {
            $navigation['Passphrase TTE'] = 'passphrase';
        }

        return $navigation;
    }

    public function getManage()
    {
        $sub_modules = [
            ['name' => 'Biodata', 'url' => url([ADMIN, 'profil', 'biodata']), 'icon' => 'cubes', 'desc' => 'Biodata Pegawai'],
            ['name' => 'Presensi', 'url' => url([ADMIN, 'profil', 'presensi']), 'icon' => 'cubes', 'desc' => 'Presensi Pegawai'],
            ['name' => 'Rekap Presensi', 'url' => url([ADMIN, 'profil', 'rekap_presensi']), 'icon' => 'cubes', 'desc' => 'Rekap Presensi Pegawai'],
            ['name' => 'Jadwal', 'url' => url([ADMIN, 'profil', 'jadwal']), 'icon' => 'cubes', 'desc' => 'Jadwal Pegawai'],
            ['name' => 'Ganti Password', 'url' => url([ADMIN, 'profil', 'ganti_pass']), 'icon' => 'cubes', 'desc' => 'Ganti Pasword'],
            ['name' => 'Pengaturan Aplikasi', 'url' => url([ADMIN, 'profil', 'pengaturan']), 'icon' => 'desktop', 'desc' => 'Preferensi tampilan aplikasi untuk akun ini'],
        ];

        // Submodul passphrase tanda tangan elektronik (bila plugin eSignature aktif).
        if ($this->core->ActiveModule('esignature')) {
            $sub_modules[] = ['name' => 'Passphrase TTE', 'url' => url([ADMIN, 'profil', 'passphrase']), 'icon' => 'pencil-square-o', 'desc' => 'Passphrase Tanda Tangan Elektronik'];
        }
        $username = $this->core->getUserInfo('username', null, true);
        $cek_profil = $this->db('pegawai')->where('nik', $username)->oneArray();
        if(!$cek_profil) {
          $profil['nama'] = 'Admin Utama';
          $profil['nik'] = 'admin';
        } else {
          $profil['nama'] = $cek_profil['nama'];
          $profil['nik'] = $cek_profil['nik'];
        }
        $tanggal = getDayIndonesia(date('Y-m-d')) . ', ' . dateIndonesia(date('Y-m-d'));
        $presensi = [];
        $absensi = [];
        if($cek_profil) {
          $presensi = [];
          $absensi = [];
          if($this->db('rekap_presensi')->where('id', $cek_profil['id'])->oneArray()){
            $presensi = $this->db('rekap_presensi')->where('id', $cek_profil['id'])->where('photo', '!=', '')->like('jam_datang', date('Y-m') . '%')->toArray();
            $absensi = $this->db('rekap_presensi')->where('id', $cek_profil['id'])->where('photo', '')->like('jam_datang', date('Y-m') . '%')->toArray();
          }
        }
        $fotoURL = url(MODULES . '/kepegawaian/img/default.png');
        if (!empty($cek_profil['photo'])) {
            $fotoURL = WEBAPPS_URL . '/penggajian/' . $cek_profil['photo'];
        }
        return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules), 'profil' => htmlspecialchars_array($profil), 'tanggal' => htmlspecialchars_array($tanggal), 'presensi' => $presensi, 'absensi' => $absensi, 'fotoURL' => htmlspecialchars_array($fotoURL)]);
    }

    public function getBiodata()
    {
        $this->_addHeaderFiles();
        $username = $this->core->getUserInfo('username', null, true);

        $row = $this->db('pegawai')->where('nik', $username)->oneArray();
        $this->assign['form'] = $row;
        $this->assign['title'] = 'Edit Biodata';
        $this->assign['jk'] = ['Pria', 'Wanita'];
        $this->assign['departemen'] = $this->db('departemen')->toArray();
        $this->assign['bidang'] = $this->db('bidang')->toArray();
        $this->assign['stts_wp'] = $this->db('stts_wp')->toArray();
        $this->assign['pendidikan'] = $this->db('pendidikan')->toArray();
        $this->assign['jnj_jabatan'] = $this->db('jnj_jabatan')->toArray();

        $this->assign['fotoURL'] = url(WEBAPPS_PATH . '/penggajian/' . ($row['photo'] ?? ''));

        return $this->draw('biodata.html', ['biodata' => htmlspecialchars_array($this->assign)]);
    }

    public function postBiodataSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'profil', 'biodata']);
        } else {
            $location = url([ADMIN, 'profil', 'biodata', $id]);
        }

        if (checkEmptyFields(['nama'], $_POST)) {
            $this->notify('failure', 'Isian kosong');
            redirect($location, $_POST);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (($photo = isset_or($_FILES['photo']['tmp_name'], false)) || !$id) {
                $img = new \Systems\Lib\Image;

                if (empty($photo) && !$id) {
                    $photo = MODULES . '/profil/img/default.png';
                }
                if ($img->load($photo)) {
                    if ($img->getInfos('width') < $img->getInfos('height')) {
                        $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
                    } else {
                        $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
                    }

                    if ($img->getInfos('width') > 512) {
                        $img->resize(512, 512);
                    }

                    if ($id) {
                        $pegawai = $this->db('pegawai')->oneArray($id);
                    }

                    $_POST['photo'] = "pages/pegawai/photo/" . $pegawai['nik'] . "." . $img->getInfos('type');
                }
            }

            if (!$id) {    // new
                $query = $this->db('pegawai')->save($_POST);
            } else {        // edit
                $query = $this->db('pegawai')->where('id', $id)->save($_POST);
            }

            if ($query) {
                if (isset($img) && $img->getInfos('width')) {
                    if (isset($pegawai)) {
                        unlink(WEBAPPS_PATH . "/penggajian/" . $pegawai['photo']);
                    }

                    $img->save(WEBAPPS_PATH . "/penggajian/" . $_POST['photo']);
                }

                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location);
        }

        redirect($location, $_POST);
    }

    public function getJadwal($page = 1)
    {

        $array_hari = array(1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');
        $array_bulan = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_GET['s']))
            $phrase = $_GET['s'];

        $status = '1';
        if (isset($_GET['status']))
            $status = $_GET['status'];

        $username = $this->core->getUserInfo('username', null, true);

        // pagination
        if ($this->core->getUserInfo('id') == 1) {
            $totalRecords = $this->db('jadwal_pegawai')
                ->join('pegawai', 'pegawai.id=jadwal_pegawai.id')
                ->where('jadwal_pegawai.tahun', date('Y'))
                ->where('jadwal_pegawai.bulan', date('m'))
                ->like('pegawai.nama', '%' . $phrase . '%')
                ->toArray();
        } else {
            $totalRecords = $this->db('jadwal_pegawai')
                ->join('pegawai', 'pegawai.id=jadwal_pegawai.id')
                ->where('jadwal_pegawai.tahun', date('Y'))
                ->where('jadwal_pegawai.bulan', date('m'))
                ->where('nik', $username)
                // ->like('pegawai.nama', '%'.$phrase.'%')
                ->toArray();
        }
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), 10, url([ADMIN, 'profil', 'jadwal', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        // list
        $offset = $pagination->offset();
        if ($this->core->getUserInfo('id') == 1) {
            $rows = $this->db('jadwal_pegawai')
                ->join('pegawai', 'pegawai.id=jadwal_pegawai.id')
                ->where('jadwal_pegawai.tahun', date('Y'))
                ->where('jadwal_pegawai.bulan', date('m'))
                ->like('pegawai.nama', '%' . $phrase . '%')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        } else {
            $rows = $this->db('jadwal_pegawai')
                ->join('pegawai', 'pegawai.id=jadwal_pegawai.id')
                ->where('jadwal_pegawai.tahun', date('Y'))
                ->where('jadwal_pegawai.bulan', date('m'))
                ->where('nik', $username)
                // ->like('pegawai.nama', '%'.$phrase.'%')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        }
        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                // $row['editURL'] = url([ADMIN, 'presensi', 'jadwaledit', $row['id']]);
                // $row['delURL']  = url([ADMIN, 'master', 'petugasdelete', $row['nip']]);
                // $row['restoreURL']  = url([ADMIN, 'master', 'petugasrestore', $row['nip']]);
                // $row['viewURL'] = url([ADMIN, 'master', 'petugasview', $row['nip']]);
                $this->assign['list'][] = $row;
            }
        }

        /*
        $year = date('Y');
        $month = date('m');
        $day = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        for ($i = 1; $i < $day + 1; $i++) {
            $i;
        }
        */

        $this->assign['getStatus'] = isset($_GET['status']);
        // $this->assign['addURL'] = url([ADMIN, 'presensi', 'jadwaladd']);
        // $this->assign['printURL'] = url([ADMIN, 'master', 'petugasprint']);

        return $this->draw('jadwal.manage.html', ['jadwal' => htmlspecialchars_array($this->assign), 'array_hari' => $array_hari, 'array_bulan' => $array_bulan]);
    }

    public function getRekap_Presensi($page = 1)
    {
        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_GET['s']))
            $phrase = $_GET['s'];

        $status = '1';
        if (isset($_GET['status']))
            $status = $_GET['status'];

        $bulan = date('m');
        if (isset($_GET['b'])) {
            $bulan = $_GET['b'];
        }

        $username = $this->core->getUserInfo('username', null, true);

        if ($this->core->getUserInfo('id') == 1 and isset($_GET['bulan'])) {
            $totalRecords = $this->db('rekap_presensi')
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->like('nama', '%' . $phrase . '%')
                ->orLike('shift', '%' . $phrase . '%')
                ->asc('jam_datang')
                ->toArray();
        } elseif (isset($_GET['bulan'])) {
            $totalRecords = $this->db('rekap_presensi')
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->where('nik', $username)
                ->asc('jam_datang')
                ->toArray();
        } else {
            $totalRecords = $this->db('rekap_presensi')
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->where('nik', $username)
                ->asc('jam_datang')
                ->toArray();
        }
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), 10, url([ADMIN, 'profil', 'rekap_presensi', '%d?b=' . $bulan . '&s=' . $phrase]));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        // list
        $offset = $pagination->offset();

        if ($this->core->getUserInfo('id') == 1 and isset($_GET['bulan'])) {
            $rows = $this->db('rekap_presensi')
                ->select([
                    'nama' => 'pegawai.nama',
                    'departemen' => 'pegawai.departemen',
                    'id' => 'rekap_presensi.id',
                    'shift' => 'rekap_presensi.shift',
                    'jam_datang' => 'rekap_presensi.jam_datang',
                    'jam_pulang' => 'rekap_presensi.jam_pulang',
                    'status' => 'rekap_presensi.status',
                    'durasi' => 'rekap_presensi.durasi',
                    'photo' => 'rekap_presensi.photo'
                ])
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->like('nama', '%' . $phrase . '%')
                ->orLike('shift', '%' . $phrase . '%')
                ->asc('jam_datang')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        } elseif (isset($_GET['bulan'])) {
            $rows = $this->db('rekap_presensi')
                ->select([
                    'nama' => 'pegawai.nama',
                    'departemen' => 'pegawai.departemen',
                    'id' => 'rekap_presensi.id',
                    'shift' => 'rekap_presensi.shift',
                    'jam_datang' => 'rekap_presensi.jam_datang',
                    'jam_pulang' => 'rekap_presensi.jam_pulang',
                    'status' => 'rekap_presensi.status',
                    'durasi' => 'rekap_presensi.durasi',
                    'photo' => 'rekap_presensi.photo'
                ])
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->where('nik', $username)
                ->asc('jam_datang')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        } else {
            $rows = $this->db('rekap_presensi')
                ->select([
                    'nama' => 'pegawai.nama',
                    'departemen' => 'pegawai.departemen',
                    'id' => 'rekap_presensi.id',
                    'shift' => 'rekap_presensi.shift',
                    'jam_datang' => 'rekap_presensi.jam_datang',
                    'jam_pulang' => 'rekap_presensi.jam_pulang',
                    'status' => 'rekap_presensi.status',
                    'durasi' => 'rekap_presensi.durasi',
                    'photo' => 'rekap_presensi.photo'
                ])
                ->join('pegawai', 'pegawai.id = rekap_presensi.id')
                ->where('jam_datang', '>', date('Y-' . $bulan) . '-01')
                ->where('jam_datang', '<', date('Y-m-t', mktime(0, 0, 0, $bulan, 1, date('Y'))))
                ->where('nik', $username)
                ->asc('jam_datang')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        }

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['mapURL']  = url([ADMIN, 'profil', 'googlemap', $row['id'], date('Y-m-d', strtotime($row['jam_datang']))]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['getStatus'] = isset($_GET['status']);
        $this->assign['getBulan'] = $bulan;
        $this->assign['getUser'] = $username;
        $this->assign['bulan'] = array('', '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12');
        return $this->draw('rekap_presensi.html', ['rekap' => htmlspecialchars_array($this->assign)]);
    }

    public function getGoogleMap($id, $tanggal)
    {
        $geo = $this->db('mlite_geolocation_presensi')->where('id', $id)->where('tanggal', $tanggal)->oneArray();
        $pegawai = $this->db('pegawai')->where('id', $id)->oneArray();

        $this->tpl->set('geo', $geo);
        $this->tpl->set('pegawai', $pegawai);
        echo $this->tpl->draw(MODULES . '/profil/view/admin/google_map.html', true);
        exit();
    }
    public function getPresensi($page = 1)
    {
        $this->_addHeaderFiles();

        $perpage = '10';
        $phrase = '';
        if (isset($_GET['s']))
            $phrase = $_GET['s'];

        $username = $this->core->getUserInfo('username', null, true);

        // pagination
        if ($this->core->getUserInfo('id') == 1) {
            $totalRecords = $this->db('temporary_presensi')
                ->join('pegawai', 'pegawai.id = temporary_presensi.id')
                ->like('nama', '%' . $phrase . '%')
                // ->orLike('jam_datang', '%'.date('Y-m').'%')
                ->asc('jam_datang')
                ->toArray();
        } else {
            $totalRecords = $this->db('temporary_presensi')
                ->join('pegawai', 'pegawai.id = temporary_presensi.id')
                ->where('nik', $username)
                ->like('nama', '%' . $phrase . '%')
                ->asc('jam_datang')
                ->toArray();
        }
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), 10, url([ADMIN, 'presensi', 'presensi', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        // list
        $offset = $pagination->offset();
        if ($this->core->getUserInfo('id') == 1) {
            $rows = $this->db('temporary_presensi')
                ->select([
                    'nama' => 'pegawai.nama',
                    'id' => 'temporary_presensi.id',
                    'shift' => 'temporary_presensi.shift',
                    'jam_datang' => 'temporary_presensi.jam_datang',
                    'status' => 'temporary_presensi.status',
                    'photo' => 'temporary_presensi.photo'
                ])
                ->join('pegawai', 'pegawai.id = temporary_presensi.id')
                ->like('nama', '%' . $phrase . '%')
                ->asc('jam_datang')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        } else {
            $rows = $this->db('temporary_presensi')
                ->select([
                    'nama' => 'pegawai.nama',
                    'id' => 'temporary_presensi.id',
                    'shift' => 'temporary_presensi.shift',
                    'jam_datang' => 'temporary_presensi.jam_datang',
                    'status' => 'temporary_presensi.status',
                    'photo' => 'temporary_presensi.photo'
                ])
                ->join('pegawai', 'pegawai.id = temporary_presensi.id')
                ->where('nik', $username)
                ->like('nama', '%' . $phrase . '%')
                ->asc('jam_datang')
                ->offset($offset)
                ->limit($perpage)
                ->toArray();
        }
        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['mapURL']  = url([ADMIN, 'profil', 'googlemap', $row['id'], date('Y-m-d', strtotime($row['jam_datang']))]);
                $this->assign['list'][] = $row;
            }
        }

        return $this->draw('presensi.html', ['presensi' => htmlspecialchars_array($this->assign)]);
    }

    public function getGanti_Pass()
    {
        $this->_addHeaderFiles();
        $username = $this->core->getUserInfo('username', null, true);
        $this->assign['username'] = $username;
        $this->assign['title'] = 'Ganti Password';

        return $this->draw('ganti_pass.html', ['ganti_pass' => htmlspecialchars_array($this->assign)]);
    }

    public function postGanti_Save($id = null)
    {
        $errors = 0;

        $row_user = $this->db('mlite_users')->where('id', $this->core->getUserInfo('id'))->oneArray();

        // location to redirect
        if (!$id) {
            $location = url([ADMIN, 'profil', 'ganti_pass']);
        } else {
            $location = url([ADMIN, 'profil', 'ganti_pass', $id]);
        }

        // check if required fields are empty
        if (checkEmptyFields(['pass_lama', 'pass_baru'], $_POST)) {
            $this->notify('failure', 'Isian kosong');
            redirect($location, $_POST);
        }

        // validate new password strength (same rules as the users module)
        if (($error = passwordStrengthError($_POST['pass_baru'])) !== null) {
            $errors++;
            $this->notify('failure', $error);
        }

        // new password must differ from the old one
        if ($_POST['pass_baru'] == $_POST['pass_lama']) {
            $errors++;
            $this->notify('failure', 'Kata kunci sama');
        }

        // CREATE / EDIT
        if (!$errors) {
            unset($_POST['save']);

            if ($row_user && password_verify(trim($_POST['pass_lama']), $row_user['password'])) {
                // If forced change, require valid OTP
                if (!empty($_SESSION['mlite_force_change'])) {
                    $otp = isset_or($_POST['otp_code'], '');
                    if (empty($otp) || empty($row_user['otp_code']) || empty($row_user['otp_expires']) || ($otp !== $row_user['otp_code']) || (time() > strtotime($row_user['otp_expires']))) {
                        $this->notify('failure', 'OTP tidak valid atau kedaluwarsa');
                        redirect($location, $_POST);
                    }
                }
                $password = password_hash($_POST['pass_baru'], PASSWORD_BCRYPT);
                $saveData = ['password' => $password, 'password_changed_at' => date('Y-m-d H:i:s'), 'otp_code' => null, 'otp_expires' => null];
                $query = $this->db('mlite_users')->where('id', $this->core->getUserInfo('id'))->save($saveData);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukses');
                if (!empty($_SESSION['mlite_force_change'])) {
                    unset($_SESSION['mlite_force_change']);
                }
            } else {
                $this->notify('failure', 'Kata kunci lama salah');
            }

            redirect($location);
        }

        redirect($location, $_POST);
    }

    /**
     * Passphrase pribadi untuk menandatangani dokumen elektronik.
     * Hanya tersedia bila plugin eSignature aktif.
     */
    public function getPassphrase()
    {
        if (!$this->core->ActiveModule('esignature')) {
            $this->notify('failure', 'Plugin eSignature tidak aktif.');
            redirect(url([ADMIN, 'profil', 'manage']));
        }

        $this->_addHeaderFiles();
        $user_id = (string) $this->core->getUserInfo('username', null, true);
        $row = $this->_passphraseRow($user_id);

        $this->assign['username'] = $user_id;
        $this->assign['has_passphrase'] = !empty($row['passphrase']);
        $this->assign['updated_at'] = (string) ($row['updated_at'] ?? '');

        return $this->draw('passphrase.html', ['passphrase' => htmlspecialchars_array($this->assign)]);
    }

    public function postPassphrase()
    {
        if (!$this->core->ActiveModule('esignature')) {
            $this->notify('failure', 'Plugin eSignature tidak aktif.');
            redirect(url([ADMIN, 'profil', 'manage']));
        }

        $location = url([ADMIN, 'profil', 'passphrase']);
        $user_id = (string) $this->core->getUserInfo('username', null, true);
        $current = (string) ($_POST['current_passphrase'] ?? '');
        $new = (string) ($_POST['new_passphrase'] ?? '');
        $confirm = (string) ($_POST['confirm_passphrase'] ?? '');
        $row = $this->_passphraseRow($user_id);
        $attemptTable = 'mlite_esignature_passphrase_attempt';
        $blocked = ($user_id !== '' && !empty($row['passphrase']))
            ? $this->_attemptBlockMessage($user_id, $attemptTable)
            : null;

        if ($user_id === '') {
            $this->notify('failure', 'Sesi pengguna tidak dikenali. Silakan login ulang.');
        } elseif ($blocked !== null) {
            // Pembatasan yang sama dengan saat menandatangani dokumen.
            $this->notify('failure', $blocked);
        } elseif (!empty($row['passphrase']) && !$this->_verifyPassphrase($user_id, $current)) {
            $this->notify('failure', $this->_attemptFailMessage($user_id, $attemptTable));
        } elseif (strlen($new) < 6) {
            $this->notify('failure', 'Passphrase baru minimal 6 karakter.');
        } elseif ($new !== $confirm) {
            $this->notify('failure', 'Konfirmasi passphrase tidak sama.');
        } else {
            $data = [
                'passphrase' => password_hash($new, PASSWORD_DEFAULT),
                'updated_at' => date('Y-m-d H:i:s')
            ];
            if (!empty($row['passphrase'])) {
                $this->db('mlite_esignature_passphrase')->where('user_id', $user_id)->update($data);
            } else {
                $this->db('mlite_esignature_passphrase')->save(array_merge(['user_id' => $user_id], $data));
            }
            $this->_clearAttempts($user_id, $attemptTable);
            $this->notify('success', 'Passphrase berhasil disimpan. Gunakan passphrase ini saat menandatangani dokumen.');
        }

        redirect($location);
    }

    /**
     * Tabel passphrase TTE (dibuat oleh plugin eSignature; dibuat ulang di sini
     * secara idempoten agar submodul ini tetap aman bila tabel belum ada).
     */
    private function _ensurePassphraseTable()
    {
        if (self::$passphraseTableReady) {
            return;
        }
        self::$passphraseTableReady = true;
        try {
            $this->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_esignature_passphrase` (\n"
                . "  `user_id` varchar(50) NOT NULL,\n"
                . "  `passphrase` varchar(255) NOT NULL,\n"
                . "  `updated_at` datetime NOT NULL,\n"
                . "  PRIMARY KEY (`user_id`)\n"
                . ")");
        } catch (\Throwable $e) {
            // Diabaikan: pemanggil akan memberi tahu bila passphrase tidak bisa disimpan.
        }
    }

    private function _passphraseRow($user_id)
    {
        $user_id = (string) $user_id;
        if ($user_id === '') {
            return [];
        }
        $this->_ensurePassphraseTable();
        $row = $this->db('mlite_esignature_passphrase')->where('user_id', $user_id)->oneArray();
        return is_array($row) ? $row : [];
    }

    private function _verifyPassphrase($user_id, $passphrase)
    {
        $row = $this->_passphraseRow($user_id);
        if (empty($row['passphrase'])) {
            return false;
        }
        return password_verify((string) $passphrase, (string) $row['passphrase']);
    }

    private function _ensureAttemptTable($table)
    {
        if (!empty(self::$attemptTablesReady[$table])) {
            return;
        }
        self::$attemptTablesReady[$table] = true;
        try {
            $this->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `" . $table . "` (\n"
                . "  `user_id` varchar(50) NOT NULL,\n"
                . "  `attempts` int NOT NULL DEFAULT 0,\n"
                . "  `last_attempt` datetime NOT NULL,\n"
                . "  PRIMARY KEY (`user_id`)\n"
                . ")");
        } catch (\Throwable $e) {
            // Diabaikan: tanpa tabel, pembatasan percobaan tidak aktif.
        }
    }

    private function _attemptRow($user_id, $table)
    {
        $user_id = (string) $user_id;
        if ($user_id === '') {
            return [];
        }
        $this->_ensureAttemptTable($table);
        $row = $this->db($table)->where('user_id', $user_id)->oneArray();
        return is_array($row) ? $row : [];
    }

    private function _attemptBlockMessage($user_id, $table)
    {
        $row = $this->_attemptRow($user_id, $table);
        if (empty($row) || (int) $row['attempts'] < self::PASSPHRASE_MAX_ATTEMPTS) {
            return null;
        }
        $remaining = self::PASSPHRASE_LOCK_SECONDS - (time() - strtotime((string) $row['last_attempt']));
        if ($remaining <= 0) {
            $this->_clearAttempts($user_id, $table);
            return null;
        }
        return 'Terlalu banyak percobaan passphrase yang salah. Coba lagi dalam ' . (int) ceil($remaining / 60) . ' menit.';
    }

    private function _attemptFailMessage($user_id, $table)
    {
        $row = $this->_attemptRow($user_id, $table);
        $attempts = empty($row) ? 1 : ((int) $row['attempts'] + 1);
        $now = date('Y-m-d H:i:s');
        if (empty($row)) {
            $this->db($table)->save([
                'user_id' => (string) $user_id,
                'attempts' => $attempts,
                'last_attempt' => $now
            ]);
        } else {
            $this->db($table)->where('user_id', $user_id)->update([
                'attempts' => $attempts,
                'last_attempt' => $now
            ]);
        }

        if ($attempts >= self::PASSPHRASE_MAX_ATTEMPTS) {
            return 'Passphrase salah. Percobaan habis, coba lagi dalam ' . (int) (self::PASSPHRASE_LOCK_SECONDS / 60) . ' menit.';
        }
        return 'Passphrase salah. Sisa percobaan: ' . (self::PASSPHRASE_MAX_ATTEMPTS - $attempts) . '.';
    }

    private function _clearAttempts($user_id, $table)
    {
        try {
            $this->_ensureAttemptTable($table);
            $this->db($table)->where('user_id', (string) $user_id)->delete();
        } catch (\Throwable $e) {
            // Diabaikan.
        }
    }

    /**
     * Preferensi tampilan per pengguna. Pilihan disimpan di cookie dan
     * localStorage browser lewat JavaScript, sehingga tidak mengubah
     * pengaturan global di database.
     */
    public function getPengaturan()
    {
        $this->_addHeaderFiles();

        $entitled = License::modules();
        $activeDir = AdminTheme::dir();
        $cookieDir = AdminTheme::cookieRequested();
        $globalDir = trim((string) $this->settings->get('settings.admin_theme_layout'));
        $layouts = [];

        foreach (AdminTheme::available() as $layout) {
            $slug = $layout['requires'];
            $owned = $slug === '' || in_array('*', $entitled, true) || in_array($slug, $entitled, true);

            $layouts[] = array_merge($layout, [
                'owned' => $owned,
                'active' => $layout['dir'] === $activeDir,
                'thumb_url' => url(THEMES . '/' . $layout['dir'] . '/' . $layout['thumb']),
                'license_label' => $slug === '' ? 'Gratis' : ($owned ? 'Termasuk lisensi' : 'Berbayar'),
            ]);
        }

        return $this->draw('pengaturan.html', [
            'layouts' => htmlspecialchars_array($layouts),
            'active_dir' => htmlspecialchars($activeDir),
            'cookie_dir' => htmlspecialchars($cookieDir),
            'global_dir' => htmlspecialchars($globalDir !== '' ? $globalDir : AdminTheme::DEFAULT_DIR),
            'cookie_name' => AdminTheme::COOKIE,
            'locked' => AdminTheme::reason() === 'license',
        ]);
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES . '/profil/js/admin/app.js');
        exit();
    }

    private function _addHeaderFiles()
    {
        // CSS
        $this->core->addCSS(url('plugins/profil/css/admin/timeline.min.css'));
        $this->core->addCSS(url('assets/jscripts/lightbox/lightbox.min.css'));

        // JS
        $this->core->addJs(url('plugins/profil/js/admin/timeline.min.js'), 'footer');
        $this->core->addJS(url('assets/jscripts/lightbox/lightbox.min.js'), 'footer');

        $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
        $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
        $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));

        // MODULE SCRIPTS
        $this->core->addJS(url([ADMIN, 'profil', 'javascript']), 'footer');
    }

}
