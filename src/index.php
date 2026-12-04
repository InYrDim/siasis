<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/storage.php';

// Tipe lampiran yang diterima beserta ekstensi nama objeknya
const EKSTENSI_LAMPIRAN = [
    'image/png'       => 'png',
    'image/jpeg'      => 'jpg',
    'application/pdf' => 'pdf',
];
const BATAS_LAMPIRAN = 2 * 1024 * 1024;

$daftarSesi = [];
$pesanSukses = null;
$pesanError = null;
$errorsForm = [];

// Menyimpan nilai input lama jika terjadi error validasi
$oldAntrean = [
    'sesi_id'    => '',
    'nama'       => '',
    'nim'        => '',
    'pertanyaan' => '',
];

// Nginx mengalihkan ke sini (error_page 413) bila unggahan melebihi client_max_body_size
if (($_GET['galat'] ?? '') === 'ukuran_lampiran') {
    $errorsForm[] = 'Ukuran lampiran melebihi 2 MB.';
}

// Proses pengiriman form (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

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
        if ($oldAntrean['nama'] === '') {
            $errorsForm[] = 'Nama wajib diisi.';
        } elseif (mb_strlen($oldAntrean['nama']) > 100) {
            $errorsForm[] = 'Nama maksimal 100 karakter.';
        }
        if (!preg_match('/^\d{12}$/', $oldAntrean['nim'])) {
            $errorsForm[] = 'NIM harus 12 digit angka.';
        }
        if ($oldAntrean['pertanyaan'] === '' || mb_strlen($oldAntrean['pertanyaan']) > 500) {
            $errorsForm[] = 'Pertanyaan/kendala wajib diisi (maksimal 500 karakter).';
        }

        // Lampiran opsional; tipe ditentukan dari isi berkas, bukan ekstensi
        $lampiran = null;
        $berkas = $_FILES['lampiran'] ?? null;
        if (is_array($berkas) && $berkas['error'] !== UPLOAD_ERR_NO_FILE) {
            $mime = $berkas['error'] === UPLOAD_ERR_OK
                ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($berkas['tmp_name'])
                : '';

            if (in_array($berkas['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $berkas['size'] > BATAS_LAMPIRAN) {
                $errorsForm[] = 'Ukuran lampiran melebihi 2 MB.';
            } elseif ($berkas['error'] !== UPLOAD_ERR_OK) {
                $errorsForm[] = 'Lampiran gagal diunggah, silakan coba lagi.';
            } elseif (!isset(EKSTENSI_LAMPIRAN[$mime])) {
                $errorsForm[] = 'Lampiran ditolak: tipe tidak didukung (hanya PNG, JPG, atau PDF).';
            } else {
                $lampiran = [
                    'path' => $berkas['tmp_name'],
                    'nama' => basename((string) $berkas['name']),
                    'mime' => $mime,
                ];
            }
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
                    // Unggah lampiran ke MinIO dengan nama objek acak
                    $lampiranKey = null;
                    $lampiranNama = null;
                    if ($lampiran !== null) {
                        $lampiranKey = sprintf(
                            'permintaan/%d/%s.%s',
                            (int) $oldAntrean['sesi_id'],
                            bin2hex(random_bytes(8)),
                            EKSTENSI_LAMPIRAN[$lampiran['mime']]
                        );
                        $lampiranNama = $lampiran['nama'];
                        s3()->putObject([
                            'Bucket'      => bucket(),
                            'Key'         => $lampiranKey,
                            'SourceFile'  => $lampiran['path'],
                            'ContentType' => $lampiran['mime'],
                        ]);
                    }

                    try {
                        $stmtDaftar = $pdo->prepare('
                            INSERT INTO permintaan (sesi_id, nama, nim, pertanyaan, lampiran_key, lampiran_nama, status)
                            VALUES (:sesi_id, :nama, :nim, :pertanyaan, :lampiran_key, :lampiran_nama, \'menunggu\')
                        ');
                        $stmtDaftar->execute([
                            ':sesi_id'       => (int) $oldAntrean['sesi_id'],
                            ':nama'          => $oldAntrean['nama'],
                            ':nim'           => $oldAntrean['nim'],
                            ':pertanyaan'    => $oldAntrean['pertanyaan'],
                            ':lampiran_key'  => $lampiranKey,
                            ':lampiran_nama' => $lampiranNama,
                        ]);
                    } catch (PDOException $exception) {
                        // Hapus objek yang sudah terunggah agar tidak tertinggal di bucket
                        if ($lampiranKey !== null) {
                            s3()->deleteObject(['Bucket' => bucket(), 'Key' => $lampiranKey]);
                        }
                        throw $exception;
                    }

                    // Redirect ke halaman antrean agar mahasiswa melihat nomor urutnya
                    header('Location: /antrean.php?sesi=' . (int) $oldAntrean['sesi_id'], true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
                error_log('Gagal mendaftar antrean: ' . $exception->getMessage());
                $pesanError = 'Terjadi kesalahan saat menyimpan pendaftaran antrean.';
            } catch (Aws\Exception\AwsException $exception) {
                error_log('Gagal mengunggah lampiran: ' . $exception->getMessage());
                $pesanError = 'Terjadi kesalahan saat menyimpan lampiran.';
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
            <form method="POST" action="/" enctype="multipart/form-data" style="display:grid;gap:12px;max-width:520px;margin-top:12px;">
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
                    <label for="lampiran" style="display:block;font-weight:600;margin-bottom:4px;">Lampiran (opsional)</label>
                    <input type="file" id="lampiran" name="lampiran" accept=".png,.jpg,.jpeg,.pdf,image/png,image/jpeg,application/pdf">
                    <small style="display:block;color:#6b7280;margin-top:4px;">PNG, JPG, atau PDF, maksimal 2 MB.</small>
                </div>

                <div>
                    <button type="submit" style="padding:10px 16px;background:#2563eb;color:#fff;border:none;border-radius:4px;cursor:pointer;font-weight:600;">Daftar Antrean</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
