# Rencana Proyek: SiAsis

*Sistem Antrean Asistensi Mata Kuliah Berbasis Web dengan Docker Compose*

Dokumen ini adalah rencana proyek kelompok untuk tugas Project Planning (P13). Rancangan melanjutkan hasil praktik Dockerfile dan Docker Compose sebelumnya, terutama pola service Nginx dan MySQL, environment variable dari file .env, dan named volume untuk persistensi data MySQL. Pada proyek ini service PHP-FPM ditambahkan di antara Nginx dan MySQL, serta service MinIO sebagai object storage untuk lampiran pertanyaan, sehingga aplikasi terdiri atas empat service: nginx, php, db, dan minio. Stack juga dilengkapi service Portainer sebagai antarmuka web untuk memantau dan mengelola container, sehingga total ada lima service.

# 1. Identitas dan Judul Proyek

| Keterangan | Isi |
|---|---|
| Nama kelompok | Kelompok 3 |
| Kelas | PTIK B 2024 Pilihan |
| Mata kuliah | Cloud Computing |
| Judul proyek | SiAsis: Sistem Antrean Asistensi Mata Kuliah Berbasis Web dengan Docker Compose |

| No | Nama anggota | NIM |
|---|---|---|
| 1 | Muh. Dimas Januardi Nur | 230209501007 |
| 2 | Andi Imam Ardiansyah | 240209501047 |
| 3 | Elsa Wulandari Tambunan | 240209500080 |
| 4 | Adelia Rahmadani Tahir | 240209500075 |

## 1.1 Masalah Pengguna

Asistensi mata kuliah praktikum umumnya diatur lewat grup percakapan. Mahasiswa mengirim pertanyaan secara bersamaan, urutan siapa yang dilayani lebih dulu tidak jelas, dan asisten sulit mengetahui pertanyaan mana yang sudah dibahas. Setelah sesi selesai, catatan pertanyaan tercecer di riwayat chat sehingga tidak dapat dipakai kembali sebagai bahan evaluasi. Pertanyaan praktikum juga sering berupa pesan error atau potongan kode yang sulit dijelaskan lewat teks saja, sehingga tangkapan layar ikut tenggelam di antara pesan lain.

## 1.2 Pengguna Sasaran dan Tujuan

Pengguna sasaran ada dua. **Asisten mata kuliah** membuka sesi asistensi dan mengelola antrean. **Mahasiswa** mendaftar ke sesi dan menuliskan pertanyaan. Tujuan proyek adalah menyediakan aplikasi web sederhana yang mencatat sesi dan antrean pertanyaan secara tertib, menyimpan datanya di database, dan dapat dijalankan ulang di host mana pun dengan satu perintah Docker Compose.

## 1.3 Fitur Utama (Minimal)

1. Asisten menambah sesi asistensi: mata kuliah, topik, tanggal, jam, dan kuota peserta.
2. Pengguna melihat daftar sesi yang tersedia beserta sisa kuota.
3. Mahasiswa mendaftar ke sesi dengan nama, NIM, dan pertanyaan. Aplikasi memvalidasi input dan menolak pendaftaran bila kuota penuh.
4. Asisten melihat antrean per sesi sesuai urutan daftar dan mengubah status permintaan: *menunggu*, *dibahas*, atau *selesai*.
5. **Lampiran pertanyaan:** saat mendaftar, mahasiswa dapat melampirkan satu berkas opsional (tangkapan layar error atau potongan kode) berformat PNG, JPG, atau PDF dengan ukuran maksimal 2 MB. Berkas disimpan di MinIO, dan asisten membukanya dari halaman antrean.

## 1.4 Batas Lingkup

Agar selesai sebelum demo UAS, proyek **tidak** mencakup login dan manajemen akun lengkap, unggah berkas selain satu lampiran per pertanyaan, pratinjau atau pengolahan gambar, notifikasi email atau WhatsApp, maupun penerapan ke cloud publik. Halaman asisten cukup dibedakan lewat URL terpisah (`/asisten`). Seluruh data yang dipakai adalah data contoh, bukan data mahasiswa sebenarnya.

# 2. Arsitektur Sistem

![Gambar 1. Diagram arsitektur SiAsis pada host Docker](arsitektur_dark.png)

Aplikasi dijalankan pada satu **VM Ubuntu Server 24.04 LTS** di lingkungan lab sebagai host Docker. Host ini berbeda dari container: VM menjalankan Docker Engine dan Docker Compose, sedangkan aplikasi, database, dan object storage masing-masing berjalan sebagai container di dalamnya. Saat pengembangan, anggota dapat memakai Docker Desktop di laptop dengan file Compose yang sama.

## 2.1 Fungsi Komponen

Fungsi setiap komponen pada Gambar 1 dijelaskan pada tabel berikut.

| Komponen | Fungsi | Port / lokasi |
|---|---|---|
| Pengguna (browser) | Asisten dan mahasiswa membuka halaman SiAsis | http://IP-VM:8080 |
| Admin kelompok (browser) | Anggota kelompok membuka Portainer untuk memantau container | https://IP-VM:9443 |
| Host Docker (VM Ubuntu) | Menjalankan Docker Engine, mempublikasikan port 8080 dan 9443, menyimpan volume | Port host 8080 dan 9443 |
| Service nginx | Nginx sebagai web server: melayani file statis dan meneruskan permintaan .php ke PHP-FPM lewat FastCGI | Port container 80, publish 8080:80 |
| Service php | PHP-FPM 8.4 (build dari Dockerfile + pdo_mysql) menjalankan script PHP: validasi form dan query database lewat PDO | Port 9000 (FastCGI), hanya di jaringan Compose |
| Service db | MySQL 8.4 menyimpan tabel sesi dan permintaan, termasuk nama objek lampiran | Port 3306, hanya di jaringan Compose |
| Service minio | MinIO sebagai object storage kompatibel S3; menyimpan berkas lampiran di bucket `siasis` | Port 9000 (S3 API), hanya di jaringan Compose |
| Service portainer | Portainer CE: antarmuka web untuk melihat status, log, dan pemakaian sumber daya container serta me-restart container; mengakses Docker Engine lewat docker.sock | Port 9443 (HTTPS), publish 9443:9443 |
| Jaringan Docker asistensi_net | Jaringan bridge yang didefinisikan di compose.yaml; service saling memanggil dengan nama service (dijelaskan pada bagian 2.2) | asistensi_net |
| Named volume db_data | Menyimpan direktori data MySQL di luar siklus hidup container | db_data:/var/lib/mysql |
| Named volume minio_data | Menyimpan objek MinIO (berkas lampiran) di luar siklus hidup container | minio_data:/data |
| Named volume portainer_data | Menyimpan akun admin dan pengaturan Portainer | portainer_data:/data |
| Jaringan Docker admin_net | Jaringan bridge terpisah khusus Portainer (dijelaskan pada bagian 2.2) | admin_net |
| init.sql | Membuat tabel dan data contoh saat volume masih kosong | ./db/init.sql ke /docker-entrypoint-initdb.d/ |

Port 3306, 9000 milik php, dan 9000 milik minio sengaja tidak dipublikasikan ke host. Dari luar host hanya ada dua pintu masuk: port 8080 milik nginx untuk pengguna aplikasi, dan port 9443 milik Portainer khusus untuk anggota kelompok. Port 9000 dipakai dua service berbeda tanpa bentrok karena masing-masing berada di container sendiri. Hanya service php yang menghubungi database (hostname `db`) dan object storage (hostname `minio`). Database menyimpan data terstruktur, sedangkan berkas lampiran disimpan sebagai objek di MinIO dan database hanya mencatat nama objeknya.

Portainer tidak menjadi bagian dari aplikasi SiAsis. Portainer membaca dan mengelola container melalui socket Docker Engine (`/var/run/docker.sock`) yang dipasang ke container-nya, sehingga tidak perlu terhubung ke service lain lewat jaringan. Portainer dipakai kelompok untuk memantau stack selama pengembangan dan pengujian: melihat status setiap container, membaca log ketika terjadi error, memeriksa jaringan dan volume, serta mengambil tangkapan layar sebagai bukti.

## 2.2 Jaringan Docker

Service aplikasi (nginx, php, db, dan minio) berjalan pada satu jaringan Docker bertipe **bridge** bernama `asistensi_net`. Portainer ditempatkan pada jaringan bridge terpisah bernama `admin_net`. Kedua jaringan didefinisikan secara eksplisit di bagian `networks` pada `compose.yaml`, bukan memakai jaringan default yang dibuat otomatis oleh Compose. Dengan properti `name`, nama jaringan di host selalu tepat `asistensi_net` dan `admin_net` tanpa awalan nama folder proyek, sehingga sama di laptop maupun VM.

Portainer sengaja tidak digabungkan ke `asistensi_net` karena tidak perlu berkomunikasi langsung dengan service aplikasi; semua informasi container diperoleh dari Docker Engine lewat `docker.sock`. Dengan jaringan terpisah, container Portainer tidak dapat menghubungi db, php, atau minio secara langsung.

Definisi jaringan pada `compose.yaml` direncanakan sebagai berikut.

| Bagian compose.yaml | Isi | Keterangan |
|---|---|---|
| networks (tingkat atas) | asistensi_net: name: asistensi_net, driver: bridge | Membuat jaringan bridge dengan nama tetap asistensi_net |
| services.nginx.networks | asistensi_net | nginx bergabung ke jaringan |
| services.php.networks | asistensi_net | php bergabung ke jaringan |
| services.db.networks | asistensi_net | db bergabung ke jaringan |
| services.minio.networks | asistensi_net | minio bergabung ke jaringan |
| networks (tingkat atas) | admin_net: name: admin_net, driver: bridge | Membuat jaringan bridge terpisah untuk Portainer |
| services.portainer.networks | admin_net | portainer hanya bergabung ke admin_net |

| Aspek | Rencana |
|---|---|
| Nama jaringan | asistensi_net untuk aplikasi dan admin_net untuk Portainer (keduanya didefinisikan di compose.yaml) |
| Driver | bridge (jaringan virtual di dalam host Docker) |
| Anggota jaringan | asistensi_net: nginx, php, db, dan minio; admin_net: portainer |
| Alamat IP | Diberikan otomatis oleh Docker dari subnet privat; subnet tidak ditetapkan manual agar tidak bentrok dengan jaringan lab. Aplikasi tidak memakai IP, melainkan nama service |
| Resolusi nama | DNS internal Docker: nama service (`php`, `db`, `minio`) otomatis diterjemahkan ke IP container |
| Akses dari luar host | Port 8080 milik nginx (8080:80) untuk aplikasi dan port 9443 milik Portainer (9443:9443) untuk admin; port lain hanya dapat diakses di dalam jaringan |

Jaringan bridge buatan sendiri dipilih dibanding jaringan bridge bawaan Docker (`bridge`/`docker0`) karena hanya jaringan buatan pengguna yang menyediakan DNS internal berbasis nama service. Dengan begitu konfigurasi seperti `DB_HOST=db` dan `S3_ENDPOINT=http://minio:9000` tetap berlaku walaupun IP container berubah setelah dibuat ulang. Jaringan ini juga mengisolasi container proyek dari container lain di host yang tidak bergabung ke jaringan yang sama.

Jalur komunikasi di dalam jaringan direncanakan sebagai berikut.

| Dari | Ke | Protokol dan port | Keterangan |
|---|---|---|---|
| Browser (luar host) | nginx | HTTP 8080 di host, diteruskan ke 80 | Pintu masuk aplikasi |
| nginx | php | FastCGI ke php:9000 | Meneruskan permintaan .php |
| php | db | TCP ke db:3306 | Query MySQL lewat PDO |
| php | minio | HTTP (S3 API) ke minio:9000 | Unggah dan ambil lampiran |
| Browser admin (luar host) | portainer | HTTPS 9443 | Antarmuka pemantauan |
| portainer | Docker Engine | Socket /var/run/docker.sock (bukan lewat jaringan) | Membaca dan mengelola container |

Keadaan jaringan diperiksa dengan `docker network ls` (jaringan `asistensi_net` tercantum) dan `docker network inspect asistensi_net` (keempat container aplikasi terdaftar beserta IP-nya, tanpa portainer). Jaringan `admin_net` diperiksa dengan cara yang sama dan hanya berisi portainer. Kedua perintah ini juga dipakai sebagai butir daftar periksa deployment pada bagian 5.5.

## 2.3 Rencana Skema Data

Database `siasis` berisi dua tabel yang saling terhubung. Berkas lampiran tidak disimpan di database; kolom `lampiran_key` hanya mencatat nama objek di MinIO.

| Tabel | Kolom utama |
|---|---|
| sesi | id (PK), mata_kuliah, topik, tanggal, jam_mulai, kuota, dibuat_pada |
| permintaan | id (PK), sesi_id (FK ke sesi.id), nama, nim, pertanyaan, lampiran_key (NULL bila tanpa lampiran), lampiran_nama, status ENUM('menunggu','dibahas','selesai'), dibuat_pada |

Data contoh yang dimasukkan lewat `init.sql` (fiktif, hanya untuk pengujian):

| Tabel | Contoh baris |
|---|---|
| sesi | Cloud Computing; Docker Compose dan volume; 25-11-2026; 13.00; kuota 5 |
| sesi | Pemrograman Web; Form dan validasi PHP; 26-11-2026; 10.00; kuota 3 |
| permintaan | sesi 1; Mahasiswa Contoh A; 230000000001; "Mengapa data hilang setelah down -v?"; menunggu |
| permintaan | sesi 1; Mahasiswa Contoh B; 230000000002; "Bedanya bind mount dan named volume?"; selesai |

Nama objek lampiran mengikuti pola `permintaan/<sesi_id>/<id_acak>.<ekstensi>` di bucket `siasis`, misalnya `permintaan/1/6f2a9c.png`. Nama acak dipakai agar nama berkas dari pengguna tidak bentrok dan tidak dapat ditebak.

## 2.4 Rancangan Konfigurasi Compose

Tabel berikut adalah rencana isi `compose.yaml`, mengadaptasi pola compose pada praktik P12 dengan tambahan service php (PHP-FPM) di antara nginx dan db, serta service minio untuk object storage. Konfigurasi service portainer ditampilkan pada tabel tersendiri. Kode aplikasi di folder `src/` dipasang ke nginx dan php pada path yang sama (`/var/www/html`) agar path script yang dikirim Nginx lewat FastCGI dapat ditemukan oleh PHP-FPM.

| Kunci | nginx | php | db | minio |
|---|---|---|---|---|
| image / build | nginx:alpine | build: ./php (php:8.4-fpm + pdo_mysql + AWS SDK for PHP) | mysql:8.4 | cgr.dev/chainguard/minio:latest |
| ports | 8080:80 | tidak ada (9000 internal) | tidak ada (3306 internal) | tidak ada (9000 internal) |
| environment | tidak ada | DB_*, S3_ENDPOINT, S3_BUCKET, S3_KEY, S3_SECRET dari .env | MYSQL_* dari .env | MINIO_ROOT_USER, MINIO_ROOT_PASSWORD dari .env |
| volumes | ./src:/var/www/html:ro; ./nginx/default.conf | ./src:/var/www/html | db_data:/var/lib/mysql; ./db/init.sql | minio_data:/data |
| command / depends_on | depends_on: php | depends_on: db (service_healthy), minio | healthcheck: mysqladmin ping | command: server /data |
| networks | asistensi_net | asistensi_net | asistensi_net | asistensi_net |
| restart | unless-stopped | unless-stopped | unless-stopped | unless-stopped |

| Kunci | portainer |
|---|---|
| image | portainer/portainer-ce:lts |
| ports | 9443:9443 (antarmuka web HTTPS); port 8000 untuk Edge Agent tidak dipakai |
| volumes | /var/run/docker.sock:/var/run/docker.sock; portainer_data:/data |
| networks | admin_net |
| restart | unless-stopped |

Inti konfigurasi Nginx (`default.conf`): permintaan yang berakhiran `.php` diteruskan dengan `fastcgi_pass php:9000;` dan `SCRIPT_FILENAME` diisi `$document_root$fastcgi_script_name`, dengan `root /var/www/html;`. Nilai `client_max_body_size` dinaikkan menjadi `3m` karena batas bawaan Nginx 1 MB lebih kecil dari batas lampiran 2 MB; `upload_max_filesize` dan `post_max_size` pada PHP disesuaikan dengan nilai yang sama.

Aplikasi PHP mengakses MinIO lewat S3 API memakai AWS SDK for PHP dengan `endpoint` `http://minio:9000` dan `use_path_style_endpoint` aktif. Saat pertama kali mengunggah, aplikasi memeriksa bucket `siasis` dan membuatnya bila belum ada. Image MinIO resmi (`minio/minio`) tidak lagi diterbitkan sejak Oktober 2025, sehingga dipakai image `cgr.dev/chainguard/minio` yang masih dirawat; karena aplikasi memakai S3 API standar, layanan ini dapat diganti dengan object storage kompatibel S3 lain tanpa mengubah kode.

## 2.5 Alur Satu Transaksi: Mahasiswa Mendaftar Antrean

Transaksi ini melibatkan seluruh komponen arsitektur, termasuk object storage.

1. Mahasiswa membuka `http://IP-VM:8080`, memilih sesi, lalu mengisi form nama, NIM, pertanyaan, dan lampiran opsional.
2. Browser mengirim HTTP POST ke port 8080 pada host. Docker meneruskannya ke port 80 container nginx.
3. Nginx mengenali permintaan `.php` dan meneruskannya ke service php melalui FastCGI (`php:9000`). PHP-FPM menjalankan script dan memvalidasi input (kolom wajib terisi, NIM 12 digit angka, pertanyaan maksimal 500 karakter, lampiran hanya PNG/JPG/PDF dan maksimal 2 MB; tipe diperiksa dari isi berkas, bukan hanya ekstensi).
4. PHP terhubung ke MySQL memakai `DB_HOST=db` lewat TCP 3306 di jaringan Compose dan memeriksa sisa kuota sesi.
5. Bila ada lampiran, PHP mengunggahnya ke MinIO lewat S3 API (`http://minio:9000`, operasi PutObject) ke bucket `siasis` dengan nama objek acak. MinIO menulis objek ke `/data` pada named volume `minio_data`.
6. PHP menyimpan baris baru ke tabel `permintaan` dengan status *menunggu* dan nama objek lampiran memakai prepared statement. MySQL menulis data ke `/var/lib/mysql` pada named volume `db_data`. Bila penyimpanan ke database gagal, objek yang baru diunggah dihapus agar tidak tertinggal.
7. PHP-FPM mengembalikan respons redirect ke Nginx, lalu Nginx mengirimkannya ke browser. Browser membuka halaman antrean sesi. Halaman tersebut membaca ulang data dari database dan menampilkan nama mahasiswa beserta nomor urutnya.

## 2.6 Alur Lainnya

Selain transaksi utama di atas, aplikasi memiliki alur berikut. Langkah teknisnya tidak dirinci satu per satu karena memakai jalur komponen yang sama, yaitu browser ke nginx, nginx ke php lewat FastCGI, lalu php ke db dan/atau minio.

1. **Menambah sesi asistensi (asisten).** Asisten membuka halaman `/asisten`, mengisi form mata kuliah, topik, tanggal, jam, dan kuota. PHP memvalidasi isian (kolom wajib, kuota berupa angka lebih dari 0), menyimpan baris baru ke tabel `sesi`, lalu mengalihkan ke daftar sesi. Komponen: nginx, php, db.
2. **Melihat daftar sesi (mahasiswa dan asisten).** Browser membuka halaman utama. PHP membaca tabel `sesi` dan menghitung sisa kuota dari jumlah permintaan pada setiap sesi, lalu menampilkannya. Komponen: nginx, php, db.
3. **Melihat antrean dan mengubah status (asisten).** Asisten membuka antrean satu sesi. PHP membaca tabel `permintaan` yang diurutkan berdasarkan waktu daftar. Saat asisten menekan tombol ubah status, PHP memperbarui kolom `status` dari *menunggu* ke *dibahas*, lalu ke *selesai*. Komponen: nginx, php, db.
4. **Membuka lampiran (asisten).** Asisten menekan tautan lampiran sehingga browser memanggil `lampiran.php?id=<id_permintaan>`. PHP membaca nama objek dari database, mengambil berkas dari MinIO (GetObject), lalu meneruskannya ke browser. Dengan cara ini MinIO tidak perlu dibuka ke luar host. Komponen: nginx, php, db, minio.
5. **Alur gagal saat mendaftar (mahasiswa).** Bila input tidak valid atau lampiran bukan PNG/JPG/PDF atau lebih dari 2 MB, mahasiswa kembali ke form dengan pesan kesalahan. Bila kuota penuh, pendaftaran ditolak dengan pesan kuota penuh. Bila penyimpanan ke database gagal setelah lampiran terunggah, objek tersebut dihapus dari MinIO. Komponen: nginx, php, db, minio.

Setiap alur di atas diuji pada lembar uji fungsi bagian 5.3: alur 1 pada TF-02, alur 2 pada TF-01, alur 3 pada TF-07, alur 4 pada TF-11, dan alur 5 pada TF-04, TF-05, TF-06, TF-10, TF-12, serta TF-13.

# 3. Pembagian Tugas

Pembagian di bawah disusun untuk empat anggota. Bila jumlah anggota berbeda, peran digabung tanpa menghilangkan hasil yang harus ditunjukkan.

| Anggota | Pekerjaan | Hasil yang ditargetkan | Target selesai |
|---|---|---|---|
| Muh. Dimas Januardi Nur | Deployment: Dockerfile PHP-FPM, konfigurasi Nginx (FastCGI, batas unggah), service MinIO, service Portainer, compose.yaml, .env.example, rancangan volume dan jaringan, persiapan VM | Stack berjalan dengan docker compose up -d; docker compose ps menunjukkan nginx, php, db, minio, dan portainer Up; Portainer dapat dibuka | P14 |
| Andi Imam Ardiansyah | Aplikasi: halaman daftar sesi, form tambah sesi, form daftar antrean dengan lampiran, validasi input | Fitur simpan dan baca sesi serta permintaan berjalan | P14–P15 |
| Elsa Wulandari Tambunan | Penyimpanan dan halaman asisten: init.sql (skema dan data contoh), koneksi PDO, integrasi MinIO (unggah dan unduh lampiran), ubah status antrean | Skema terbentuk otomatis; lampiran tersimpan di bucket dan dapat dibuka; status antrean dapat diubah | P14–P15 |
| Adelia Rahmadani Tahir | Pengujian dan dokumentasi: skenario uji, tangkapan layar bukti, README, catatan kontribusi, petunjuk demo | Instrumen uji terisi, README lengkap, naskah demo | P15–UAS |

Semua anggota melakukan commit ke repositori yang sama sehingga kontribusi dapat dilihat dari riwayat Git. Review silang dilakukan sebelum perubahan digabung ke branch utama.

# 4. Tools yang Digunakan

Tools dipilih agar sesuai dengan rancangan lima service di atas dan dapat dipakai di lab maupun laptop anggota.

| Tools | Versi / tag | Fungsi | Alasan pemilihan |
|---|---|---|---|
| Ubuntu Server | 24.04 LTS | OS VM host Docker di lab | LTS, didukung resmi Docker |
| Docker Engine | 29.x (rilis stabil terbaru) | Menjalankan container | Seri rilis aktif; versi pasti dicatat via docker version |
| Docker Desktop | Versi terbaru (opsional) | Pengembangan di laptop Windows | Lingkungan yang sama dengan praktik P12 |
| Docker Compose | Plugin docker compose bawaan paket Docker | Menjalankan nginx, php, db, minio, dan portainer sebagai satu stack | Satu file mengatur port, env, jaringan, volume |
| Nginx | nginx:alpine | Web server dan reverse proxy FastCGI | Ringan; sudah dipakai pada praktik P12 |
| PHP-FPM | php:8.4-fpm + pdo_mysql | Runtime aplikasi PHP | Versi PHP terbaru yang stabil; terpisah dari web server |
| MySQL | mysql:8.4 | Database | Sama dengan P12; init.sql otomatis |
| MinIO | cgr.dev/chainguard/minio:latest | Object storage kompatibel S3 untuk lampiran | Ringan untuk satu host; image resmi minio/minio sudah tidak diterbitkan |
| AWS SDK for PHP | Versi 3 via Composer | Klien S3 di aplikasi PHP | Pustaka S3 standar; tetap jalan bila object storage diganti |
| Portainer CE | portainer/portainer-ce:lts | Antarmuka web pemantauan dan pengelolaan container | Gratis; memudahkan anggota yang belum terbiasa CLI melihat status dan log |
| VS Code | Versi terbaru | Editor kode, YAML, SQL | Gratis, ekstensi Docker dan PHP |
| Git + GitHub | Repositori privat | Kolaborasi dan riwayat kontribusi | Bukti kontribusi tiap anggota |
| diagrams.net | Versi web | Diagram arsitektur | Gratis, mudah diedit bersama |

## 4.1 Konfigurasi Lingkungan

Konfigurasi aplikasi disimpan pada file `.env` yang tidak di-commit ke repositori. Repositori hanya berisi `.env.example` dengan nilai placeholder berikut.

| Variabel | Nilai rencana | Dipakai oleh |
|---|---|---|
| WEB_PORT | 8080 | Publish port service nginx |
| DB_HOST | db | Service php (nama service db) |
| DB_NAME | siasis | PHP, MYSQL_DATABASE |
| DB_USER | app_user | PHP, MYSQL_USER |
| DB_PASSWORD | <isi_password_app> | PHP, MYSQL_PASSWORD |
| DB_ROOT_PASSWORD | <isi_password_root> | MYSQL_ROOT_PASSWORD |
| S3_ENDPOINT | http://minio:9000 | Service php (nama service minio) |
| S3_BUCKET | siasis | Service php |
| MINIO_ROOT_USER | <isi_user_minio> | Service minio; dipakai php sebagai S3_KEY |
| MINIO_ROOT_PASSWORD | <isi_password_minio> | Service minio; dipakai php sebagai S3_SECRET |

Akun admin Portainer tidak disimpan di `.env`. Akun dibuat saat Portainer pertama kali dibuka di `https://IP-VM:9443`, dengan password minimal 12 karakter yang hanya dibagikan ke anggota kelompok. Instance baru Portainer meminta setup token untuk penyiapan awal; token ini dapat dilihat lewat `docker compose logs portainer`.

Struktur folder proyek yang direncanakan: `compose.yaml`, `.env.example`, `nginx/default.conf`, `php/Dockerfile`, `php/composer.json`, `src/` (kode PHP), `db/init.sql`, `README.md`, dan `docs/` (diagram serta bukti pengujian).

# 5. Rencana Kerja dan Pengujian

## 5.1 Urutan Pekerjaan sampai Demo UAS

| Waktu | Pekerjaan | Bukti yang ditunjukkan |
|---|---|---|
| P13 | Finalisasi judul, lingkup, diagram, pembagian tugas; membuat repositori | Dokumen rencana ini, repositori dengan struktur folder |
| P14 | Persiapan VM, Dockerfile, compose.yaml (termasuk minio dan portainer), init.sql; halaman daftar sesi membaca data contoh | Output docker compose ps, halaman daftar sesi di port 8080 |
| P14–P15 | Form tambah sesi, form daftar antrean dengan lampiran, halaman asisten ubah status dan buka lampiran | Tangkapan layar form, hasil SELECT di MySQL, dan isi bucket MinIO |
| P15 | Uji fungsi dan persistensi memakai instrumen 5.3–5.5; perbaikan bug | Lembar uji terisi (TF, TP, D) dan tangkapan layar bukti |
| Pra-UAS | README, catatan kontribusi, latihan demo dari clone bersih | README dan naskah demo |
| UAS | Demo langsung: up, transaksi, recreate, data tetap ada | Demo di depan dosen |

**Target pada pertemuan berikutnya (P14):** stack nginx, php, db, minio, dan portainer berjalan di VM dengan `docker compose up -d`, kelima service berstatus Up, Portainer dapat dibuka di `https://IP-VM:9443`, halaman daftar sesi tampil di `http://IP-VM:8080` dan menampilkan data contoh dari `init.sql`.

## 5.2 Metode dan Instrumen Pengujian

Pengujian memakai metode *black-box*: fitur diuji dari sisi pengguna melalui browser, lalu hasilnya dicocokkan dengan isi database melalui `docker compose exec db mysql` dan isi volume MinIO. Pengujian dilakukan di VM lab (bukan hanya di laptop) setelah stack dijalankan dari clone bersih repositori. Penguji utama adalah anggota bagian pengujian, didampingi satu anggota lain sebagai pemeriksa yang ikut menandai hasil.

Tiga instrumen dipakai: (1) lembar uji fungsi, (2) lembar uji persistensi data, dan (3) daftar periksa deployment. Kolom *Hasil aktual* dan *Status* diisi saat pengujian. Setiap baris wajib memiliki bukti berupa tangkapan layar yang disimpan dengan nama sesuai ID uji, misalnya `docs/bukti/TF-03.png`. Di bagian atas setiap lembar dicatat tanggal uji, nama penguji dan pemeriksa, alamat host, serta hash commit Git yang diuji.

**Kriteria keberhasilan:** proyek dinyatakan siap demo bila semua butir TF-01 sampai TF-13 berstatus Lulus, semua langkah TP berstatus Lulus, dan semua butir daftar periksa D bernilai Ya. Butir yang gagal dicatat penyebabnya, diperbaiki, lalu diuji ulang dengan ID yang sama.

## 5.3 Instrumen 1: Lembar Uji Fungsi

Lembar ini memeriksa fitur inti beserta validasi input. Butir dijalankan **berurutan** pada database baru (stack dari clone bersih dengan volume kosong) karena data satu butir dipakai butir berikutnya:

- TF-02 membuat sesi **Uji SiAsis** (kuota 2). TF-03 sampai TF-07 memakai sesi ini sehingga kuotanya penuh setelah TF-06.
- TF-08 sampai TF-13 memakai sesi contoh **Cloud Computing – Docker Compose dan volume** (kuota 5, terisi 2 dari init.sql) karena sesi Uji SiAsis sudah penuh. Setelah TF-13 sesi ini juga penuh (Contoh A, Contoh B, Mahasiswa Uji 4, 5, dan 7).
- Baris dari TF-03, TF-06, dan TF-09 menjadi data awal untuk lembar uji persistensi (TP-01).

Butir yang sama tersedia sebagai test otomatis di `tests/Fungsi/LembarUjiFungsiTest.php` dengan urutan dan data yang sama.

| ID | Skenario dan data uji | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|
| TF-01 | Buka http://IP-VM:8080 | Halaman daftar sesi tampil dan memuat tepat dua sesi contoh dari init.sql | ......... | Lulus / Gagal |
| TF-02 | Di /asisten, tambah sesi: Cloud Computing, "Uji SiAsis", 27-11-2026, 09.00, kuota 2 | Dialihkan ke daftar sesi; sesi baru muncul dengan sisa kuota 2 dan ada di tabel sesi | ......... | Lulus / Gagal |
| TF-03 | Daftar ke sesi TF-02: Mahasiswa Uji 1, NIM 230000000011, pertanyaan "Apa itu healthcheck?" | Dialihkan ke halaman antrean; muncul di antrean nomor 1 dengan status menunggu; baris ada di tabel permintaan | ......... | Lulus / Gagal |
| TF-04 | Daftar ke sesi TF-02 dengan nama kosong, NIM 230000000012 | Ditolak, pesan "Nama wajib diisi"; jumlah baris tidak bertambah | ......... | Lulus / Gagal |
| TF-05 | Daftar ke sesi TF-02: Mahasiswa Uji 2, NIM "23ABC" | Ditolak, pesan "NIM harus 12 digit angka"; jumlah baris tidak bertambah | ......... | Lulus / Gagal |
| TF-06 | Isi kuota sesi TF-02 sampai penuh dengan Mahasiswa Uji 2 (NIM 230000000012), lalu daftarkan Mahasiswa Uji 3 (NIM 230000000013) | Peserta ke-3 ditolak dengan pesan kuota penuh; sisa kuota tampil 0 | ......... | Lulus / Gagal |
| TF-07 | Asisten mengubah status Mahasiswa Uji 1 (TF-03) menjadi dibahas, lalu selesai | Status berubah di halaman antrean dan di kolom status database | ......... | Lulus / Gagal |
| TF-08 | Daftar ke sesi contoh: Mahasiswa Uji 4, NIM 230000000014, pertanyaan `<script>alert(1)</script>` | Teks tampil apa adanya di halaman asisten, tidak dieksekusi (output di-escape); data tersimpan dengan prepared statement | ......... | Lulus / Gagal |
| TF-09 | Daftar ke sesi contoh: Mahasiswa Uji 5, NIM 230000000015, lampiran error.png (300 KB) | Tersimpan; tautan lampiran tampil di halaman asisten; kolom lampiran_key terisi; objek ada di bucket siasis | ......... | Lulus / Gagal |
| TF-10 | Daftar ke sesi contoh: Mahasiswa Uji 6, NIM 230000000016, dengan lampiran tugas.exe, lalu dengan foto 2,5 MB | Keduanya ditolak aplikasi dengan pesan tipe tidak didukung / ukuran melebihi 2 MB; jumlah antrean tidak bertambah; tidak ada objek baru | ......... | Lulus / Gagal |
| TF-11 | Asisten membuka lampiran TF-09 dari halaman antrean sesi contoh | Berkas tampil atau terunduh utuh lewat lampiran.php; permintaan tanpa lampiran (Mahasiswa Contoh A, TF-08) tidak menampilkan tautan | ......... | Lulus / Gagal |
| TF-12 | Daftar ke sesi contoh: Mahasiswa Uji 6, NIM 230000000016, dengan foto 4 MB (melebihi batas Nginx 3 MB) | Ditolak Nginx dengan 413 Request Entity Too Large sebelum sampai ke PHP; tidak ada baris atau objek baru | ......... | Lulus / Gagal |
| TF-13 | Jalankan docker compose stop minio, daftar ke sesi contoh: Mahasiswa Uji 7, NIM 230000000017, dengan lampiran error.png, lalu docker compose start minio dan daftar ulang | Aplikasi menampilkan pesan gagal mengunggah lampiran; tidak ada baris permintaan baru; setelah minio dinyalakan, pendaftaran dengan lampiran berhasil lagi | ......... | Lulus / Gagal |

## 5.4 Instrumen 2: Lembar Uji Persistensi Data

Lembar ini membuktikan data tetap ada setelah container dibuat ulang dengan volume yang sama. Lembar dijalankan sesudah lembar uji fungsi tanpa mengosongkan database, karena TP-01 memakai baris dari TF-03, TF-06, dan TF-09. Butir yang sama tersedia sebagai test otomatis di `tests/Persistensi/LembarUjiPersistensiTest.php`; test ini menjalankan perintah docker compose sehingga harus dijalankan di host Docker yang sama.

| ID | Langkah dan perintah | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|---|
| TP-01 | Catat data awal: SELECT id, nama, status, lampiran_key FROM permintaan; (via docker compose exec db mysql -u app_user -p siasis) | Baris dari TF-03, TF-06, dan TF-09 ada; jumlah baris dicatat | ......... | Lulus / Gagal |
| TP-02 | docker compose down (tanpa -v), lalu docker volume ls | Container terhapus; volume db_data, minio_data, dan portainer_data proyek masih tercantum | ......... | Lulus / Gagal |
| TP-03 | docker compose up -d --force-recreate, lalu docker compose ps | Container baru dibuat; nginx, php, db, minio, dan portainer Up (db healthy); login Portainer dengan akun yang sama masih berhasil | ......... | Lulus / Gagal |
| TP-04 | Ulangi SELECT pada TP-01, buka halaman antrean, lalu buka lampiran TF-09 | Jumlah baris, isi, dan status sama persis dengan TP-01; lampiran TF-09 tetap terbuka utuh | ......... | Lulus / Gagal |
| TP-05 | docker compose restart db minio, lalu ulangi TF-01 (kedua sesi contoh tampil; sesi Uji SiAsis tetap ada) dan buka lampiran TF-09 | Aplikasi tersambung kembali ke database dan object storage tanpa mengubah konfigurasi; lampiran tetap terbuka | ......... | Lulus / Gagal |

Hasil TP-01 dan TP-04 disandingkan dalam satu gambar (sebelum dan sesudah) sebagai bukti utama persistensi. Perintah `docker compose down -v` tidak dipakai pada pengujian ini karena akan menghapus volume.

## 5.5 Instrumen 3: Daftar Periksa Deployment

Daftar ini memeriksa konfigurasi port, jaringan, volume, object storage, dan keamanan konfigurasi. Butir yang sama tersedia sebagai test otomatis di `tests/Deployment/DaftarPeriksaDeploymentTest.php`, dijalankan di host Docker yang sama sesudah lembar uji fungsi (D-11 memakai lampiran TF-09). Dua butir tetap memerlukan pemeriksaan manual: login D-13 bila kredensial Portainer tidak diberikan ke test lewat `PORTAINER_USER` dan `PORTAINER_PASSWORD`, serta `docker compose up -d --build` penuh pada D-15; test D-15 hanya memastikan clone bersih memuat semua berkas yang dibutuhkan (config valid dan image php dapat dibangun).

| ID | Butir yang diperiksa | Cara memeriksa | Ya / Tidak |
|---|---|---|---|
| D-01 | File compose valid | docker compose config -q tanpa output error | ......... |
| D-02 | Port nginx terpublikasi sesuai rencana | docker compose ps menampilkan 0.0.0.0:8080->80/tcp | ......... |
| D-03 | Port database tidak terbuka ke host | docker compose ps pada db hanya 3306/tcp, tanpa pemetaan | ......... |
| D-04 | Aplikasi memakai nama service | docker compose exec php env menampilkan DB_HOST=db dan S3_ENDPOINT=http://minio:9000 | ......... |
| D-05 | Volume terpasang ke direktori data | docker volume ls menampilkan volume db_data, minio_data, dan portainer_data proyek; docker volume inspect pada ketiganya berhasil | ......... |
| D-06 | Password tidak ada di repositori | git ls-files tidak memuat .env; hanya .env.example | ......... |
| D-07 | Nginx meneruskan PHP ke PHP-FPM | Halaman .php tampil (bukan unduhan file / 502); docker compose exec nginx nginx -t berhasil | ......... |
| D-08 | Port 9000 tidak terbuka ke host | docker compose ps pada php hanya 9000/tcp, tanpa pemetaan | ......... |
| D-09 | Image MinIO dapat ditarik di VM lab | docker compose pull minio berhasil tanpa pull access denied | ......... |
| D-10 | MinIO tidak terbuka ke host | docker compose ps pada minio tanpa pemetaan port; S3 API hanya diakses php | ......... |
| D-11 | Objek lampiran tersimpan di volume | docker run --rm -v <proyek>_minio_data:/data alpine ls -R /data/siasis menampilkan folder permintaan/ | ......... |
| D-12 | Semua service berada di jaringan yang sama | docker network inspect asistensi_net menampilkan container nginx, php, db, dan minio | ......... |
| D-13 | Portainer dapat diakses | https://IP-VM:9443 terbuka, login admin berhasil, environment local menampilkan kelima container | ......... |
| D-14 | Portainer terpisah dari jaringan aplikasi | docker network inspect admin_net hanya berisi portainer; asistensi_net tidak berisi portainer | ......... |
| D-15 | Stack bisa dijalankan dari clone bersih | git clone, salin .env.example ke .env, docker compose up -d --build | ......... |

## 5.6 Risiko Utama dan Antisipasi

Risiko berikut diidentifikasi sejak perencanaan beserta tindakan antisipasinya.

| Risiko | Gejala | Antisipasi |
|---|---|---|
| Bentrok port | Error port is already allocated saat up | Cek dengan ss -tulpn; ubah WEB_PORT di .env tanpa mengubah kode |
| Nginx gagal meneruskan ke PHP-FPM | 502 Bad Gateway atau file .php terunduh mentah | Pastikan fastcgi_pass php:9000, root dan SCRIPT_FILENAME sama dengan path mount di php; cek docker compose logs nginx php |
| Nama service tidak dikenali | Error could not resolve host: db atau minio | Pastikan setiap service mencantumkan networks: asistensi_net; cek dengan docker network inspect asistensi_net; jangan memakai IP container di konfigurasi |
| Akses Portainer disalahgunakan | Pihak lain menghentikan atau menghapus container | docker.sock memberi kendali penuh atas Docker di host; pakai password admin yang kuat, buka port 9443 hanya di jaringan lab, dan jangan bagikan akun |
| Peringatan sertifikat Portainer | Browser menampilkan peringatan koneksi tidak aman | Wajar karena Portainer memakai sertifikat self-signed; lanjutkan di jaringan lab atau pasang sertifikat sendiri |
| Penyiapan awal Portainer terkunci | Halaman meminta setup token atau penyiapan kedaluwarsa | Ambil token dari docker compose logs portainer; bila perlu restart container portainer lalu ulangi penyiapan |
| Nama jaringan tetap dipakai proyek lain | Container proyek lain ikut tergabung di asistensi_net | Jalankan hanya satu salinan proyek per host; cek docker network ls sebelum up |
| Aplikasi gagal mengakses database | Error koneksi PDO / Connection refused saat db belum siap | Pakai healthcheck pada db dan depends_on condition: service_healthy; pastikan DB_HOST=db |
| Perubahan init.sql tidak berlaku | Tabel baru tidak muncul | Ingat init.sql hanya jalan pada volume kosong; reset dengan docker compose down -v hanya di lingkungan uji |
| Image MinIO tidak tersedia | pull access denied untuk minio/minio | Pakai cgr.dev/chainguard/minio; uji tarik image di VM lab pada P14; cadangan: object storage kompatibel S3 lain tanpa mengubah kode |
| Unggahan lampiran gagal | 413 Request Entity Too Large atau berkas terpotong | Set client_max_body_size 3m di Nginx serta upload_max_filesize dan post_max_size di PHP |
| Berkas berbahaya diunggah | File .php atau .exe disamarkan sebagai gambar | Periksa tipe dari isi berkas, batasi ke PNG/JPG/PDF, simpan dengan nama acak, dan sajikan hanya lewat lampiran.php |
| Data hilang saat demo | Antrean atau lampiran hilang setelah restart | Jangan memakai opsi -v saat demo; uji alur recreate sebelum UAS |
| Password ikut ter-commit | File .env muncul di repositori | Tambahkan .env ke .gitignore; hanya commit .env.example |
| Halaman asisten tanpa login | Pihak lain dapat mengubah status antrean | Diterima sebagai batas lingkup; aplikasi hanya dipakai di jaringan lab dan dicatat sebagai pengembangan lanjutan |
| Pembagian tugas tidak merata | Satu bagian tertinggal menjelang tenggat | Cek progres tiap pertemuan lewat issue/commit; anggota yang selesai lebih dulu membantu bagian lain |

# 6. Kesimpulan

SiAsis dirancang sebagai aplikasi web empat service yang lingkupnya cukup kecil untuk selesai sebelum UAS: Nginx sebagai pintu masuk pada port 8080:80, PHP-FPM 8.4 yang menerima permintaan lewat FastCGI pada port 9000, MySQL 8.4 sebagai service db dengan data di named volume `db_data`, dan MinIO sebagai object storage lampiran pertanyaan dengan data di named volume `minio_data`. Keempat service aplikasi terhubung melalui jaringan bridge `asistensi_net` dan saling memanggil dengan nama service, sedangkan Portainer berjalan di jaringan `admin_net` terpisah sebagai alat pemantauan stack. Keberhasilan proyek diukur dari tiga bukti: transaksi pendaftaran antrean tersimpan dan terbaca kembali, stack dapat dijalankan dengan satu perintah Compose, serta data dan lampiran tetap ada setelah container dibuat ulang. Ketiga bukti tersebut diperiksa melalui lembar uji fungsi, lembar uji persistensi, dan daftar periksa deployment pada bagian 5.

# Sumber

Rancangan compose (pola service Nginx dan MySQL, .env, named volume, init.sql) diadaptasi dari laporan praktik Docker Compose P12 milik anggota kelompok. Konfigurasi image mengikuti dokumentasi resmi image Docker Official Images untuk nginx, php, dan mysql di Docker Hub serta dokumentasi Docker Compose di docs.docker.com. Seri versi Docker Engine mengacu pada catatan rilis Docker Engine 29 di docs.docker.com/engine/release-notes/29/. Status distribusi image MinIO mengacu pada pengumuman Chainguard tentang image MinIO (chainguard.dev/unchained/secure-and-free-minio-chainguard-containers), integrasi S3 mengikuti dokumentasi AWS SDK for PHP versi 3, dan konfigurasi Portainer mengikuti panduan instalasi Portainer CE di Docker (docs.portainer.io/start/install-ce/server/docker/linux). Diagram arsitektur dibuat oleh kelompok untuk dokumen ini.
