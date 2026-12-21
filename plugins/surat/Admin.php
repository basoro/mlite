<?php

namespace Plugins\Surat;

use Systems\AdminModule;

class Admin extends AdminModule
{
    public $assign;

    public function init()
    {
        \Systems\Lib\Event::add('rawat_jalan.surat_menu', function ($row) {
            echo '<li><a href="'.url([ADMIN, 'surat', 'suratrujukan', convertNorawat($row['no_rawat'])]).'" target="_blank">Surat Rujukan</a></li>';
            echo '<li><a href="'.url([ADMIN, 'surat', 'suratsehat', convertNorawat($row['no_rawat'])]).'" target="_blank">Surat Keterangan Sehat</a></li>';
            echo '<li><a href="'.url([ADMIN, 'surat', 'suratsakit', convertNorawat($row['no_rawat'])]).'" target="_blank">Surat Keterangan Sakit</a></li>';
            echo '<li><a href="'.url([ADMIN, 'surat', 'suratperawatan', convertNorawat($row['no_rawat'])]).'" target="_blank">Surat Keterangan Dalam Perawatan</a></li>';
        });
    }

    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Surat Rujukan' => 'rujukan',
            'Surat Sakit' => 'sakit',
            'Surat Sehat' => 'sehat',
            'Surat Dalam Perawatan' => 'perawatan',
        ];
    }

    public function getManage()
    {
        $sub_modules = [
            ['name' => 'Surat Rujukan', 'url' => url([ADMIN, 'surat', 'rujukan']), 'icon' => 'share', 'desc' => 'Kelola Surat Rujukan'],
            ['name' => 'Surat Sakit', 'url' => url([ADMIN, 'surat', 'sakit']), 'icon' => 'medkit', 'desc' => 'Kelola Surat Sakit'],
            ['name' => 'Surat Sehat', 'url' => url([ADMIN, 'surat', 'sehat']), 'icon' => 'heart', 'desc' => 'Kelola Surat Sehat'],
            ['name' => 'Surat Dalam Perawatan', 'url' => url([ADMIN, 'surat', 'perawatan']), 'icon' => 'bed', 'desc' => 'Kelola Surat Keterangan Dalam Perawatan'],
        ];
        
        return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    // SURAT RUJUKAN METHODS
    public function anyRujukan($page = 1)
    {
        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_POST['s'])) {
            $phrase = $_POST['s'];
        }

        // pagination
        $totalRecords = $this->db('mlite_surat_rujukan')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->toArray();
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'surat', 'rujukan', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        $offset = $pagination->offset();
        $rows = $this->db('mlite_surat_rujukan')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['printURL'] = url([ADMIN, 'surat', 'suratrujukan', convertNorawat($row['no_rawat'])]);
                $row['editURL'] = url([ADMIN, 'surat', 'rujukanedit', $row['id']]);
                $row['deleteURL'] = url([ADMIN, 'surat', 'rujukanhapus', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['searchURL'] = url([ADMIN, 'surat', 'rujukan']);
        $this->assign['addURL'] = url([ADMIN, 'surat', 'rujukanadd']);
        $this->assign['phrase'] = $phrase;
        $assign = htmlspecialchars_array($this->assign);
        $assign['pagination'] = $this->assign['pagination'];
        return $this->draw('rujukan.manage.html', ['rujukan' => $assign]);
    }

    public function getRujukanAdd()
    {
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        } else {
            $this->assign['form'] = [
                'id' => '',
                'nomor_surat' => $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'),
                'no_rawat' => '',
                'no_rkm_medis' => '',
                'nm_pasien' => '',
                'tgl_lahir' => '',
                'umur' => '',
                'jk' => '',
                'alamat' => '',
                'kepada' => '',
                'di' => '',
                'anamnesa' => '',
                'pemeriksaan_fisik' => '',
                'pemeriksaan_penunjang' => '',
                'diagnosa' => '',
                'terapi' => '',
                'alasan_dirujuk' => '',
                'dokter' => '',
                'petugas' => ''
            ];
        }

        $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
        $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
        return $this->draw('rujukan.form.html', ['rujukan' => htmlspecialchars_array($this->assign)]);
    }

    public function getRujukanEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('mlite_surat_rujukan')->where('id', $id)->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
            $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
            return $this->draw('rujukan.form.html', ['rujukan' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'surat', 'rujukan']));
        }
    }

    public function getAjax()
    {
        header('Content-type: application/json');
        $show = isset($_GET['show']) ? $_GET['show'] : '';
        if ($show == 'pasien') {
            $no_rawat = isset($_GET['no_rawat']) ? trim($_GET['no_rawat']) : '';
            if ($no_rawat !== '') {
                $row = $this->db('reg_periksa')
                    ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                    ->join('kelurahan', 'kelurahan.kd_kel=pasien.kd_kel')
                    ->join('kecamatan', 'kecamatan.kd_kec=pasien.kd_kec')
                    ->join('kabupaten', 'kabupaten.kd_kab=pasien.kd_kab')
                    ->join('propinsi', 'propinsi.kd_prop=pasien.kd_prop')
                    ->where('reg_periksa.no_rawat', $no_rawat)
                    ->oneArray();
                if ($row) {
                    $umur = '';
                    if (!empty($row['tgl_lahir'])) {
                        $diff = (new \DateTime('today'))->diff(new \DateTime($row['tgl_lahir']));
                        $umur = $diff->y . ' Th ' . $diff->m . ' Bl ' . $diff->d . ' Hr';
                    }
                    $alamat = implode(', ', array_filter([$row['alamat'], $row['nm_kel'], $row['nm_kec'], $row['nm_kab'], $row['nm_prop']]));

                    $periksa = $this->db('pemeriksaan_ralan')
                        ->where('no_rawat', $no_rawat)
                        ->desc('tgl_perawatan')
                        ->desc('jam_rawat')
                        ->oneArray();
                    if (empty($periksa)) {
                        $periksa = $this->db('pemeriksaan_ranap')
                            ->where('no_rawat', $no_rawat)
                            ->desc('tgl_perawatan')
                            ->desc('jam_rawat')
                            ->oneArray();
                    }
                    $resume = $this->db('resume_pasien')->where('no_rawat', $no_rawat)->oneArray();

                    $diagnosa = '';
                    $diagnosaRows = $this->db('diagnosa_pasien')
                        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
                        ->where('diagnosa_pasien.no_rawat', $no_rawat)
                        ->asc('prioritas')
                        ->toArray();
                    if (!empty($diagnosaRows)) {
                        $names = [];
                        foreach ($diagnosaRows as $dr) {
                            if (!empty($dr['nm_penyakit'])) {
                                $names[] = $dr['nm_penyakit'];
                            }
                        }
                        $diagnosa = implode(', ', $names);
                    }

                    $kd_dokter = $row['kd_dokter'] ?? '';
                    $dokterRow = $kd_dokter !== '' ? $this->db('dokter')->where('kd_dokter', $kd_dokter)->oneArray() : [];
                    $nm_dokter = $dokterRow['nm_dokter'] ?? '';
                    if ($nm_dokter === '' && $kd_dokter !== '') {
                        $pegawaiRow = $this->db('petugas')->where('nip', $kd_dokter)->oneArray();
                        $nm_dokter = $pegawaiRow['nama'] ?? '';
                    }
                    $nip_periksa = is_array($periksa) ? ($periksa['nip'] ?? '') : '';

                    echo json_encode(['status' => 'success', 'data' => htmlspecialchars_array([
                        'no_rawat' => $row['no_rawat'],
                        'no_rkm_medis' => $row['no_rkm_medis'],
                        'nm_pasien' => $row['nm_pasien'],
                        'tgl_lahir' => $row['tgl_lahir'],
                        'umur' => $umur,
                        'jk' => $row['jk'],
                        'tgl_registrasi' => $row['tgl_registrasi'],
                        'alamat' => $alamat,
                        'anamnesa' => ($periksa['keluhan'] ?? '') ?: ($resume['keluhan_utama'] ?? ''),
                        'pemeriksaan_fisik' => $periksa['pemeriksaan'] ?? '',
                        'pemeriksaan_penunjang' => ($resume['pemeriksaan_penunjang'] ?? '') ?: ($resume['hasil_laborat'] ?? ''),
                        'diagnosa' => ($periksa['penilaian'] ?? '') ?: ($diagnosa ?: ($resume['diagnosa_utama'] ?? '')),
                        'terapi' => ($periksa['rtl'] ?? '') ?: (($periksa['instruksi'] ?? '') ?: ($resume['obat_pulang'] ?? '')),
                        'berat_badan' => $periksa['berat'] ?? '',
                        'tinggi_badan' => $periksa['tinggi'] ?? '',
                        'tensi' => $periksa['tensi'] ?? '',
                        'kd_dokter' => $kd_dokter,
                        'dokter' => $nm_dokter,
                        'petugas' => $nip_periksa
                    ])]);
                } else {
                    echo json_encode(['status' => 'error', 'msg' => 'Data pasien tidak ditemukan']);
                }
            } else {
                $q = isset($_GET['q']) ? trim($_GET['q']) : '';
                $rows = $this->db('reg_periksa')
                    ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
                    ->like('reg_periksa.no_rawat', '%' . $q . '%')
                    ->orLike('pasien.no_rkm_medis', '%' . $q . '%')
                    ->orLike('pasien.nm_pasien', '%' . $q . '%')
                    ->desc('reg_periksa.no_rawat')
                    ->limit(20)
                    ->toArray();
                $array = [];
                foreach ($rows as $row) {
                    $array[] = [
                        'no_rawat' => $row['no_rawat'],
                        'tgl_registrasi' => $row['tgl_registrasi'],
                        'text' => $row['no_rawat'] . ' - ' . $row['tgl_registrasi'] . ' - ' . $row['no_rkm_medis'] . ' - ' . $row['nm_pasien']
                    ];
                }
                echo json_encode(htmlspecialchars_array($array));
            }
        }
        exit();
    }

    public function postRujukanSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'surat', 'rujukan']);
        } else {
            $location = url([ADMIN, 'surat', 'rujukanedit', $id]);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (!$id) {
                $query = $this->db('mlite_surat_rujukan')->save($_POST);
            } else {
                $query = $this->db('mlite_surat_rujukan')->where('id', $id)->save($_POST);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location, $_POST);
        }

        redirect($location, $_POST);
    }

    public function getRujukanHapus($id)
    {
        if ($this->db('mlite_surat_rujukan')->where('id', $id)->delete()) {
            $this->notify('success', 'Hapus sukses');
        } else {
            $this->notify('failure', 'Hapus gagal');
        }
        redirect(url([ADMIN, 'surat', 'rujukan']));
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
        echo $this->tpl->draw(MODULES.'/surat/view/admin/surat.rujukan.html', true);
        exit();
    }

    // SURAT SAKIT METHODS
    public function anySakit($page = 1)
    {
        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_POST['s'])) {
            $phrase = $_POST['s'];
        }

        // pagination
        $totalRecords = $this->db('mlite_surat_sakit')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->toArray();
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'surat', 'sakit', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        $offset = $pagination->offset();
        $rows = $this->db('mlite_surat_sakit')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['printURL'] = url([ADMIN, 'surat', 'suratsakit', convertNorawat($row['no_rawat'])]);
                $row['editURL'] = url([ADMIN, 'surat', 'sakitedit', $row['id']]);
                $row['deleteURL'] = url([ADMIN, 'surat', 'sakithapus', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['searchURL'] = url([ADMIN, 'surat', 'sakit']);
        $this->assign['addURL'] = url([ADMIN, 'surat', 'sakitadd']);
        $this->assign['phrase'] = $phrase;
        $assign = htmlspecialchars_array($this->assign);
        $assign['pagination'] = $this->assign['pagination'];
        return $this->draw('sakit.manage.html', ['sakit' => $assign]);
    }

    public function getSakitAdd()
    {
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        } else {
            $this->assign['form'] = [
                'id' => '',
                'nomor_surat' => $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'),
                'no_rawat' => '',
                'no_rkm_medis' => '',
                'nm_pasien' => '',
                'tgl_lahir' => '',
                'umur' => '',
                'jk' => '',
                'alamat' => '',
                'keadaan' => '',
                'diagnosa' => '',
                'lama_angka' => '',
                'lama_huruf' => '',
                'tanggal_mulai' => '',
                'tanggal_selesai' => '',
                'dokter' => '',
                'petugas' => ''
            ];
        }

        $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
        $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
        return $this->draw('sakit.form.html', ['sakit' => htmlspecialchars_array($this->assign)]);
    }

    public function getSakitEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('mlite_surat_sakit')->where('id', $id)->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
            $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
            return $this->draw('sakit.form.html', ['sakit' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'surat', 'sakit']));
        }
    }

    public function postSakitSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'surat', 'sakit']);
        } else {
            $location = url([ADMIN, 'surat', 'sakit_edit', $id]);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (!$id) {
                $query = $this->db('mlite_surat_sakit')->save($_POST);
            } else {
                $query = $this->db('mlite_surat_sakit')->where('id', $id)->save($_POST);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location, $_POST);
        }

        redirect($location, $_POST);
    }

    public function getSakitHapus($id)
    {
        if ($this->db('mlite_surat_sakit')->where('id', $id)->delete()) {
            $this->notify('success', 'Hapus sukses');
        } else {
            $this->notify('failure', 'Hapus gagal');
        }
        redirect(url([ADMIN, 'surat', 'sakit']));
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
        echo $this->tpl->draw(MODULES.'/surat/view/admin/surat.sakit.html', true);
        exit();
    }

    // SURAT SEHAT METHODS
    public function anySehat($page = 1)
    {
        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_POST['s'])) {
            $phrase = $_POST['s'];
        }

        // pagination
        $totalRecords = $this->db('mlite_surat_sehat')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->toArray();
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'surat', 'sehat', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        $offset = $pagination->offset();
        $rows = $this->db('mlite_surat_sehat')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['printURL'] = url([ADMIN, 'surat', 'suratsehat', convertNorawat($row['no_rawat'])]);
                $row['editURL'] = url([ADMIN, 'surat', 'sehatedit', $row['id']]);
                $row['deleteURL'] = url([ADMIN, 'surat', 'sehathapus', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['searchURL'] = url([ADMIN, 'surat', 'sehat']);
        $this->assign['addURL'] = url([ADMIN, 'surat', 'sehatadd']);
        $this->assign['phrase'] = $phrase;
        $assign = htmlspecialchars_array($this->assign);
        $assign['pagination'] = $this->assign['pagination'];
        return $this->draw('sehat.manage.html', ['sehat' => $assign]);
    }

    public function getSehatAdd()
    {
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        } else {
            $this->assign['form'] = [
                'id' => '',
                'nomor_surat' => $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'),
                'no_rawat' => '',
                'no_rkm_medis' => '',
                'nm_pasien' => '',
                'tgl_lahir' => '',
                'umur' => '',
                'jk' => '',
                'alamat' => '',
                'tanggal' => '',
                'berat_badan' => '',
                'tinggi_badan' => '',
                'tensi' => '',
                'gol_darah' => '',
                'riwayat_penyakit' => '',
                'keperluan' => '',
                'dokter' => '',
                'petugas' => ''
            ];
        }

        $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
        $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
        return $this->draw('sehat.form.html', ['sehat' => htmlspecialchars_array($this->assign)]);
    }

    public function getSehatEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('mlite_surat_sehat')->where('id', $id)->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
            $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
            return $this->draw('sehat.form.html', ['sehat' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'surat', 'sehat']));
        }
    }

    public function postSehatSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'surat', 'sehat']);
        } else {
            $location = url([ADMIN, 'surat', 'sehat_edit', $id]);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (!$id) {
                $query = $this->db('mlite_surat_sehat')->save($_POST);
            } else {
                $query = $this->db('mlite_surat_sehat')->where('id', $id)->save($_POST);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location, $_POST);
        }

        redirect($location, $_POST);
    }

    public function getSehatHapus($id)
    {
        if ($this->db('mlite_surat_sehat')->where('id', $id)->delete()) {
            $this->notify('success', 'Hapus sukses');
        } else {
            $this->notify('failure', 'Hapus gagal');
        }
        redirect(url([ADMIN, 'surat', 'sehat']));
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
        echo $this->tpl->draw(MODULES.'/surat/view/admin/surat.sehat.html', true);
        exit();
    }

    // SURAT DALAM PERAWATAN METHODS
    public function anyPerawatan($page = 1)
    {
        $this->_addHeaderFiles();
        $perpage = '10';
        $phrase = '';
        if (isset($_POST['s'])) {
            $phrase = $_POST['s'];
        }

        // pagination
        $totalRecords = $this->db('mlite_surat_perawatan')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->toArray();
        $pagination = new \Systems\Lib\Pagination($page, count($totalRecords), $perpage, url([ADMIN, 'surat', 'perawatan', '%d']));
        $this->assign['pagination'] = $pagination->nav('pagination', '5');
        $this->assign['totalRecords'] = $totalRecords;

        $offset = $pagination->offset();
        $rows = $this->db('mlite_surat_perawatan')
            ->like('nomor_surat', '%' . $phrase . '%')
            ->orLike('nm_pasien', '%' . $phrase . '%')
            ->offset($offset)
            ->limit($perpage)
            ->toArray();

        $this->assign['list'] = [];
        if (count($rows)) {
            foreach ($rows as $row) {
                $row = htmlspecialchars_array($row);
                $row['printURL'] = url([ADMIN, 'surat', 'suratperawatan', convertNorawat($row['no_rawat'])]);
                $row['editURL'] = url([ADMIN, 'surat', 'perawatanedit', $row['id']]);
                $row['deleteURL'] = url([ADMIN, 'surat', 'perawatanhapus', $row['id']]);
                $this->assign['list'][] = $row;
            }
        }

        $this->assign['searchURL'] = url([ADMIN, 'surat', 'perawatan']);
        $this->assign['addURL'] = url([ADMIN, 'surat', 'perawatanadd']);
        $this->assign['phrase'] = $phrase;
        $assign = htmlspecialchars_array($this->assign);
        $assign['pagination'] = $this->assign['pagination'];
        return $this->draw('perawatan.manage.html', ['perawatan' => $assign]);
    }

    public function getPerawatanAdd()
    {
        $this->_addHeaderFiles();
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = filter_var_array($redirectData, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        } else {
            $this->assign['form'] = [
                'id' => '',
                'nomor_surat' => $this->settings->get('settings.set_nomor_surat').'/'.$this->settings->get('settings.prefix_surat').'/'.getRomawi(date('m')).'/'.date('Y'),
                'no_rawat' => '',
                'no_rkm_medis' => '',
                'nm_pasien' => '',
                'tgl_lahir' => '',
                'umur' => '',
                'jk' => '',
                'alamat' => '',
                'tanggal_perawatan' => '',
                'diagnosa' => '',
                'keperluan' => '',
                'dokter' => '',
                'petugas' => ''
            ];
        }

        $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
        $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
        return $this->draw('perawatan.form.html', ['perawatan' => htmlspecialchars_array($this->assign)]);
    }

    public function getPerawatanEdit($id)
    {
        $this->_addHeaderFiles();
        $row = $this->db('mlite_surat_perawatan')->where('id', $id)->oneArray();
        if (!empty($row)) {
            $this->assign['form'] = $row;
            $this->assign['dokter_list'] = $this->db('dokter')->select(['kd_dokter', 'nm_dokter'])->where('status', '1')->asc('nm_dokter')->toArray();
            $this->assign['petugas_list'] = $this->db('petugas')->select(['nip', 'nama'])->where('status', '1')->asc('nama')->toArray();
            return $this->draw('perawatan.form.html', ['perawatan' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'surat', 'perawatan']));
        }
    }

    public function postPerawatanSave($id = null)
    {
        $errors = 0;

        if (!$id) {
            $location = url([ADMIN, 'surat', 'perawatan']);
        } else {
            $location = url([ADMIN, 'surat', 'perawatan_edit', $id]);
        }

        if (!$errors) {
            unset($_POST['save']);

            if (!$id) {
                $query = $this->db('mlite_surat_perawatan')->save($_POST);
            } else {
                $query = $this->db('mlite_surat_perawatan')->where('id', $id)->save($_POST);
            }

            if ($query) {
                $this->notify('success', 'Simpan sukes');
            } else {
                $this->notify('failure', 'Simpan gagal');
            }

            redirect($location, $_POST);
        }

        redirect($location, $_POST);
    }

    public function getPerawatanHapus($id)
    {
        if ($this->db('mlite_surat_perawatan')->where('id', $id)->delete()) {
            $this->notify('success', 'Hapus sukses');
        } else {
            $this->notify('failure', 'Hapus gagal');
        }
        redirect(url([ADMIN, 'surat', 'perawatan']));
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
        echo $this->tpl->draw(MODULES.'/surat/view/admin/surat.perawatan.html', true);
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

        if ($query) {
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

    // PENGATURAN METHODS
    public function getSettings()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'surat', 'rujukan']));
        }
        $this->_addHeaderFiles();
        $this->assign['title'] = 'Pengaturan Surat';
        $this->assign['settings'] = [
            'surat_rujukan_template' => $this->settings->get('surat.rujukan_template', ''),
            'surat_sakit_template' => $this->settings->get('surat.sakit_template', ''),
            'surat_sehat_template' => $this->settings->get('surat.sehat_template', ''),
            'kepala_surat' => $this->settings->get('surat.kepala_surat', ''),
            'footer_surat' => $this->settings->get('surat.footer_surat', '')
        ];
        return $this->draw('settings.html', ['settings' => htmlspecialchars_array($this->assign)]);
    }

    public function postSettingsSave()
    {
        if ($this->core->getUserInfo('role') != 'admin') {
            $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
            redirect(url([ADMIN, 'surat', 'rujukan']));
        }
        foreach ($_POST as $key => $value) {
            $this->settings->set('surat.' . $key, $value);
        }
        $this->notify('success', 'Pengaturan berhasil disimpan');
        redirect(url([ADMIN, 'surat', 'settings']));
    }

    private function _addHeaderFiles()
    {
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    }
}
