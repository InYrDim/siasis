<?php declare(strict_types=1);

/**
 * Kerangka halaman dashboard: sidebar navigasi, topbar, dan area konten.
 */

const IKON = [
    'kalender' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'pengguna' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'daftar'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'jam'      => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    'cek'      => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/>',
    'unggah'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
    'berkas'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
    'klip'     => '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
    'tambah'   => '<path d="M12 5v14M5 12h14"/>',
    'silang'   => '<path d="M18 6 6 18M6 6l12 12"/>',
    'kembali'  => '<path d="m15 18-6-6 6-6"/>',
    'peringatan' => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
];

function ikon(string $nama): string
{
    return '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . IKON[$nama] . '</svg>';
}

/**
 * Membuka dokumen sampai awal area konten. $aktif berisi path menu yang sedang dibuka.
 */
function awalHalaman(string $judul, string $subjudul, string $aktif): void
{
    $menu = [
        '/'        => ['Daftar Sesi', 'kalender'],
        '/asisten/' => ['Halaman Asisten', 'pengguna'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?> - SiAsis</title>
    <link rel="stylesheet" href="/assets/style.css">
    <script src="/assets/app.js" defer></script>
</head>
<body>
    <div class="app">
        <aside class="sidebar">
            <div class="sidebar-isi">
                <a class="brand" href="/">
                    <span class="brand-logo" aria-hidden="true">SA</span>
                    <span>
                        <span class="brand-nama">SiAsis</span>
                        <span class="brand-sub">Antrean Asistensi</span>
                    </span>
                </a>
                <nav class="menu" aria-label="Menu utama">
                    <span class="menu-judul">Menu</span>
                    <?php foreach ($menu as $href => [$label, $ikonMenu]): ?>
                        <a href="<?= e($href) ?>"<?= $href === $aktif ? ' aria-current="page"' : '' ?>>
                            <?= ikon($ikonMenu) ?>
                            <span><?= e($label) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </aside>

        <div class="main">
            <header class="topbar">
                <div>
                    <h1><?= e($judul) ?></h1>
                    <p class="topbar-sub"><?= e($subjudul) ?></p>
                </div>
            </header>

            <main class="content">
    <?php
}

function akhirHalaman(): void
{
    ?>
            </main>
        </div>
    </div>
</body>
</html>
    <?php
}

/**
 * Kartu ringkasan angka di bagian atas dashboard.
 */
function kartuStatistik(string $label, int|string $nilai, string $ikonKartu, string $warna): void
{
    ?>
    <div class="stat stat-<?= e($warna) ?>">
        <span class="stat-ikon"><?= ikon($ikonKartu) ?></span>
        <div>
            <p class="stat-label"><?= e($label) ?></p>
            <p class="stat-nilai"><?= e($nilai) ?></p>
        </div>
    </div>
    <?php
}

/**
 * Daftar pesan kesalahan validasi form.
 *
 * @param list<string> $errors
 */
function alertErrors(array $errors): void
{
    if (!$errors) {
        return;
    }
    ?>
    <div class="alert alert-error" role="alert">
        <?= ikon('peringatan') ?>
        <div>
            <strong>Periksa kembali input Anda:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php
}

/**
 * Badge berwarna untuk status antrean; teksnya tetap nilai status apa adanya.
 */
function badgeStatus(string $status): string
{
    return '<span class="badge badge-' . e($status) . '">' . e($status) . '</span>';
}

/**
 * Badge sisa kuota: hijau bila longgar, kuning bila hampir penuh, merah bila habis.
 */
function badgeKuota(int $sisa, int $kuota): string
{
    $warna = $sisa <= 0 ? 'habis' : ($sisa * 3 <= $kuota ? 'tipis' : 'longgar');

    return '<span class="badge badge-kuota-' . $warna . '">' . $sisa . '</span>';
}
