# SiAsis — Sistem Antrean Asistensi Mata Kuliah

Aplikasi web sederhana untuk mengelola jadwal dan antrean asistensi mata kuliah berbasis PHP native (PDO), Nginx, dan MySQL yang dijalankan menggunakan Docker Compose.

## Arsitektur Layanan

| Service | Image | Port |
| --- | --- | --- |
| `nginx` | `nginx:alpine` | `8080` (host) -> `80` |
| `php` | `php:8.4-fpm` (build `./php`, ekstensi `pdo_mysql`) | `9000` (hanya internal) |
| `db` | `mysql:8.4` | `3306` (hanya internal) |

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
│   ├── P13_PTIK-B_Kelompok 3_SiAsis.pdf
│   ├── bukti
│   │   └── .gitkeep
│   └── pengujian
│       ├── uji_deployment
│       ├── uji_fungsi
│       └── uji_presistensi-data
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
2. Ubah nilai password (`DB_PASSWORD` dan `DB_ROOT_PASSWORD`) di dalam berkas `.env`.
3. Bangun dan jalankan seluruh container di latar belakang:
   ```bash
   docker compose up -d --build
   ```
4. Pastikan seluruh layanan berjalan dan sehat:
   ```bash
   docker compose ps
   ```
5. Buka aplikasi melalui peramban di `http://localhost:8080`.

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
| Jaringan | `asistensi_default` | `siasis_default` |
| Volume data MySQL | `asistensi_db_data` | `siasis_db_data` |

## Peringatan Penting

- Menjalankan `docker compose down -v` akan **menghapus volume `db_data`** (`siasis_db_data`), sehingga seluruh data di dalam database akan hilang.
- Skrip inisialisasi `db/init.sql` hanya dijalankan secara otomatis oleh MySQL ketika volume `db_data` masih kosong (saat pertama kali dijalankan).

## Anggota Kelompok

| Nama | NIM |
| --- | --- |
| Muh. Dimas Januardi Nur | 230209501007 |
| Andi Imam Ardiansyah | 240209501047 |
| Elsa Wulandari Tambunan | 240209500080 |
| Adelia Rahmadani Tahir | 240209500075 |

**Kelas:** PTIK B 2024 Pilihan  
**Mata Kuliah:** Cloud Computing  
**Kelompok:** 3
