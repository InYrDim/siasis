<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/layout.php';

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

awalHalaman('Antrean Sesi', 'Pantau urutan dan status antrean asistensi.', '/');
?>
                <a class="tautan-kembali" href="/"><?= ikon('kembali') ?>Kembali ke Daftar Sesi</a>

                <section class="card">
                    <?php if (!$sesi): ?>
                        <div class="empty-state">
                            <?= ikon('peringatan') ?>
                            <p>Sesi asistensi tidak ditemukan.</p>
                        </div>
                    <?php else: ?>
                        <div class="card-header">
                            <div>
                                <h2 id="judul-antrean"><?= e($sesi['mata_kuliah']) ?> &middot; <?= e($sesi['topik']) ?></h2>
                                <p class="card-sub">
                                    <?= e(date('d-m-Y', strtotime((string) $sesi['tanggal']))) ?>, <?= e(substr((string) $sesi['jam_mulai'], 0, 5)) ?>
                                    &middot; <?= count($antrean) ?> mahasiswa terdaftar
                                </p>
                            </div>
                        </div>

                        <?php if (!$antrean): ?>
                            <div class="empty-state">
                                <?= ikon('pengguna') ?>
                                <p>Belum ada yang mendaftar di sesi ini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="judul-antrean">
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
                                                <td data-label="No"><span class="nomor"><?= $no + 1 ?></span></td>
                                                <td data-label="Nama" class="sel-utama"><?= e($p['nama']) ?></td>
                                                <td data-label="Status"><?= badgeStatus((string) $p['status']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
<?php akhirHalaman();
