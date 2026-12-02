<?php

if (!defined("UPGRADABLE")) {
    exit();
}

function rrmdir($dir)
{
    $files = array_diff(scandir($dir), array('.','..'));
    foreach ($files as $file) {
        if (is_dir("$dir/$file")) {
            rrmdir("$dir/$file");
        } else {
            unlink("$dir/$file");
        }
    }
    return rmdir($dir);
}

require_once __DIR__ . '/lib/MigrationRunner.php';

switch ($version) {
    case '4.0.0':
        $return = '4.0.1';
        break;
    case '4.0.1':
        $return = '4.0.2';
        break;
    case '4.0.2':
        $return = '4.0.3';
        break;
    case '4.0.3':
        $return = '4.0.4';
        break;
    case '4.0.4':
        $return = '4.0.5';
        break;
    case '4.0.5':
        $return = '4.0.6';
        break;
    case '4.0.6':
        $return = '4.0.7';
        break;
   case '4.0.7':
        $return = '4.0.8';
        break;
    case '4.0.8':
        $return = '4.0.9';
        break;
    case '4.0.9':
        $return = '4.1.0';
        break;
    case '4.1.0':
        $return = '4.1.1';
        break;
    case '4.1.1':
        $return = '4.1.2';
        break;
    case '4.1.2':
        $return = '4.1.3'; 
        break;
    case '4.1.3':
        $return = '4.1.4'; 
        break;
    case '4.1.4':
        $return = '4.1.5';        
        break;
    case '4.1.5':
        // SQLite baru didukung sejak 6.2.0, jadi instalasi SQLite tidak pernah
        // berada di versi ini. Migrasi di bawah ini khusus MySQL.
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '4.1.6';
            break;
        }
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'websocket', 'tidak')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'websocket_proxy', '')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'username_fp', '')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'password_fp', '')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'username_frista', '')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'password_frista', '')");
        $return = '4.1.6';        
        break;
    case '4.1.6':
        // Migrasi khusus MySQL (ALTER ... CHANGE + DDL MySQL).
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '4.1.7';
            break;
        }
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_settings` CHANGE `module` `module` VARCHAR(100) NOT NULL");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_settings` CHANGE `field` `field` VARCHAR(100) NOT NULL");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_settings` CHANGE `value` `value` VARCHAR(1000) NOT NULL");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_settings` ADD UNIQUE KEY `module` (`module`,`field`)");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'keterangan_etiket', '')");
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_surat_rujukan` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nomor_surat` varchar(100) DEFAULT NULL,
            `no_rawat` varchar(100) DEFAULT NULL,
            `no_rkm_medis` varchar(100) DEFAULT NULL,
            `nm_pasien` varchar(100) DEFAULT NULL,
            `tgl_lahir` varchar(100) DEFAULT NULL,
            `umur` varchar(100) DEFAULT NULL,
            `jk` varchar(100) DEFAULT NULL,
            `alamat` varchar(1000) DEFAULT NULL,
            `kepada` varchar(250) DEFAULT NULL,
            `di` varchar(250) DEFAULT NULL,
            `anamnesa` varchar(100) DEFAULT NULL,
            `pemeriksaan_fisik` varchar(100) DEFAULT NULL,
            `pemeriksaan_penunjang` varchar(100) DEFAULT NULL,
            `diagnosa` varchar(100) DEFAULT NULL,
            `terapi` varchar(100) DEFAULT NULL,
            `alasan_dirujuk` varchar(250) DEFAULT NULL,
            `dokter` varchar(100) DEFAULT NULL,
            `petugas` varchar(100) DEFAULT NULL, 
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_surat_sakit` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nomor_surat` varchar(100) DEFAULT NULL,
            `no_rawat` varchar(100) DEFAULT NULL,
            `no_rkm_medis` varchar(100) DEFAULT NULL,
            `nm_pasien` varchar(100) DEFAULT NULL,
            `tgl_lahir` varchar(100) DEFAULT NULL,
            `umur` varchar(100) DEFAULT NULL,
            `jk` varchar(100) DEFAULT NULL,
            `alamat` varchar(1000) DEFAULT NULL,
            `keadaan` varchar(100) DEFAULT NULL,
            `diagnosa` varchar(100) DEFAULT NULL,
            `lama_angka` varchar(100) DEFAULT NULL,
            `lama_huruf` varchar(100) DEFAULT NULL,
            `tanggal_mulai` varchar(100) DEFAULT NULL,
            `tanggal_selesai` varchar(100) DEFAULT NULL,
            `dokter` varchar(100) DEFAULT NULL,
            `petugas` varchar(100) DEFAULT NULL, 
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_surat_sehat` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nomor_surat` varchar(100) DEFAULT NULL,
            `no_rawat` varchar(100) DEFAULT NULL,
            `no_rkm_medis` varchar(100) DEFAULT NULL,
            `nm_pasien` varchar(100) DEFAULT NULL,
            `tgl_lahir` varchar(100) DEFAULT NULL,
            `umur` varchar(100) DEFAULT NULL,
            `jk` varchar(100) DEFAULT NULL,
            `alamat` varchar(1000) DEFAULT NULL,
            `tanggal` varchar(100) DEFAULT NULL,
            `berat_badan` varchar(100) DEFAULT NULL,
            `tinggi_badan` varchar(100) DEFAULT NULL,
            `tensi` varchar(100) DEFAULT NULL,
            `gol_darah` varchar(100) DEFAULT NULL,
            `riwayat_penyakit` varchar(100) DEFAULT NULL,
            `keperluan` varchar(100) DEFAULT NULL,
            `dokter` varchar(100) DEFAULT NULL,
            `petugas` varchar(100) DEFAULT NULL, 
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");        
        $return = '4.1.7';
        break;
    case '4.1.7':
        // Migrasi khusus MySQL.
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '4.1.8';
            break;
        }
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'billing_obat', 'false')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'instansi_induk', '')");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_fenton` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `usia_kehamilan` int(11) NOT NULL,
            `tgl_lahir` date NOT NULL,
            `berat_badan` float NOT NULL,
            `lingkar_kepala` int(11) NOT NULL,
            `panjang_badan` int(11) NOT NULL,
            `petugas` varchar(60) NOT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `deleted_at` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`)
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
          
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_awal_keperawatan_gigi` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `td` varchar(8) NOT NULL DEFAULT '',
            `nadi` varchar(5) NOT NULL DEFAULT '',
            `rr` varchar(5) NOT NULL,
            `suhu` varchar(5) NOT NULL DEFAULT '',
            `bb` varchar(5) NOT NULL DEFAULT '',
            `tb` varchar(5) NOT NULL DEFAULT '',
            `bmi` varchar(10) NOT NULL,
            `keluhan_utama` varchar(150) NOT NULL DEFAULT '',
            `riwayat_penyakit` enum('Tidak Ada','Diabetes Melitus','Hipertensi','Penyakit Jantung','HIV','Hepatitis','Haemophilia','Lain-lain') DEFAULT NULL,
            `ket_riwayat_penyakit` varchar(30) NOT NULL,
            `alergi` varchar(25) NOT NULL DEFAULT '',
            `riwayat_perawatan_gigi` enum('Tidak','Ya, Kapan') NOT NULL,
            `ket_riwayat_perawatan_gigi` varchar(50) NOT NULL DEFAULT '',
            `kebiasaan_sikat_gigi` enum('1x','2x','3x','Mandi','Setelah Makan','Sebelum Tidur') NOT NULL,
            `kebiasaan_lain` enum('Tidak ada','Minum kopi/teh','Minum alkohol','Bruxism','Menggigit pensil','Mengunyah 1 sisi rahang','Merokok','Lain-lain') DEFAULT NULL,
            `ket_kebiasaan_lain` varchar(30) NOT NULL,
            `obat_yang_diminum_saatini` varchar(100) DEFAULT NULL,
            `alat_bantu` enum('Tidak','Ya') NOT NULL,
            `ket_alat_bantu` varchar(30) NOT NULL,
            `prothesa` enum('Tidak','Ya') NOT NULL,
            `ket_pro` varchar(50) NOT NULL,
            `status_psiko` enum('Tenang','Takut','Cemas','Depresi','Lain-lain') NOT NULL,
            `ket_psiko` varchar(70) NOT NULL,
            `hub_keluarga` enum('Baik','Tidak Baik') NOT NULL,
            `tinggal_dengan` enum('Sendiri','Orang Tua','Suami / Istri','Lainnya') NOT NULL,
            `ket_tinggal` varchar(40) NOT NULL,
            `ekonomi` enum('Baik','Cukup','Kurang') NOT NULL,
            `budaya` enum('Tidak Ada','Ada') NOT NULL,
            `ket_budaya` varchar(50) NOT NULL,
            `edukasi` enum('Pasien','Keluarga') NOT NULL,
            `ket_edukasi` varchar(50) NOT NULL,
            `berjalan_a` enum('Ya','Tidak') NOT NULL,
            `berjalan_b` enum('Ya','Tidak') NOT NULL,
            `berjalan_c` enum('Ya','Tidak') NOT NULL,
            `hasil` enum('Tidak beresiko (tidak ditemukan a dan b)','Resiko rendah (ditemukan a/b)','Resiko tinggi (ditemukan a dan b)') NOT NULL,
            `lapor` enum('Ya','Tidak') NOT NULL,
            `ket_lapor` varchar(15) NOT NULL,
            `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
            `lokasi` varchar(50) NOT NULL,
            `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
            `durasi` varchar(25) NOT NULL,
            `frekuensi` varchar(25) NOT NULL,
            `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat','Tidak ada nyeri','Lain-lain') NOT NULL,
            `ket_nyeri` varchar(40) NOT NULL,
            `pada_dokter` enum('Tidak','Ya') NOT NULL,
            `ket_dokter` varchar(15) NOT NULL,
            `kebersihan_mulut` enum('Baik','Cukup','Kurang') NOT NULL,
            `mukosa_mulut` enum('Normal','Pigmentasi','Radang') NOT NULL,
            `karies` enum('Ada','Tidak') NOT NULL,
            `karang_gigi` enum('Ada','Tidak') NOT NULL,
            `gingiva` enum('Normal','Radang') NOT NULL,
            `palatum` enum('Normal','Radang') NOT NULL,
            `rencana` varchar(200) NOT NULL,
            `nip` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `nip` (`nip`),
            CONSTRAINT `mlite_penilaian_awal_keperawatan_gigi_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_awal_keperawatan_gigi_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
          
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_awal_keperawatan_ralan` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `td` varchar(8) NOT NULL DEFAULT '',
            `nadi` varchar(5) NOT NULL DEFAULT '',
            `rr` varchar(5) NOT NULL,
            `suhu` varchar(5) NOT NULL DEFAULT '',
            `gcs` varchar(5) NOT NULL,
            `bb` varchar(5) NOT NULL DEFAULT '',
            `tb` varchar(5) NOT NULL DEFAULT '',
            `bmi` varchar(10) NOT NULL,
            `keluhan_utama` varchar(150) NOT NULL DEFAULT '',
            `rpd` varchar(100) NOT NULL DEFAULT '',
            `rpk` varchar(100) NOT NULL,
            `rpo` varchar(100) NOT NULL,
            `alergi` varchar(25) NOT NULL DEFAULT '',
            `alat_bantu` enum('Tidak','Ya') NOT NULL,
            `ket_bantu` varchar(50) NOT NULL DEFAULT '',
            `prothesa` enum('Tidak','Ya') NOT NULL,
            `ket_pro` varchar(50) NOT NULL,
            `adl` enum('Mandiri','Dibantu') NOT NULL,
            `status_psiko` enum('Tenang','Takut','Cemas','Depresi','Lain-lain') NOT NULL,
            `ket_psiko` varchar(70) NOT NULL,
            `hub_keluarga` enum('Baik','Tidak Baik') NOT NULL,
            `tinggal_dengan` enum('Sendiri','Orang Tua','Suami / Istri','Lainnya') NOT NULL,
            `ket_tinggal` varchar(40) NOT NULL,
            `ekonomi` enum('Baik','Cukup','Kurang') NOT NULL,
            `budaya` enum('Tidak Ada','Ada') NOT NULL,
            `ket_budaya` varchar(50) NOT NULL,
            `edukasi` enum('Pasien','Keluarga') NOT NULL,
            `ket_edukasi` varchar(50) NOT NULL,
            `berjalan_a` enum('Ya','Tidak') NOT NULL,
            `berjalan_b` enum('Ya','Tidak') NOT NULL,
            `berjalan_c` enum('Ya','Tidak') NOT NULL,
            `hasil` enum('Tidak beresiko (tidak ditemukan a dan b)','Resiko rendah (ditemukan a/b)','Resiko tinggi (ditemukan a dan b)') NOT NULL,
            `lapor` enum('Ya','Tidak') NOT NULL,
            `ket_lapor` varchar(15) NOT NULL,
            `sg1` enum('Tidak','Tidak Yakin','Ya, 1-5 Kg','Ya, 6-10 Kg','Ya, 11-15 Kg','Ya, >15 Kg') NOT NULL,
            `nilai1` enum('0','1','2','3','4') NOT NULL,
            `sg2` enum('Ya','Tidak') NOT NULL,
            `nilai2` enum('0','1') NOT NULL,
            `total_hasil` tinyint(4) NOT NULL,
            `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
            `provokes` enum('Proses Penyakit','Benturan','Lain-lain') NOT NULL,
            `ket_provokes` varchar(40) NOT NULL,
            `quality` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain') NOT NULL,
            `ket_quality` varchar(50) NOT NULL,
            `lokasi` varchar(50) NOT NULL,
            `menyebar` enum('Tidak','Ya') NOT NULL,
            `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
            `durasi` varchar(25) NOT NULL,
            `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat') NOT NULL,
            `ket_nyeri` varchar(40) NOT NULL,
            `pada_dokter` enum('Tidak','Ya') NOT NULL,
            `ket_dokter` varchar(15) NOT NULL,
            `rencana` varchar(200) NOT NULL,
            `nip` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `nip` (`nip`),
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ralan_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ralan_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                    
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_awal_keperawatan_ranap` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `ket_informasi` varchar(30) NOT NULL,
            `tiba_diruang_rawat` enum('Jalan Tanpa Bantuan','Kursi Roda','Brankar') NOT NULL,
            `kasus_trauma` enum('Trauma','Non Trauma') DEFAULT NULL,
            `cara_masuk` enum('Poli','IGD','Lain-lain') NOT NULL,
            `rps` varchar(300) NOT NULL,
            `rpd` varchar(100) NOT NULL,
            `rpk` varchar(100) NOT NULL,
            `rpo` varchar(100) NOT NULL,
            `riwayat_pembedahan` varchar(40) NOT NULL,
            `riwayat_dirawat_dirs` varchar(40) NOT NULL,
            `alat_bantu_dipakai` enum('Kacamata','Prothesa','Alat Bantu Dengar','Lain-lain') NOT NULL,
            `riwayat_kehamilan` enum('Tidak','Ya') NOT NULL,
            `riwayat_kehamilan_perkiraan` varchar(30) NOT NULL,
            `riwayat_tranfusi` varchar(40) NOT NULL,
            `riwayat_alergi` varchar(40) NOT NULL,
            `riwayat_merokok` enum('Tidak','Ya') NOT NULL,
            `riwayat_merokok_jumlah` varchar(5) NOT NULL,
            `riwayat_alkohol` enum('Tidak','Ya') NOT NULL,
            `riwayat_alkohol_jumlah` varchar(5) NOT NULL,
            `riwayat_narkoba` enum('Tidak','Ya') NOT NULL,
            `riwayat_olahraga` enum('Tidak','Ya') NOT NULL,
            `pemeriksaan_mental` varchar(40) NOT NULL,
            `pemeriksaan_keadaan_umum` enum('Baik','Sedang','Buruk') NOT NULL,
            `pemeriksaan_gcs` varchar(10) NOT NULL,
            `pemeriksaan_td` varchar(8) NOT NULL,
            `pemeriksaan_nadi` varchar(5) NOT NULL,
            `pemeriksaan_rr` varchar(5) NOT NULL,
            `pemeriksaan_suhu` varchar(5) NOT NULL,
            `pemeriksaan_spo2` varchar(5) NOT NULL,
            `pemeriksaan_bb` varchar(5) NOT NULL,
            `pemeriksaan_tb` varchar(5) NOT NULL,
            `pemeriksaan_susunan_kepala` enum('TAK','Hydrocephalus','Hematoma','Lain-lain') NOT NULL,
            `pemeriksaan_susunan_wajah` enum('TAK','Asimetris','Kelainan Kongenital') NOT NULL,
            `pemeriksaan_susunan_leher` enum('TAK','Kaku Kuduk','Pembesaran Thyroid','Pembesaran KGB') NOT NULL,
            `pemeriksaan_susunan_kejang` enum('TAK','Kuat','Ada') NOT NULL,
            `pemeriksaan_susunan_sensorik` enum('TAK','Sakit Nyeri','Rasa kebas') NOT NULL,
            `pemeriksaan_kardiovaskuler_denyut_nadi` enum('Teratur','Tidak Teratur') NOT NULL,
            `pemeriksaan_kardiovaskuler_sirkulasi` enum('Akral Hangat','Akral Dingin','Edema') NOT NULL,
            `pemeriksaan_kardiovaskuler_pulsasi` enum('Kuat','Lemah','Lain-lain') NOT NULL,
            `pemeriksaan_respirasi_pola_nafas` enum('Normal','Bradipnea','Tachipnea') NOT NULL,
            `pemeriksaan_respirasi_retraksi` enum('Tidak Ada','Ringan','Berat') NOT NULL,
            `pemeriksaan_respirasi_suara_nafas` enum('Vesikuler','Wheezing','Rhonki') NOT NULL,
            `pemeriksaan_respirasi_volume_pernafasan` enum('Normal','Hiperventilasi','Hipoventilasi') NOT NULL,
            `pemeriksaan_respirasi_jenis_pernafasan` enum('Pernafasan Dada','Alat Bantu Pernafasaan') NOT NULL,
            `pemeriksaan_respirasi_irama_nafas` enum('Teratur','Tidak Teratur') NOT NULL,
            `pemeriksaan_respirasi_batuk` enum('Tidak','Ya : Produktif','Ya : Non Produktif') NOT NULL,
            `pemeriksaan_gastrointestinal_mulut` enum('TAK','Stomatitis','Mukosa Kering','Bibir Pucat','Lain-lain') NOT NULL,
            `pemeriksaan_gastrointestinal_gigi` enum('TAK','Karies','Goyang','Lain-lain') NOT NULL,
            `pemeriksaan_gastrointestinal_lidah` enum('TAK','Kotor','Gerak Asimetris','Lain-lain') NOT NULL,
            `pemeriksaan_gastrointestinal_tenggorokan` enum('TAK','Gangguan Menelan','Sakit Menelan','Lain-lain') NOT NULL,
            `pemeriksaan_gastrointestinal_abdomen` enum('Supel','Asictes',' Tegang','Nyeri Tekan/Lepas','Lain-lain') NOT NULL,
            `pemeriksaan_gastrointestinal_peistatik_usus` enum('TAK','Tidak Ada Bising Usus','Hiperistaltik') NOT NULL,
            `pemeriksaan_gastrointestinal_anus` enum('TAK','Atresia Ani') NOT NULL,
            `pemeriksaan_neurologi_pengelihatan` enum('TAK','Ada Kelainan') NOT NULL,
            `pemeriksaan_neurologi_alat_bantu_penglihatan` enum('Tidak','Kacamata','Lensa Kontak') NOT NULL,
            `pemeriksaan_neurologi_pendengaran` enum('TAK','Berdengung','Nyeri','Tuli','Keluar Cairan','Lain-lain') NOT NULL,
            `pemeriksaan_neurologi_bicara` enum('Jelas','Tidak Jelas') NOT NULL,
            `pemeriksaan_neurologi_sensorik` enum('TAK','Sakit Nyeri','Rasa Kebas','Lain-lain') NOT NULL,
            `pemeriksaan_neurologi_motorik` enum('TAK','Hemiparese','Tetraparese','Tremor','Lain-lain') NOT NULL,
            `pemeriksaan_neurologi_kekuatan_otot` enum('Kuat','Lemah') NOT NULL,
            `pemeriksaan_integument_warnakulit` enum('Pucat','Sianosis','Normal','Lain-lain') NOT NULL,
            `pemeriksaan_integument_turgor` enum('Baik','Sedang','Buruk') NOT NULL,
            `pemeriksaan_integument_kulit` enum('Normal','Rash/Kemerahan','Luka','Memar','Ptekie','Bula') NOT NULL,
            `pemeriksaan_integument_dekubitas` enum('Tidak Ada','Usia > 65 tahun','Obesitas','Imobilisasi','Paraplegi/Vegetative State','Dirawat Di HCU','Penyakit Kronis (DM, CHF, CKD)','Inkontinentia Uri/Alvi') NOT NULL,
            `pemeriksaan_muskuloskletal_pergerakan_sendi` enum('Bebas','Terbatas') NOT NULL,
            `pemeriksaan_muskuloskletal_kekauatan_otot` enum('Baik','Lemah','Tremor') NOT NULL,
            `pemeriksaan_muskuloskletal_nyeri_sendi` enum('Tidak Ada','Ada') NOT NULL,
            `pemeriksaan_muskuloskletal_oedema` enum('Tidak Ada','Ada') NOT NULL,
            `pemeriksaan_muskuloskletal_fraktur` enum('Tidak Ada','Ada') NOT NULL,
            `pemeriksaan_eliminasi_bab_frekuensi_jumlah` varchar(5) NOT NULL,
            `pemeriksaan_eliminasi_bab_frekuensi_durasi` varchar(10) NOT NULL,
            `pemeriksaan_eliminasi_bab_konsistensi` varchar(30) NOT NULL,
            `pemeriksaan_eliminasi_bab_warna` varchar(30) NOT NULL,
            `pemeriksaan_eliminasi_bak_frekuensi_jumlah` varchar(5) NOT NULL,
            `pemeriksaan_eliminasi_bak_frekuensi_durasi` varchar(10) NOT NULL,
            `pemeriksaan_eliminasi_bak_warna` varchar(30) NOT NULL,
            `pemeriksaan_eliminasi_bak_lainlain` varchar(30) NOT NULL,
            `pola_aktifitas_makanminum` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
            `pola_aktifitas_mandi` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
            `pola_aktifitas_eliminasi` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
            `pola_aktifitas_berpakaian` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
            `pola_aktifitas_berpindah` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
            `pola_nutrisi_frekuesi_makan` varchar(3) NOT NULL,
            `pola_nutrisi_jenis_makanan` varchar(20) NOT NULL,
            `pola_nutrisi_porsi_makan` varchar(3) NOT NULL,
            `pola_tidur_lama_tidur` varchar(3) NOT NULL,
            `pola_tidur_gangguan` enum('Tidak Ada Gangguan','Insomnia') NOT NULL,
            `pengkajian_fungsi_kemampuan_sehari` enum('Mandiri','Bantuan Minimal','Bantuan Sebagian','Ketergantungan Total') NOT NULL,
            `pengkajian_fungsi_aktifitas` enum('Tirah Baring','Duduk','Berjalan') NOT NULL,
            `pengkajian_fungsi_berjalan` enum('TAK','Penurunan Kekuatan/ROM','Paralisis','Sering Jatuh','Deformitas','Hilang Keseimbangan','Riwayat Patah Tulang','Lain-lain') NOT NULL,
            `pengkajian_fungsi_ambulasi` enum('Walker','Tongkat','Kursi Roda','Tidak Menggunakan') NOT NULL,
            `pengkajian_fungsi_ekstrimitas_atas` enum('TAK','Lemah','Oedema','Tidak Simetris','Lain-lain') NOT NULL,
            `pengkajian_fungsi_ekstrimitas_bawah` enum('TAK','Varises','Oedema','Tidak Simetris','Lain-lain') NOT NULL,
            `pengkajian_fungsi_menggenggam` enum('Tidak Ada Kesulitan','Terakhir','Lain-lain') NOT NULL,
            `pengkajian_fungsi_koordinasi` enum('Tidak Ada Kesulitan','Ada Masalah') NOT NULL,
            `pengkajian_fungsi_kesimpulan` enum('Ya (Co DPJP)','Tidak (Tidak Perlu Co DPJP)') NOT NULL,
            `riwayat_psiko_kondisi_psiko` enum('Tidak Ada Masalah','Marah','Takut','Depresi','Cepat Lelah','Cemas','Gelisah','Sulit Tidur','Lain-lain') NOT NULL,
            `riwayat_psiko_gangguan_jiwa` enum('Ya','Tidak') NOT NULL,
            `riwayat_psiko_perilaku` enum('Tidak Ada Masalah','Perilaku Kekerasan','Gangguan Efek','Gangguan Memori','Halusinasi','Kecenderungan Percobaan Bunuh Diri','Lain-lain') NOT NULL,
            `riwayat_psiko_hubungan_keluarga` enum('Harmonis','Kurang Harmonis','Tidak Harmonis','Konflik Besar') NOT NULL,
            `riwayat_psiko_tinggal` enum('Sendiri','Orang Tua','Suami/Istri','Keluarga','Lain-lain') NOT NULL,
            `riwayat_psiko_nilai_kepercayaan` enum('Tidak Ada','Ada') NOT NULL,
            `riwayat_psiko_pendidikan_pj` enum('-','TS','TK','SD','SMP','SMA','SLTA/SEDERAJAT','D1','D2','D3','D4','S1','S2','S3') NOT NULL,
            `riwayat_psiko_edukasi_diberikan` enum('Pasien','Keluarga') NOT NULL,
            `penilaian_nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
            `penilaian_nyeri_penyebab` enum('Proses Penyakit','Benturan','Lain-lain') NOT NULL,
            `penilaian_nyeri_kualitas` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain') NOT NULL,
            `penilaian_nyeri_lokasi` varchar(50) NOT NULL,
            `penilaian_nyeri_menyebar` enum('Tidak','Ya') NOT NULL,
            `penilaian_nyeri_skala` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
            `penilaian_nyeri_waktu` varchar(5) NOT NULL,
            `penilaian_nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat') NOT NULL,
            `penilaian_nyeri_diberitahukan_dokter` enum('Tidak','Ya') NOT NULL,
            `penilaian_nyeri_jam_diberitahukan_dokter` varchar(10) NOT NULL,
            `penilaian_jatuhmorse_skala1` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai1` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_skala2` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai2` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_skala3` enum('Tidak Ada/Kursi Roda/Perawat/Tirah Baring','Tongkat/Alat Penopang','Berpegangan Pada Perabot') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai3` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_skala4` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai4` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_skala5` enum('Normal/Tirah Baring/Imobilisasi','Lemah','Terganggu') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai5` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_skala6` enum('Sadar Akan Kemampuan Diri Sendiri','Sering Lupa Akan Keterbatasan Yang Dimiliki') DEFAULT NULL,
            `penilaian_jatuhmorse_nilai6` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhmorse_totalnilai` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala1` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai1` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala2` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai2` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala3` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai3` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala4` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai4` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala5` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai5` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala6` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai6` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala7` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai7` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala8` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai8` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala9` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai9` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala10` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai10` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_skala11` enum('Tidak','Ya') DEFAULT NULL,
            `penilaian_jatuhsydney_nilai11` tinyint(4) DEFAULT NULL,
            `penilaian_jatuhsydney_totalnilai` tinyint(4) DEFAULT NULL,
            `skrining_gizi1` enum('Tidak ada penurunan berat badan','Tidak yakin/ tidak tahu/ terasa baju lebih longgar','Ya 1-5 kg','Ya 6-10 kg','Ya 11-15 kg','Ya > 15 kg') DEFAULT NULL,
            `nilai_gizi1` int(11) DEFAULT NULL,
            `skrining_gizi2` enum('Tidak','Ya') DEFAULT NULL,
            `nilai_gizi2` int(11) DEFAULT NULL,
            `nilai_total_gizi` double DEFAULT NULL,
            `skrining_gizi_diagnosa_khusus` enum('Tidak','Ya') DEFAULT NULL,
            `skrining_gizi_diketahui_dietisen` enum('Tidak','Ya') DEFAULT NULL,
            `skrining_gizi_jam_diketahui_dietisen` varchar(10) DEFAULT NULL,
            `rencana` varchar(200) DEFAULT NULL,
            `nip1` varchar(20) NOT NULL,
            `nip2` varchar(20) NOT NULL,
            `kd_dokter` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `nip1` (`nip1`),
            KEY `nip2` (`nip2`),
            KEY `kd_dokter` (`kd_dokter`),
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ranap_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ranap_ibfk_2` FOREIGN KEY (`nip1`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ranap_ibfk_3` FOREIGN KEY (`nip2`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_awal_keperawatan_ranap_ibfk_4` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                    
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_medis_igd` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `kd_dokter` varchar(20) NOT NULL,
            `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `hubungan` varchar(100) NOT NULL,
            `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
            `rps` varchar(2000) NOT NULL,
            `rpd` varchar(1000) NOT NULL DEFAULT '',
            `rpk` varchar(1000) NOT NULL,
            `rpo` varchar(1000) NOT NULL,
            `alergi` varchar(100) NOT NULL DEFAULT '',
            `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
            `gcs` varchar(10) NOT NULL,
            `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
            `td` varchar(8) NOT NULL DEFAULT '',
            `nadi` varchar(5) NOT NULL DEFAULT '',
            `rr` varchar(5) NOT NULL,
            `suhu` varchar(5) NOT NULL DEFAULT '',
            `spo` varchar(5) NOT NULL,
            `bb` varchar(5) NOT NULL DEFAULT '',
            `tb` varchar(5) NOT NULL DEFAULT '',
            `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `mata` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `leher` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ket_fisik` text NOT NULL,
            `ket_lokalis` text NOT NULL,
            `ekg` text NOT NULL,
            `rad` text NOT NULL,
            `lab` text NOT NULL,
            `diagnosis` varchar(500) NOT NULL,
            `tata` text NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `kd_dokter` (`kd_dokter`),
            CONSTRAINT `mlite_penilaian_medis_igd_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_medis_igd_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                    
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_medis_ralan` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `kd_dokter` varchar(20) NOT NULL,
            `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `hubungan` varchar(30) NOT NULL,
            `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
            `rps` varchar(2000) NOT NULL,
            `rpd` varchar(1000) NOT NULL DEFAULT '',
            `rpk` varchar(1000) NOT NULL,
            `rpo` varchar(1000) NOT NULL,
            `alergi` varchar(50) NOT NULL DEFAULT '',
            `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
            `gcs` varchar(10) NOT NULL,
            `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
            `td` varchar(8) NOT NULL DEFAULT '',
            `nadi` varchar(5) NOT NULL DEFAULT '',
            `rr` varchar(5) NOT NULL,
            `suhu` varchar(5) NOT NULL DEFAULT '',
            `spo` varchar(5) NOT NULL,
            `bb` varchar(5) NOT NULL DEFAULT '',
            `tb` varchar(5) NOT NULL DEFAULT '',
            `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `tht` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `kulit` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ket_fisik` text NOT NULL,
            `ket_lokalis` text NOT NULL,
            `penunjang` text NOT NULL,
            `diagnosis` varchar(500) NOT NULL,
            `tata` text NOT NULL,
            `konsulrujuk` varchar(1000) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `kd_dokter` (`kd_dokter`),
            CONSTRAINT `mlite_penilaian_medis_ralan_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_medis_ralan_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                    
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_medis_ranap` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `kd_dokter` varchar(20) NOT NULL,
            `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
            `hubungan` varchar(100) NOT NULL,
            `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
            `rps` varchar(2000) NOT NULL,
            `rpd` varchar(1000) NOT NULL DEFAULT '',
            `rpk` varchar(1000) NOT NULL,
            `rpo` varchar(1000) NOT NULL,
            `alergi` varchar(100) NOT NULL DEFAULT '',
            `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
            `gcs` varchar(10) NOT NULL,
            `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
            `td` varchar(8) NOT NULL DEFAULT '',
            `nadi` varchar(5) NOT NULL DEFAULT '',
            `rr` varchar(5) NOT NULL,
            `suhu` varchar(5) NOT NULL DEFAULT '',
            `spo` varchar(5) NOT NULL,
            `bb` varchar(5) NOT NULL DEFAULT '',
            `tb` varchar(5) NOT NULL DEFAULT '',
            `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `mata` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `tht` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `jantung` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `paru` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `kulit` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
            `ket_fisik` text NOT NULL,
            `ket_lokalis` text NOT NULL,
            `lab` text NOT NULL,
            `rad` text NOT NULL,
            `penunjang` text NOT NULL,
            `diagnosis` varchar(500) NOT NULL,
            `tata` text NOT NULL,
            `edukasi` varchar(1000) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `kd_dokter` (`kd_dokter`),
            CONSTRAINT `mlite_penilaian_medis_ranap_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_medis_ranap_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
          
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_penilaian_ulang_nyeri` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
            `provokes` enum('Proses Penyakit','Benturan','Lain-lain','-') NOT NULL,
            `ket_provokes` varchar(40) NOT NULL,
            `quality` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain','-') NOT NULL,
            `ket_quality` varchar(50) NOT NULL,
            `lokasi` varchar(50) NOT NULL,
            `menyebar` enum('Tidak','Ya') NOT NULL,
            `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
            `durasi` varchar(25) NOT NULL,
            `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat','-') NOT NULL,
            `ket_nyeri` varchar(40) NOT NULL,
            `manajemen_nyeri` varchar(1000) DEFAULT NULL,
            `nip` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`,`tanggal`),
            KEY `nip` (`nip`),
            CONSTRAINT `mlite_penilaian_ulang_nyeri_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_penilaian_ulang_nyeri_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                    
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_peta_mukosa_rongga_mulut` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `kelainan` text,
            `gambar` text,
            `catatan` text,
            `regio` text,
            `nip` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `nip` (`nip`),
            CONSTRAINT `mlite_peta_mukosa_rongga_mulut_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_peta_mukosa_rongga_mulut_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
                            
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_triase` (
            `no_rawat` varchar(17) NOT NULL,
            `tgl_kunjungan` datetime NOT NULL,
            `cara_masuk` enum('Jalan','Brankar','Kursi Roda','Digendong') NOT NULL,
            `alat_transportasi` enum('-','AGD','Sendiri','Swasta') NOT NULL,
            `alasan_kedatangan` enum('Datang Sendiri','Polisi','Rujukan','-') NOT NULL,
            `keterangan_kedatangan` varchar(100) NOT NULL,
            `macam_kasus` enum('Trauma Kecelakaan Lalu Lintas','Trauma Kecelakaan Kerja','Trauma Kasus Unit Pelayanan Anak & Perempuan','Trauma Lainnya','Non Trauma') NOT NULL,
            `tekanan_darah` varchar(8) NOT NULL,
            `nadi` varchar(3) NOT NULL,
            `pernapasan` varchar(3) NOT NULL,
            `suhu` varchar(5) NOT NULL,
            `saturasi_o2` varchar(3) NOT NULL,
            `nyeri` varchar(5) NOT NULL,
            `jenis_triase` enum('Primer','Sekunder') NOT NULL,
            `keluhan_utama` varchar(500) NOT NULL,
            `kebutuhan_khusus` enum('-','UPPA','Airborne','Dekontaminan') NOT NULL,
            `catatan` varchar(100) NOT NULL,
            `plan` enum('Ruang Resusitasi','Ruang Kritis','Zona Kuning','Zona Hijau') NOT NULL,
            `nik` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            CONSTRAINT `mlite_triase_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
          
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_triase_detail` (
            `no_rawat` varchar(17) NOT NULL,
            `skala` varchar(3) NOT NULL,
            `kode_skala` varchar(3) NOT NULL,
            PRIMARY KEY (`no_rawat`,`skala`,`kode_skala`) USING BTREE,
            CONSTRAINT `mlite_triase_detail_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
          
          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_triase_pemeriksaan` (
            `kode_pemeriksaan` varchar(3) NOT NULL,
            `nama_pemeriksaan` varchar(150) DEFAULT NULL,
            PRIMARY KEY (`kode_pemeriksaan`)
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

          $this->core->db()->pdo()->exec("INSERT INTO `mlite_triase_pemeriksaan` (`kode_pemeriksaan`, `nama_pemeriksaan`)
          VALUES
            ('001','JALAN NAFAS'),
            ('002','PERNAFASAN DEWASA'),
            ('003','PERNAFASAN ANAK'),
            ('004','SIRKULASI DEWASA'),
            ('005','SIRKULASI ANAK'),
            ('006','MENTAL STATUS'),
            ('007','SKOR NYERI'),
            ('008','ASSESMENT TRIASE');");

          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_triase_skala` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `kode_pemeriksaan` varchar(3) NOT NULL,
            `skala` int(11) NOT NULL,
            `kode_skala` varchar(3) NOT NULL,
            `pengkajian_skala` varchar(150) NOT NULL,
            PRIMARY KEY (`id`),
            KEY `kode_pemeriksaan` (`kode_pemeriksaan`),
            CONSTRAINT `mlite_triase_skala_ibfk_1` FOREIGN KEY (`kode_pemeriksaan`) REFERENCES `mlite_triase_pemeriksaan` (`kode_pemeriksaan`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

          $this->core->db()->pdo()->exec("INSERT INTO `mlite_triase_skala` (`id`, `kode_pemeriksaan`, `skala`, `kode_skala`, `pengkajian_skala`)
          VALUES
            (1,'001',1,'001','Sumbatan Total'),
            (2,'002',1,'002','Henti Nafas'),
            (3,'002',1,'003','Frekuensi Nafas < 10x/menit'),
            (4,'003',1,'004','Henti Nafas'),
            (5,'003',1,'005','Retraksi berat, sianosis'),
            (6,'004',1,'006','Nadi Karotis Tidak Teraba'),
            (7,'005',1,'007','Nadi Karotis Tidak Teraba'),
            (8,'005',1,'008','Pucat'),
            (9,'005',1,'009','Akral Dingin'),
            (10,'005',1,'010','CRT > 4 detik'),
            (11,'006',1,'011','Tidak Respon (GCS < 8)'),
            (12,'007',1,'012','Nyeri Jantung VAS 10'),
            (13,'008',1,'013','Immediate / Segera'),
            (14,'001',2,'001','Sumbatan Parsial'),
            (15,'002',2,'002','Ada Nafas'),
            (16,'003',2,'003','Retraksi sedang'),
            (17,'004',2,'004','Nadi perifer tidak teraba'),
            (18,'004',2,'005','CRT > 2 detik'),
            (19,'004',2,'006','Akral Dingin'),
            (20,'004',2,'007','Pucat'),
            (21,'005',2,'008','Nadi perifer tidak teraba'),
            (22,'005',2,'009','Pucat'),
            (23,'005',2,'010','Akral Dingin'),
            (24,'005',2,'011','CRT 2 - 4 detik'),
            (25,'006',2,'012','Respon terhadap nyeri (GCS 9 - 12)'),
            (26,'007',2,'013','Nyeri jantung VAS 7-9'),
            (27,'008',2,'014','Emergent/ Gawat Darurat'),
            (28,'001',3,'001','Bebas'),
            (29,'002',3,'002','Frekuensi nafas 24- 40x/menit'),
            (30,'003',3,'003','Retraksi ringan'),
            (31,'004',3,'004','Nadi 121-150x/menit'),
            (32,'004',3,'005','Sistolik 160-200mmHg'),
            (33,'004',3,'006','Akral hangat'),
            (34,'005',3,'007','Nadi perifer teraba'),
            (35,'005',3,'008','Pucat'),
            (36,'005',3,'009','Hangat'),
            (37,'006',3,'010','Respon terhadap verbal (GCS 13 - 14)'),
            (38,'007',3,'011','Nyeri Jantung VAS 1-6'),
            (39,'007',3,'012','Nyeri Selain Jantung, VAS 7 - 10'),
            (40,'008',3,'013','Urgent/ Mendesak'),
            (41,'001',4,'001','Bebas'),
            (42,'002',4,'002','Frekuensi nafas 21- 23x/menit'),
            (43,'003',4,'003','Tidak ada retraksi'),
            (44,'004',4,'004','Nadi 81-120x/menit'),
            (45,'004',4,'005','Sistolik 120-159 mmHg'),
            (46,'004',4,'006','Akral Hangat'),
            (47,'005',4,'007','Nadi perifer teraba'),
            (48,'005',4,'008','Merah Muda'),
            (49,'005',4,'009','Hangat'),
            (50,'006',4,'010','Sadar Penuh (GCS 15)'),
            (51,'007',4,'011','Nyeri Selain Jantung, VAS 1-6'),
            (52,'008',4,'012','Semi Urgent / Kurang Mendesak'),
            (53,'001',5,'001','Bebas'),
            (54,'002',5,'002','Frekwensi Nafas 12 - 20x/menit'),
            (55,'003',5,'003','Tidak ada retraksi'),
            (56,'004',5,'004','Nadi 60 - 80x/menit'),
            (57,'004',5,'005','Sistolik < 120 mmHg'),
            (58,'004',5,'006','Akral hangat'),
            (59,'005',5,'007','Nadi Perifer teraba'),
            (60,'005',5,'008','Merah Muda'),
            (61,'005',5,'009','Hangat'),
            (62,'006',5,'010','Sadar Penuh (GCS 15)'),
            (63,'007',5,'011','Tidak ada nyeri'),
            (64,'008',5,'012','Non Urgent/ Tidak Mendesak');");

          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `utd_stok_darah` (
            `no_kantong` varchar(20) NOT NULL DEFAULT '',
            `kode_komponen` varchar(5) DEFAULT NULL,
            `golongan_darah` enum('A','AB','B','O') DEFAULT NULL,
            `resus` enum('(-)','(+)') DEFAULT NULL,
            `tanggal_aftap` date DEFAULT NULL,
            `tanggal_kadaluarsa` date DEFAULT NULL,
            `asal_darah` enum('Hibah','Beli','Produksi Sendiri') DEFAULT NULL,
            `status` enum('Ada','Diambil','Dimusnahkan') DEFAULT NULL,
            PRIMARY KEY (`no_kantong`),
            KEY `kode_komponen` (`kode_komponen`),
            CONSTRAINT `utd_stok_darah_ibfk_1` FOREIGN KEY (`kode_komponen`) REFERENCES `utd_komponen_darah` (`kode`) ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $return = '4.1.8'; 
        break;
    case '4.1.8':
        // Migrasi khusus MySQL (ALTER ... CHANGE + DDL MySQL).
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '5.0.0';
            break;
        }
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'prefix_surat', 'RS')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'keterangan_etiket', '')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('pcare', 'consumerUserKeyAntrol', '')");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_penjualan_detail` CHANGE `id_barang` `id_barang` VARCHAR(11) NOT NULL");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_set_nomor_surat` (
          `nomor_surat` varchar(10) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $return = '5.0.0'; 
        break;
    case '5.0.0':
        $return = '5.1.0'; 
        break;
    case '5.1.0':
        $return = '5.2.0'; 
        break;
    case '5.2.0':
        // Seluruh DDL case ini khusus MySQL (KEY/ENGINE/enum).
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '5.3.0';
            break;
        }
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `catatan_adime_gizi` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `asesmen` varchar(1000) DEFAULT NULL,
          `diagnosis` varchar(1000) DEFAULT NULL,
          `intervensi` varchar(1000) DEFAULT NULL,
          `monitoring` varchar(1000) DEFAULT NULL,
          `evaluasi` varchar(1000) DEFAULT NULL,
          `instruksi` varchar(1000) DEFAULT NULL,
          `nip` varchar(20) DEFAULT NULL,
          PRIMARY KEY (`no_rawat`,`tanggal`),
          KEY `nip` (`nip`),
          CONSTRAINT `catatan_adime_gizi_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `catatan_adime_gizi_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_api_key`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `api_key` text NULL,
          `username` varchar(100) NOT NULL,
          `method` varchar(100) NOT NULL,
          `ip_range` varchar(100) NULL DEFAULT NULL,
          `exp_time` datetime NOT NULL,
          PRIMARY KEY (`id`) USING BTREE,
          INDEX `mlite_api_key_ibfk_1`(`username` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_apotek_online_log`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(17) NOT NULL,
          `noresep` varchar(50) NULL DEFAULT NULL,
          `tanggal_kirim` datetime NOT NULL,
          `status` enum('success','error') NOT NULL,
          `response_resep` text NULL,
          `response_obat` text NULL,
          `request` text NULL,
          `user` varchar(50) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE,
          INDEX `no_rawat`(`no_rawat` ASC) USING BTREE,
          INDEX `tanggal_kirim`(`tanggal_kirim` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_apotek_online_maping_obat`  (
          `kode_brng` varchar(40) NOT NULL,
          `kd_obat_bpjs` varchar(20) NOT NULL,
          `nama_obat_bpjs` varchar(200) NOT NULL,
          PRIMARY KEY (`kode_brng`) USING BTREE,
          INDEX `kd_obat_bpjs`(`kd_obat_bpjs` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_apotek_online_resep_response_log`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(17) NULL DEFAULT NULL,
          `no_sep_kunjungan` varchar(50) NULL DEFAULT NULL,
          `no_kartu` varchar(20) NULL DEFAULT NULL,
          `nama` varchar(100) NULL DEFAULT NULL,
          `faskes_asal` varchar(20) NULL DEFAULT NULL,
          `no_apotik` varchar(30) NULL DEFAULT NULL,
          `no_resep` varchar(20) NULL DEFAULT NULL,
          `tgl_resep` date NULL DEFAULT NULL,
          `kd_jns_obat` varchar(5) NULL DEFAULT NULL,
          `by_tag_rsp` varchar(10) NULL DEFAULT NULL,
          `by_ver_rsp` varchar(10) NULL DEFAULT NULL,
          `tgl_entry` date NULL DEFAULT NULL,
          `meta_code` varchar(10) NULL DEFAULT NULL,
          `meta_message` text NULL,
          `raw_response` text NULL,
          `tanggal_simpan` datetime NULL DEFAULT CURRENT_TIMESTAMP,
          `user` varchar(50) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE,
          INDEX `idx_no_rawat`(`no_rawat` ASC) USING BTREE,
          INDEX `idx_no_sep_kunjungan`(`no_sep_kunjungan` ASC) USING BTREE,
          INDEX `idx_no_resep`(`no_resep` ASC) USING BTREE,
          INDEX `idx_tanggal_simpan`(`tanggal_simpan` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_apotek_online_sep_data`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `no_sep` varchar(50) NOT NULL,
          `faskes_asal_resep` varchar(20) NULL DEFAULT NULL,
          `nm_faskes_asal_resep` varchar(100) NULL DEFAULT NULL,
          `no_kartu` varchar(20) NULL DEFAULT NULL,
          `nama_peserta` varchar(100) NULL DEFAULT NULL,
          `jns_kelamin` char(1) NULL DEFAULT NULL,
          `tgl_lahir` date NULL DEFAULT NULL,
          `pisat` varchar(10) NULL DEFAULT NULL,
          `kd_jenis_peserta` varchar(10) NULL DEFAULT NULL,
          `nm_jenis_peserta` varchar(50) NULL DEFAULT NULL,
          `kode_bu` varchar(20) NULL DEFAULT NULL,
          `nama_bu` varchar(50) NULL DEFAULT NULL,
          `tgl_sep` date NULL DEFAULT NULL,
          `tgl_plg_sep` date NULL DEFAULT NULL,
          `jns_pelayanan` varchar(10) NULL DEFAULT NULL,
          `nm_diag` varchar(200) NULL DEFAULT NULL,
          `poli` varchar(50) NULL DEFAULT NULL,
          `flag_prb` char(1) NULL DEFAULT NULL,
          `nama_prb` varchar(100) NULL DEFAULT NULL,
          `kode_dokter` varchar(20) NULL DEFAULT NULL,
          `nama_dokter` varchar(100) NULL DEFAULT NULL,
          `tanggal_simpan` datetime NOT NULL,
          `user_simpan` varchar(50) NULL DEFAULT NULL,
          `raw_response` text NULL,
          `no_rawat` varchar(17) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE,
          UNIQUE INDEX `no_sep`(`no_sep` ASC) USING BTREE,
          INDEX `no_kartu`(`no_kartu` ASC) USING BTREE,
          INDEX `nama_peserta`(`nama_peserta` ASC) USING BTREE,
          INDEX `tanggal_simpan`(`tanggal_simpan` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `kode_alergi_makanan` text NULL AFTER `status_kirim`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `nama_alergi_makanan` text NULL AFTER `kode_alergi_makanan`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `kode_alergi_udara` text NULL AFTER `nama_alergi_makanan`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `nama_alergi_udara` text NULL AFTER `kode_alergi_udara`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `kode_alergi_obat` text NULL AFTER `nama_alergi_udara`;");  

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `nama_alergi_obat` text NULL AFTER `kode_alergi_obat`;");  

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `kode_prognosa` text NULL AFTER `nama_alergi_obat`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `nama_prognosa` text NULL AFTER `kode_prognosa`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `terapi_obat` text NULL AFTER `nama_prognosa`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bridging_pcare` ADD COLUMN `terapi_non_obat` text NULL AFTER `terapi_obat`;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_crud_permissions`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `user` varchar(100) NOT NULL,
          `module` varchar(100) NOT NULL,
          `can_create` varchar(10) NOT NULL DEFAULT 'true',
          `can_read` varchar(10) NOT NULL DEFAULT 'true',
          `can_update` varchar(10) NOT NULL DEFAULT 'true',
          `can_delete` varchar(10) NOT NULL DEFAULT 'true',
          PRIMARY KEY (`id`) USING BTREE,
          UNIQUE INDEX `user`(`user` ASC, `module` ASC) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_eklaim_logs`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `nomor_sep` varchar(30) NOT NULL,
          `method` varchar(100) NULL DEFAULT NULL,
          `request_data` longtext NULL,
          `response_data` longtext NULL,
          `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP,
          `status` int NULL DEFAULT 1,
          `username` varchar(100) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_idr_codes`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `code` varchar(20) NOT NULL,
          `code2` varchar(20) NOT NULL,
          `description` text NULL,
          `system` varchar(50) NULL DEFAULT NULL,
          `validcode` tinyint(1) NULL DEFAULT NULL,
          `accpdx` char(1) NULL DEFAULT NULL,
          `asterisk` tinyint(1) NULL DEFAULT NULL,
          `im` tinyint(1) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_inacbg_codes`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `code` varchar(50) NOT NULL,
          `code2` varchar(50) NOT NULL,
          `description` text NULL,
          `system` varchar(100) NULL DEFAULT NULL,
          `validcode` tinyint(1) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_loinc_radiologi`  (
          `No` text NULL,
          `Kategori` text NULL,
          `NamaPemeriksaan` text NULL,
          `PermintaanHasil` text NULL,
          `Code` varchar(100) NOT NULL,
          `Display` text NULL,
          `Component` text NULL,
          `Property` text NULL,
          `Timing` text NULL,
          `System` text NULL,
          `Scale` text NULL,
          `Method` text NULL,
          `UnitOfMeasure` text NULL,
          `CodeSystem` text NULL,
          `BodySiteCode` text NULL,
          `BodySiteDisplay` text NULL,
          `BodySiteCodeSystem` text NULL,
          PRIMARY KEY (`Code`) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");;

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_query_logs`  (
          `id` int NOT NULL AUTO_INCREMENT,
          `sql_text` text NOT NULL,
          `bindings` text NULL,
          `created_at` datetime NULL DEFAULT CURRENT_TIMESTAMP,
          `error_message` text NULL,
          `username` varchar(100) NULL DEFAULT NULL,
          PRIMARY KEY (`id`) USING BTREE
        ) ENGINE = InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_rujukan_internal_poli` (
          `no_rawat` varchar(17) NOT NULL,
          `kd_dokter` varchar(20) NOT NULL,
          `kd_poli` varchar(5) DEFAULT NULL,
          `isi_rujukan` text,
          `jawab_rujukan` text,
          PRIMARY KEY (`no_rawat`,`kd_dokter`) USING BTREE,
          KEY `kd_dokter` (`kd_dokter`) USING BTREE,
          KEY `kd_poli` (`kd_poli`) USING BTREE,
          CONSTRAINT `mlite_rujukan_internal_poli_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `mlite_rujukan_internal_poli_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `mlite_rujukan_internal_poli_ibfk_3` FOREIGN KEY (`kd_poli`) REFERENCES `poliklinik` (`kd_poli`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_mapping_lab` (
          `id_template` int NOT NULL,
          `kd_jenis_prw` varchar(15) DEFAULT NULL,
          `code` varchar(15) DEFAULT NULL,
          `system` varchar(100) NOT NULL,
          `display` varchar(80) DEFAULT NULL,
          `sampel_code` varchar(15) NOT NULL,
          `sampel_system` varchar(100) NOT NULL,
          `sampel_display` varchar(80) NOT NULL,
          PRIMARY KEY (`id_template`),
          CONSTRAINT `mlite_satu_sehat_mapping_lab_ibfk_1` FOREIGN KEY (`id_template`) REFERENCES `template_laboratorium` (`id_template`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_mapping_obat` (
          `kode_brng` varchar(15) NOT NULL DEFAULT '',
          `kode_kfa` varchar(50) DEFAULT NULL,
          `nama_kfa` varchar(100) DEFAULT NULL,
          `kode_bahan` varchar(50) DEFAULT NULL,
          `nama_bahan` varchar(100) DEFAULT NULL,
          `numerator` varchar(10) DEFAULT NULL,
          `satuan_num` varchar(10) DEFAULT NULL,
          `denominator` varchar(10) DEFAULT NULL,
          `satuan_den` varchar(10) DEFAULT NULL,
          `nama_satuan_den` varchar(10) DEFAULT NULL,
          `kode_sediaan` varchar(50) DEFAULT NULL,
          `nama_sediaan` varchar(100) DEFAULT NULL,
          `kode_route` varchar(10) DEFAULT NULL,
          `nama_route` varchar(50) DEFAULT NULL,
          `type` enum('obat','vaksin') NOT NULL,
          `id_medication` varchar(50) DEFAULT NULL,
          PRIMARY KEY (`kode_brng`),
          CONSTRAINT `mlite_satu_sehat_mapping_obat_ibfk_1` FOREIGN KEY (`kode_brng`) REFERENCES `databarang` (`kode_brng`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_mapping_praktisi` ADD COLUMN `jenis_praktisi` varchar(20) NOT NULL AFTER `kd_dokter`;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_mapping_rad` (
          `kd_jenis_prw` varchar(15) NOT NULL,
          `code` varchar(15) DEFAULT NULL,
          `system` varchar(100) NOT NULL,
          `display` varchar(80) DEFAULT NULL,
          `sampel_code` varchar(15) NOT NULL,
          `sampel_system` varchar(100) NOT NULL,
          `sampel_display` varchar(80) NOT NULL,
          PRIMARY KEY (`kd_jenis_prw`),
          CONSTRAINT `mlite_satu_sehat_mapping_rad_ibfk_1` FOREIGN KEY (`kd_jenis_prw`) REFERENCES `jns_perawatan_radiologi` (`kd_jenis_prw`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_clinical_impression` varchar(50) NULL DEFAULT NULL AFTER `id_procedure`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_immunization` varchar(50) NULL DEFAULT NULL AFTER `id_composition`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_medication_request` varchar(50) NULL DEFAULT NULL AFTER `id_immunization`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_medication_dispense` varchar(50) NULL DEFAULT NULL AFTER `id_medication_request`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_medication_statement` varchar(50) NULL DEFAULT NULL AFTER `id_medication_dispense`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_rad_request` varchar(50) NULL DEFAULT NULL AFTER `id_medication_statement`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_rad_specimen` varchar(50) NULL DEFAULT NULL AFTER `id_rad_request`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_rad_observation` varchar(50) NULL DEFAULT NULL AFTER `id_rad_specimen`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_rad_diagnostic` varchar(50) NULL DEFAULT NULL AFTER `id_rad_observation`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pk_request` varchar(50) NULL DEFAULT NULL AFTER `id_rad_diagnostic`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pk_specimen` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pk_request`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pk_observation` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pk_specimen`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pk_diagnostic` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pk_observation`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pa_request` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pk_diagnostic`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pa_specimen` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pa_request`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pa_observation` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pa_specimen`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_pa_diagnostic` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pa_observation`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_mb_request` varchar(50) NULL DEFAULT NULL AFTER `id_lab_pa_diagnostic`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_mb_specimen` varchar(50) NULL DEFAULT NULL AFTER `id_lab_mb_request`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_mb_observation` varchar(50) NULL DEFAULT NULL AFTER `id_lab_mb_specimen`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_lab_mb_diagnostic` varchar(50) NULL DEFAULT NULL AFTER `id_lab_mb_observation`;");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_satu_sehat_response` ADD COLUMN `id_careplan` varchar(50) NULL DEFAULT NULL AFTER `id_lab_mb_diagnostic`;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_triase_igd` (
          `id_triase` bigint NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(17) NOT NULL,
          `no_rkm_medis` varchar(15) NOT NULL,
          `tgl_triase` datetime NOT NULL,
          `petugas_id` varchar(20) NOT NULL,
          `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
          `airway` enum('Bebas','Sumbatan Parsial','Sumbatan Total') NOT NULL,
          `breathing` enum('Spontan','Tak Spontan','Distres Nafas') NOT NULL,
          `circulation` enum('Baik','Syok','Perdarahan') NOT NULL,
          `tekanan_darah` varchar(10) DEFAULT NULL,
          `nadi` int DEFAULT NULL,
          `respirasi` int DEFAULT NULL,
          `suhu` decimal(4,1) DEFAULT NULL,
          `spo2` int DEFAULT NULL,
          `gcs_e` tinyint DEFAULT NULL,
          `gcs_v` tinyint DEFAULT NULL,
          `gcs_m` tinyint DEFAULT NULL,
          `kategori` enum('Merah','Kuning','Hijau','Hitam') NOT NULL,
          `skala_triase` enum('1','2','3','4','5') DEFAULT NULL,
          `keluhan_utama` text,
          `diagnosa_awal` text,
          `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id_triase`),
          KEY `no_rawat` (`no_rawat`),
          CONSTRAINT `fk_triase_reg_periksa` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mutasibarang` (
          `kode_brng` varchar(15) NOT NULL,
          `jml` double NOT NULL,
          `harga` double NOT NULL,
          `kd_bangsaldari` char(5) NOT NULL,
          `kd_bangsalke` char(5) NOT NULL,
          `tanggal` datetime NOT NULL,
          `keterangan` varchar(60) NOT NULL,
          `no_batch` varchar(20) NOT NULL,
          `no_faktur` varchar(20) NOT NULL,
          PRIMARY KEY (`kode_brng`,`kd_bangsaldari`,`kd_bangsalke`,`tanggal`,`no_batch`,`no_faktur`),
          KEY `kd_bangsaldari` (`kd_bangsaldari`),
          KEY `kd_bangsalke` (`kd_bangsalke`),
          KEY `jml` (`jml`),
          KEY `keterangan` (`keterangan`),
          KEY `kode_brng` (`kode_brng`),
          CONSTRAINT `mutasibarang_ibfk_1` FOREIGN KEY (`kode_brng`) REFERENCES `databarang` (`kode_brng`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `mutasibarang_ibfk_2` FOREIGN KEY (`kd_bangsaldari`) REFERENCES `bangsal` (`kd_bangsal`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `mutasibarang_ibfk_3` FOREIGN KEY (`kd_bangsalke`) REFERENCES `bangsal` (`kd_bangsal`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_awal_keperawatan_igd` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `keluhan_utama` text NOT NULL,
          `rpd` text NOT NULL,
          `rpo` text NOT NULL,
          `status_kehamilan` enum('Tidak Hamil','Hamil') NOT NULL,
          `gravida` varchar(20) DEFAULT NULL,
          `para` varchar(20) DEFAULT NULL,
          `abortus` varchar(20) DEFAULT NULL,
          `hpht` varchar(20) DEFAULT NULL,
          `tekanan` enum('TAK','Sakit Kepala','Muntah','Pusing','Bingung') NOT NULL,
          `pupil` enum('Normal','Miosis','Isokor','Anisokor') NOT NULL,
          `neurosensorik` enum('TAK','Spasme Otot','Perubahan Sensorik','Perubahan Motorik','Perubahan Bentuk Ekstremitas','Penurunan Tingkat Kesadaran','Fraktur/Dislokasi','Luksasio','Kerusakan Jaringan/Luka') NOT NULL,
          `integumen` enum('TAK','Luka Bakar','Luka Robek','Lecet','Luka Decubitus','Luka Gangren') NOT NULL,
          `turgor` enum('Baik','Menurun') NOT NULL,
          `edema` enum('Tidak Ada','Ekstremitas','Seluruh Tubuh','Asites','Palpebrae') NOT NULL,
          `mukosa` enum('Lembab','Kering') NOT NULL,
          `perdarahan` enum('Tidak Ada','Ada') NOT NULL,
          `jumlah_perdarahan` char(5) DEFAULT NULL,
          `warna_perdarahan` varchar(40) DEFAULT '',
          `intoksikasi` enum('Tidak Ada','Ada','Gigitan Binatang','Zat Kimia','Gas','Obat') NOT NULL,
          `bab` char(2) DEFAULT NULL,
          `xbab` varchar(10) DEFAULT NULL,
          `kbab` varchar(40) DEFAULT NULL,
          `wbab` varchar(40) DEFAULT NULL,
          `bak` char(2) DEFAULT NULL,
          `xbak` varchar(10) DEFAULT NULL,
          `wbak` varchar(40) DEFAULT '',
          `lbak` varchar(40) DEFAULT '',
          `psikologis` enum('Tidak Ada Masalah','Marah','Takut','Depresi','Cepat Lelah','Cemas','Gelisah','Lain-lain') NOT NULL,
          `jiwa` enum('Ya','Tidak') NOT NULL,
          `perilaku` enum('Perilaku Kekerasan','Gangguan Efek','Gangguan Memori','Halusinasi','Kecenderungan Percobaan Bunuh Diri','Lainnya','-') NOT NULL,
          `dilaporkan` varchar(50) DEFAULT NULL,
          `sebutkan` varchar(50) DEFAULT NULL,
          `hubungan` enum('Harmonis','Kurang Harmonis','Tidak Harmonis','Konflik Besar') NOT NULL,
          `tinggal_dengan` enum('Sendiri','Orang Tua','Suami / Istri','Lainnya') NOT NULL,
          `ket_tinggal` varchar(50) DEFAULT '',
          `budaya` enum('Tidak Ada','Ada') NOT NULL,
          `ket_budaya` varchar(50) NOT NULL,
          `pendidikan_pj` enum('-','TS','TK','SD','SMP','SMA','SLTA/SEDERAJAT','D1','D2','D3','D4','S1','S2','S3') NOT NULL,
          `ket_pendidikan_pj` varchar(50) DEFAULT NULL,
          `edukasi` enum('Pasien','Keluarga') NOT NULL,
          `ket_edukasi` varchar(50) NOT NULL,
          `kemampuan` enum('Mandiri','Bantuan Minimal','Bantuan Sebagian','Ketergantungan Total') NOT NULL,
          `aktifitas` enum('Tirah Baring','Duduk','Berjalan') NOT NULL,
          `alat_bantu` enum('Tidak','Ya') NOT NULL,
          `ket_bantu` varchar(50) DEFAULT '',
          `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
          `provokes` enum('Proses Penyakit','Benturan','Lain-lain') NOT NULL,
          `ket_provokes` varchar(40) NOT NULL,
          `quality` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain') NOT NULL,
          `ket_quality` varchar(50) NOT NULL,
          `lokasi` varchar(50) NOT NULL,
          `menyebar` enum('Tidak','Ya') NOT NULL,
          `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
          `durasi` varchar(25) NOT NULL,
          `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat') NOT NULL,
          `ket_nyeri` varchar(40) DEFAULT NULL,
          `pada_dokter` enum('Tidak','Ya') NOT NULL,
          `ket_dokter` varchar(15) DEFAULT NULL,
          `berjalan_a` enum('Ya','Tidak') NOT NULL,
          `berjalan_b` enum('Ya','Tidak') NOT NULL,
          `berjalan_c` enum('Ya','Tidak') NOT NULL,
          `hasil` enum('Tidak beresiko (tidak ditemukan a dan b)','Resiko rendah (ditemukan a/b)','Resiko tinggi (ditemukan a dan b)') NOT NULL,
          `lapor` enum('Ya','Tidak') NOT NULL,
          `ket_lapor` varchar(15) DEFAULT NULL,
          `rencana` text NOT NULL,
          `nip` varchar(20) NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `nip` (`nip`) USING BTREE,
          CONSTRAINT `penilaian_awal_keperawatan_igd_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_awal_keperawatan_igd_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_awal_keperawatan_ralan` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `td` varchar(8) NOT NULL DEFAULT '',
          `nadi` varchar(5) NOT NULL DEFAULT '',
          `rr` varchar(5) NOT NULL,
          `suhu` varchar(5) NOT NULL DEFAULT '',
          `gcs` varchar(5) NOT NULL,
          `bb` varchar(5) NOT NULL DEFAULT '',
          `tb` varchar(5) NOT NULL DEFAULT '',
          `bmi` varchar(10) NOT NULL,
          `keluhan_utama` varchar(150) NOT NULL DEFAULT '',
          `rpd` varchar(100) NOT NULL DEFAULT '',
          `rpk` varchar(100) NOT NULL,
          `rpo` varchar(100) NOT NULL,
          `alergi` varchar(25) NOT NULL DEFAULT '',
          `alat_bantu` enum('Tidak','Ya') NOT NULL,
          `ket_bantu` varchar(50) NOT NULL DEFAULT '',
          `prothesa` enum('Tidak','Ya') NOT NULL,
          `ket_pro` varchar(50) NOT NULL,
          `adl` enum('Mandiri','Dibantu') NOT NULL,
          `status_psiko` enum('Tenang','Takut','Cemas','Depresi','Lain-lain') NOT NULL,
          `ket_psiko` varchar(70) NOT NULL,
          `hub_keluarga` enum('Baik','Tidak Baik') NOT NULL,
          `tinggal_dengan` enum('Sendiri','Orang Tua','Suami / Istri','Lainnya') NOT NULL,
          `ket_tinggal` varchar(40) NOT NULL,
          `ekonomi` enum('Baik','Cukup','Kurang') NOT NULL,
          `budaya` enum('Tidak Ada','Ada') NOT NULL,
          `ket_budaya` varchar(50) NOT NULL,
          `edukasi` enum('Pasien','Keluarga') NOT NULL,
          `ket_edukasi` varchar(50) NOT NULL,
          `berjalan_a` enum('Ya','Tidak') NOT NULL,
          `berjalan_b` enum('Ya','Tidak') NOT NULL,
          `berjalan_c` enum('Ya','Tidak') NOT NULL,
          `hasil` enum('Tidak beresiko (tidak ditemukan a dan b)','Resiko rendah (ditemukan a/b)','Resiko tinggi (ditemukan a dan b)') NOT NULL,
          `lapor` enum('Ya','Tidak') NOT NULL,
          `ket_lapor` varchar(15) NOT NULL,
          `sg1` enum('Tidak','Tidak Yakin','Ya, 1-5 Kg','Ya, 6-10 Kg','Ya, 11-15 Kg','Ya, >15 Kg') NOT NULL,
          `nilai1` enum('0','1','2','3','4') NOT NULL,
          `sg2` enum('Ya','Tidak') NOT NULL,
          `nilai2` enum('0','1') NOT NULL,
          `total_hasil` tinyint NOT NULL,
          `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
          `provokes` enum('Proses Penyakit','Benturan','Lain-lain') NOT NULL,
          `ket_provokes` varchar(40) NOT NULL,
          `quality` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain') NOT NULL,
          `ket_quality` varchar(50) NOT NULL,
          `lokasi` varchar(50) NOT NULL,
          `menyebar` enum('Tidak','Ya') NOT NULL,
          `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
          `durasi` varchar(25) NOT NULL,
          `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat') NOT NULL,
          `ket_nyeri` varchar(40) NOT NULL,
          `pada_dokter` enum('Tidak','Ya') NOT NULL,
          `ket_dokter` varchar(15) NOT NULL,
          `rencana` varchar(200) NOT NULL,
          `nip` varchar(20) NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `nip` (`nip`),
          CONSTRAINT `penilaian_awal_keperawatan_ralan_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_awal_keperawatan_ralan_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_awal_keperawatan_ranap` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `informasi` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `ket_informasi` varchar(30) NOT NULL,
          `tiba_diruang_rawat` enum('Jalan Tanpa Bantuan','Kursi Roda','Brankar') NOT NULL,
          `kasus_trauma` enum('Trauma','Non Trauma') DEFAULT NULL,
          `cara_masuk` enum('Poli','IGD','Lain-lain') NOT NULL,
          `rps` varchar(300) NOT NULL,
          `rpd` varchar(100) NOT NULL,
          `rpk` varchar(100) NOT NULL,
          `rpo` varchar(100) NOT NULL,
          `riwayat_pembedahan` varchar(40) NOT NULL,
          `riwayat_dirawat_dirs` varchar(40) NOT NULL,
          `alat_bantu_dipakai` enum('Kacamata','Prothesa','Alat Bantu Dengar','Lain-lain') NOT NULL,
          `riwayat_kehamilan` enum('Tidak','Ya') NOT NULL,
          `riwayat_kehamilan_perkiraan` varchar(30) NOT NULL,
          `riwayat_tranfusi` varchar(40) NOT NULL,
          `riwayat_alergi` varchar(40) NOT NULL,
          `riwayat_merokok` enum('Tidak','Ya') NOT NULL,
          `riwayat_merokok_jumlah` varchar(5) NOT NULL,
          `riwayat_alkohol` enum('Tidak','Ya') NOT NULL,
          `riwayat_alkohol_jumlah` varchar(5) NOT NULL,
          `riwayat_narkoba` enum('Tidak','Ya') NOT NULL,
          `riwayat_olahraga` enum('Tidak','Ya') NOT NULL,
          `pemeriksaan_mental` varchar(40) NOT NULL,
          `pemeriksaan_keadaan_umum` enum('Baik','Sedang','Buruk') NOT NULL,
          `pemeriksaan_gcs` varchar(10) NOT NULL,
          `pemeriksaan_td` varchar(8) NOT NULL,
          `pemeriksaan_nadi` varchar(5) NOT NULL,
          `pemeriksaan_rr` varchar(5) NOT NULL,
          `pemeriksaan_suhu` varchar(5) NOT NULL,
          `pemeriksaan_spo2` varchar(5) NOT NULL,
          `pemeriksaan_bb` varchar(5) NOT NULL,
          `pemeriksaan_tb` varchar(5) NOT NULL,
          `pemeriksaan_susunan_kepala` enum('TAK','Hydrocephalus','Hematoma','Lain-lain') NOT NULL,
          `pemeriksaan_susunan_kepala_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_susunan_wajah` enum('TAK','Asimetris','Kelainan Kongenital') NOT NULL,
          `pemeriksaan_susunan_wajah_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_susunan_leher` enum('TAK','Kaku Kuduk','Pembesaran Thyroid','Pembesaran KGB') NOT NULL,
          `pemeriksaan_susunan_kejang` enum('TAK','Kuat','Ada') NOT NULL,
          `pemeriksaan_susunan_kejang_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_susunan_sensorik` enum('TAK','Sakit Nyeri','Rasa kebas') NOT NULL,
          `pemeriksaan_kardiovaskuler_denyut_nadi` enum('Teratur','Tidak Teratur') NOT NULL,
          `pemeriksaan_kardiovaskuler_sirkulasi` enum('Akral Hangat','Akral Dingin','Edema') NOT NULL,
          `pemeriksaan_kardiovaskuler_sirkulasi_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_kardiovaskuler_pulsasi` enum('Kuat','Lemah','Lain-lain') NOT NULL,
          `pemeriksaan_respirasi_pola_nafas` enum('Normal','Bradipnea','Tachipnea') NOT NULL,
          `pemeriksaan_respirasi_retraksi` enum('Tidak Ada','Ringan','Berat') NOT NULL,
          `pemeriksaan_respirasi_suara_nafas` enum('Vesikuler','Wheezing','Rhonki') NOT NULL,
          `pemeriksaan_respirasi_volume_pernafasan` enum('Normal','Hiperventilasi','Hipoventilasi') NOT NULL,
          `pemeriksaan_respirasi_jenis_pernafasan` enum('Pernafasan Dada','Alat Bantu Pernafasaan') NOT NULL,
          `pemeriksaan_respirasi_jenis_pernafasan_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_respirasi_irama_nafas` enum('Teratur','Tidak Teratur') NOT NULL,
          `pemeriksaan_respirasi_batuk` enum('Tidak','Ya : Produktif','Ya : Non Produktif') NOT NULL,
          `pemeriksaan_gastrointestinal_mulut` enum('TAK','Stomatitis','Mukosa Kering','Bibir Pucat','Lain-lain') NOT NULL,
          `pemeriksaan_gastrointestinal_mulut_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_gastrointestinal_gigi` enum('TAK','Karies','Goyang','Lain-lain') NOT NULL,
          `pemeriksaan_gastrointestinal_gigi_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_gastrointestinal_lidah` enum('TAK','Kotor','Gerak Asimetris','Lain-lain') NOT NULL,
          `pemeriksaan_gastrointestinal_lidah_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_gastrointestinal_tenggorokan` enum('TAK','Gangguan Menelan','Sakit Menelan','Lain-lain') NOT NULL,
          `pemeriksaan_gastrointestinal_tenggorokan_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_gastrointestinal_abdomen` enum('Supel','Asictes',' Tegang','Nyeri Tekan/Lepas','Lain-lain') NOT NULL,
          `pemeriksaan_gastrointestinal_abdomen_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_gastrointestinal_peistatik_usus` enum('TAK','Tidak Ada Bising Usus','Hiperistaltik') NOT NULL,
          `pemeriksaan_gastrointestinal_anus` enum('TAK','Atresia Ani') NOT NULL,
          `pemeriksaan_neurologi_pengelihatan` enum('TAK','Ada Kelainan') NOT NULL,
          `pemeriksaan_neurologi_pengelihatan_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_neurologi_alat_bantu_penglihatan` enum('Tidak','Kacamata','Lensa Kontak') NOT NULL,
          `pemeriksaan_neurologi_pendengaran` enum('TAK','Berdengung','Nyeri','Tuli','Keluar Cairan','Lain-lain') NOT NULL,
          `pemeriksaan_neurologi_bicara` enum('Jelas','Tidak Jelas') NOT NULL,
          `pemeriksaan_neurologi_bicara_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_neurologi_sensorik` enum('TAK','Sakit Nyeri','Rasa Kebas','Lain-lain') NOT NULL,
          `pemeriksaan_neurologi_motorik` enum('TAK','Hemiparese','Tetraparese','Tremor','Lain-lain') NOT NULL,
          `pemeriksaan_neurologi_kekuatan_otot` enum('Kuat','Lemah') NOT NULL,
          `pemeriksaan_integument_warnakulit` enum('Pucat','Sianosis','Normal','Lain-lain') NOT NULL,
          `pemeriksaan_integument_turgor` enum('Baik','Sedang','Buruk') NOT NULL,
          `pemeriksaan_integument_kulit` enum('Normal','Rash/Kemerahan','Luka','Memar','Ptekie','Bula') NOT NULL,
          `pemeriksaan_integument_dekubitas` enum('Tidak Ada','Usia > 65 tahun','Obesitas','Imobilisasi','Paraplegi/Vegetative State','Dirawat Di HCU','Penyakit Kronis (DM, CHF, CKD)','Inkontinentia Uri/Alvi') NOT NULL,
          `pemeriksaan_muskuloskletal_pergerakan_sendi` enum('Bebas','Terbatas') NOT NULL,
          `pemeriksaan_muskuloskletal_kekauatan_otot` enum('Baik','Lemah','Tremor') NOT NULL,
          `pemeriksaan_muskuloskletal_nyeri_sendi` enum('Tidak Ada','Ada') NOT NULL,
          `pemeriksaan_muskuloskletal_nyeri_sendi_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_muskuloskletal_oedema` enum('Tidak Ada','Ada') NOT NULL,
          `pemeriksaan_muskuloskletal_oedema_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_muskuloskletal_fraktur` enum('Tidak Ada','Ada') NOT NULL,
          `pemeriksaan_muskuloskletal_fraktur_keterangan` varchar(50) NOT NULL,
          `pemeriksaan_eliminasi_bab_frekuensi_jumlah` varchar(5) NOT NULL,
          `pemeriksaan_eliminasi_bab_frekuensi_durasi` varchar(10) NOT NULL,
          `pemeriksaan_eliminasi_bab_konsistensi` varchar(30) NOT NULL,
          `pemeriksaan_eliminasi_bab_warna` varchar(30) NOT NULL,
          `pemeriksaan_eliminasi_bak_frekuensi_jumlah` varchar(5) NOT NULL,
          `pemeriksaan_eliminasi_bak_frekuensi_durasi` varchar(10) NOT NULL,
          `pemeriksaan_eliminasi_bak_warna` varchar(30) NOT NULL,
          `pemeriksaan_eliminasi_bak_lainlain` varchar(30) NOT NULL,
          `pola_aktifitas_makanminum` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
          `pola_aktifitas_mandi` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
          `pola_aktifitas_eliminasi` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
          `pola_aktifitas_berpakaian` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
          `pola_aktifitas_berpindah` enum('Mandiri','Bantuan Orang Lain') NOT NULL,
          `pola_nutrisi_frekuesi_makan` varchar(3) NOT NULL,
          `pola_nutrisi_jenis_makanan` varchar(20) NOT NULL,
          `pola_nutrisi_porsi_makan` varchar(3) NOT NULL,
          `pola_tidur_lama_tidur` varchar(3) NOT NULL,
          `pola_tidur_gangguan` enum('Tidak Ada Gangguan','Insomnia') NOT NULL,
          `pengkajian_fungsi_kemampuan_sehari` enum('Mandiri','Bantuan Minimal','Bantuan Sebagian','Ketergantungan Total') NOT NULL,
          `pengkajian_fungsi_aktifitas` enum('Tirah Baring','Duduk','Berjalan') NOT NULL,
          `pengkajian_fungsi_berjalan` enum('TAK','Penurunan Kekuatan/ROM','Paralisis','Sering Jatuh','Deformitas','Hilang Keseimbangan','Riwayat Patah Tulang','Lain-lain') NOT NULL,
          `pengkajian_fungsi_berjalan_keterangan` varchar(40) NOT NULL,
          `pengkajian_fungsi_ambulasi` enum('Walker','Tongkat','Kursi Roda','Tidak Menggunakan') NOT NULL,
          `pengkajian_fungsi_ekstrimitas_atas` enum('TAK','Lemah','Oedema','Tidak Simetris','Lain-lain') NOT NULL,
          `pengkajian_fungsi_ekstrimitas_atas_keterangan` varchar(40) NOT NULL,
          `pengkajian_fungsi_ekstrimitas_bawah` enum('TAK','Varises','Oedema','Tidak Simetris','Lain-lain') NOT NULL,
          `pengkajian_fungsi_ekstrimitas_bawah_keterangan` varchar(40) NOT NULL,
          `pengkajian_fungsi_menggenggam` enum('Tidak Ada Kesulitan','Terakhir','Lain-lain') NOT NULL,
          `pengkajian_fungsi_menggenggam_keterangan` varchar(40) NOT NULL,
          `pengkajian_fungsi_koordinasi` enum('Tidak Ada Kesulitan','Ada Masalah') NOT NULL,
          `pengkajian_fungsi_koordinasi_keterangan` varchar(40) NOT NULL,
          `pengkajian_fungsi_kesimpulan` enum('Ya (Co DPJP)','Tidak (Tidak Perlu Co DPJP)') NOT NULL,
          `riwayat_psiko_kondisi_psiko` enum('Tidak Ada Masalah','Marah','Takut','Depresi','Cepat Lelah','Cemas','Gelisah','Sulit Tidur','Lain-lain') NOT NULL,
          `riwayat_psiko_gangguan_jiwa` enum('Ya','Tidak') NOT NULL,
          `riwayat_psiko_perilaku` enum('Tidak Ada Masalah','Perilaku Kekerasan','Gangguan Efek','Gangguan Memori','Halusinasi','Kecenderungan Percobaan Bunuh Diri','Lain-lain') NOT NULL,
          `riwayat_psiko_perilaku_keterangan` varchar(40) NOT NULL,
          `riwayat_psiko_hubungan_keluarga` enum('Harmonis','Kurang Harmonis','Tidak Harmonis','Konflik Besar') NOT NULL,
          `riwayat_psiko_tinggal` enum('Sendiri','Orang Tua','Suami/Istri','Keluarga','Lain-lain') NOT NULL,
          `riwayat_psiko_tinggal_keterangan` varchar(40) NOT NULL,
          `riwayat_psiko_nilai_kepercayaan` enum('Tidak Ada','Ada') NOT NULL,
          `riwayat_psiko_nilai_kepercayaan_keterangan` varchar(40) NOT NULL,
          `riwayat_psiko_pendidikan_pj` enum('-','TS','TK','SD','SMP','SMA','SLTA/SEDERAJAT','D1','D2','D3','D4','S1','S2','S3') NOT NULL,
          `riwayat_psiko_edukasi_diberikan` enum('Pasien','Keluarga') NOT NULL,
          `riwayat_psiko_edukasi_diberikan_keterangan` varchar(40) NOT NULL,
          `penilaian_nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
          `penilaian_nyeri_penyebab` enum('Proses Penyakit','Benturan','Lain-lain') NOT NULL,
          `penilaian_nyeri_ket_penyebab` varchar(50) NOT NULL,
          `penilaian_nyeri_kualitas` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain') NOT NULL,
          `penilaian_nyeri_ket_kualitas` varchar(50) NOT NULL,
          `penilaian_nyeri_lokasi` varchar(50) NOT NULL,
          `penilaian_nyeri_menyebar` enum('Tidak','Ya') NOT NULL,
          `penilaian_nyeri_skala` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
          `penilaian_nyeri_waktu` varchar(5) NOT NULL,
          `penilaian_nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat') NOT NULL,
          `penilaian_nyeri_ket_hilang` varchar(50) NOT NULL,
          `penilaian_nyeri_diberitahukan_dokter` enum('Tidak','Ya') NOT NULL,
          `penilaian_nyeri_jam_diberitahukan_dokter` varchar(10) NOT NULL,
          `penilaian_jatuhmorse_skala1` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai1` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_skala2` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai2` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_skala3` enum('Tidak Ada/Kursi Roda/Perawat/Tirah Baring','Tongkat/Alat Penopang','Berpegangan Pada Perabot') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai3` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_skala4` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai4` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_skala5` enum('Normal/Tirah Baring/Imobilisasi','Lemah','Terganggu') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai5` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_skala6` enum('Sadar Akan Kemampuan Diri Sendiri','Sering Lupa Akan Keterbatasan Yang Dimiliki') DEFAULT NULL,
          `penilaian_jatuhmorse_nilai6` tinyint DEFAULT NULL,
          `penilaian_jatuhmorse_totalnilai` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala1` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai1` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala2` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai2` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala3` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai3` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala4` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai4` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala5` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai5` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala6` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai6` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala7` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai7` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala8` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai8` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala9` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai9` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala10` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai10` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_skala11` enum('Tidak','Ya') DEFAULT NULL,
          `penilaian_jatuhsydney_nilai11` tinyint DEFAULT NULL,
          `penilaian_jatuhsydney_totalnilai` tinyint DEFAULT NULL,
          `skrining_gizi1` enum('Tidak ada penurunan berat badan','Tidak yakin/ tidak tahu/ terasa baju lebih longgar','Ya 1-5 kg','Ya 6-10 kg','Ya 11-15 kg','Ya > 15 kg') DEFAULT NULL,
          `nilai_gizi1` int DEFAULT NULL,
          `skrining_gizi2` enum('Tidak','Ya') DEFAULT NULL,
          `nilai_gizi2` int DEFAULT NULL,
          `nilai_total_gizi` double DEFAULT NULL,
          `skrining_gizi_diagnosa_khusus` enum('Tidak','Ya') DEFAULT NULL,
          `skrining_gizi_ket_diagnosa_khusus` varchar(50) DEFAULT NULL,
          `skrining_gizi_diketahui_dietisen` enum('Tidak','Ya') DEFAULT NULL,
          `skrining_gizi_jam_diketahui_dietisen` varchar(10) DEFAULT NULL,
          `rencana` varchar(200) DEFAULT NULL,
          `nip1` varchar(20) NOT NULL,
          `nip2` varchar(20) NOT NULL,
          `kd_dokter` varchar(20) NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `nip1` (`nip1`),
          KEY `nip2` (`nip2`),
          KEY `kd_dokter` (`kd_dokter`),
          CONSTRAINT `penilaian_awal_keperawatan_ranap_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_awal_keperawatan_ranap_ibfk_2` FOREIGN KEY (`nip1`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_awal_keperawatan_ranap_ibfk_3` FOREIGN KEY (`nip2`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_awal_keperawatan_ranap_ibfk_4` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_medis_igd` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `kd_dokter` varchar(20) NOT NULL,
          `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `hubungan` varchar(100) NOT NULL,
          `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
          `rps` varchar(2000) NOT NULL,
          `rpd` varchar(1000) NOT NULL DEFAULT '',
          `rpk` varchar(1000) NOT NULL,
          `rpo` varchar(1000) NOT NULL,
          `alergi` varchar(100) NOT NULL DEFAULT '',
          `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
          `gcs` varchar(10) NOT NULL,
          `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
          `td` varchar(8) NOT NULL DEFAULT '',
          `nadi` varchar(5) NOT NULL DEFAULT '',
          `rr` varchar(5) NOT NULL,
          `suhu` varchar(5) NOT NULL DEFAULT '',
          `spo` varchar(5) NOT NULL,
          `bb` varchar(5) NOT NULL DEFAULT '',
          `tb` varchar(5) NOT NULL DEFAULT '',
          `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `mata` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `leher` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ket_fisik` text NOT NULL,
          `ket_lokalis` text NOT NULL,
          `ekg` text NOT NULL,
          `rad` text NOT NULL,
          `lab` text NOT NULL,
          `diagnosis` varchar(500) NOT NULL,
          `tata` text NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `kd_dokter` (`kd_dokter`),
          CONSTRAINT `penilaian_medis_igd_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_medis_igd_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_medis_ralan` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `kd_dokter` varchar(20) NOT NULL,
          `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `hubungan` varchar(30) NOT NULL,
          `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
          `rps` varchar(2000) NOT NULL,
          `rpd` varchar(1000) NOT NULL DEFAULT '',
          `rpk` varchar(1000) NOT NULL,
          `rpo` varchar(1000) NOT NULL,
          `alergi` varchar(50) NOT NULL DEFAULT '',
          `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
          `gcs` varchar(10) NOT NULL,
          `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
          `td` varchar(8) NOT NULL DEFAULT '',
          `nadi` varchar(5) NOT NULL DEFAULT '',
          `rr` varchar(5) NOT NULL,
          `suhu` varchar(5) NOT NULL DEFAULT '',
          `spo` varchar(5) NOT NULL,
          `bb` varchar(5) NOT NULL DEFAULT '',
          `tb` varchar(5) NOT NULL DEFAULT '',
          `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `tht` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `kulit` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ket_fisik` text NOT NULL,
          `ket_lokalis` text NOT NULL,
          `penunjang` text NOT NULL,
          `diagnosis` varchar(500) NOT NULL,
          `tata` text NOT NULL,
          `konsulrujuk` varchar(1000) NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `kd_dokter` (`kd_dokter`),
          CONSTRAINT `penilaian_medis_ralan_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_medis_ralan_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_medis_ranap` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `kd_dokter` varchar(20) NOT NULL,
          `anamnesis` enum('Autoanamnesis','Alloanamnesis') NOT NULL,
          `hubungan` varchar(100) NOT NULL,
          `keluhan_utama` varchar(2000) NOT NULL DEFAULT '',
          `rps` varchar(2000) NOT NULL,
          `rpd` varchar(1000) NOT NULL DEFAULT '',
          `rpk` varchar(1000) NOT NULL,
          `rpo` varchar(1000) NOT NULL,
          `alergi` varchar(100) NOT NULL DEFAULT '',
          `keadaan` enum('Sehat','Sakit Ringan','Sakit Sedang','Sakit Berat') NOT NULL,
          `gcs` varchar(10) NOT NULL,
          `kesadaran` enum('Compos Mentis','Apatis','Somnolen','Sopor','Koma') NOT NULL,
          `td` varchar(8) NOT NULL DEFAULT '',
          `nadi` varchar(5) NOT NULL DEFAULT '',
          `rr` varchar(5) NOT NULL,
          `suhu` varchar(5) NOT NULL DEFAULT '',
          `spo` varchar(5) NOT NULL,
          `bb` varchar(5) NOT NULL DEFAULT '',
          `tb` varchar(5) NOT NULL DEFAULT '',
          `kepala` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `mata` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `gigi` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `tht` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `thoraks` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `jantung` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `paru` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `abdomen` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `genital` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ekstremitas` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `kulit` enum('Normal','Abnormal','Tidak Diperiksa') NOT NULL,
          `ket_fisik` text NOT NULL,
          `ket_lokalis` text NOT NULL,
          `lab` text NOT NULL,
          `rad` text NOT NULL,
          `penunjang` text NOT NULL,
          `diagnosis` varchar(500) NOT NULL,
          `tata` text NOT NULL,
          `edukasi` varchar(1000) NOT NULL,
          PRIMARY KEY (`no_rawat`),
          KEY `kd_dokter` (`kd_dokter`),
          CONSTRAINT `penilaian_medis_ranap_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_medis_ranap_ibfk_2` FOREIGN KEY (`kd_dokter`) REFERENCES `dokter` (`kd_dokter`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `penilaian_ulang_nyeri` (
          `no_rawat` varchar(17) NOT NULL,
          `tanggal` datetime NOT NULL,
          `nyeri` enum('Tidak Ada Nyeri','Nyeri Akut','Nyeri Kronis') NOT NULL,
          `provokes` enum('Proses Penyakit','Benturan','Lain-lain','-') NOT NULL,
          `ket_provokes` varchar(40) NOT NULL,
          `quality` enum('Seperti Tertusuk','Berdenyut','Teriris','Tertindih','Tertiban','Lain-lain','-') NOT NULL,
          `ket_quality` varchar(50) NOT NULL,
          `lokasi` varchar(50) NOT NULL,
          `menyebar` enum('Tidak','Ya') NOT NULL,
          `skala_nyeri` enum('0','1','2','3','4','5','6','7','8','9','10') NOT NULL,
          `durasi` varchar(25) NOT NULL,
          `nyeri_hilang` enum('Istirahat','Medengar Musik','Minum Obat','-') NOT NULL,
          `ket_nyeri` varchar(40) NOT NULL,
          `nip` varchar(20) NOT NULL,
          PRIMARY KEY (`no_rawat`,`tanggal`),
          KEY `nip` (`nip`),
          CONSTRAINT `penilaian_ulang_nyeri_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `penilaian_ulang_nyeri_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
    
        $return = '5.3.0'; 
        break; 

    case '5.3.0':
        // DDL case ini khusus MySQL; instalasi SQLite baru ada sejak 6.2.0.
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $return = '6.0.0';
            break;
        }
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_kasir_shift` (
          `id_shift` INT AUTO_INCREMENT PRIMARY KEY,
          `user_id` VARCHAR(64) NOT NULL,
          `waktu_buka` DATETIME NOT NULL,
          `waktu_tutup` DATETIME NULL,
          `kas_awal` DECIMAL(14,2) DEFAULT 0,
          `kas_akhir` DECIMAL(14,2) DEFAULT 0,
          `total_transaksi` DECIMAL(14,2) DEFAULT 0,
          `selisih` DECIMAL(14,2) DEFAULT 0,
          `keterangan` VARCHAR(255) DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `detail_obat_racikan` (
          `tgl_perawatan` date NOT NULL,
          `jam` time NOT NULL,
          `no_rawat` varchar(17) NOT NULL,
          `no_racik` varchar(2) NOT NULL,
          `kode_brng` varchar(15) NOT NULL,
          PRIMARY KEY (`tgl_perawatan`,`jam`,`no_rawat`,`no_racik`,`kode_brng`),
          KEY `no_rawat` (`no_rawat`),
          KEY `kode_brng` (`kode_brng`),
          CONSTRAINT `detail_obat_racikan_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON UPDATE CASCADE,
          CONSTRAINT `detail_obat_racikan_ibfk_2` FOREIGN KEY (`kode_brng`) REFERENCES `databarang` (`kode_brng`) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
              

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_crud_permissions` (
          `id` int NOT NULL AUTO_INCREMENT,
          `user` varchar(100) NOT NULL,
          `module` varchar(100) NOT NULL,
          `can_create` varchar(10) NOT NULL DEFAULT 'true',
          `can_read` varchar(10) NOT NULL DEFAULT 'true',
          `can_update` varchar(10) NOT NULL DEFAULT 'true',
          `can_delete` varchar(10) NOT NULL DEFAULT 'true',
          PRIMARY KEY (`id`) USING BTREE,
          UNIQUE KEY `user` (`user`,`module`) USING BTREE
        ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");


        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'set_nomor_surat', '000')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'password_expire', 'tidak')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'embalase', '0')");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'tuslah', '0')");

        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_users` ADD COLUMN `password_changed_at` DATETIME NULL AFTER `password`");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_users` ADD COLUMN `otp_code` VARCHAR(10) NULL AFTER `password_changed_at`");
        $this->core->db()->pdo()->exec("ALTER TABLE `mlite_users` ADD COLUMN `otp_expires` DATETIME NULL AFTER `otp_code`");
        $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'log_query', 'tidak')");

        $return = '6.0.0'; 
        break;

    case '6.0.0':
        $return = '6.2.0';
        break;

    case '6.2.0':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            // Kapabilitas SQLite sejak 6.2.0
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_study` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `no_rawat` TEXT DEFAULT NULL,
              `study_instance_uid` TEXT NOT NULL,
              `study_date` TEXT DEFAULT NULL,
              `modality` TEXT DEFAULT NULL,
              `description` TEXT DEFAULT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_study_uid ON `mlite_mini_pacs_study` (`study_instance_uid`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_study_rawat ON `mlite_mini_pacs_study` (`no_rawat`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_series` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `study_id` INTEGER NOT NULL,
              `series_instance_uid` TEXT NOT NULL,
              `series_description` TEXT DEFAULT NULL,
              FOREIGN KEY (`study_id`) REFERENCES `mlite_mini_pacs_study` (`id`) ON DELETE CASCADE
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_series_uid ON `mlite_mini_pacs_series` (`series_instance_uid`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_series_study ON `mlite_mini_pacs_series` (`study_id`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_instance` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `series_id` INTEGER NOT NULL,
              `sop_instance_uid` TEXT NOT NULL,
              `file_path` TEXT NOT NULL,
              FOREIGN KEY (`series_id`) REFERENCES `mlite_mini_pacs_series` (`id`) ON DELETE CASCADE
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_inst_uid ON `mlite_mini_pacs_instance` (`sop_instance_uid`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_inst_series ON `mlite_mini_pacs_instance` (`series_id`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_instance_metadata` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `instance_id` INTEGER NOT NULL,
              `tag` TEXT NOT NULL,
              `name` TEXT DEFAULT NULL,
              `value` TEXT,
              FOREIGN KEY (`instance_id`) REFERENCES `mlite_mini_pacs_instance` (`id`) ON DELETE CASCADE
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_meta_tag ON `mlite_mini_pacs_instance_metadata` (`tag`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_pacs_meta_inst ON `mlite_mini_pacs_instance_metadata` (`instance_id`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_worklist_status` (
              `noorder` TEXT PRIMARY KEY,
              `pulled_at` DATETIME DEFAULT NULL,
              `notified` INTEGER DEFAULT 0
            );");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_pengajuan_obat` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `no_pengajuan` TEXT NOT NULL,
              `tanggal_pengajuan` TEXT NOT NULL,
              `kode_brng` TEXT NOT NULL,
              `jumlah` INTEGER NOT NULL DEFAULT 0,
              `status` TEXT NOT NULL DEFAULT 'Menunggu',
              `catatan` TEXT,
              `dibuat_oleh` TEXT DEFAULT '-',
              `disetujui_oleh` TEXT DEFAULT NULL,
              `disetujui_at` TEXT DEFAULT NULL,
              `created_at` TEXT NOT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_farmasi_pengajuan_no ON `mlite_farmasi_pengajuan_obat` (`no_pengajuan`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_pemesanan_obat` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `no_pemesanan` TEXT NOT NULL,
              `no_pengajuan` TEXT NOT NULL,
              `pengajuan_id` INTEGER NOT NULL,
              `kode_brng` TEXT NOT NULL,
              `tanggal_pemesanan` TEXT NOT NULL,
              `supplier_kode` TEXT,
              `supplier` TEXT NOT NULL,
              `jumlah_pengajuan` INTEGER NOT NULL DEFAULT 0,
              `jumlah_pesan` INTEGER NOT NULL DEFAULT 0,
              `status_pemesanan` TEXT NOT NULL DEFAULT 'Draft',
              `catatan` TEXT,
              `dibuat_oleh` TEXT DEFAULT '-',
              `created_at` TEXT NOT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_farmasi_pemesanan_no ON `mlite_farmasi_pemesanan_obat` (`no_pemesanan`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_farmasi_pemesanan_pengajuan ON `mlite_farmasi_pemesanan_obat` (`no_pengajuan`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_farmasi_pemesanan_pengajuan_id ON `mlite_farmasi_pemesanan_obat` (`pengajuan_id`);");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_penerimaan_obat` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `pemesanan_id` INTEGER NOT NULL,
              `tanggal_penerimaan` TEXT NOT NULL,
              `jumlah_terima` INTEGER NOT NULL DEFAULT 0,
              `jenis_pembayaran` TEXT NOT NULL DEFAULT 'Cash',
              `tanggal_jatuh_tempo` TEXT DEFAULT NULL,
              `nomor_faktur` TEXT DEFAULT NULL,
              `catatan` TEXT,
              `dibuat_oleh` TEXT DEFAULT '-',
              `created_at` TEXT NOT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_farmasi_penerimaan_pemesanan ON `mlite_farmasi_penerimaan_obat` (`pemesanan_id`);");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_prosedur` (
              `kd_jenis_prw` TEXT NOT NULL,
              `snomed_code` TEXT NOT NULL,
              `snomed_display` TEXT DEFAULT NULL,
              `master_device_id` INTEGER DEFAULT NULL,
              `focal_device_code` TEXT DEFAULT NULL,
              `focal_device_display` TEXT DEFAULT NULL,
              `focal_device_action` TEXT DEFAULT NULL,
              PRIMARY KEY (`kd_jenis_prw`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_prosedur_ranap` (
              `kd_jenis_prw` TEXT NOT NULL,
              `snomed_code` TEXT NOT NULL,
              `snomed_display` TEXT DEFAULT NULL,
              `master_device_id` INTEGER DEFAULT NULL,
              `focal_device_code` TEXT DEFAULT NULL,
              `focal_device_display` TEXT DEFAULT NULL,
              `focal_device_action` TEXT DEFAULT NULL,
              PRIMARY KEY (`kd_jenis_prw`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_lab` (
              `id_template` TEXT NOT NULL,
              `loinc_code` TEXT NOT NULL,
              `loinc_display` TEXT DEFAULT NULL,
              `master_device_id` INTEGER DEFAULT NULL,
              `focal_device_code` TEXT DEFAULT NULL,
              `focal_device_display` TEXT DEFAULT NULL,
              `focal_device_action` TEXT DEFAULT NULL,
              PRIMARY KEY (`id_template`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_radiologi` (
              `kd_jenis_prw` TEXT NOT NULL,
              `standard_code` TEXT NOT NULL,
              `standard_display` TEXT DEFAULT NULL,
              `system` TEXT DEFAULT NULL,
              `master_device_id` INTEGER DEFAULT NULL,
              `focal_device_code` TEXT DEFAULT NULL,
              `focal_device_display` TEXT DEFAULT NULL,
              `focal_device_action` TEXT DEFAULT NULL,
              PRIMARY KEY (`kd_jenis_prw`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_operasi` (
              `kode_paket` TEXT NOT NULL,
              `snomed_code` TEXT NOT NULL,
              `snomed_display` TEXT DEFAULT NULL,
              `master_device_id` INTEGER DEFAULT NULL,
              `focal_device_code` TEXT DEFAULT NULL,
              `focal_device_display` TEXT DEFAULT NULL,
              `focal_device_action` TEXT DEFAULT NULL,
              PRIMARY KEY (`kode_paket`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_device` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `device_id` TEXT NOT NULL UNIQUE,
              `nama_alkes` TEXT NOT NULL,
              `kategori` TEXT DEFAULT 'tindakan',
              `kode_produk` TEXT DEFAULT NULL,
              `keterangan` TEXT DEFAULT NULL,
              `manufacturer` TEXT DEFAULT NULL,
              `model` TEXT DEFAULT NULL, 
              `manufacture_date` TEXT DEFAULT NULL,
              `expiration_date` TEXT DEFAULT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_bpjs_emr_device_nama_alkes` ON `mlite_bpjs_emr_device` (`nama_alkes`);");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_logs` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `no_sep` TEXT DEFAULT NULL,
              `no_rawat` TEXT DEFAULT NULL,
              `payload_json` TEXT,
              `payload_encrypted` TEXT,
              `response` TEXT,
              `status` TEXT DEFAULT NULL,
              `created_at` TEXT DEFAULT CURRENT_TIMESTAMP
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_obat` (
              `kode_brng` TEXT NOT NULL,
              `code` TEXT NOT NULL,
              PRIMARY KEY (`kode_brng`)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_uuid_condition` (
              `kd_penyakit` TEXT NOT NULL,
              `uuid` TEXT DEFAULT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_esignatures` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `ref_type` TEXT NOT NULL,
              `ref_id` TEXT NOT NULL,
              `signer_role` TEXT NOT NULL,
              `signer_id` TEXT NOT NULL,
              `signer_name` TEXT NOT NULL,
              `signature_path` TEXT NOT NULL,
              `signature_hash` TEXT NOT NULL,
              `chain_hash` TEXT DEFAULT NULL,
              `signed_at` TEXT NOT NULL,
              `ip_address` TEXT NOT NULL,
              `user_agent` TEXT NOT NULL,
              `legal_basis` TEXT,
              `audit_json` TEXT
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `ref_idx` ON `mlite_esignatures` (`ref_type`, `ref_id`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `hash_idx` ON `mlite_esignatures` (`signature_hash`);");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_sertisign_webhook` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `transaction_id` TEXT NOT NULL,
              `status` TEXT NOT NULL,
              `document_url` TEXT NOT NULL,
              `payload` TEXT NOT NULL,
              `received_at` TEXT NOT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `transaction_idx` ON `mlite_sertisign_webhook` (`transaction_id`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `status_idx` ON `mlite_sertisign_webhook` (`status`);");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mapping_snomed_icd` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                no_rawat TEXT NOT NULL,
                kd_penyakit TEXT NOT NULL,
                snomed_concept_id INTEGER NOT NULL,
                snomed_term TEXT NOT NULL,
                status_penyakit TEXT DEFAULT 'Baru' CHECK(status_penyakit IN ('Baru','Lama')),
                UNIQUE (no_rawat, kd_penyakit, snomed_concept_id)
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mapping_snomed_icd9` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                no_rawat TEXT NOT NULL,
                kd_tindakan TEXT NOT NULL,
                snomed_concept_id TEXT NOT NULL,
                snomed_term TEXT DEFAULT NULL,
                UNIQUE (no_rawat, kd_tindakan, snomed_concept_id)
            );");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_mapping_snomed_icd9_no_rawat ON `mlite_mapping_snomed_icd9` (`no_rawat`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_mapping_snomed_icd9_kd_tindakan ON `mlite_mapping_snomed_icd9` (`kd_tindakan`);");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS idx_mapping_snomed_icd9_concept_id ON `mlite_mapping_snomed_icd9` (`snomed_concept_id`);");
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_lab` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_radiologi` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur_ranap` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_operasi` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `manufacture_date` TEXT DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `expiration_date` TEXT DEFAULT NULL;"); } catch (\Exception $e) {}
        } else {
            // Kapabilitas MySQL sejak 6.2.0
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_study` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `no_rawat` varchar(20) DEFAULT NULL,
              `study_instance_uid` varchar(100) NOT NULL,
              `study_date` datetime DEFAULT NULL,
              `modality` varchar(20) DEFAULT NULL,
              `description` varchar(255) DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_study_uid` (`study_instance_uid`),
              KEY `idx_no_rawat` (`no_rawat`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_series` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `study_id` int(11) NOT NULL,
              `series_instance_uid` varchar(100) NOT NULL,
              `series_description` varchar(255) DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_series_uid` (`series_instance_uid`),
              KEY `idx_study_id` (`study_id`),
              CONSTRAINT `fk_pacs_study` FOREIGN KEY (`study_id`) REFERENCES `mlite_mini_pacs_study` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_instance` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `series_id` int(11) NOT NULL,
              `sop_instance_uid` varchar(100) NOT NULL,
              `file_path` text NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_sop_uid` (`sop_instance_uid`),
              KEY `idx_series_id` (`series_id`),
              CONSTRAINT `fk_pacs_series` FOREIGN KEY (`series_id`) REFERENCES `mlite_mini_pacs_series` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_instance_metadata` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `instance_id` int(11) NOT NULL,
              `tag` varchar(20) NOT NULL,
              `name` varchar(255) DEFAULT NULL,
              `value` text,
              PRIMARY KEY (`id`),
              KEY `idx_instance_id` (`instance_id`),
              KEY `idx_tag` (`tag`),
              CONSTRAINT `fk_pacs_instance_metadata` FOREIGN KEY (`instance_id`) REFERENCES `mlite_mini_pacs_instance` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mini_pacs_worklist_status` (
              `noorder` varchar(20) NOT NULL,
              `pulled_at` datetime DEFAULT NULL,
              `notified` tinyint(1) DEFAULT 0,
              PRIMARY KEY (`noorder`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_pengajuan_obat` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `no_pengajuan` varchar(30) NOT NULL,
              `tanggal_pengajuan` date NOT NULL,
              `kode_brng` varchar(15) NOT NULL,
              `jumlah` int(11) NOT NULL DEFAULT 0,
              `status` varchar(20) NOT NULL DEFAULT 'Menunggu',
              `catatan` text,
              `dibuat_oleh` varchar(100) DEFAULT '-',
              `disetujui_oleh` varchar(100) DEFAULT NULL,
              `disetujui_at` datetime DEFAULT NULL,
              `created_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_no_pengajuan` (`no_pengajuan`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_pemesanan_obat` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `no_pemesanan` varchar(30) NOT NULL,
              `no_pengajuan` varchar(30) NOT NULL,
              `pengajuan_id` int(11) NOT NULL,
              `kode_brng` varchar(15) NOT NULL,
              `tanggal_pemesanan` date NOT NULL,
              `supplier_kode` text,
              `supplier` varchar(255) NOT NULL,
              `jumlah_pengajuan` int(11) NOT NULL DEFAULT 0,
              `jumlah_pesan` int(11) NOT NULL DEFAULT 0,
              `status_pemesanan` varchar(20) NOT NULL DEFAULT 'Draft',
              `catatan` text,
              `dibuat_oleh` varchar(100) DEFAULT '-',
              `created_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_no_pemesanan` (`no_pemesanan`),
              KEY `idx_no_pengajuan_pemesanan` (`no_pengajuan`),
              KEY `idx_pengajuan_id` (`pengajuan_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_penerimaan_obat` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `pemesanan_id` int(11) NOT NULL,
              `tanggal_penerimaan` date NOT NULL,
              `jumlah_terima` int(11) NOT NULL DEFAULT 0,
              `jenis_pembayaran` varchar(10) NOT NULL DEFAULT 'Cash',
              `tanggal_jatuh_tempo` date DEFAULT NULL,
              `nomor_faktur` varchar(100) DEFAULT NULL,
              `catatan` text,
              `dibuat_oleh` varchar(100) DEFAULT '-',
              `created_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_pemesanan_id` (`pemesanan_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_prosedur` (
              `kd_jenis_prw` varchar(20) NOT NULL,
              `snomed_code` varchar(20) NOT NULL,
              `snomed_display` varchar(255) DEFAULT NULL,
              `master_device_id` int DEFAULT NULL,
              `focal_device_code` varchar(255) DEFAULT NULL,
              `focal_device_display` varchar(255) DEFAULT NULL,
              `focal_device_action` varchar(20) DEFAULT NULL,
              KEY `idx_mapping_proc_master_device` (`master_device_id`),
              PRIMARY KEY (`kd_jenis_prw`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_prosedur_ranap` (
              `kd_jenis_prw` varchar(20) NOT NULL,
              `snomed_code` varchar(20) NOT NULL,
              `snomed_display` varchar(255) DEFAULT NULL,
              `master_device_id` int DEFAULT NULL,
              `focal_device_code` varchar(255) DEFAULT NULL,
              `focal_device_display` varchar(255) DEFAULT NULL,
              `focal_device_action` varchar(20) DEFAULT NULL,
              KEY `idx_mapping_proc_ranap_master_device` (`master_device_id`),
              PRIMARY KEY (`kd_jenis_prw`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_lab` (
              `id_template` varchar(20) NOT NULL,
              `loinc_code` varchar(20) NOT NULL,
              `loinc_display` varchar(255) DEFAULT NULL,
              `master_device_id` int DEFAULT NULL,
              `focal_device_code` varchar(255) DEFAULT NULL,
              `focal_device_display` varchar(255) DEFAULT NULL,
              `focal_device_action` varchar(20) DEFAULT NULL,
              KEY `idx_mapping_lab_master_device` (`master_device_id`),
              PRIMARY KEY (`id_template`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_radiologi` (
              `kd_jenis_prw` varchar(20) NOT NULL,
              `standard_code` varchar(20) NOT NULL,
              `standard_display` varchar(255) DEFAULT NULL,
              `system` varchar(100) DEFAULT NULL,
              `master_device_id` int DEFAULT NULL,
              `focal_device_code` varchar(255) DEFAULT NULL,
              `focal_device_display` varchar(255) DEFAULT NULL,
              `focal_device_action` varchar(20) DEFAULT NULL,
              KEY `idx_mapping_rad_master_device` (`master_device_id`),
              PRIMARY KEY (`kd_jenis_prw`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_operasi` (
              `kode_paket` varchar(20) NOT NULL,
              `snomed_code` varchar(20) NOT NULL,
              `snomed_display` varchar(255) DEFAULT NULL,
              `master_device_id` int DEFAULT NULL,
              `focal_device_code` varchar(20) DEFAULT NULL,
              `focal_device_display` varchar(255) DEFAULT NULL,
              `focal_device_action` varchar(20) DEFAULT NULL,
              KEY `idx_mapping_operasi_master_device` (`master_device_id`),
              PRIMARY KEY (`kode_paket`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_device` (
              `id` int NOT NULL AUTO_INCREMENT,
              `device_id` varchar(50) NOT NULL,
              `nama_alkes` varchar(150) NOT NULL,
              `kategori` varchar(50) DEFAULT 'tindakan',
              `kode_produk` varchar(100) DEFAULT NULL,
              `keterangan` text DEFAULT NULL,
              `manufacturer` varchar(255) DEFAULT NULL,
              `model` varchar(255) DEFAULT NULL,
              `manufacture_date` DATE DEFAULT NULL,
              `expiration_date` DATE DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_device_id` (`device_id`),
              KEY `idx_nama_alkes` (`nama_alkes`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_logs` (
              `id` int NOT NULL AUTO_INCREMENT,
              `no_sep` varchar(50) DEFAULT NULL,
              `no_rawat` varchar(50) DEFAULT NULL,
              `payload_json` longtext,
              `payload_encrypted` longtext,
              `response` longtext,
              `status` varchar(20) DEFAULT NULL,
              `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_mapping_obat` (
              `kode_brng` varchar(20) NOT NULL,
              `code` varchar(20) NOT NULL,
              PRIMARY KEY (`kode_brng`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_lab` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_radiologi` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur_ranap` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_operasi` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `manufacture_date` DATE DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `expiration_date` DATE DEFAULT NULL"); } catch (\Exception $e) {}
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_bpjs_emr_uuid_condition` (
              `kd_penyakit` varchar(15) NOT NULL,
              `uuid` varchar(200) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_esignatures` (
              `id` int NOT NULL AUTO_INCREMENT,
              `ref_type` varchar(50) NOT NULL,
              `ref_id` varchar(50) NOT NULL,
              `signer_role` varchar(50) NOT NULL,
              `signer_id` varchar(50) NOT NULL,
              `signer_name` varchar(255) NOT NULL,
              `signature_path` varchar(255) NOT NULL,
              `signature_hash` varchar(255) NOT NULL,
              `chain_hash` varchar(255) DEFAULT NULL,
              `signed_at` datetime NOT NULL,
              `ip_address` varchar(45) NOT NULL,
              `user_agent` varchar(255) NOT NULL,
              `legal_basis` text,
              `audit_json` text,
              PRIMARY KEY (`id`),
              KEY `ref_idx` (`ref_type`,`ref_id`),
              KEY `hash_idx` (`signature_hash`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_sertisign_webhook` (
              `id` int NOT NULL AUTO_INCREMENT,
              `transaction_id` varchar(100) NOT NULL,
              `status` varchar(50) NOT NULL,
              `document_url` varchar(255) NOT NULL,
              `payload` text NOT NULL,
              `received_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              KEY `transaction_idx` (`transaction_id`),
              KEY `status_idx` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mapping_snomed_icd` (
              `id` int NOT NULL AUTO_INCREMENT,
              `no_rawat` varchar(20) NOT NULL,
              `kd_penyakit` varchar(10) NOT NULL,
              `snomed_concept_id` bigint NOT NULL,
              `snomed_term` varchar(255) NOT NULL,
              `status_penyakit` enum('Baru','Lama') DEFAULT 'Baru',
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_mapping` (`no_rawat`,`kd_penyakit`,`snomed_concept_id`),
              KEY `no_rawat` (`no_rawat`),
              KEY `kd_penyakit` (`kd_penyakit`),
              KEY `snomed_concept_id` (`snomed_concept_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_mapping_snomed_icd9` (
              `id` int NOT NULL AUTO_INCREMENT,
              `no_rawat` varchar(17) NOT NULL,
              `kd_tindakan` varchar(10) NOT NULL,
              `snomed_concept_id` varchar(50) NOT NULL,
              `snomed_term` text DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_mapping` (`no_rawat`,`kd_tindakan`,`snomed_concept_id`),
              KEY `no_rawat` (`no_rawat`),
              KEY `kd_tindakan` (`kd_tindakan`),
              KEY `snomed_concept_id` (`snomed_concept_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        }

    case '6.3.0':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_lab` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_radiologi` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur_ranap` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_operasi` ADD COLUMN `master_device_id` INTEGER DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `manufacture_date` TEXT DEFAULT NULL;"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `expiration_date` TEXT DEFAULT NULL;"); } catch (\Exception $e) {}
        } else {
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_lab` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_radiologi` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_prosedur_ranap` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_mapping_operasi` ADD COLUMN `master_device_id` int DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `manufacture_date` DATE DEFAULT NULL"); } catch (\Exception $e) {}
            try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_bpjs_emr_device` ADD COLUMN `expiration_date` DATE DEFAULT NULL"); } catch (\Exception $e) {}
        }        
        $return = '6.3.1';
        break;

    case '6.3.1':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_snomed` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT,
              `kode` TEXT NOT NULL UNIQUE,
              `istilah` TEXT NOT NULL
            );");
        } else {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_snomed` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `kode` varchar(20) NOT NULL,
              `istilah` text NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `kode` (`kode`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
        }
        $return = '6.3.2';
        break;

    case '6.3.2':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_loinc_lab` (
              `No` INTEGER,
              `Kategori` TEXT,
              `NamaPemeriksaan` TEXT,
              `PermintaanHasil` TEXT,
              `Spesimen` TEXT,
              `TipeHasilPemeriksaan` TEXT,
              `Satuan` TEXT,
              `MetodeAnalisis` TEXT,
              `Code` TEXT NOT NULL PRIMARY KEY,
              `Display` TEXT,
              `Component` TEXT,
              `Property` TEXT,
              `Timing` TEXT,
              `System` TEXT,
              `Scale` TEXT,
              `Method` TEXT,
              `UnitOfMeasure` TEXT,
              `CodeSystem` TEXT
            );");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_loinc_radiologi` (
              `No` TEXT,
              `Kategori` TEXT,
              `NamaPemeriksaan` TEXT,
              `PermintaanHasil` TEXT,
              `Code` TEXT PRIMARY KEY,
              `Display` TEXT,
              `Component` TEXT,
              `Property` TEXT,
              `Timing` TEXT,
              `System` TEXT,
              `Scale` TEXT,
              `Method` TEXT,
              `UnitOfMeasure` TEXT,
              `CodeSystem` TEXT,
              `BodySiteCode` TEXT,
              `BodySiteDisplay` TEXT,
              `BodySiteCodeSystem` TEXT
            );");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_kfa` (
              `kode_kfa` TEXT PRIMARY KEY,
              `nama_kfa` TEXT,
              `kode_bahan` TEXT,
              `nama_bahan` TEXT,
              `numerator` TEXT,
              `satuan_num` TEXT,
              `denominator` TEXT,
              `satuan_den` TEXT,
              `nama_satuan_den` TEXT,
              `kode_sediaan` TEXT,
              `nama_sediaan` TEXT,
              `type` TEXT NOT NULL DEFAULT 'obat'
                  CHECK (type IN ('obat', 'alkes'))
            );");

        } else {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_loinc_lab` (
            `No` int(11) DEFAULT NULL,
            `Kategori` text,
            `NamaPemeriksaan` text,
            `PermintaanHasil` text,
            `Spesimen` text,
            `TipeHasilPemeriksaan` text,
            `Satuan` text,
            `MetodeAnalisis` text,
            `Code` varchar(20) NOT NULL,
            `Display` text,
            `Component` text,
            `Property` text,
            `Timing` text,
            `System` text,
            `Scale` text,
            `Method` text,
            `UnitOfMeasure` text,
            `CodeSystem` text,
            PRIMARY KEY (`Code`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

          $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_loinc_radiologi` (
             `No` text,
             `Kategori` text,
             `NamaPemeriksaan` text,
             `PermintaanHasil` text,
             `Code` varchar(100) NOT NULL,
             `Display` text,
             `Component` text,
             `Property` text,
             `Timing` text,
             `System` text,
             `Scale` text,
             `Method` text,
             `UnitOfMeasure` text,
             `CodeSystem` text,
             `BodySiteCode` text,
             `BodySiteDisplay` text,
             `BodySiteCodeSystem` text,
             PRIMARY KEY (`Code`)
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

           $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_kfa` (
             `kode_kfa` varchar(50) NOT NULL,
             `nama_kfa` text,
             `kode_bahan` varchar(50) DEFAULT NULL,
             `nama_bahan` text,
             `numerator` varchar(10) DEFAULT NULL,
             `satuan_num` varchar(10) DEFAULT NULL,
             `denominator` varchar(10) DEFAULT NULL,
             `satuan_den` varchar(10) DEFAULT NULL,
             `nama_satuan_den` varchar(10) DEFAULT NULL,
             `kode_sediaan` varchar(50) DEFAULT NULL,
             `nama_sediaan` varchar(100) DEFAULT NULL,
             `type` enum('obat','alkes') NOT NULL DEFAULT 'obat',
             PRIMARY KEY (`kode_kfa`)
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
        }
        $return = '6.3.3';
        break;
    case '6.3.3':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            // DDL SQLite untuk tabel clinical pathway (case ini juga berjalan di SQLite).
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `kode_cp` TEXT NOT NULL, `nama_cp` TEXT NOT NULL,
              `jenis_layanan` TEXT NOT NULL DEFAULT 'Ranap', `target_los` INTEGER NOT NULL DEFAULT 0,
              `target_tarif` REAL NOT NULL DEFAULT 0, `confidence_score` REAL NOT NULL DEFAULT 0.00,
              `evidence_note` TEXT, `guideline_note` TEXT, `aktif` TEXT NOT NULL DEFAULT 'Ya',
              `created_at` TEXT DEFAULT CURRENT_TIMESTAMP, `updated_at` TEXT DEFAULT CURRENT_TIMESTAMP
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_kode_cp` ON `mlite_clinical_pathway` (`kode_cp`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_nama_cp` ON `mlite_clinical_pathway` (`nama_cp`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_jenis_layanan` ON `mlite_clinical_pathway` (`jenis_layanan`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_aktif` ON `mlite_clinical_pathway` (`aktif`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_diagnosis` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_id` INTEGER NOT NULL,
              `kd_penyakit` TEXT NOT NULL, `prioritas` INTEGER NOT NULL DEFAULT 1,
              `tipe` TEXT NOT NULL DEFAULT 'Utama',
              FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
              FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_diagnosis_cp_diagnosis_unique` ON `mlite_clinical_pathway_diagnosis` (`clinical_pathway_id`,`kd_penyakit`,`tipe`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_diagnosis_kd_penyakit` ON `mlite_clinical_pathway_diagnosis` (`kd_penyakit`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_day` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_id` INTEGER NOT NULL,
              `hari_ke` INTEGER NOT NULL, `label_hari` TEXT DEFAULT NULL, `tujuan_harian` TEXT,
              FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_day_cp_day_unique` ON `mlite_clinical_pathway_day` (`clinical_pathway_id`,`hari_ke`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_activity` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_day_id` INTEGER NOT NULL,
              `kategori` TEXT NOT NULL, `uraian_kegiatan` TEXT DEFAULT NULL, `sumber_tabel` TEXT DEFAULT NULL,
              `item_kode` TEXT DEFAULT NULL, `item_nama` TEXT NOT NULL, `keterangan` TEXT,
              `evidence_frequency` INTEGER NOT NULL DEFAULT 0, `evidence_percentage` REAL NOT NULL DEFAULT 0.00,
              `evidence_status` TEXT NOT NULL DEFAULT 'Opsional', `wajib` TEXT NOT NULL DEFAULT 'Ya',
              `urutan` INTEGER NOT NULL DEFAULT 0,
              FOREIGN KEY (`clinical_pathway_day_id`) REFERENCES `mlite_clinical_pathway_day` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_activity_clinical_pathway_day_id` ON `mlite_clinical_pathway_activity` (`clinical_pathway_day_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_activity_kategori` ON `mlite_clinical_pathway_activity` (`kategori`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_activity_item_kode` ON `mlite_clinical_pathway_activity` (`item_kode`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_patient` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `no_rawat` TEXT NOT NULL,
              `clinical_pathway_id` INTEGER NOT NULL, `kd_penyakit` TEXT DEFAULT NULL,
              `tanggal_mulai` TEXT NOT NULL, `tanggal_selesai` TEXT DEFAULT NULL,
              `status` TEXT NOT NULL DEFAULT 'Aktif', `auto_generated` TEXT NOT NULL DEFAULT 'Ya',
              FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
              FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON UPDATE CASCADE,
              FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_patient_no_rawat` ON `mlite_clinical_pathway_patient` (`no_rawat`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_patient_clinical_pathway_id` ON `mlite_clinical_pathway_patient` (`clinical_pathway_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_patient_kd_penyakit` ON `mlite_clinical_pathway_patient` (`kd_penyakit`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_patient_status` ON `mlite_clinical_pathway_patient` (`status`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_execution` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_patient_id` INTEGER NOT NULL,
              `clinical_pathway_activity_id` INTEGER NOT NULL, `hari_ke` INTEGER NOT NULL,
              `tanggal_rencana` TEXT DEFAULT NULL, `tanggal_realisasi` TEXT DEFAULT NULL,
              `status` TEXT NOT NULL DEFAULT 'Planned', `sumber_data` TEXT DEFAULT NULL,
              `sumber_referensi` TEXT DEFAULT NULL, `petugas` TEXT DEFAULT NULL, `catatan` TEXT,
              FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
              FOREIGN KEY (`clinical_pathway_activity_id`) REFERENCES `mlite_clinical_pathway_activity` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_execution_cp_exec_unique` ON `mlite_clinical_pathway_execution` (`clinical_pathway_patient_id`,`clinical_pathway_activity_id`,`hari_ke`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_execution_clinical_pathway_activity_id` ON `mlite_clinical_pathway_execution` (`clinical_pathway_activity_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_execution_status` ON `mlite_clinical_pathway_execution` (`status`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_execution_tanggal_rencana` ON `mlite_clinical_pathway_execution` (`tanggal_rencana`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_variance` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_patient_id` INTEGER NOT NULL,
              `clinical_pathway_execution_id` INTEGER DEFAULT NULL, `kategori_variance` TEXT NOT NULL,
              `penyebab` TEXT DEFAULT NULL, `deskripsi` TEXT NOT NULL,
              `severity` TEXT NOT NULL DEFAULT 'Sedang', `tanggal_variance` TEXT NOT NULL,
              `status_tindak_lanjut` TEXT NOT NULL DEFAULT 'Open',
              FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
              FOREIGN KEY (`clinical_pathway_execution_id`) REFERENCES `mlite_clinical_pathway_execution` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_variance_clinical_pathway_patient_id` ON `mlite_clinical_pathway_variance` (`clinical_pathway_patient_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_variance_clinical_pathway_execution_id` ON `mlite_clinical_pathway_variance` (`clinical_pathway_execution_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_variance_kategori_variance` ON `mlite_clinical_pathway_variance` (`kategori_variance`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_compliance` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_patient_id` INTEGER NOT NULL,
              `planned_activity` INTEGER NOT NULL DEFAULT 0, `completed_activity` INTEGER NOT NULL DEFAULT 0,
              `missed_activity` INTEGER NOT NULL DEFAULT 0, `compliance_percentage` REAL NOT NULL DEFAULT 0.00,
              `kategori_kepatuhan` TEXT NOT NULL DEFAULT 'Tidak Patuh', `last_calculated_at` TEXT DEFAULT NULL,
              FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_compliance_clinical_pathway_patient_id` ON `mlite_clinical_pathway_compliance` (`clinical_pathway_patient_id`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_audit` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `clinical_pathway_patient_id` INTEGER DEFAULT NULL,
              `clinical_pathway_id` INTEGER DEFAULT NULL, `aksi` TEXT NOT NULL,
              `referensi` TEXT DEFAULT NULL, `deskripsi` TEXT, `user_aksi` TEXT DEFAULT NULL,
              `created_at` TEXT NOT NULL,
              FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
              FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_audit_clinical_pathway_patient_id` ON `mlite_clinical_pathway_audit` (`clinical_pathway_patient_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_audit_clinical_pathway_id` ON `mlite_clinical_pathway_audit` (`clinical_pathway_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_audit_aksi` ON `mlite_clinical_pathway_audit` (`aksi`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_cppt_template` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `kd_penyakit` TEXT NOT NULL, `ppra` TEXT NOT NULL,
              `subjective` TEXT NOT NULL, `objective` TEXT NOT NULL, `assessment` TEXT NOT NULL,
              `plan` TEXT NOT NULL, `aktif` TEXT NOT NULL DEFAULT 'Ya',
              `created_at` TEXT DEFAULT CURRENT_TIMESTAMP, `updated_at` TEXT DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_cppt_template_cppt_template_kd_penyakit_ppra` ON `mlite_clinical_pathway_cppt_template` (`kd_penyakit`,`ppra`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_cppt_template_cppt_template_aktif` ON `mlite_clinical_pathway_cppt_template` (`aktif`)");

            $return = '6.3.4';
            break;
        }

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `kode_cp` varchar(30) NOT NULL,
          `nama_cp` varchar(150) NOT NULL,
          `jenis_layanan` enum('Ralan','Ranap') NOT NULL DEFAULT 'Ranap',
          `target_los` int(11) NOT NULL DEFAULT 0,
          `target_tarif` double NOT NULL DEFAULT 0,
          `confidence_score` decimal(5,2) NOT NULL DEFAULT 0.00,
          `evidence_note` text,
          `guideline_note` text,
          `aktif` enum('Ya','Tidak') NOT NULL DEFAULT 'Ya',
          `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
          `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `kode_cp` (`kode_cp`),
          KEY `nama_cp` (`nama_cp`),
          KEY `jenis_layanan` (`jenis_layanan`),
          KEY `aktif` (`aktif`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_diagnosis` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_id` int(11) NOT NULL,
          `kd_penyakit` varchar(10) NOT NULL,
          `prioritas` tinyint(4) NOT NULL DEFAULT 1,
          `tipe` enum('Utama','Sekunder') NOT NULL DEFAULT 'Utama',
          PRIMARY KEY (`id`),
          UNIQUE KEY `cp_diagnosis_unique` (`clinical_pathway_id`,`kd_penyakit`,`tipe`),
          KEY `kd_penyakit` (`kd_penyakit`),
          CONSTRAINT `fk_cp_diagnosis_cp` FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_diagnosis_penyakit` FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_day` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_id` int(11) NOT NULL,
          `hari_ke` int(11) NOT NULL,
          `label_hari` varchar(100) DEFAULT NULL,
          `tujuan_harian` text,
          PRIMARY KEY (`id`),
          UNIQUE KEY `cp_day_unique` (`clinical_pathway_id`,`hari_ke`),
          CONSTRAINT `fk_cp_day_cp` FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_activity` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_day_id` int(11) NOT NULL,
          `kategori` enum('Assessment','Laboratorium','Radiologi','Obat','Tindakan','Nutrisi','Edukasi','Monitoring','Outcome') NOT NULL,
          `uraian_kegiatan` varchar(255) DEFAULT NULL,
          `sumber_tabel` varchar(50) DEFAULT NULL,
          `item_kode` varchar(50) DEFAULT NULL,
          `item_nama` varchar(255) NOT NULL,
          `keterangan` text,
          `evidence_frequency` int(11) NOT NULL DEFAULT 0,
          `evidence_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
          `evidence_status` enum('Wajib','Direkomendasikan','Opsional') NOT NULL DEFAULT 'Opsional',
          `wajib` enum('Ya','Tidak') NOT NULL DEFAULT 'Ya',
          `urutan` int(11) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `clinical_pathway_day_id` (`clinical_pathway_day_id`),
          KEY `kategori` (`kategori`),
          KEY `item_kode` (`item_kode`),
          CONSTRAINT `fk_cp_activity_day` FOREIGN KEY (`clinical_pathway_day_id`) REFERENCES `mlite_clinical_pathway_day` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_patient` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(17) NOT NULL,
          `clinical_pathway_id` int(11) NOT NULL,
          `kd_penyakit` varchar(10) DEFAULT NULL,
          `tanggal_mulai` datetime NOT NULL,
          `tanggal_selesai` datetime DEFAULT NULL,
          `status` enum('Draft','Aktif','Selesai','Drop') NOT NULL DEFAULT 'Aktif',
          `auto_generated` enum('Ya','Tidak') NOT NULL DEFAULT 'Ya',
          PRIMARY KEY (`id`),
          UNIQUE KEY `no_rawat` (`no_rawat`),
          KEY `clinical_pathway_id` (`clinical_pathway_id`),
          KEY `kd_penyakit` (`kd_penyakit`),
          KEY `status` (`status`),
          CONSTRAINT `fk_cp_patient_reg` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_patient_cp` FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_patient_penyakit` FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_execution` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_patient_id` int(11) NOT NULL,
          `clinical_pathway_activity_id` int(11) NOT NULL,
          `hari_ke` int(11) NOT NULL,
          `tanggal_rencana` date DEFAULT NULL,
          `tanggal_realisasi` datetime DEFAULT NULL,
          `status` enum('Planned','Completed','Missed','Variance') NOT NULL DEFAULT 'Planned',
          `sumber_data` varchar(50) DEFAULT NULL,
          `sumber_referensi` varchar(100) DEFAULT NULL,
          `petugas` varchar(20) DEFAULT NULL,
          `catatan` text,
          PRIMARY KEY (`id`),
          UNIQUE KEY `cp_exec_unique` (`clinical_pathway_patient_id`,`clinical_pathway_activity_id`,`hari_ke`),
          KEY `clinical_pathway_activity_id` (`clinical_pathway_activity_id`),
          KEY `status` (`status`),
          KEY `tanggal_rencana` (`tanggal_rencana`),
          CONSTRAINT `fk_cp_execution_patient` FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_execution_activity` FOREIGN KEY (`clinical_pathway_activity_id`) REFERENCES `mlite_clinical_pathway_activity` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_variance` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_patient_id` int(11) NOT NULL,
          `clinical_pathway_execution_id` int(11) DEFAULT NULL,
          `kategori_variance` enum('Diagnosis','LOS','Obat','Tindakan','Lab','Radiologi','Nutrisi','Edukasi','Outcome','Administrasi') NOT NULL,
          `penyebab` varchar(255) DEFAULT NULL,
          `deskripsi` text NOT NULL,
          `severity` enum('Rendah','Sedang','Tinggi') NOT NULL DEFAULT 'Sedang',
          `tanggal_variance` datetime NOT NULL,
          `status_tindak_lanjut` enum('Open','Closed') NOT NULL DEFAULT 'Open',
          PRIMARY KEY (`id`),
          KEY `clinical_pathway_patient_id` (`clinical_pathway_patient_id`),
          KEY `clinical_pathway_execution_id` (`clinical_pathway_execution_id`),
          KEY `kategori_variance` (`kategori_variance`),
          CONSTRAINT `fk_cp_variance_patient` FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_variance_execution` FOREIGN KEY (`clinical_pathway_execution_id`) REFERENCES `mlite_clinical_pathway_execution` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_compliance` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_patient_id` int(11) NOT NULL,
          `planned_activity` int(11) NOT NULL DEFAULT 0,
          `completed_activity` int(11) NOT NULL DEFAULT 0,
          `missed_activity` int(11) NOT NULL DEFAULT 0,
          `compliance_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
          `kategori_kepatuhan` enum('Sangat Patuh','Patuh','Kurang Patuh','Tidak Patuh') NOT NULL DEFAULT 'Tidak Patuh',
          `last_calculated_at` datetime DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `clinical_pathway_patient_id` (`clinical_pathway_patient_id`),
          CONSTRAINT `fk_cp_compliance_patient` FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_audit` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `clinical_pathway_patient_id` int(11) DEFAULT NULL,
          `clinical_pathway_id` int(11) DEFAULT NULL,
          `aksi` varchar(100) NOT NULL,
          `referensi` varchar(100) DEFAULT NULL,
          `deskripsi` text,
          `user_aksi` varchar(50) DEFAULT NULL,
          `created_at` datetime NOT NULL,
          PRIMARY KEY (`id`),
          KEY `clinical_pathway_patient_id` (`clinical_pathway_patient_id`),
          KEY `clinical_pathway_id` (`clinical_pathway_id`),
          KEY `aksi` (`aksi`),
          CONSTRAINT `fk_cp_audit_patient` FOREIGN KEY (`clinical_pathway_patient_id`) REFERENCES `mlite_clinical_pathway_patient` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
          CONSTRAINT `fk_cp_audit_cp` FOREIGN KEY (`clinical_pathway_id`) REFERENCES `mlite_clinical_pathway` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_cppt_template` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `kd_penyakit` varchar(10) NOT NULL,
          `ppra` varchar(100) NOT NULL,
          `subjective` text NOT NULL,
          `objective` text NOT NULL,
          `assessment` text NOT NULL,
          `plan` text NOT NULL,
          `aktif` enum('Ya','Tidak') NOT NULL DEFAULT 'Ya',
          `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
          `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `cppt_template_kd_penyakit_ppra` (`kd_penyakit`,`ppra`),
          KEY `cppt_template_aktif` (`aktif`),
          CONSTRAINT `fk_cppt_template_penyakit` FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_clinical_pathway_activity` ADD COLUMN `uraian_kegiatan` varchar(255) DEFAULT NULL AFTER `kategori`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_clinical_pathway_activity` ADD COLUMN `keterangan` text DEFAULT NULL AFTER `item_nama`"); } catch (\Exception $e) {}

        try { $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'pajak_obat_persen', '0')"); } catch (\Exception $e) {}

        $return = '6.3.4';
        break;

    case '6.3.4':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_cppt_template` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `kd_penyakit` TEXT NOT NULL, `ppra` TEXT NOT NULL,
              `subjective` TEXT NOT NULL, `objective` TEXT NOT NULL, `assessment` TEXT NOT NULL,
              `plan` TEXT NOT NULL, `aktif` TEXT NOT NULL DEFAULT 'Ya',
              `created_at` TEXT DEFAULT CURRENT_TIMESTAMP, `updated_at` TEXT DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_cppt_template_cppt_template_kd_penyakit_ppra` ON `mlite_clinical_pathway_cppt_template` (`kd_penyakit`,`ppra`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_clinical_pathway_cppt_template_cppt_template_aktif` ON `mlite_clinical_pathway_cppt_template` (`aktif`)");

            $return = '6.3.5';
            break;
        }

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_clinical_pathway_cppt_template` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `kd_penyakit` varchar(10) NOT NULL,
          `ppra` varchar(100) NOT NULL,
          `subjective` text NOT NULL,
          `objective` text NOT NULL,
          `assessment` text NOT NULL,
          `plan` text NOT NULL,
          `aktif` enum('Ya','Tidak') NOT NULL DEFAULT 'Ya',
          `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
          `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `cppt_template_kd_penyakit_ppra` (`kd_penyakit`,`ppra`),
          KEY `cppt_template_aktif` (`aktif`),
          CONSTRAINT `fk_cppt_template_penyakit` FOREIGN KEY (`kd_penyakit`) REFERENCES `penyakit` (`kd_penyakit`) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_clinical_pathway_cppt_template` ADD COLUMN `ppra` varchar(100) NOT NULL DEFAULT '' AFTER `kd_penyakit`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_clinical_pathway_cppt_template` DROP INDEX `cppt_template_kd_penyakit`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_clinical_pathway_cppt_template` ADD UNIQUE KEY `cppt_template_kd_penyakit_ppra` (`kd_penyakit`,`ppra`)"); } catch (\Exception $e) {}

        $return = '6.3.5';
        break;

    case '6.3.5':
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_billing_pembayaran` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `no_rawat` TEXT NOT NULL, `tgl_bayar` TEXT NOT NULL,
              `jam_bayar` TEXT NOT NULL, `metode` TEXT NOT NULL DEFAULT 'Tunai',
              `jumlah_bayar` REAL NOT NULL DEFAULT 0, `id_user` INTEGER DEFAULT NULL,
              `keterangan` TEXT DEFAULT NULL
            )");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_billing_pembayaran_idx_billing_pembayaran_rawat` ON `mlite_billing_pembayaran` (`no_rawat`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_billing_pembayaran_idx_billing_pembayaran_tgl` ON `mlite_billing_pembayaran` (`tgl_bayar`)");

            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_billing_pembayaran_detail` (
              `id` INTEGER PRIMARY KEY AUTOINCREMENT, `pembayaran_id` INTEGER NOT NULL,
              `kelompok` TEXT NOT NULL, `jumlah_alokasi` REAL NOT NULL DEFAULT 0,
              `ref_modul` TEXT DEFAULT NULL, `kd_jenis_prw` TEXT DEFAULT NULL,
              `tgl_periksa` TEXT DEFAULT NULL, `jam` TEXT DEFAULT NULL, `status_periksa` TEXT DEFAULT NULL,
              FOREIGN KEY (`pembayaran_id`) REFERENCES `mlite_billing_pembayaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            )");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_billing_pembayaran_detail_idx_billing_pembayaran_detail_pembayaran` ON `mlite_billing_pembayaran_detail` (`pembayaran_id`)");
            $this->core->db()->pdo()->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_billing_pembayaran_detail_idx_billing_pembayaran_detail_kelompok` ON `mlite_billing_pembayaran_detail` (`kelompok`)");

            $return = '6.3.6';
            break;
        }
        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_billing_pembayaran` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `no_rawat` varchar(17) NOT NULL,
          `tgl_bayar` date NOT NULL,
          `jam_bayar` time NOT NULL,
          `metode` varchar(30) NOT NULL DEFAULT 'Tunai',
          `jumlah_bayar` double NOT NULL DEFAULT 0,
          `id_user` int(11) DEFAULT NULL,
          `keterangan` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_billing_pembayaran_rawat` (`no_rawat`),
          KEY `idx_billing_pembayaran_tgl` (`tgl_bayar`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_billing_pembayaran_detail` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `pembayaran_id` int(11) NOT NULL,
          `kelompok` varchar(30) NOT NULL,
          `jumlah_alokasi` double NOT NULL DEFAULT 0,
          `ref_modul` varchar(30) DEFAULT NULL,
          `kd_jenis_prw` varchar(15) DEFAULT NULL,
          `tgl_periksa` date DEFAULT NULL,
          `jam` time DEFAULT NULL,
          `status_periksa` varchar(10) DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_billing_pembayaran_detail_pembayaran` (`pembayaran_id`),
          KEY `idx_billing_pembayaran_detail_kelompok` (`kelompok`),
          CONSTRAINT `fk_billing_pembayaran_detail_header` FOREIGN KEY (`pembayaran_id`) REFERENCES `mlite_billing_pembayaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");

        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_billing_pembayaran_detail` ADD COLUMN `ref_modul` varchar(30) DEFAULT NULL AFTER `jumlah_alokasi`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_billing_pembayaran_detail` ADD COLUMN `kd_jenis_prw` varchar(15) DEFAULT NULL AFTER `ref_modul`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_billing_pembayaran_detail` ADD COLUMN `tgl_periksa` date DEFAULT NULL AFTER `kd_jenis_prw`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_billing_pembayaran_detail` ADD COLUMN `jam` time DEFAULT NULL AFTER `tgl_periksa`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("ALTER TABLE `mlite_billing_pembayaran_detail` ADD COLUMN `status_periksa` varchar(10) DEFAULT NULL AFTER `jam`"); } catch (\Exception $e) {}
        try { $this->core->db()->pdo()->exec("INSERT INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('settings', 'billing_parsial', 'false')"); } catch (\Exception $e) {}

        $return = '6.3.6';
        break;

    case '6.3.6':
        if (DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_ktpl` (
              `kode_ktpl` TEXT PRIMARY KEY,
              `nama_ktpl` TEXT,
              `has_modifier` INTEGER NOT NULL DEFAULT 0,
              `modifier_count` INTEGER NOT NULL DEFAULT 0,
              `status` TEXT NOT NULL DEFAULT 'Aktif'
            );");
        } else {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_ktpl` (
              `kode_ktpl` varchar(50) NOT NULL,
              `nama_ktpl` text,
              `has_modifier` int(11) NOT NULL DEFAULT 0,
              `modifier_count` int(11) NOT NULL DEFAULT 0,
              `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
              PRIMARY KEY (`kode_ktpl`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
        }
        $return = '6.3.7';
        break;

    case '6.3.7':
        // Sub modul ERM SATUSEHAT (Rawat Jalan / Rawat Inap / IGD) + RME Nasional.
        // Tabel pemetaan kunjungan, log sinkronisasi, dan mapping tindakan KPTL.
        if (DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_erm_ralan` (
              `no_rawat` TEXT PRIMARY KEY,
              `patient_id` TEXT DEFAULT '',
              `encounter_id` TEXT DEFAULT '',
              `practitioner_id` TEXT DEFAULT '',
              `location_id` TEXT DEFAULT '',
              `organization_id` TEXT DEFAULT '',
              `resource_map` TEXT,
              `status_kirim` TEXT DEFAULT 'belum',
              `tgl_kirim` datetime DEFAULT NULL,
              `keterangan` TEXT
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_erm_log` (
              `id` TEXT PRIMARY KEY,
              `no_rawat` TEXT DEFAULT '',
              `status` TEXT DEFAULT '',
              `http_code` INTEGER DEFAULT 0,
              `duration_ms` INTEGER DEFAULT 0,
              `jumlah_resource` INTEGER DEFAULT 0,
              `message` TEXT,
              `request` TEXT,
              `response` TEXT,
              `created_at` datetime DEFAULT NULL
            );");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_mapping_tindakan` (
              `kd_jenis_prw` TEXT PRIMARY KEY,
              `kode_ktpl` TEXT DEFAULT '',
              `nama_ktpl` TEXT DEFAULT ''
            );");
        } else {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_erm_ralan` (
              `no_rawat` varchar(20) NOT NULL,
              `patient_id` varchar(64) DEFAULT '',
              `encounter_id` varchar(64) DEFAULT '',
              `practitioner_id` varchar(64) DEFAULT '',
              `location_id` varchar(64) DEFAULT '',
              `organization_id` varchar(64) DEFAULT '',
              `resource_map` text,
              `status_kirim` varchar(20) DEFAULT 'belum',
              `tgl_kirim` datetime DEFAULT NULL,
              `keterangan` text,
              PRIMARY KEY (`no_rawat`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_erm_log` (
              `id` varchar(40) NOT NULL,
              `no_rawat` varchar(20) DEFAULT '',
              `status` varchar(20) DEFAULT '',
              `http_code` integer DEFAULT 0,
              `duration_ms` integer DEFAULT 0,
              `jumlah_resource` integer DEFAULT 0,
              `message` text,
              `request` text,
              `response` text,
              `created_at` datetime DEFAULT NULL,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_satu_sehat_mapping_tindakan` (
              `kd_jenis_prw` varchar(15) NOT NULL,
              `kode_ktpl` varchar(50) DEFAULT '',
              `nama_ktpl` varchar(255) DEFAULT '',
              PRIMARY KEY (`kd_jenis_prw`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;");
        }

        // Pengaturan plugin Satu Sehat untuk RME Nasional (ChaRME).
        $settings_satu_sehat = [
            ['satu_sehat', 'rme_authurl', 'https://api-satusehat.kemkes.go.id/oauth2/v1'],
            ['satu_sehat', 'chlurl', 'https://api-satusehat.kemkes.go.id/ssrme/v2/ntl/chl'],
            ['satu_sehat', 'shlurl', 'https://api-satusehat.kemkes.go.id/ssrme/v2/ntl/shl'],
            ['satu_sehat', 'rme_emergency_fallback', ''],
        ];
        foreach ($settings_satu_sehat as $setting) {
            try {
                if (DBDRIVER == 'sqlite') {
                    $stmt = $this->core->db()->pdo()->prepare("SELECT COUNT(*) FROM mlite_settings WHERE module = ? AND field = ?");
                    $stmt->execute([$setting[0], $setting[1]]);
                    if (!$stmt->fetchColumn()) {
                        $ins = $this->core->db()->pdo()->prepare("INSERT INTO mlite_settings (module, field, value) VALUES (?, ?, ?)");
                        $ins->execute($setting);
                    }
                } else {
                    $this->core->db()->pdo()->exec("INSERT IGNORE INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('" . $setting[0] . "', '" . $setting[1] . "', '" . $setting[2] . "')");
                }
            } catch (\Exception $e) {}
        }

        $return = '6.4.0';
        break;

    case '6.3.10':
    case '6.3.9':
        // Release v6.4.0: tag 6.3.9 & 6.3.10 terlanjur dipakai workflow lama.
        $return = '6.4.0';
        break;

    case '6.3.8':
        // Penyelarasan versi database dengan tag rilis.
        $return = '6.4.0';
        break;

    case '6.4.0':
        // Release v6.4.1: pengaturan ambil antrian Booking/Non-Booking modul JKN Mobile.
        // Booking (default) menyimpan antrean ke booking_registrasi, Non-Booking langsung ke reg_periksa.
        $settings_jkn_mobile = [
            ['jkn_mobile', 'ambil_antrian', 'booking'],
        ];
        foreach ($settings_jkn_mobile as $setting) {
            try {
                if (DBDRIVER == 'sqlite') {
                    $stmt = $this->core->db()->pdo()->prepare("SELECT COUNT(*) FROM mlite_settings WHERE module = ? AND field = ?");
                    $stmt->execute([$setting[0], $setting[1]]);
                    if (!$stmt->fetchColumn()) {
                        $ins = $this->core->db()->pdo()->prepare("INSERT INTO mlite_settings (module, field, value) VALUES (?, ?, ?)");
                        $ins->execute($setting);
                    }
                } else {
                    $this->core->db()->pdo()->exec("INSERT IGNORE INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('" . $setting[0] . "', '" . $setting[1] . "', '" . $setting[2] . "')");
                }
            } catch (\Exception $e) {}
        }

        $return = '6.4.1';
        break;

    case '6.4.1':
        // Release v6.4.2: fitur surat keterangan dalam perawatan.
        if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_surat_perawatan` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `nomor_surat` TEXT DEFAULT NULL,
                `no_rawat` TEXT DEFAULT NULL,
                `no_rkm_medis` TEXT DEFAULT NULL,
                `nm_pasien` TEXT DEFAULT NULL,
                `tgl_lahir` TEXT DEFAULT NULL,
                `umur` TEXT DEFAULT NULL,
                `jk` TEXT DEFAULT NULL,
                `alamat` TEXT DEFAULT NULL,
                `tanggal_perawatan` TEXT DEFAULT NULL,
                `diagnosa` TEXT DEFAULT NULL,
                `keperluan` TEXT DEFAULT NULL,
                `dokter` TEXT DEFAULT NULL,
                `petugas` TEXT DEFAULT NULL
            );");
        } else {
            $this->core->db()->pdo()->exec("CREATE TABLE IF NOT EXISTS `mlite_surat_perawatan` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `nomor_surat` varchar(100) DEFAULT NULL,
                `no_rawat` varchar(100) DEFAULT NULL,
                `no_rkm_medis` varchar(100) DEFAULT NULL,
                `nm_pasien` varchar(100) DEFAULT NULL,
                `tgl_lahir` varchar(100) DEFAULT NULL,
                `umur` varchar(100) DEFAULT NULL,
                `jk` varchar(100) DEFAULT NULL,
                `alamat` varchar(1000) DEFAULT NULL,
                `tanggal_perawatan` varchar(100) DEFAULT NULL,
                `diagnosa` varchar(100) DEFAULT NULL,
                `keperluan` varchar(250) DEFAULT NULL,
                `dokter` varchar(100) DEFAULT NULL,
                `petugas` varchar(100) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
        }

        $return = '6.4.2';
        break;

    case '6.4.2':
        // Release v6.4.3: migrasi farmasi ini dinaikkan ke 6.4.3 sehingga
        // instalasi 6.4.2 ikut tersinkron. Langkahnya idempoten: CREATE TABLE
        // IF NOT EXISTS, penambahan kolom dicek dulu, backfill INSERT IGNORE/
        // OR IGNORE yang dijaga unique key uq_batch, setting dicek dulu. Aman diulang.
        // - Tabel ledger batch `mlite_farmasi_obat_batch` (harga beli + expire per batch).
        // - Kolom harga_beli / no_batch / expire pada penerimaan obat.
        // - Backfill ledger dari stok gudangbarang yang sudah ada.
        $pdoBatch = $this->core->db()->pdo();
        $isSqliteBatch = defined('DBDRIVER') && DBDRIVER == 'sqlite';

        // Instalasi lama bisa belum punya tabel penerimaan obat. Tanpa penjaga,
        // ALTER TABLE di bawah akan melempar exception.
        $adaTabelPenerimaan = false;
        try {
            if ($isSqliteBatch) {
                $cekTabel = $pdoBatch->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'mlite_farmasi_penerimaan_obat'");
            } else {
                $cekTabel = $pdoBatch->query("SHOW TABLES LIKE 'mlite_farmasi_penerimaan_obat'");
            }
            $adaTabelPenerimaan = (bool) $cekTabel->fetchColumn();
        } catch (\Exception $e) {
        }

        if ($isSqliteBatch) {
            $pdoBatch->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_obat_batch` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `kode_brng` TEXT NOT NULL,
                `kd_bangsal` TEXT NOT NULL,
                `no_batch` TEXT NOT NULL DEFAULT '0',
                `no_faktur` TEXT NOT NULL DEFAULT '0',
                `h_beli` REAL NOT NULL DEFAULT 0,
                `expire` TEXT,
                `stok` REAL NOT NULL DEFAULT 0,
                `created_at` TEXT NOT NULL,
                `updated_at` TEXT,
                CONSTRAINT uq_batch UNIQUE (kode_brng, kd_bangsal, no_batch, no_faktur)
            )");
            // Tambah kolom penerimaan bila belum ada (dan tabelnya memang ada)
            if ($adaTabelPenerimaan) {
                try {
                    $cekCol = $pdoBatch->query("PRAGMA table_info(`mlite_farmasi_penerimaan_obat`)")->fetchAll(\PDO::FETCH_ASSOC);
                    $kolomAda = array_column($cekCol, 'name');
                    if (!in_array('harga_beli', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `harga_beli` REAL DEFAULT 0");
                    }
                    if (!in_array('no_batch', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `no_batch` TEXT DEFAULT '0'");
                    }
                    if (!in_array('expire', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `expire` TEXT");
                    }
                } catch (\Exception $e) {
                }
            }
            // Backfill ledger dari stok yang sudah ada
            try {
                $pdoBatch->exec("INSERT OR IGNORE INTO `mlite_farmasi_obat_batch`
                (`kode_brng`, `kd_bangsal`, `no_batch`, `no_faktur`, `h_beli`, `stok`, `created_at`, `updated_at`)
                SELECT g.kode_brng, g.kd_bangsal, g.no_batch, g.no_faktur,
                    COALESCE(NULLIF(d.h_beli, 0), NULLIF(d.dasar, 0), 0),
                    g.stok, datetime('now'), datetime('now')
                FROM gudangbarang g
                LEFT JOIN databarang d ON d.kode_brng = g.kode_brng
                WHERE g.stok <> 0");
            } catch (\Exception $e) {
            }
        } else {
            $pdoBatch->exec("CREATE TABLE IF NOT EXISTS `mlite_farmasi_obat_batch` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `kode_brng` varchar(15) NOT NULL,
                `kd_bangsal` char(5) NOT NULL,
                `no_batch` varchar(30) NOT NULL DEFAULT '0',
                `no_faktur` varchar(30) NOT NULL DEFAULT '0',
                `h_beli` double NOT NULL DEFAULT 0,
                `expire` date DEFAULT NULL,
                `stok` double NOT NULL DEFAULT 0,
                `created_at` datetime NOT NULL,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_batch` (`kode_brng`,`kd_bangsal`,`no_batch`,`no_faktur`),
                KEY `idx_bill_expire` (`kode_brng`,`kd_bangsal`,`expire`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC");
            if ($adaTabelPenerimaan) {
                try {
                    $kolomAda = [];
                    try {
                        $cekCol = $pdoBatch->query("SHOW COLUMNS FROM `mlite_farmasi_penerimaan_obat`")->fetchAll(\PDO::FETCH_ASSOC);
                        $kolomAda = array_column($cekCol, 'Field');
                    } catch (\Exception $e) {}
                    if (!in_array('harga_beli', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `harga_beli` double DEFAULT 0");
                    }
                    if (!in_array('no_batch', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `no_batch` varchar(30) DEFAULT '0'");
                    }
                    if (!in_array('expire', $kolomAda)) {
                        $pdoBatch->exec("ALTER TABLE `mlite_farmasi_penerimaan_obat` ADD COLUMN `expire` date DEFAULT NULL");
                    }
                } catch (\Exception $e) {
                }
            }
            // Backfill ledger dari stok yang sudah ada
            try {
                $pdoBatch->exec("INSERT IGNORE INTO `mlite_farmasi_obat_batch`
                (`kode_brng`, `kd_bangsal`, `no_batch`, `no_faktur`, `h_beli`, `stok`, `created_at`, `updated_at`)
                SELECT g.kode_brng, g.kd_bangsal, g.no_batch, g.no_faktur,
                    COALESCE(NULLIF(d.h_beli, 0), NULLIF(d.dasar, 0), 0),
                    g.stok, NOW(), NOW()
                FROM gudangbarang g
                LEFT JOIN databarang d ON d.kode_brng = g.kode_brng
                WHERE g.stok <> 0");
            } catch (\Exception $e) {
            }
        }

        // Pengaturan "Terapkan Nomor Batch" (default Iya)
        try {
            if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
                $cek = $pdoBatch->prepare("SELECT COUNT(*) FROM mlite_settings WHERE module = 'farmasi' AND field = 'terapkan_no_batch'");
                $cek->execute();
                if (!$cek->fetchColumn()) {
                    $ins = $pdoBatch->prepare("INSERT INTO mlite_settings (module, field, value) VALUES ('farmasi', 'terapkan_no_batch', 'Iya')");
                    $ins->execute();
                }
            } else {
                $pdoBatch->exec("INSERT IGNORE INTO `mlite_settings` (`module`, `field`, `value`) VALUES ('farmasi', 'terapkan_no_batch', 'Iya')");
            }
        } catch (\Exception $e) {}

        $return = '6.4.3';
        break;

    case '6.4.3':
        // Release v6.4.4: skema modul Form RME (rme_pro 1.1). Tabel katalog form dibuat
        // lebih dulu karena migrasi rme_pro mengisinya. Seluruh langkah
        // idempoten: CREATE TABLE IF NOT EXISTS, kolom dicek sebelum ALTER,
        // indeks dan data katalog dilewati bila sudah ada.
        $pdoRme = $this->core->db()->pdo();
        $isSqliteRme = defined('DBDRIVER') && DBDRIVER == 'sqlite';

        if ($isSqliteRme) {
            $pdoRme->exec("CREATE TABLE IF NOT EXISTS `mlite_rme_form` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `kode_form` TEXT NOT NULL,
                `nama_form` TEXT NOT NULL,
                `kategori` TEXT NOT NULL DEFAULT 'Bedah',
                `target_aktor` TEXT NOT NULL DEFAULT 'medis,paramedis',
                `route_manage` TEXT NOT NULL,
                `route_form` TEXT NOT NULL,
                `route_cetak` TEXT DEFAULT NULL,
                `nama_tabel` TEXT DEFAULT NULL,
                `deskripsi` TEXT,
                `catatan` TEXT,
                `status` TEXT DEFAULT '1',
                `urutan` INTEGER DEFAULT '0'
            )");
            $pdoRme->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_rme_form_kode_form` ON `mlite_rme_form` (`kode_form`)");
            $pdoRme->exec("CREATE TABLE IF NOT EXISTS `mlite_rme_unit_form` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `kd_poli` TEXT NOT NULL,
                `form_id` INTEGER NOT NULL,
                `status` TEXT DEFAULT '1'
            )");
            $pdoRme->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_mlite_rme_unit_form_poli_form` ON `mlite_rme_unit_form` (`kd_poli`,`form_id`)");
            $pdoRme->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_rme_unit_form_kd_poli` ON `mlite_rme_unit_form` (`kd_poli`)");
            $pdoRme->exec("CREATE INDEX IF NOT EXISTS `idx_mlite_rme_unit_form_form_id` ON `mlite_rme_unit_form` (`form_id`)");
        } else {
            $pdoRme->exec("CREATE TABLE IF NOT EXISTS `mlite_rme_form` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `kode_form` varchar(50) NOT NULL,
                `nama_form` varchar(150) NOT NULL,
                `kategori` varchar(30) NOT NULL DEFAULT 'Bedah',
                `target_aktor` varchar(100) NOT NULL DEFAULT 'medis,paramedis',
                `route_manage` varchar(100) NOT NULL,
                `route_form` varchar(100) NOT NULL,
                `route_cetak` varchar(100) DEFAULT NULL,
                `nama_tabel` varchar(100) DEFAULT NULL,
                `deskripsi` text DEFAULT NULL,
                `catatan` text DEFAULT NULL,
                `status` varchar(10) DEFAULT '1',
                `urutan` int(11) DEFAULT '0',
                PRIMARY KEY (`id`),
                UNIQUE KEY `kode_form` (`kode_form`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC");
            $pdoRme->exec("CREATE TABLE IF NOT EXISTS `mlite_rme_unit_form` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `kd_poli` varchar(20) NOT NULL,
                `form_id` int(11) NOT NULL,
                `status` varchar(10) DEFAULT '1',
                PRIMARY KEY (`id`),
                UNIQUE KEY `poli_form` (`kd_poli`,`form_id`),
                KEY `form_id` (`form_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC");
        }

        foreach ([BASE_DIR . '/plugins/rme_pro/migration.sql'] as $fileRme) {
            if (is_file($fileRme)) {
                \Systems\Lib\MigrationRunner::run($pdoRme, $fileRme, $isSqliteRme);
            }
        }

        $return = '6.4.4';
        break;
    case '6.4.4':
        // Release v6.4.5: katalog Form RME dilengkapi menjadi 84 formulir,
        // pemetaan unit diisi untuk 25 unit, dan 15 tabel formulir yang belum
        // ikut migrasi awal ditambahkan. Migrasi modul idempoten, jadi aman
        // dijalankan ulang pada instalasi yang sudah punya katalog.
        $pdoKatalog = $this->core->db()->pdo();
        $fileKatalog = BASE_DIR . '/plugins/rme_pro/migration.sql';
        if (is_file($fileKatalog)) {
            \Systems\Lib\MigrationRunner::run($pdoKatalog, $fileKatalog, defined('DBDRIVER') && DBDRIVER == 'sqlite');
        }

        $return = '6.4.5';
        break;
    case '6.4.5':
        // Release v6.4.6: lisensi modul berbayar bertanda tangan (Ed25519)
        // dan penyempurnaan odontogram (no_rawat per kunjungan, catatan /
        // regio peta mukosa). Token lisensi disimpan di mlite_settings
        // (module = settings, field = license) saat dipasang, dan tabel
        // server lisensi dibuat oleh modul licenserver.
        $pdoOdo = $this->core->db()->pdo();
        $isSqliteOdo = defined('DBDRIVER') && DBDRIVER == 'sqlite';
        try {
            $pdoOdo->exec("CREATE TABLE IF NOT EXISTS `mlite_peta_mukosa_rongga_mulut` (
            `no_rawat` varchar(17) NOT NULL,
            `tanggal` datetime NOT NULL,
            `kelainan` text,
            `gambar` text,
            `catatan` text,
            `regio` text,
            `nip` varchar(20) NOT NULL,
            PRIMARY KEY (`no_rawat`),
            KEY `nip` (`nip`),
            CONSTRAINT `mlite_peta_mukosa_rongga_mulut_ibfk_1` FOREIGN KEY (`no_rawat`) REFERENCES `reg_periksa` (`no_rawat`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `mlite_peta_mukosa_rongga_mulut_ibfk_2` FOREIGN KEY (`nip`) REFERENCES `petugas` (`nip`) ON DELETE CASCADE ON UPDATE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=latin1;");
        } catch (\Throwable $e) {}
        try { $pdoOdo->exec("ALTER TABLE `mlite_odontogram` ADD COLUMN `no_rawat` varchar(17) NULL DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $pdoOdo->exec("ALTER TABLE `mlite_peta_mukosa_rongga_mulut` ADD COLUMN `catatan` text NULL"); } catch (\Throwable $e) {}
        try { $pdoOdo->exec("ALTER TABLE `mlite_peta_mukosa_rongga_mulut` ADD COLUMN `regio` text NULL"); } catch (\Throwable $e) {}
        if ($isSqliteOdo) {
            try { $pdoOdo->exec("CREATE INDEX IF NOT EXISTS `mlite_odontogram_no_rawat` ON `mlite_odontogram` (`no_rawat`)"); } catch (\Throwable $e) {}
        } else {
            try { $pdoOdo->exec("ALTER TABLE `mlite_odontogram` ADD KEY `no_rawat` (`no_rawat`)"); } catch (\Throwable $e) {}
        }
        $return = '6.4.6';
        break;
    }

    if (!isset($return) || !$return) {
        $return = '6.4.6';
    }

return $return;
