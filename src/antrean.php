<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$sesiId = (int) ($_GET['sesi'] ?? 0);
$pdo = db();

$stmtSesi = $pdo->prepare('SELECT mata_kuliah, topik, tanggal, jam_mulai FROM sesi WHERE id = :id');
$stmtSesi->execute([':id' => $sesiId]);
$sesi = $stmtSesi->fetch();

if (!$sesi) {
    http_response_code(404);
}

// Antrean diurutkan sesuai waktu daftar
$stmt = $pdo->prepare('SELECT nama, status FROM permintaan WHERE sesi_id = :sesi ORDER BY id ASC');
$stmt->execute([':sesi' => $sesiId]);
$antrean = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Antrean Sesi - SiAsis</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <main class="container">
        <header class="page-header">
            <h1>Antrean Sesi</h1>
            <nav class="nav-links">
                <a href="/">Kembali ke Daftar Sesi</a>
            </nav>
        </header>

        <?php if (!$sesi): ?>
            <p class="empty-state">Sesi asistensi tidak ditemukan.</p>
        <?php else: ?>
            <p>
                <?= e($sesi['mata_kuliah']) ?> - <?= e($sesi['topik']) ?>
                (<?= e(date('d-m-Y', strtotime((string) $sesi['tanggal']))) ?>, <?= e(substr((string) $sesi['jam_mulai'], 0, 5)) ?>)
            </p>

            <?php if (!$antrean): ?>
                <p class="empty-state">Belum ada yang mendaftar di sesi ini.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($antrean as $no => $p): ?>
                            <tr>
                                <td><?= $no + 1 ?></td>
                                <td><?= e($p['nama']) ?></td>
                                <td><?= e($p['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
