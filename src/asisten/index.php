<?php declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

$judulHalaman = 'Halaman Asisten';
$statusValid = ['menunggu', 'dibahas', 'selesai'];
$pdo = db();
$errorsSesi = [];

// Menyimpan nilai input lama jika terjadi error validasi
$oldSesi = [
    'mata_kuliah' => '',
    'topik'       => '',
    'tanggal'     => '',
    'jam_mulai'   => '',
    'kuota'       => '',
];

// 1a. Proses tambah sesi asistensi baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_sesi') {
    foreach (array_keys($oldSesi) as $kolom) {
        $oldSesi[$kolom] = trim((string) ($_POST[$kolom] ?? ''));
    }

    if ($oldSesi['mata_kuliah'] === '' || mb_strlen($oldSesi['mata_kuliah']) > 100) {
        $errorsSesi[] = 'Mata kuliah wajib diisi (maksimal 100 karakter).';
    }
    if ($oldSesi['topik'] === '' || mb_strlen($oldSesi['topik']) > 150) {
        $errorsSesi[] = 'Topik wajib diisi (maksimal 150 karakter).';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $oldSesi['tanggal'])) {
        $errorsSesi[] = 'Tanggal wajib diisi dengan format yang valid.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $oldSesi['jam_mulai'])) {
        $errorsSesi[] = 'Jam mulai wajib diisi dengan format yang valid.';
    }
    if (!ctype_digit($oldSesi['kuota']) || (int) $oldSesi['kuota'] < 1) {
        $errorsSesi[] = 'Kuota wajib berupa angka minimal 1.';
    }

    if (!$errorsSesi) {
        $stmt = $pdo->prepare('INSERT INTO sesi (mata_kuliah, topik, tanggal, jam_mulai, kuota)
                               VALUES (:mata_kuliah, :topik, :tanggal, :jam_mulai, :kuota)');
        $stmt->execute([
            ':mata_kuliah' => $oldSesi['mata_kuliah'],
            ':topik'       => $oldSesi['topik'],
            ':tanggal'     => $oldSesi['tanggal'],
            ':jam_mulai'   => $oldSesi['jam_mulai'],
            ':kuota'       => (int) $oldSesi['kuota'],
        ]);

        // Redirect ke daftar sesi agar refresh tidak menyimpan ulang
        header('Location: /', true, 303);
        exit;
    }
}

// 1b. Proses ubah status (hanya jika form dikirim dengan metode POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorsSesi && ($_POST['aksi'] ?? '') !== 'tambah_sesi') {
    $id = (int) ($_POST['id'] ?? 0);
    $sesiId = (int) ($_POST['sesi'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');

    // Validasi: id harus angka positif, status harus salah satu dari 3 nilai
    if ($id > 0 && in_array($status, $statusValid, true)) {
        $stmt = $pdo->prepare('UPDATE permintaan SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $id]);
    }

    // Redirect agar refresh halaman tidak mengirim ulang form
    header('Location: /asisten/index.php?sesi=' . $sesiId);
    exit;
}

// 2. Ambil daftar sesi beserta sisa kuota
// CAST AS SIGNED agar sisa kuota tidak error saat hasilnya negatif
$daftarSesi = $pdo->query(
    'SELECT s.id, s.mata_kuliah, s.topik, s.tanggal, s.jam_mulai, s.kuota,
            CAST(s.kuota AS SIGNED) - COUNT(p.id) AS sisa_kuota
       FROM sesi s
       LEFT JOIN permintaan p ON p.sesi_id = s.id
      GROUP BY s.id
      ORDER BY s.tanggal, s.jam_mulai'
)->fetchAll();

// 3. Tentukan sesi yang dipilih (default: sesi pertama)
$sesiDipilih = (int) ($_GET['sesi'] ?? 0);
$ditemukan = false;
foreach ($daftarSesi as $s) {
    if ((int) $s['id'] === $sesiDipilih) {
        $ditemukan = true;
        break;
    }
}
if (!$ditemukan) {
    $sesiDipilih = $daftarSesi ? (int) $daftarSesi[0]['id'] : 0;
}

// 4. Ambil antrean sesi terpilih, urut sesuai waktu daftar
$stmt = $pdo->prepare('SELECT id, nama, nim, pertanyaan, lampiran_key, lampiran_nama, status
                         FROM permintaan
                        WHERE sesi_id = :sesi
                        ORDER BY id ASC');
$stmt->execute([':sesi' => $sesiDipilih]);
$antrean = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judulHalaman) ?> - SiAsis</title>
    <link rel="stylesheet" href="/assets/style.css">
    <style>
        .tabel-asisten { border-collapse: collapse; width: 100%; margin: 12px 0; }
        .tabel-asisten th, .tabel-asisten td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; }
        .tabel-asisten th { background: #eee; }
        .tabel-asisten tr.aktif td { font-weight: bold; }
    </style>
</head>
<body>
    <main class="container">
        <header class="page-header">
            <h1><?= e($judulHalaman) ?></h1>
            <nav class="nav-links">
                <a href="/">Kembali ke Daftar Sesi</a>
            </nav>
        </header>

        <h2>Daftar Sesi</h2>
        <?php if (!$daftarSesi): ?>
            <p>Belum ada sesi asistensi.</p>
        <?php else: ?>
            <table class="tabel-asisten">
                <tr>
                    <th>Mata kuliah</th>
                    <th>Topik</th>
                    <th>Tanggal</th>
                    <th>Jam</th>
                    <th>Sisa kuota</th>
                    <th>Antrean</th>
                </tr>
                <?php foreach ($daftarSesi as $s): ?>
                    <tr class="<?= (int) $s['id'] === $sesiDipilih ? 'aktif' : '' ?>">
                        <td><?= e($s['mata_kuliah']) ?></td>
                        <td><?= e($s['topik']) ?></td>
                        <td><?= e(date('d-m-Y', strtotime((string) $s['tanggal']))) ?></td>
                        <td><?= e(substr((string) $s['jam_mulai'], 0, 5)) ?></td>
                        <td><?= e($s['sisa_kuota']) ?> / <?= e($s['kuota']) ?></td>
                        <td><a href="/asisten/index.php?sesi=<?= e($s['id']) ?>">Lihat</a></td>
                    </tr>
                <?php endforeach; ?>
            </table>

            <h2>Antrean Sesi</h2>
            <?php if (!$antrean): ?>
                <p>Belum ada yang mendaftar di sesi ini.</p>
            <?php else: ?>
                <table class="tabel-asisten">
                    <tr>
                        <th>No</th>
                        <th>Nama</th>
                        <th>NIM</th>
                        <th>Pertanyaan</th>
                        <th>Lampiran</th>
                        <th>Status</th>
                        <th>Ubah status</th>
                    </tr>
                    <?php foreach ($antrean as $no => $p): ?>
                        <tr>
                            <td><?= $no + 1 ?></td>
                            <td><?= e($p['nama']) ?></td>
                            <td><?= e($p['nim']) ?></td>
                            <td><?= e($p['pertanyaan']) ?></td>
                            <td>
                                <?php if ($p['lampiran_key'] !== null): ?>
                                    <a href="/lampiran.php?id=<?= e($p['id']) ?>" target="_blank"><?= e($p['lampiran_nama']) ?></a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?= e($p['status']) ?></td>
                            <td>
                                <form method="post" action="/asisten/index.php">
                                    <input type="hidden" name="id" value="<?= e($p['id']) ?>">
                                    <input type="hidden" name="sesi" value="<?= e($sesiDipilih) ?>">
                                    <select name="status">
                                        <?php foreach ($statusValid as $st): ?>
                                            <option value="<?= e($st) ?>" <?= $st === $p['status'] ? 'selected' : '' ?>><?= e($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0;">

        <!-- FORM TAMBAH SESI ASISTENSI -->
        <section>
            <h2>Tambah Sesi Asistensi Baru</h2>

            <?php if ($errorsSesi): ?>
                <div class="alert-error" role="alert" style="margin-bottom:16px;">
                    <strong>Periksa kembali input Anda:</strong>
                    <ul style="margin:6px 0 0 18px;">
                        <?php foreach ($errorsSesi as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="/asisten/" style="display:grid;gap:12px;max-width:520px;margin-top:12px;">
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