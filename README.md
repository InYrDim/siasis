# SiAsis — Sistem Antrean Asistensi Mata Kuliah

Aplikasi web sederhana untuk mengelola jadwal dan antrean asistensi mata kuliah berbasis PHP native (PDO), Nginx, MySQL, dan MinIO yang dijalankan menggunakan Docker Compose. Portainer disertakan untuk memantau container.

## Arsitektur Layanan

| Service | Image | Port |
| --- | --- | --- |
| `nginx` | `nginx:alpine` | `8080` (host) -> `80` |
| `php` | `php:8.4-fpm` (build `./php`, ekstensi `pdo_mysql`) | `9000` (hanya internal) |
| `db` | `mysql:8.4` | `3306` (hanya internal) |
| `minio` | `cgr.dev/chainguard/minio:latest` | `9000` (hanya internal) |
| `portainer` | `portainer/portainer-ce:lts` | `9443` (host) -> `9443`, HTTPS |

Service `nginx`, `php`, `db`, dan `minio` berada di jaringan `asistensi_net`. Service `portainer` berada di jaringan terpisah `admin_net` dan mengakses Docker Engine lewat `/var/run/docker.sock`.

## Struktur Folder

```text
.
├── .env.example
├── .gitignore
├── README.md
├── compose.yaml
├── db
│   └── init.sql
├── docs
│   ├── bukti
│   │   └── .gitkeep
│   ├── pengujian
│   │   ├── uji_deployment
│   │   ├── uji_fungsi
│   │   └── uji_presistensi-data
│   └── project
│       ├── P13_PTIK-B_Kelompok 3_SiAsis.pdf
│       └── P13_PTIK-B_Kelompok_3_SiAsis.md
├── nginx
│   └── default.conf
├── php
│   ├── Dockerfile
│   ├── composer.json
│   ├── composer.lock
│   └── uploads.ini
└── src
    ├── asisten
    │   └── index.php
    ├── assets
    │   └── style.css
    ├── config
    │   └── database.php
    ├── includes
    │   └── helpers.php
    └── index.php
```

## Mulai Cepat

1. Salin berkas contoh environment menjadi `.env`:
   ```bash
   cp .env.example .env
   ```
2. Ubah nilai password (`DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MINIO_ROOT_USER`, dan `MINIO_ROOT_PASSWORD`) di dalam berkas `.env`.
3. Bangun dan jalankan seluruh container di latar belakang:
   ```bash
   docker compose up -d --build
   ```
4. Pastikan seluruh layanan berjalan dan sehat:
   ```bash
   docker compose ps
   ```
5. Buka aplikasi melalui peramban di `http://localhost:8080`.
6. Buka Portainer di `https://localhost:9443`, lalu buat akun admin (password minimal 12 karakter). Peringatan sertifikat wajar karena Portainer memakai sertifikat self-signed. Bila diminta setup token, ambil dari:
   ```bash
   docker compose logs portainer
   ```

## Akses MinIO dari PHP

Image `php` memasang AWS SDK for PHP v3 lewat Composer di `/var/www/vendor` (bukan di `src/`, karena `/var/www/html` ditimpa bind mount). Muat dengan `require '/var/www/vendor/autoload.php';`, lalu buat klien S3 dari environment:

```php
$s3 = new Aws\S3\S3Client([
    'version' => 'latest',
    'region' => 'us-east-1',
    'endpoint' => getenv('S3_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'credentials' => ['key' => getenv('S3_KEY'), 'secret' => getenv('S3_SECRET')],
]);
```

Batas unggah PHP (`upload_max_filesize`, `post_max_size`) diatur 3M di `php/uploads.ini`, sama dengan `client_max_body_size` Nginx. Setelah mengubah `php/composer.json`, perbarui lock file dan bangun ulang image:

```bash
docker run --rm -v "$PWD/php:/app" -w /app composer:2 update --no-install
docker compose up -d --build php
```

## Test Otomatis Uji Fungsi

Folder `tests/` berisi test black-box HTTP (PHPUnit) untuk butir TF-01 sampai TF-13 pada lembar uji fungsi TP-01 sampai TP-05 pada lembar uji persistensi, dan D-01 sampai D-15 pada daftar periksa deployment. Test mengirim request ke stack yang sedang berjalan seperti browser. Butuh PHP 8.4 di host dengan ekstensi `curl`, `dom`, dan `gd`.

Butir dijalankan berurutan dengan data yang sama seperti lembar uji (sesi "Uji SiAsis", Mahasiswa Uji 1 sampai 7), sehingga **harus dijalankan pada database baru**. Bila database sudah berisi data lain, TF-01 gagal dan butir lain dilewati. Untuk mengosongkan data aplikasi tanpa menghapus akun Portainer:

```bash
docker compose down
docker volume rm siasis_db_data siasis_minio_data
docker compose up -d
cd tests
composer install
vendor/bin/phpunit --testdox
```

Secara bawaan test mengakses `http://localhost:8080`; untuk VM lab atur `SIASIS_URL=http://IP-VM:8080`. TF-13 mematikan dan menyalakan kembali service minio lewat `docker compose`, sehingga butir ini dilewati bila stack yang diuji bukan di host yang sama.

Perintah di atas menjalankan lembar uji fungsi lalu lembar uji persistensi (TP-01 sampai TP-05). Lembar persistensi memakai data hasil lembar uji fungsi, menjalankan `docker compose down` (tanpa `-v`), `up -d --force-recreate`, dan `restart db minio`, lalu memastikan data dan lampiran tetap sama. Lembar ini tidak menambah data sehingga boleh diulang tanpa reset:

```bash
vendor/bin/phpunit --testdox --testsuite Persistensi
```

TP-03 memeriksa akun admin Portainer lewat `https://localhost:9443/api/users/admin/check`, jadi buat akun admin Portainer terlebih dahulu.

Terakhir dijalankan daftar periksa deployment (D-01 sampai D-15), yang hanya membaca keadaan stack sehingga boleh diulang:

```bash
PORTAINER_USER=admin PORTAINER_PASSWORD='password-admin' vendor/bin/phpunit --testdox --testsuite Deployment
```

Tanpa `PORTAINER_USER` dan `PORTAINER_PASSWORD`, D-13 ditandai *incomplete* dan login Portainer diperiksa manual. D-09 menarik image MinIO sehingga butuh koneksi internet. D-15 meng-clone commit terakhir ke folder sementara lalu membangun image php dengan nama project `siasis-clone`, sehingga stack yang sedang berjalan tidak tersentuh.

## Tangkapan Layar Bukti Pengujian

Gambar di `docs/bukti/` (TF-01.png sampai D-15.png) dibuat oleh `tests/bukti/bukti.js`. Skrip ini menjalankan skenario ketiga lembar uji secara berurutan: tampilan browser (Playwright) diambil dari aplikasi yang berjalan di server, sedangkan output terminal berasal dari perintah asli yang dijalankan di server lewat SSH. Setiap gambar mencantumkan host, waktu, dan hash commit yang diuji.

Skrip ini **mengosongkan database dan bucket di server** di awal (akun Portainer tetap), menjalankan `docker compose down` dan `up` saat lembar persistensi, dan menghentikan stack utama sebentar saat D-15 untuk menjalankan clone bersih. Butuh Node.js, PHP dengan ekstensi `gd` (untuk membuat berkas lampiran uji), dan akses SSH ke server tanpa password.

```bash
cd tests/bukti
npm install
npx playwright install chromium
PORTAINER_PASSWORD='password-admin' node bukti.js
```

Server diatur lewat environment: `BUKTI_SSH` (alias SSH, bawaan `vps-2010`), `BUKTI_DIR` (folder project di server, bawaan `/opt/siasis`), `BUKTI_URL`, dan `BUKTI_PORTAINER_URL`.

## Perintah Berguna

- Melihat log Nginx dan PHP-FPM:
  ```bash
  docker compose logs nginx php
  ```
- Masuk ke konsol MySQL sebagai pengguna aplikasi:
  ```bash
  docker compose exec db mysql -u app_user -p siasis
  ```
- Menghentikan dan menghapus container tanpa menghapus data:
  ```bash
  docker compose down
  ```

## Penamaan

Nama project Compose dan database diubah dari `asistensi` (rancangan P13) menjadi `siasis`, sehingga nama yang muncul saat pengujian adalah:

| Objek | Rancangan P13 | Dipakai sekarang |
| --- | --- | --- |
| Project Compose | `asistensi` | `siasis` (`name:` di `compose.yaml`) |
| Database (`DB_NAME`) | `asistensi` | `siasis` |
| Jaringan aplikasi | `asistensi_net` | `asistensi_net` (nama tetap lewat `name:`) |
| Jaringan Portainer | `admin_net` | `admin_net` (nama tetap lewat `name:`) |
| Volume data MySQL | `asistensi_db_data` | `siasis_db_data` |
| Volume MinIO | `asistensi_minio_data` | `siasis_minio_data` |
| Volume Portainer | `asistensi_portainer_data` | `siasis_portainer_data` |
| Bucket MinIO (`S3_BUCKET`) | `asistensi` | `siasis` |

## Peringatan Penting

- Menjalankan `docker compose down -v` akan **menghapus semua volume** (`siasis_db_data`, `siasis_minio_data`, dan `siasis_portainer_data`), sehingga data database, berkas lampiran, dan akun admin Portainer akan hilang.
- Portainer memegang `docker.sock` sehingga memiliki kendali penuh atas Docker di host. Pakai password admin yang kuat dan buka port 9443 hanya di jaringan lab.
- Skrip inisialisasi `db/init.sql` hanya dijalankan secara otomatis oleh MySQL ketika volume `db_data` masih kosong (saat pertama kali dijalankan).

## Anggota Kelompok

| Nama | NIM |
| --- | --- |
| Muh. Dimas Januardi Nur | 230209501007 |
| Andi Imam Ardiansyah | 240209501047 |
| Elsa Wulandari Tambunan | 240209500079 |
| Adelia Rahmadani Tahir | 240209500075 |

**Kelas:** PTIK B 2024 Pilihan  
**Mata Kuliah:** Cloud Computing  
**Kelompok:** 3
