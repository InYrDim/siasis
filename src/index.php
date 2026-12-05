<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/layout.php';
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
                $pesanError = 'Gagal mengunggah lampiran, silakan coba lagi.';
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

// Ringkasan angka untuk kartu statistik
$sesiTersedia = count(array_filter($daftarSesi, fn (array $s): bool => (int) $s['sisa_kuota'] > 0));
$totalSisaKuota = array_sum(array_map(fn (array $s): int => max(0, (int) $s['sisa_kuota']), $daftarSesi));

awalHalaman('Daftar Sesi Asistensi', 'Pilih sesi yang tersedia lalu daftarkan diri ke antrean asistensi.', '/');
?>
                <?php if ($pesanSukses !== null): ?>
                    <div class="alert alert-success" role="status">
                        <?= ikon('cek') ?>
                        <div><?= e($pesanSukses) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($pesanError !== null): ?>
                    <div class="alert alert-error" role="alert">
                        <?= ikon('peringatan') ?>
                        <div><?= e($pesanError) ?></div>
                    </div>
                <?php endif; ?>

                <?php alertErrors($errorsForm); ?>

                <section class="stats" aria-label="Ringkasan">
                    <?php kartuStatistik('Total Sesi', count($daftarSesi), 'kalender', 'biru'); ?>
                    <?php kartuStatistik('Sesi Masih Dibuka', $sesiTersedia, 'cek', 'hijau'); ?>
                    <?php kartuStatistik('Sisa Kuota Keseluruhan', $totalSisaKuota, 'pengguna', 'ungu'); ?>
                </section>

                <div class="grid-2">
                    <!-- TABEL DAFTAR SESI -->
                    <section class="card">
                        <div class="card-header">
                            <div>
                                <h2 id="judul-sesi">Jadwal Sesi</h2>
                                <p class="card-sub">Sesi diurutkan dari tanggal terdekat.</p>
                            </div>
                        </div>

                        <?php if (count($daftarSesi) === 0): ?>
                            <div class="empty-state">
                                <?= ikon('kalender') ?>
                                <p>Belum ada sesi asistensi.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="judul-sesi">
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
                                                <td data-label="Mata Kuliah" class="sel-utama"><?= e($sesi['mata_kuliah']) ?></td>
                                                <td data-label="Topik"><?= e($sesi['topik']) ?></td>
                                                <td data-label="Tanggal" class="sel-angka"><?= e($tanggalFormat) ?></td>
                                                <td data-label="Jam" class="sel-angka"><?= e($jamFormat) ?></td>
                                                <td data-label="Kuota" class="sel-angka"><?= e($sesi['kuota']) ?></td>
                                                <td data-label="Sisa Kuota"><?= badgeKuota((int) $sesi['sisa_kuota'], (int) $sesi['kuota']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- FORM DAFTAR ANTREAN MAHASISWA -->
                    <section class="card">
                        <div class="card-header">
                            <div>
                                <h2>Daftar Antrean Asistensi</h2>
                                <p class="card-sub">Isi data diri dan kendala yang ingin dibahas.</p>
                            </div>
                        </div>

                        <form method="POST" action="/" enctype="multipart/form-data" class="form">
                            <input type="hidden" name="aksi" value="daftar_antrean">

                            <div class="field">
                                <label for="sesi_id">Pilih Sesi Asistensi</label>
                                <select id="sesi_id" name="sesi_id" required>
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

                            <div class="field-row">
                                <div class="field">
                                    <label for="nama">Nama Lengkap</label>
                                    <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($oldAntrean['nama']) ?>" placeholder="Contoh: Andi Imam Ardiansyah" autocomplete="name">
                                </div>

                                <div class="field">
                                    <label for="nim">NIM (12 Digit)</label>
                                    <input type="text" id="nim" name="nim" maxlength="12" pattern="\d{12}" inputmode="numeric" required value="<?= e($oldAntrean['nim']) ?>" placeholder="Contoh: 240209501047">
                                </div>
                            </div>

                            <div class="field">
                                <label for="pertanyaan">Topik / Pertanyaan Kendala</label>
                                <textarea id="pertanyaan" name="pertanyaan" rows="3" maxlength="500" required placeholder="Tuliskan pertanyaan atau bagian tugas yang ingin diasistensikan..."><?= e($oldAntrean['pertanyaan']) ?></textarea>
                            </div>

                            <div class="field">
                                <span class="label">Lampiran <span class="opsional">(opsional)</span></span>
                                <label class="dropzone" data-dropzone>
                                    <input type="file" id="lampiran" name="lampiran" class="dropzone-input" accept=".png,.jpg,.jpeg,.pdf,image/png,image/jpeg,application/pdf" aria-describedby="lampiran-info">
                                    <span class="dropzone-ikon"><?= ikon('unggah') ?></span>
                                    <span class="dropzone-teks"><strong>Klik untuk memilih berkas</strong> atau seret ke sini</span>
                                    <span class="dropzone-info" id="lampiran-info">PNG, JPG, atau PDF, maksimal 2 MB.</span>
                                </label>
                                <div class="berkas-terpilih" data-berkas hidden>
                                    <span class="berkas-ikon"><?= ikon('berkas') ?></span>
                                    <div class="berkas-detail">
                                        <span class="berkas-nama" data-berkas-nama></span>
                                        <span class="berkas-ukuran" data-berkas-ukuran></span>
                                        <span class="berkas-peringatan" data-berkas-peringatan hidden></span>
                                    </div>
                                    <button type="button" class="btn-ikon" data-berkas-hapus aria-label="Hapus lampiran"><?= ikon('silang') ?></button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-blok">Daftar Antrean</button>
                        </form>
                    </section>
                </div>
<?php akhirHalaman();
