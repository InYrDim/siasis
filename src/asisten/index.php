<?php declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

$judulHalaman = 'Halaman Asisten';
$statusValid = ['menunggu', 'dibahas', 'selesai'];
$pdo = db();

// 1. Proses ubah status (hanya jika form dikirim dengan metode POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
$stmt = $pdo->prepare('SELECT id, nama, nim, pertanyaan, status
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
                        <th>Status</th>
                        <th>Ubah status</th>
                    </tr>
                    <?php foreach ($antrean as $no => $p): ?>
                        <tr>
                            <td><?= $no + 1 ?></td>
                            <td><?= e($p['nama']) ?></td>
                            <td><?= e($p['nim']) ?></td>
                            <td><?= e($p['pertanyaan']) ?></td>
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
    </main>
</body>
</html>