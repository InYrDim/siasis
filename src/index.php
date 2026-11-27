<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$daftarSesi = [];
$pesanSukses = null;
$pesanError = null;
$errorsForm = [];

// Menyimpan nilai input lama jika terjadi error validasi
$oldSesi = [
    'mata_kuliah' => '',
    'topik'       => '',
    'tanggal'     => '',
    'jam_mulai'   => '',
    'kuota'       => '',
];

$oldAntrean = [
    'sesi_id'    => '',
    'nama'       => '',
    'nim'        => '',
    'pertanyaan' => '',
];

// Proses pengiriman form (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    // =========================================================================
    // AKSI 1: TAMBAH SESI ASISTENSI BARU
    // =========================================================================
    if ($aksi === 'tambah_sesi') {
        $oldSesi['mata_kuliah'] = trim((string) ($_POST['mata_kuliah'] ?? ''));
        $oldSesi['topik']       = trim((string) ($_POST['topik'] ?? ''));
        $oldSesi['tanggal']     = trim((string) ($_POST['tanggal'] ?? ''));
        $oldSesi['jam_mulai']   = trim((string) ($_POST['jam_mulai'] ?? ''));
        $oldSesi['kuota']       = trim((string) ($_POST['kuota'] ?? ''));

        // Validasi Input Tambah Sesi
        if ($oldSesi['mata_kuliah'] === '' || mb_strlen($oldSesi['mata_kuliah']) > 100) {
            $errorsForm[] = 'Mata kuliah wajib diisi (maksimal 100 karakter).';
        }
        if ($oldSesi['topik'] === '' || mb_strlen($oldSesi['topik']) > 150) {
            $errorsForm[] = 'Topik wajib diisi (maksimal 150 karakter).';
        }
        if ($oldSesi['tanggal'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $oldSesi['tanggal'])) {
            $errorsForm[] = 'Tanggal wajib diisi dengan format yang valid.';
        }
        if ($oldSesi['jam_mulai'] === '' || !preg_match('/^\d{2}:\d{2}$/', $oldSesi['jam_mulai'])) {
            $errorsForm[] = 'Jam mulai wajib diisi dengan format yang valid.';
        }
        if (!ctype_digit($oldSesi['kuota']) || (int) $oldSesi['kuota'] < 1) {
            $errorsForm[] = 'Kuota wajib berupa angka minimal 1.';
        }

        if (count($errorsForm) === 0) {
            try {
                $stmtInsert = db()->prepare('
                    INSERT INTO sesi (mata_kuliah, topik, tanggal, jam_mulai, kuota)
                    VALUES (:mata_kuliah, :topik, :tanggal, :jam_mulai, :kuota)
                ');
                $stmtInsert->execute([
                    ':mata_kuliah' => $oldSesi['mata_kuliah'],
                    ':topik'       => $oldSesi['topik'],
                    ':tanggal'     => $oldSesi['tanggal'],
                    ':jam_mulai'   => $oldSesi['jam_mulai'],
                    ':kuota'       => (int) $oldSesi['kuota'],
                ]);

                $pesanSukses = 'Sesi asistensi baru berhasil ditambahkan.';
                $oldSesi = ['mata_kuliah' => '', 'topik' => '', 'tanggal' => '', 'jam_mulai' => '', 'kuota' => ''];
            } catch (PDOException $exception) {
                error_log('Gagal menambah sesi: ' . $exception->getMessage());
                $pesanError = 'Terjadi kesalahan saat menyimpan sesi ke database.';
            }
        }
    }

    // =========================================================================
    // AKSI 2: DAFTAR ANTREAN (PERMINTAAN) ASISTENSI
    // =========================================================================
    if ($aksi === 'daftar_antrean') {
        $oldAntrean['sesi_id']    = trim((string) ($_POST['sesi_id'] ?? ''));
        $oldAntrean['nama']       = trim((string) ($_POST['nama'] ?? ''));
        $oldAntrean['nim']        = trim((string) ($_POST['nim'] ?? ''));
        $oldAntrean['pertanyaan'] = trim((string) ($_POST['pertanyaan'] ?? ''));

        // Validasi Input Daftar Antrean
        if (!ctype_digit($oldAntrean['sesi_id']) || (int) $oldAntrean['sesi_id'] < 1) {
            $errorsForm[] = 'Pilih sesi asistensi yang valid.';
        }
        if ($oldAntrean['nama'] === '' || mb_strlen($oldAntrean['nama']) > 100) {
            $errorsForm[] = 'Nama mahasiswa wajib diisi (maksimal 100 karakter).';
        }
        if (!preg_match('/^\d{12}$/', $oldAntrean['nim'])) {
            $errorsForm[] = 'NIM wajib terdiri dari tepat 12 digit angka.';
        }
        if ($oldAntrean['pertanyaan'] === '' || mb_strlen($oldAntrean['pertanyaan']) > 500) {
            $errorsForm[] = 'Pertanyaan/kendala wajib diisi (maksimal 500 karakter).';
        }

        if (count($errorsForm) === 0) {
            try {
                $pdo = db();
                // Cek sisa kuota sesi yang dipilih sebelum menyimpan
                $stmtCek = $pdo->prepare('
                    SELECT s.kuota, COUNT(p.id) AS terisi
                    FROM sesi s
                    LEFT JOIN permintaan p ON p.sesi_id = s.id
                    WHERE s.id = :sesi_id
                    GROUP BY s.id
                ');
                $stmtCek->execute([':sesi_id' => (int) $oldAntrean['sesi_id']]);
                $dataSesi = $stmtCek->fetch();

                if (!$dataSesi) {
                    $errorsForm[] = 'Sesi asistensi yang dipilih tidak ditemukan.';
                } elseif (((int) $dataSesi['kuota'] - (int) $dataSesi['terisi']) <= 0) {
                    $errorsForm[] = 'Maaf, kuota untuk sesi asistensi tersebut sudah penuh.';
                } else {
                    $stmtDaftar = $pdo->prepare('
                        INSERT INTO permintaan (sesi_id, nama, nim, pertanyaan, status)
                        VALUES (:sesi_id, :nama, :nim, :pertanyaan, \'menunggu\')
                    ');
                    $stmtDaftar->execute([
                        ':sesi_id'    => (int) $oldAntrean['sesi_id'],
                        ':nama'       => $oldAntrean['nama'],
                        ':nim'        => $oldAntrean['nim'],
                        ':pertanyaan' => $oldAntrean['pertanyaan'],
                    ]);

                    $pesanSukses = 'Pendaftaran antrean berhasil! Silakan tunggu giliran pada Halaman Asisten.';
                    $oldAntrean = ['sesi_id' => '', 'nama' => '', 'nim' => '', 'pertanyaan' => ''];
                }
            } catch (PDOException $exception) {
                error_log('Gagal mendaftar antrean: ' . $exception->getMessage());
                $pesanError = 'Terjadi kesalahan saat menyimpan pendaftaran antrean.';
            }
        }
    }
}

// =========================================================================
// AMBIL DAFTAR SESI TERBARU UNTUK DITAMPILKAN DI TABEL & DROPDOWN FORM
// =========================================================================
try {
    $sql = '
        SELECT
            s.id,
            s.mata_kuliah,
            s.topik,
            s.tanggal,
            s.jam_mulai,
            s.kuota,
            COUNT(p.id) AS terisi,
            CAST(s.kuota AS SIGNED) - COUNT(p.id) AS sisa_kuota
        FROM sesi s
        LEFT JOIN permintaan p ON p.sesi_id = s.id
        GROUP BY s.id
        ORDER BY s.tanggal ASC, s.jam_mulai ASC
    ';

    $stmt = db()->query($sql);
    $daftarSesi = $stmt->fetchAll();
} catch (PDOException $exception) {
    error_log('Kesalahan database pada halaman utama: ' . $exception->getMessage());
    $pesanError = 'Gagal terhubung ke database. Silakan coba lagi nanti.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Sesi Asistensi - SiAsis</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <main class="container">
        <header class="page-header">
            <h1>Daftar Sesi Asistensi</h1>
            <nav class="nav-links">
                <a href="/asisten/">Halaman Asisten</a>
            </nav>
        </header>

        <?php if ($pesanSukses !== null): ?>
            <div class="alert-success" role="status" style="background:#dcfce7;color:#166534;padding:12px;border-radius:6px;margin-bottom:16px;">
                <?= e($pesanSukses) ?>
            </div>
        <?php endif; ?>

        <?php if ($pesanError !== null): ?>
            <div class="alert-error" role="alert">
                <?= e($pesanError) ?>
            </div>
        <?php endif; ?>

        <?php if (count($errorsForm) > 0): ?>
            <div class="alert-error" role="alert" style="margin-bottom:16px;">
                <strong>Periksa kembali input Anda:</strong>
                <ul style="margin:6px 0 0 18px;">
                    <?php foreach ($errorsForm as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- TABEL DAFTAR SESI -->
        <section style="margin-bottom: 32px;">
            <?php if (count($daftarSesi) === 0): ?>
                <p class="empty-state">Belum ada sesi asistensi.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Mata Kuliah</th>
                            <th>Topik</th>
                            <th>Tanggal</th>
                            <th>Jam</th>
                            <th>Kuota</th>
                            <th>Sisa Kuota</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftarSesi as $sesi): ?>
                            <?php
                            $tanggalFormat = date('d-m-Y', (int) strtotime((string) $sesi['tanggal']));
                            $jamFormat = date('H.i', (int) strtotime((string) $sesi['jam_mulai']));
                            ?>
                            <tr>
                                <td><?= e($sesi['mata_kuliah']) ?></td>
                                <td><?= e($sesi['topik']) ?></td>
                                <td><?= e($tanggalFormat) ?></td>
                                <td><?= e($jamFormat) ?></td>
                                <td><?= e($sesi['kuota']) ?></td>
                                <td><?= e($sesi['sisa_kuota']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0;">

        <!-- FORM DAFTAR ANTREAN MAHASISWA -->
        <section style="margin-bottom: 32px;">
            <h2>Daftar Antrean Asistensi</h2>
            <form method="POST" action="/" style="display:grid;gap:12px;max-width:520px;margin-top:12px;">
                <input type="hidden" name="aksi" value="daftar_antrean">

                <div>
                    <label for="sesi_id" style="display:block;font-weight:600;margin-bottom:4px;">Pilih Sesi Asistensi</label>
                    <select id="sesi_id" name="sesi_id" required style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                        <option value="">-- Pilih Mata Kuliah & Topik --</option>
                        <?php foreach ($daftarSesi as $sesi): ?>
                            <?php
                            $sisa = (int) $sesi['sisa_kuota'];
                            $tgl = date('d-m-Y', (int) strtotime((string) $sesi['tanggal']));
                            $selected = ((string) $sesi['id'] === $oldAntrean['sesi_id']) ? 'selected' : '';
                            $disabled = ($sisa <= 0) ? 'disabled' : '';
                            ?>
                            <option value="<?= e($sesi['id']) ?>" <?= $selected ?> <?= $disabled ?>>
                                <?= e($sesi['mata_kuliah']) ?> - <?= e($sesi['topik']) ?> (<?= e($tgl) ?> | Sisa: <?= $sisa ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="nama" style="display:block;font-weight:600;margin-bottom:4px;">Nama Lengkap</label>
                    <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($oldAntrean['nama']) ?>" placeholder="Contoh: Andi Imam Ardiansyah" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                </div>

                <div>
                    <label for="nim" style="display:block;font-weight:600;margin-bottom:4px;">NIM (12 Digit)</label>
                    <input type="text" id="nim" name="nim" maxlength="12" pattern="\d{12}" required value="<?= e($oldAntrean['nim']) ?>" placeholder="Contoh: 240209501047" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                </div>

                <div>
                    <label for="pertanyaan" style="display:block;font-weight:600;margin-bottom:4px;">Topik / Pertanyaan Kendala</label>
                    <textarea id="pertanyaan" name="pertanyaan" rows="3" maxlength="500" required placeholder="Tuliskan pertanyaan atau bagian tugas yang ingin diasistensikan..." style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;"><?= e($oldAntrean['pertanyaan']) ?></textarea>
                </div>

                <div>
                    <button type="submit" style="padding:10px 16px;background:#2563eb;color:#fff;border:none;border-radius:4px;cursor:pointer;font-weight:600;">Daftar Antrean</button>
                </div>
            </form>
        </section>

        <hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0;">

        <!-- FORM TAMBAH SESI ASISTENSI -->
        <section>
            <h2>Tambah Sesi Asistensi Baru</h2>
            <form method="POST" action="/" style="display:grid;gap:12px;max-width:520px;margin-top:12px;">
                <input type="hidden" name="aksi" value="tambah_sesi">

                <div>
                    <label for="mata_kuliah" style="display:block;font-weight:600;margin-bottom:4px;">Mata Kuliah</label>
                    <input type="text" id="mata_kuliah" name="mata_kuliah" maxlength="100" required value="<?= e($oldSesi['mata_kuliah']) ?>" placeholder="Contoh: Cloud Computing" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                </div>

                <div>
                    <label for="topik" style="display:block;font-weight:600;margin-bottom:4px;">Topik Asistensi</label>
                    <input type="text" id="topik" name="topik" maxlength="150" required value="<?= e($oldSesi['topik']) ?>" placeholder="Contoh: Deployment Docker Compose" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <label for="tanggal" style="display:block;font-weight:600;margin-bottom:4px;">Tanggal</label>
                        <input type="date" id="tanggal" name="tanggal" required value="<?= e($oldSesi['tanggal']) ?>" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                    </div>
                    <div>
                        <label for="jam_mulai" style="display:block;font-weight:600;margin-bottom:4px;">Jam Mulai</label>
                        <input type="time" id="jam_mulai" name="jam_mulai" required value="<?= e($oldSesi['jam_mulai']) ?>" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                    </div>
                </div>

                <div>
                    <label for="kuota" style="display:block;font-weight:600;margin-bottom:4px;">Kuota Mahasiswa</label>
                    <input type="number" id="kuota" name="kuota" min="1" required value="<?= e($oldSesi['kuota']) ?>" placeholder="Contoh: 5" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:4px;">
                </div>

                <div>
                    <button type="submit" style="padding:10px 16px;background:#059669;color:#fff;border:none;border-radius:4px;cursor:pointer;font-weight:600;">Simpan Sesi</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
