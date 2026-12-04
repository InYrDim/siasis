-- Inisialisasi skema dan data awal database SiAsis
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS sesi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mata_kuliah VARCHAR(100) NOT NULL,
    topik VARCHAR(150) NOT NULL,
    tanggal DATE NOT NULL,
    jam_mulai TIME NOT NULL,
    kuota INT UNSIGNED NOT NULL,
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permintaan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sesi_id INT NOT NULL,
    nama VARCHAR(100) NOT NULL,
    nim CHAR(12) NOT NULL,
    pertanyaan VARCHAR(500) NOT NULL,
    -- Nama objek lampiran di bucket MinIO; NULL bila tanpa lampiran
    lampiran_key VARCHAR(255) NULL,
    lampiran_nama VARCHAR(255) NULL,
    status ENUM('menunggu', 'dibahas', 'selesai') NOT NULL DEFAULT 'menunggu',
    dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sesi_id) REFERENCES sesi(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data awal tabel sesi
INSERT INTO sesi (mata_kuliah, topik, tanggal, jam_mulai, kuota) VALUES
    ('Cloud Computing', 'Docker Compose dan volume', '2026-11-25', '13:00', 5),
    ('Pemrograman Web', 'Form dan validasi PHP', '2026-11-26', '10:00', 3);

-- Data awal tabel permintaan
INSERT INTO permintaan (sesi_id, nama, nim, pertanyaan, status) VALUES
    (1, 'Mahasiswa Contoh A', '230000000001', 'Mengapa data hilang setelah down -v?', 'menunggu'),
    (1, 'Mahasiswa Contoh B', '230000000002', 'Bedanya bind mount dan named volume?', 'selesai');
