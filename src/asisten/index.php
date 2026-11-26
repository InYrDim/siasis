<?php declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$judulHalaman = 'Halaman Asisten';
$keterangan = 'Fitur halaman asisten akan diimplementasikan pada pertemuan P14–P15.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judulHalaman) ?> - SiAsis</title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <main class="container">
        <header class="page-header">
            <h1><?= e($judulHalaman) ?></h1>
            <nav class="nav-links">
                <a href="/"><?= e('Kembali ke Daftar Sesi') ?></a>
            </nav>
        </header>

        <p><?= e($keterangan) ?></p>
    </main>
</body>
</html>
