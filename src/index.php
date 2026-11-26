<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$daftarSesi = [];
$pesanError = null;

try {
    // Ambil daftar sesi beserta jumlah permintaan dan sisa kuota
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
    // Catat detail error ke log server tanpa menampilkannya ke pengguna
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

        <?php if ($pesanError !== null): ?>
            <div class="alert-error" role="alert">
                <?= e($pesanError) ?>
            </div>
        <?php elseif (count($daftarSesi) === 0): ?>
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
    </main>
</body>
</html>
