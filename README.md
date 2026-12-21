<p align="right">
    <b>Codename: Sabrina</b><br>
</p>

# mLITE

mLITE adalah alternatif ringan dan aman untuk Sistem Informasi Kesehatan agar bisa dijalankan via Mobile / Browser. mLITE dibangun dari awal dengan berfokus pada kesederhanaan - programer pemula pun dapat membuat Module-Modul sendiri. Ini karena mLITE menerapkan sistem dan arsitektur aplikasi yang sangat mudah dalam bentuk Kerangka Kerja Mandiri (Independent Framework).

Oh iya, mLITE memiliki panduan pemasangan yang sangat mudah juga. Hanya perlu 1 langkah penyesuaian. Segera setelah anda menyalin file-file ke komputer / server dan pengaturan selesai, mLITE siap digunakan! Proses pemasangan bahkan tidak membutuhkan waktu sebanyak yang diperlukan untuk menyalin file-filenya ;-)

Panel kontrol dan tampilan default sepenuhnya responsif, yang membuatnya dapat diakses dari perangkat mobile apa pun, bahkan di ponsel, berkat kerangka kerja CSS yang digunakan - Bootstrap. Setiap modul dapat menyesuaikan dengan CSS nya sendiri.

Masih banyak fitur-fitur tersembunyi untuk kebutuhan pengembangan. Silahkan jelajahi!!

## Kebutuhan Sistem

Persyaratan sistem untuk mLITE  sangat sederhana, sehingga setiap server modern sudah cukup. Berikut persyaratan minimal yang diperlukan

- Apache 2.2+ dengan `mod_rewrite` atau Nginx
- PHP versi 7.4 - 8.3+
- MySQL atau MariaDB

Konfigurasi PHP harus memiliki ekstensi berikut:

- dom
- gd
- mbstring
- pdo
- zip
- cURL
- openssl
- fileinfo
- intl

## Pemasangan

### Pemasangan menggunakan composer.

1. Install composer di server/PC dan jalankan perintah composer untuk pemasangan paket utama dan independensi

```
$ composer create-project basoro/mlite
```

1. Buat folder `uploads`, `tmp/` dan `admin/tmp`. Beberapa server mungkin memerlukan izin tambahan `chmod 777` untuk direktori dan file tersebut.
2. Salin `.env.example` menjadi `.env` (`cp .env.example .env`), lalu sesuaikan pengaturan di dalamnya.
3. Buat database baru di MySQL/MariaDB dan import file `mlite_db.sql`
4. Buka browser Anda dan navigasikan ke alamat tempat file mLITE berada.
5. Silahkan login dengan Username: admin dan Password: admin

### Pemasangan Manual

1. Unduh versi terbaru \[mLITE] (<https://github.com/basoro/mlite>).
2. Ekstrak semua file dari paket terkompresi dan kemudian transfer ke direktori lokal atau server. Biasanya, file diunggah ke `www`, ` htdocs` atau `public_html`.
3. Install composer di server/PC dan jalankan perintah composer untuk pemasangan independensi

```
$ composer install
```

1. Buat folder `uploads`, `tmp/` dan `admin/tmp`. Beberapa server mungkin memerlukan izin tambahan `chmod 777` untuk direktori dan file tersebut.
2. Salin `.env.example` menjadi `.env` (`cp .env.example .env`), lalu sesuaikan pengaturan di dalamnya.
3. Buat database baru di MySQL/MariaDB dan import file `mlite_db.sql` (tambahkan sql-mode = '' pada my.cnf atau jalankan perintah berikut)

```
$ sed -i "/user=mysql/a sql-mode = ''" /etc/my.cnf
```

1. Buka browser Anda dan navigasikan ke alamat tempat file mLITE berada.
2. Silahkan login dengan Username: admin dan Password: admin

### Pemasangan menggunakan docker.

1. Download file release terbaru \[mLITE] atau lakukan git clone.

```
$ git clone https://github.com/basoro/mlite.git
```

Salin `docker/.env.example` menjadi `docker/.env` (`cp docker/.env.example docker/.env`), lalu sesuaikan environment variable di dalamnya seperti port APP dan MySQL dari default ke port yang anda inginkan (atau biarkan default saja). Default-nya memakai SQLite dengan data di bind mount `../` (host). Bila folder proyek dimiliki UID/GID selain 1000, isi `PHP_FPM_UID` dan `PHP_FPM_GID` (Linux: `id -u` dan `id -g`) agar PHP-FPM dapat menulis `uploads/`, `backups/`, `systems/data/`, dan `tmp/`.

1. Jalankan perintah docker-compose

```
$ cd mlite/docker && docker-compose build && docker-compose up -d
```

1. Buka browser Anda dan navigasikan ke alamat URL\_ADDRESS:8088.
2. Silahkan login dengan Username: admin dan Password: admin

### Pemasangan portable Windows (built-in server)

Paket `mlite-built-in-server-V.<versi>.zip` sudah berisi runtime PHP 8.3 untuk Windows, `vendor/`, dan database SQLite siap pakai, sehingga tidak perlu composer atau web server terpisah.

1. Unduh paket dari [halaman rilis](https://github.com/basoro/mlite/releases), lalu ekstrak ke folder tanpa spasi, misalnya `C:\mlite`.
2. Jalankan `start.bat`. Server berjalan di `http://127.0.0.1:8000` dan browser terbuka otomatis.
3. Login dengan `admin` / `admin`, lalu segera ganti kata sandi.

Catatan:

- Port dapat diganti, misalnya `start.bat 8080`.
- `php\php.ini` sudah mengaktifkan `zip`, `openssl`, `curl`, `gd`, `mbstring`, `intl`, `fileinfo`, dan `opcache`, dengan CA bundle di `php\extras\ssl\cacert.pem`, sehingga cek/unduh pembaruan lewat HTTPS berjalan tanpa pengaturan tambahan.
- `php -S` berjalan satu proses; paket ini cocok untuk 1-5 pengguna. Untuk produksi gunakan Linux dengan nginx/Apache.
- Websocket Workerman tidak didukung di Windows karena membutuhkan `pcntl`.
- Pembaruan lewat **Pengaturan -> Pembaruan** mengunduh paket sumber tanpa `vendor/`; `vendor/` yang sudah ada dipertahankan. Bila fitur PDF/email membutuhkan dependensi baru, unduh paket built-in versi terbaru.
- Pengguna paket built-in 6.3.0: pembaruan otomatis lama belum bisa berjalan karena ekstensi `zip` belum aktif. Unduh paket 6.5.0 atau lebih baru, ganti folder `php/` dan `start.bat`, dan jangan menyentuh `.env` atau `systems/data/`.
- Instalasi 6.4.5 atau lebih lama: buat folder `tmp/` lebih dulu (`mkdir tmp`) karena updater lama gagal sebelum mengunduh bila folder itu belum ada. Updater lama juga tidak menyalin berkas root (`index.php`, `tools.php`, `.htaccess`), jadi salin berkas tersebut dari paket rilis setelah pembaruan pertama. Versi 6.5.1 dan seterusnya membuat `tmp/` otomatis dan ikut memperbarui berkas root.

## Menjalankan Websocket (workerman.php)

mLITE mendukung update data secara realtime antar klien (misalnya daftar antrian/display di beberapa tab atau monitor sekaligus) dan notifikasi suara resep. Fitur ini berjalan di atas server websocket [Workerman](https://www.workerman.net/) yang disediakan dalam file `workerman.php` pada folder root, mendengarkan di port **3892**.

### Prasyarat

- Dependensi workerman sudah termasuk di `composer.json` (`workerman/workerman`). Jalankan `composer install` bila vendor belum ada.
- Ekstensi PHP `pcntl` (dan `posix`) untuk mode daemon — tersedia bawaan pada Linux/macOS. **Windows tidak didukung** karena `pcntl` tidak tersedia.
- Port **3892** terbuka di firewall server Anda, karena diakses langsung oleh browser.

### Menjalankan server

Dari folder root mLITE:

```
$ php workerman.php start        # jalankan di foreground (untuk uji coba)
$ php workerman.php start -d     # jalankan sebagai daemon (untuk produksi)
$ php workerman.php status       # cek status worker
$ php workerman.php restart      # restart setelah perubahan konfigurasi
$ php workerman.php stop         # hentikan server
```

Saat klien terhubung/terputus, IP klien akan tercetak di layar (mode foreground) atau dicatat ke file log `vendor/workerman/workerman.log` (mode daemon).

### Mengaktifkan fitur di panel admin

1. Masuk ke panel admin → menu **Pengaturan** → tab **Umum**.
2. Setel **Websocket** menjadi **Ya** (default-nya `tidak`, sehingga fitur realtime & suara nonaktif sampai diaktifkan).
3. Isi **Websocket proxy** hanya jika mLITE diakses di belakang reverse proxy HTTPS (misalnya `wss://domain-anda/ws` yang di-proxy ke port 3892). Biarkan kosong jika diakses langsung, maka browser akan mencoba `wss://<host>:3892` secara otomatis.

### Menghubungkan sisi klien

Setiap modul admin memuat JavaScript realtime dari `plugins/<modul>/js/admin/<modul>.js`. Saat setting websocket aktif, skrip akan terhubung ke `URL_WEBSOCKET`, memuat ulang tampilan ketika menerima pesan `action: simpan`, membunyikan suara `assets/sound/alarm.mp3` untuk resep baru dari modul dokter, serta mengirim pesan `action: simpan` ke semua klien setiap kali data disimpan/dihapus. File suara yang tersedia: `success.mp3`, `error.mp3`, dan `alarm.mp3` di folder `assets/sound/`.

### Verifikasi & pemecahan masalah

- Jalankan `php workerman.php status` — worker harus berstatus `running`.
- Buka `wss://<host>:3892` dari DevTools browser (tab Network) untuk memastikan port terjangkau.
- Jika tidak ada update realtime: pastikan setting **Websocket** = `Ya` dan URL pada `websocket_proxy` sesuai (harus diawali `wss://` jika halaman dibuka via HTTPS).
- Jika server memerlukan SSL sendiri, lebih mudah me-proxy-nya lewat nginx/Apache (isi `websocket_proxy`) daripada mengonfigurasi TLS di workerman.

## Catatan:

Untuk setiap kali update, silahkan jalankan perintah

```
$ composer update
```

Ini untuk menambahkan dependensi baru pada aplikasi

## Peringatan!

- Untuk pengguna Apache, pastikan file `.htaccess` juga ada di server. Tanpanya mLITE tidak akan berfungsi.
- Untuk pengguna Nginx, tambahkan konfigurasi berikut di pengaturan nginx.conf (atau sejenisnya)

```bash
location  / {
    index  index.php;
    if (!-e $request_filename) {
        rewrite / /index.php last;
    }
}

location ^~ /systems/data/ {
    deny all;
    return 403;
}

# Larangan eksekusi script di folder konten pengguna & aset statis
# (harus berada sebelum location ~ \.php$)
location ~* ^/(uploads|assets)/.*\.(php[0-9]*|phtml|phar|pl|py|cgi|sh|shtml|asp|aspx|jsp|exe)$ {
    deny all;
    return 403;
}

location ~* \.(sdb|txt|env|md)$ {
    deny all;
    return 403;
}

location  /admin {
    index index.php;
    try_files $uri $uri/ /admin/index.php?$args;
}
```

Jika ada didalam folder, misalnya `lite`

```bash
location  /lite {
    index  index.php;
    if (!-e $request_filename) {
        rewrite / /lite/index.php last;
    }
}

location ^~ /lite/systems/data/ {
    deny all;
    return 403;
}

location ~* \.(sdb|txt|env|md)$ {
    deny all;
    return 403;
}

location  /lite/admin {
    index index.php;
    try_files $uri $uri/ /lite/admin/index.php?$args;
}
```

Untuk masuk ke panel administrasi, tambahkan `/admin/` di akhir URL.

#### Login: `admin` Kata sandi: `admin`

Ini harus diubah segera setelah login untuk alasan keamanan. Juga dapat mengganti nama direktori dengan panel administrasi.  (Anda perlu mengubahnya pada `config.php` atau `.env`)

## Demo

Untuk Demo dan Info lebih lanjut di <https://mlite.id>
