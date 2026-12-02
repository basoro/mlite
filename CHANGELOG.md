# Changelog

## [6.4.6] - 2026-11-29

### Added
- Lisensi modul berbayar: `systems/lib/License.php` memverifikasi token bertanda tangan Ed25519 (`MLITE1.<payload>.<signature>`) secara lokal, tanpa panggilan jaringan saat halaman dirender. Payload memuat daftar modul, paket/seat, domain, dan masa berlaku. Kode validasi lama tetap didukung, kini di-cache 24 jam dengan masa tenggang 14 hari.
- Gate modul: `systems/Admin::loadModule()` menolak modul yang `Info.php`-nya memakai `'requires' => true` bila direktori modul tidak tercantum di lisensi (HTTP 403, halaman "Lisensi Diperlukan"). `plugins/modules` juga menolak aktivasi modul tersebut.
- Server lisensi: `plugins/licenserver` (tenant, terbit/perpanjang/cabut token, pengingat email H-30/H-7), `systems/lib/LicenseIssuer.php`, `tools/license.php`, dan `tools/license-reminder.php`.
- Harga modul berbayar pada katalog: `plugins/licenserver` membaca `pricing` dari `tmp/license-releases/<slug>/module.json` (kini lewat `Release::moduleMeta`) dan ikut menandatanganinya di `license-api/modules.json`, lalu panel klien (**Pengaturan → Modul Berbayar**) menampilkan harga bulanan dan tahunan beserta diskon. Halaman detail tenant server lisensi juga menampilkan panel **Harga Modul** dengan total bulanan/tahunan. Tarif awal: `foo` Rp 1.000/bulan, `rme_pro` Rp 250.000/bulan; keduanya Rp 10.000 dan Rp 2.500.000 per tahun (diskon 2 bulan).
- Odontogram: tampilan interaktif baru (SVG per permukaan gigi, 40+ kondisi/tindakan, edit kondisi & catatan langsung, peta mukosa rongga mulut, dan tab OHIS) dipasang di `igd`, `dokter_igd`, `dokter_ralan`, `rawat_jalan`, dan `oral_diagnostic`, lengkap dengan endpoint `odontogramupdatecatatan` dan `petamukosa*`.
- Riwayat perawatan pasien menampilkan formulir RME yang terisi pada tiap kunjungan (kode, nama, kategori, jumlah isian) beserta status TTE (Terverifikasi / Kedaluwarsa / Belum TTE), jumlah koreksi, penanda formulir dibatalkan, dan tautan buka formulir, dokumen, PDF, serta tombol "Isi / Kelola di Lembar Kerja RME". Bagian ini disediakan `plugins/form_rme` lewat hook `pasien.riwayat_perawatan_summary` dan `pasien.riwayat_perawatan_visit`, sehingga `plugins/pasien` tetap berjalan tanpa modul berbayar tersebut. Respons API `admin/api/pasien/riwayatperawatan/{no_rkm_medis}` ikut dilengkapi lewat hook `pasien.riwayat_perawatan_api`: `summary.total_rme_terisi`, `rme_count`, `rme_forms`, dan `url_lembar_kerja` per kunjungan (tidak aktif saat `detail=false`).

### Changed
- Rekam Medis Pro 2.0: slug modul `form_rme` diganti `rme_pro` (nama modul di `Info.php` menjadi "Rekam Medis Pro"). Seluruh rute, namespace (`Plugins\Rme_Pro`), URL `url([ADMIN, 'rme_pro', ...])`, path aset, dan referensi di `systems/lib/RmeService.php`, `systems/lib/RmeFormRevision.php`, `assets/jscripts/soap_revision.js`, serta `systems/upgrade.php` ikut disesuaikan. Alias rute lama `update_bmt` dihapus. Lisensi hanya menerima slug `rme_pro`, sehingga token terbitan lama tidak lagi membuka modul ini. Tabel formulir juga memakai prefiks baru `mlite_rme_*` (dulu `rm_*`) beserta view `ans4_rencana_anestesi` / `ans6_status_post_anestesi` yang menunjuk tabel baru; `mlite_db.sql` hanya memuat katalog `mlite_rme_form` / `mlite_rme_unit_form`, sedangkan seluruh tabel formulir dibuat oleh `plugins/rme_pro/migration.sql` saat modul diaktifkan.
- Form RME 1.3: prefiks `rsgm`/`rsgmgha` dihapus dari modul sehingga tidak lagi memakai branding satu rumah sakit — kelas CSS/JS menjadi `rme-*`, global `window.RmeSoapRevision`, nama instansi dan logo diambil dari `settings.nama_instansi`/`settings.logo`, kode dokumen menjadi `RM/...`, dan hook dropdown pasien dinamai ulang menjadi `pasien.dropdown_menu` (pemanggil di `igd`, `rawat_jalan`, `rawat_inap`, `dokter_ralan`, `dokter_igd`, `dokter_ranap`, `oral_diagnostic` ikut diperbarui).
- Form RME: ditandai `'requires' => true` dan versi modul dinaikkan ke 1.2 sebagai modul berbayar pertama. Integrasinya ke plugin lain memakai hook `Systems\Lib\Event` (`pasien.dropdown_menu`), sehingga plugin gratis tidak perlu diubah.
- TTE Form RME: modal TTE (tampilan `modal-tte-center` dari dev-rsgm) kini memakai jalur TTE bawaan mLITE, yaitu `Plugins\Esignature\Admin::postSaveSignature()`. Verifikasi memakai passphrase pribadi per pengguna (bukan kata sandi akun), salah 5 kali mengunci penandatanganan 15 menit, dan TTE disimpan di `mlite_esignatures` tanpa berkas gambar. Endpoint `form_rme/tteverifysave` menjadi proxy ke plugin E-Signature dan membalas HTTP 503 bila plugin tersebut tidak aktif.
- TTE Form RME: modal memeriksa status passphrase pengguna lewat endpoint `form_rme/ttepassphrasestatus`. Bila passphrase belum diatur, modal menampilkan peringatan berisi tautan Profil › Passphrase TTE, kolom passphrase dinonaktifkan, dan tombol verifikasi tidak dapat ditekan.
- Form RME: helper revisi `assets/jscripts/soap_revision.js` (854 baris) dan gayanya `plugins/form_rme/assets/css/soap_revision.css` dipindahkan dari dev-rsgm, lalu dimuat otomatis oleh `form_rme::getJs()` hanya saat modul aktif. Badge "Dikoreksi (Nx)", tooltip "Semula → Menjadi", penanda "TTE Kedaluwarsa", dan modal timeline koreksi kini berfungsi memakai endpoint `form_rme/soaphistory` dan `rmehistory`; sebelumnya tombol tersebut tidak bereaksi karena tidak ada handler JS di master.
- Hook event untuk aksi klinis Form RME: `igd.form_script`, `dokter_igd.form_script` (peta `window.mliteFormHooks` berisi URL form + placeholder `__NO_RAWAT__`), `igd.triase_actions`, `dokter_igd.soap_actions`, `rawat_jalan.form_actions`, dan `<modul>.persetujuan_umum_link`. `systems/lib/Event.php` menambah `Event::render()` untuk menampilkan keluaran event di template. Modul Form RME mendaftarkan seluruh hook tersebut; tautan `form_rme` yang tadinya hardcoded di `igd`, `dokter_igd`, `rawat_jalan`, `rawat_inap`, dan `oral_diagnostic` dihapus, sehingga plugin itu tidak lagi bergantung pada modul berbayar.
- Rilis 6.4.6: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.6`, `case '6.4.5'` ditambahkan di `systems/upgrade.php`, dan fallback akhir mengembalikan `6.4.6`.
- Skema odontogram: `mlite_odontogram.no_rawat` dan kolom `catatan`/`regio` pada `mlite_peta_mukosa_rongga_mulut` ditambahkan ke `mlite_db.sql` serta migrasi `case '6.4.5'` (idempoten untuk MySQL dan SQLite).

### Removed
- Sisa modul dev-rsgm yang tidak dipakai lagi dihapus: `plugins/monitoring_suhu` dan `plugins/sirs` beserta tabel `mlite_monitoring_suhu_*` di `mlite_db.sql` dan rujukan migrasinya di `systems/upgrade.php`.

## [2026-04-07]

### Added
- VClaim: Tambah alur pembaruan tanggal-pulang SEP (endpoint baru `updatetglplg2`) + modal UI `plugins/vclaim/view/admin/sep_pulang.html`.
- VClaim: Tambah endpoint `spridata` untuk mengambil detail SPRI berdasarkan `no_surat` (dipakai untuk memuat data ke form).
- VClaim: Tambah aksi Update/Delete SPRI dari form SPRI (menggunakan endpoint update & delete VClaim).
- VClaim: Tambah aksi Update/Delete Kontrol dari form Kontrol (menggunakan endpoint update & delete VClaim).
- VClaim: Tambah menu SEP Internal di menu.

### Changed
- VClaim: Tambah tombol “Pulang” di riwayat SEP (ditampilkan untuk `jnsPelayanan == 1`) dan muat modal tanggal-pulang.
- VClaim: Perbaiki alur input SEP (isi otomatis No. MR dari data peserta, buat otomatis No. Rujukan saat kosong, dan izinkan klik No. SEP di riwayat untuk mengisi No. Rujukan).
- VClaim: Perbarui permintaan tanggal-pulang menggunakan HTTP `PUT` (bukan `DELETE`) dan terima nilai dari input.
- VClaim: Tingkatkan UX SPRI (tambah field No Surat + mode Update/Delete setelah memilih item, dan buat baris No Rawat bisa diklik untuk memuat data ke form).

### Fixed
- VClaim: Perkuat penanganan pesan kesalahan saat respons BPJS null/tidak valid (fallback ke “Unknown error”).
- VClaim: Perbaiki kesalahan kecil dan pengutipan token sesi di beberapa URL AJAX (mis. label “Faskes” dan pengutipan token).

## [6.4.5] - 2026-11-29

### Added
- Form RME: katalog `mlite_rme_form` kini berisi seluruh 84 formulir (sebelumnya hanya 2) beserta pemetaan `mlite_rme_unit_form` untuk 25 unit (UGD, RANAP, poliklinik gigi, bedah, penunjang), sehingga formulir muncul di dropdown pasien.
- Form RME: 15 tabel formulir (`rm_rj03_*`, `rm_rj04_*`, `rm_ri04_*`, `rm_ri05a_*`, `rm_ri05c_*`, `rm_ri06a_*`, `rm_ri07_*`, `rm_ringkasan_*`, `rm_rj_asesmen_jatuh_nyeri_anak`, `rm_surat_pengantar_ranap`, `rm_surat_pernyataan_jaminan_biaya`, `rm_formulir_rujukan_rs`, `rm_general_consent_ranap`, `rm_kriteria_masuk_keluar_icu`, `rm_lampiran_stabilisasi_pasien`) ditambahkan ke migrasi modul dan `mlite_db.sql`.
- Upgrade: `case '6.4.4'` di `systems/upgrade.php` menjalankan ulang migrasi Form RME untuk mengisi katalog dan pemetaan unit pada instalasi lama (MySQL dan SQLite).

### Changed
- Rilis 6.4.5: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.5`, dan fallback akhir `systems/upgrade.php` mengembalikan `6.4.5`.

## [6.4.4] - 2026-11-29

### Added
- Form RME: tabel `rm_*` (form_rme 1.1) dan katalog `mlite_rme_form` / `mlite_rme_unit_form` kini ada di `mlite_db.sql`, sehingga instalasi baru (MySQL maupun SQLite) langsung siap memakai modul Form RME.
- Monitoring Suhu: tabel `mlite_monitoring_suhu_*` (monitoring_suhu 1.1) ditambahkan ke `mlite_db.sql`.
- Upgrade: `case '6.4.3'` di `systems/upgrade.php` menerapkan migrasi `plugins/form_rme/migration.sql` dan `plugins/monitoring_suhu/migration.sql` pada instalasi lama (MySQL dan SQLite), termasuk view `ans4_rencana_anestesi` / `ans6_status_post_anestesi` dan data katalog form.

### Changed
- Rilis 6.4.4: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.4`, dan fallback akhir `systems/upgrade.php` mengembalikan `6.4.4`.

### Fixed
- Modul: aktivasi `form_rme` dan `monitoring_suhu` kini berjalan di SQLite. Logika penerjemah migrasi dipindah ke kelas bersama `systems/lib/MigrationRunner.php`, dipakai oleh `install()` kedua modul, `_ensureTables()` monitoring suhu, dan `case '6.4.3'` di `upgrade.php`.
- Form RME: `plugins/form_rme/migration.sql` kini juga membuat tabel katalog `mlite_rme_form` dan `mlite_rme_unit_form` sehingga aktivasi modul tidak lagi bergantung pada dump instalasi.
- MySQL: `install.php` dan migrasi `case '6.4.3'` kini membuat tabel formulir RME berkolom ratusan `TEXT` pada MySQL 5.7 dengan `innodb_strict_mode` aktif (sebelumnya gagal "Row size too large"). Impor memakai mode longgar seperti database pengembangan, dan pada upgrade nilai sesi semula dikembalikan.
- Installer: konversi tipe pada jalur SQLite kini memakai batas kata dan urutan tipe terpanjang lebih dulu, sehingga `DATETIME`/`TIMESTAMP` tidak lagi menjadi `TEXTTEXT`/`CURRENT_TEXTSTAMP` (yang membuat tabel gagal dibuat) dan tabel dengan kolom `ENUM` bernilai bertanda kurung ikut terbentuk.

## [6.4.3] - 2026-11-26

### Changed
- Rilis 6.4.3: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.3` sehingga workflow Auto Release membuat tag `6.4.3` dan GitHub Release `v6.4.3` pada push ke `master`.
- Upgrade: `case '6.4.2'` di `systems/upgrade.php` sekarang mengembalikan `6.4.3` (fallback akhir juga `6.4.3`), agar instalasi 6.4.2 ikut naik lewat menu Pembaruan.
- Farmasi: migrasi ledger batch & pengaturan "Terapkan Nomor Batch" diselaraskan ke 6.4.3; seluruh langkah tetap idempoten sehingga aman dijalankan ulang pada instalasi 6.4.2.

### Fixed
- Upgrade: case `6.3.3`–`6.3.5` kini punya cabang SQLite sehingga tabel clinical pathway dan billing terbentuk pada instalasi SQLite, tidak lagi gagal karena sintaks MySQL (`AUTO_INCREMENT`, `ENGINE`, `KEY`).
- Upgrade: case `4.1.5`–`5.3.0` melewati migrasi khusus MySQL saat driver SQLite (versi tersebut memang tidak pernah berjalan di SQLite).

## [2026-04-08]

### Changed
- VClaim: Perubahan header dan body request pada aproval SEP 