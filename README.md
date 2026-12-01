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
│   └── Dockerfile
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
