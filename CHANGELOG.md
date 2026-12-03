# Changelog

## [6.5.2] - 2026-12-03

### Changed
- Thumbnail tema di **Pengaturan → Tampilan Admin** kini memakai tangkapan layar dashboard (`preview.png`), bukan `img/logo.png`. `AdminTheme::available()` memakai `thumb` dari manifest bila berkasnya ada, lalu jatuh ke `preview.png`, dan logo hanya sebagai cadangan terakhir; kartu tema disusun dua kolom dengan pratinjau rasio tetap 16:10 dan tinggi kartu seragam sehingga perbandingan antar tema lebih mudah.
- Tema `admin_modern` **1.1.1** dan `shadcn_ui` **1.2.2** diterbitkan ke katalog lisensi dengan `preview.png` di dalam paket (11 berkas, sha masing-masing `e3f7c358…` dan `776d9300…`). Perubahannya hanya pratinjau dan `manifest.thumb`; tidak ada perubahan kode tema, sehingga pengguna 1.1.0/1.2.1 cukup memasang pembaruan dari Toko.

### Fixed
- `systems/lib/Router.php` membuang prefix direktori admin dari `PATH_INFO` tanpa memastikan letaknya di awal path. Bila `PATH_INFO` sudah relatif terhadap skrip (akses berbentuk `/admin/index.php/settings/...` pada LiteSpeed/rewrite tertentu atau `cgi.fix_pathinfo`), potongan `/admin` yang terpotong justru bagian dari parameter. Akibatnya pemasangan tema lewat **Toko Modul & Tema** gagal dengan notifikasi `[@postTokoinstall_modern] Alamat yang Anda minta tidak ada.` untuk slug `admin_modern` (dan `admin_lite`), karena rute berubah menjadi `settings/tokoinstall_modern`. Prefix kini hanya dibuang bila `PATH_INFO` sama dengan direktori skrip atau diawali `direktori-skrip/`, sehingga rute dan parameternya utuh di semua bentuk URL, termasuk direktori admin yang di-rename dan instalasi di subdirektori.
- `settings.version` di `mlite_db.sql` dinaikkan ke `6.5.2` dan `case '6.5.1'` di `systems/upgrade.php` mengembalikan `6.5.2` (fallback akhir juga `6.5.2`), sehingga workflow Auto Release membuat tag `6.5.2` beserta asetnya pada push ke `master`. Rilis ini tidak membawa perubahan skema.

## [6.5.1] - 2026-12-02

### Fixed
- Bootstrap aplikasi (`systems/Main.php`) kini membuat `tmp/` dan `admin/tmp` bila belum ada. Sebelumnya pembaruan dari 6.4.5 lewat **Pengaturan -> Pembaruan** berhenti di halaman "System Error" karena updater lama membuka `tmp/latest.zip` sebelum foldernya dibuat; folder yang sama dipakai cache tampilan, QR, dan berkas sementara plugin.
- `settings.version` di `mlite_db.sql` dinaikkan ke `6.5.1` dan `case '6.5.0'` di `systems/upgrade.php` mengembalikan `6.5.1` (fallback akhir juga `6.5.1`), sehingga workflow Auto Release membuat tag `6.5.1` beserta asetnya pada push ke `master`. Rilis ini tidak membawa perubahan skema.

### Catatan pembaruan dari 6.4.5
- Updater 6.4.5 berhenti sebelum mengunduh apa pun bila `tmp/` belum ada (`fopen(tmp/latest.zip)`), jadi `mkdir tmp` (atau unggah satu folder kosong `tmp/`) perlu dilakukan sekali sebelum menekan **Update**. Setelah itu pembaruan ke 6.5.0 berjalan normal; 6.5.1 dan seterusnya tidak memerlukannya lagi karena folder dibuat otomatis saat aplikasi dibuka.
- Updater 6.4.5 hanya menyalin `systems/`, `plugins/`, `assets/`, dan `themes/`, lalu mengembalikan `config.php` dan `manifest.json`. Berkas root seperti `index.php`, `tools.php`, dan `.htaccess` tidak ikut diperbarui, termasuk aturan 403 baru pada `tools.php`; setelah pembaruan pertama, salin berkas root dari paket rilis (atau pasang paket built-in/-full) agar seluruh berkas satu versi. Updater 6.5.0 sudah menyalin berkas root tersebut.
- Cadangan sebelum pembaruan tetap dibuat di `backup/<tanggal>/` (`systems`, `plugins`, `assets`, `themes`, `config.php`, `manifest.json`). `vendor/`, `.env`, `systems/data/`, dan `plugins/lisensi/` tidak disentuh, sehingga dependensi dan data pengguna tetap aman.

## [6.5.0] - 2026-12-02

### Added
- Paket portable Windows `mlite-built-in-server-V.<tag>.zip`: runtime PHP 8.3 NTS x64, `vendor/` hasil `composer install --no-dev`, `start.bat`, dan `systems/data/mlite.sdb` siap pakai.
- `windows/php.ini` dan `windows/start.bat`: mengaktifkan `zip`, `fileinfo`, `intl`, `sodium`, dan `opcache`; `curl.cainfo`/`openssl.cafile` menunjuk CA bundle `windows/cacert.pem`; path runtime diberikan absolut lewat `-d`.
- `systems/lib/SqliteImporter.php` dan `tools/build-sqlite.php`: impor `mlite_db.sql` ke SQLite yang dipakai bersama oleh installer dan pembuatan paket.
- `systems/lib/Updater.php` dan `tools/test-updater.php`: validasi entri zip (anti path traversal dan symlink), deteksi folder root, serta penyalinan aman yang mempertahankan `.env`, `config.php`, `php/`, `start.bat`, `vendor/`, dan `systems/data`.
- Workflow rilis: membangun paket built-in, menjalankan smoke test di `windows-latest`, lalu mempublikasikan tiga aset.

### Changed
- Pembaruan otomatis (`Pengaturan -> Pembaruan`) memakai `mlite-<tag>.zip` tanpa vendor, timeout 300 detik, memvalidasi paket, ikut menyalin `index.php`, `tools.php`, `workerman.php`, `.htaccess`, dan aset root, memberi pesan jelas bila ekstensi `zip` mati, serta membersihkan `tmp/update` di semua jalur.
- Installer SQLite memakai kelas bersama; statement berkutip tunggal (modul keuangan) kini ikut terimpor — sebelumnya 5 INSERT gagal.
- Router `tools.php` memblokir `/vendor/`, `/php/`, `/backup/`, `composer.*`, `start.bat`, `*.sql`, `*.log`, `*.ini`, dan `*.pem`.

### Fixed
- Ekstensi `zip` yang belum aktif membuat `ZipArchive` tidak tersedia sehingga pembaruan berhenti fatal.
- Verifikasi HTTPS gagal karena CA bundle tidak dirujuk oleh cURL/OpenSSL.
- `display_errors` aktif dan batas unggah 2 MB pada paket portable.

## [6.4.5] - 2026-12-02

### Changed
- Aset rilis: workflow Auto Release kini juga mengunggah `mlite-<tag>-full.zip` yang sudah memuat `vendor/` hasil `composer install --no-dev`, sehingga pengguna tanpa composer bisa langsung memakainya. Kedua paket memakai prefiks `mlite-<tag>/` yang sama.
- Rilis 6.4.5: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.5`, `case '6.4.4'` di `systems/upgrade.php` mengembalikan `6.4.5` (fallback akhir juga `6.4.5`), sehingga workflow Auto Release membuat tag `6.4.5` beserta aset `mlite-6.4.5.zip` pada push ke `master`. Rilis ini tidak membawa perubahan skema; isinya guard CI `.env` dan langkah aset pada workflow rilis.

## [6.4.4] - 2026-11-29

### Added
- Lisensi modul berbayar: `systems/lib/License.php` memverifikasi token bertanda tangan Ed25519 (`MLITE1.<payload>.<signature>`) secara lokal, tanpa panggilan jaringan saat halaman dirender. Payload memuat daftar modul, paket/seat, domain, dan masa berlaku. Kode validasi lama tetap didukung, kini di-cache 24 jam dengan masa tenggang 14 hari.
- Gate modul: `systems/Admin::loadModule()` menolak modul yang `Info.php`-nya memakai `'requires' => true` bila direktori modul tidak tercantum di lisensi (HTTP 403, halaman "Lisensi Diperlukan"). `plugins/modules` juga menolak aktivasi modul tersebut.
- Penerbit lisensi: `systems/lib/LicenseIssuer.php` dipakai server lisensi (tenant, terbit/perpanjang/cabut token, pengingat email H-30/H-7) untuk menandatangani token yang beredar.
- Harga modul berbayar: katalog modul pada server lisensi membaca `pricing` dari `tmp/license-releases/<slug>/module.json` dan ikut menandatanganinya di `license-api/modules.json`, lalu panel klien (**Pengaturan → Modul Berbayar**) menampilkan harga bulanan dan tahunan beserta diskonnya.
- Odontogram: tampilan interaktif baru (SVG per permukaan gigi, 40+ kondisi/tindakan, edit kondisi & catatan langsung, peta mukosa rongga mulut, dan tab OHIS) dipasang di `igd`, `dokter_igd`, `dokter_ralan`, `rawat_jalan`, dan `oral_diagnostic`, lengkap dengan endpoint `odontogramupdatecatatan` dan `petamukosa*`.
- Peta mukosa rongga mulut: kolom `catatan` dan `regio` ditambahkan pada `mlite_peta_mukosa_rongga_mulut` dan dipakai halaman peta mukosa; `mlite_odontogram` menyimpan `no_rawat` per kunjungan.

### Changed
- Hook event: `systems/lib/Event.php` menambah `Event::render()` untuk menampilkan keluaran event di template. Hook `igd.form_script`, `dokter_igd.form_script` (peta `window.mliteFormHooks` berisi URL form + placeholder `__NO_RAWAT__`), `igd.triase_actions`, `dokter_igd.soap_actions`, `rawat_jalan.form_actions`, `<modul>.persetujuan_umum_link`, `pasien.dropdown_menu`, dan hook riwayat perawatan pasien disediakan bagi modul. Tautan formulir yang tadinya hardcoded di `igd`, `dokter_igd`, `rawat_jalan`, `rawat_inap`, dan `oral_diagnostic` dihapus, sehingga plugin gratis tidak lagi bergantung pada modul berbayar.
- Rilis 6.4.4: `settings.version` di `mlite_db.sql` dinaikkan ke `6.4.4`, `case '6.4.3'` di `systems/upgrade.php` mengembalikan `6.4.4` (fallback akhir juga `6.4.4`), sehingga workflow Auto Release membuat tag `6.4.4` dan GitHub Release `v6.4.4` pada push ke `master`.
- Skema odontogram: `mlite_odontogram.no_rawat` dan kolom `catatan`/`regio` pada `mlite_peta_mukosa_rongga_mulut` ditambahkan ke `mlite_db.sql` serta migrasi `case '6.4.3'`; migrasinya idempoten dan punya cabang SQLite sendiri agar tabel peta mukosa tetap terbentuk.

### Removed
- Katalog `mlite_rme_form` / `mlite_rme_unit_form` tidak lagi disertakan di `mlite_db.sql`. Modul Rekam Medis Pro bersifat berbayar dan kodenya berada di luar repo ini, sehingga tabel maupun isi katalognya dibuat oleh migrasi modul saat modul diaktifkan.
- Sisa modul dev-rsgm yang tidak dipakai lagi dihapus: `plugins/monitoring_suhu` dan `plugins/sirs` beserta tabel `mlite_monitoring_suhu_*` di `mlite_db.sql` dan rujukan migrasinya di `systems/upgrade.php`.

### Fixed
- Installer: konversi tipe pada jalur SQLite kini memakai batas kata dan urutan tipe terpanjang lebih dulu, sehingga `DATETIME`/`TIMESTAMP` tidak lagi menjadi `TEXTTEXT`/`CURRENT_TEXTSTAMP` (yang membuat tabel gagal dibuat) dan tabel dengan kolom `ENUM` bernilai bertanda kurung ikut terbentuk.
- Upgrade: `case '6.4.3'` kini memakai DDL SQLite untuk `mlite_peta_mukosa_rongga_mulut`; sebelumnya hanya ada DDL MySQL (`ENGINE`, `KEY`) di dalam `try/catch` sehingga tabel gagal dibuat tanpa suara pada instalasi SQLite.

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
