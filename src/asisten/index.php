<?php declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';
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

// 5. Ringkasan untuk kartu statistik dan judul antrean
$sesiAktif = null;
foreach ($daftarSesi as $s) {
    if ((int) $s['id'] === $sesiDipilih) {
        $sesiAktif = $s;
    }
}
$jumlahPerStatus = array_fill_keys($statusValid, 0);
foreach ($antrean as $p) {
    $jumlahPerStatus[$p['status']]++;
}

awalHalaman($judulHalaman, 'Kelola sesi asistensi dan pantau antrean mahasiswa.', '/asisten/');
?>
                <section class="stats" aria-label="Ringkasan">
                    <?php kartuStatistik('Total Sesi', count($daftarSesi), 'kalender', 'biru'); ?>
                    <?php kartuStatistik('Antrean Sesi Ini', count($antrean), 'daftar', 'ungu'); ?>
                    <?php kartuStatistik('Menunggu', $jumlahPerStatus['menunggu'], 'jam', 'kuning'); ?>
                    <?php kartuStatistik('Selesai', $jumlahPerStatus['selesai'], 'cek', 'hijau'); ?>
                </section>

                <div class="grid-2">
                    <section class="card">
                        <div class="card-header">
                            <div>
                                <h2 id="judul-daftar-sesi">Daftar Sesi</h2>
                                <p class="card-sub">Pilih sesi untuk melihat antreannya.</p>
                            </div>
                        </div>

                        <?php if (!$daftarSesi): ?>
                            <div class="empty-state">
                                <?= ikon('kalender') ?>
                                <p>Belum ada sesi asistensi.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="judul-daftar-sesi">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Mata kuliah</th>
                                            <th>Topik</th>
                                            <th>Tanggal</th>
                                            <th>Jam</th>
                                            <th>Sisa kuota</th>
                                            <th>Antrean</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($daftarSesi as $s): ?>
                                            <?php $aktif = (int) $s['id'] === $sesiDipilih; ?>
                                            <tr class="<?= $aktif ? 'aktif' : '' ?>">
                                                <td data-label="Mata kuliah" class="sel-utama"><?= e($s['mata_kuliah']) ?></td>
                                                <td data-label="Topik"><?= e($s['topik']) ?></td>
                                                <td data-label="Tanggal" class="sel-angka"><?= e(date('d-m-Y', strtotime((string) $s['tanggal']))) ?></td>
                                                <td data-label="Jam" class="sel-angka"><?= e(substr((string) $s['jam_mulai'], 0, 5)) ?></td>
                                                <td data-label="Sisa kuota"><?= badgeKuota((int) $s['sisa_kuota'], (int) $s['kuota']) ?> <span class="teks-redup">/ <?= e($s['kuota']) ?></span></td>
                                                <td data-label="Antrean">
                                                    <a class="btn btn-kecil <?= $aktif ? 'btn-primary' : 'btn-outline' ?>" href="/asisten/index.php?sesi=<?= e($s['id']) ?>"<?= $aktif ? ' aria-current="true"' : '' ?>>Lihat</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- FORM TAMBAH SESI ASISTENSI -->
                    <section class="card">
                        <div class="card-header">
                            <div>
                                <h2>Tambah Sesi Asistensi Baru</h2>
                                <p class="card-sub">Sesi baru langsung tampil di halaman mahasiswa.</p>
                            </div>
                        </div>

                        <?php alertErrors($errorsSesi); ?>

                        <form method="POST" action="/asisten/" class="form">
                            <input type="hidden" name="aksi" value="tambah_sesi">

                            <div class="field">
                                <label for="mata_kuliah">Mata Kuliah</label>
                                <input type="text" id="mata_kuliah" name="mata_kuliah" maxlength="100" required value="<?= e($oldSesi['mata_kuliah']) ?>" placeholder="Contoh: Cloud Computing">
                            </div>

                            <div class="field">
                                <label for="topik">Topik Asistensi</label>
                                <input type="text" id="topik" name="topik" maxlength="150" required value="<?= e($oldSesi['topik']) ?>" placeholder="Contoh: Deployment Docker Compose">
                            </div>

                            <div class="field-row">
                                <div class="field">
                                    <label for="tanggal">Tanggal</label>
                                    <input type="date" id="tanggal" name="tanggal" required value="<?= e($oldSesi['tanggal']) ?>">
                                </div>
                                <div class="field">
                                    <label for="jam_mulai">Jam Mulai</label>
                                    <input type="time" id="jam_mulai" name="jam_mulai" required value="<?= e($oldSesi['jam_mulai']) ?>">
                                </div>
                            </div>

                            <div class="field">
                                <label for="kuota">Kuota Mahasiswa</label>
                                <input type="number" id="kuota" name="kuota" min="1" required value="<?= e($oldSesi['kuota']) ?>" placeholder="Contoh: 5">
                            </div>

                            <button type="submit" class="btn btn-primary btn-blok"><?= ikon('tambah') ?>Simpan Sesi</button>
                        </form>
                    </section>
                </div>

                <?php if ($daftarSesi): ?>
                    <section class="card">
                        <div class="card-header">
                            <div>
                                <h2 id="judul-antrean">Antrean Sesi</h2>
                                <?php if ($sesiAktif !== null): ?>
                                    <p class="card-sub">
                                        <?= e($sesiAktif['mata_kuliah']) ?> &middot; <?= e($sesiAktif['topik']) ?>
                                        &middot; <?= e(date('d-m-Y', strtotime((string) $sesiAktif['tanggal']))) ?>, <?= e(substr((string) $sesiAktif['jam_mulai'], 0, 5)) ?>
                                    </p>
                                <?php endif; ?>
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
                                            <th>NIM</th>
                                            <th>Pertanyaan</th>
                                            <th>Lampiran</th>
                                            <th>Status</th>
                                            <th>Ubah status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($antrean as $no => $p): ?>
                                            <tr>
                                                <td data-label="No"><span class="nomor"><?= $no + 1 ?></span></td>
                                                <td data-label="Nama" class="sel-utama"><?= e($p['nama']) ?></td>
                                                <td data-label="NIM" class="sel-angka"><?= e($p['nim']) ?></td>
                                                <td data-label="Pertanyaan" class="sel-panjang"><?= e($p['pertanyaan']) ?></td>
                                                <td data-label="Lampiran">
                                                    <?php if ($p['lampiran_key'] !== null): ?>
                                                        <a class="tautan-lampiran" href="/lampiran.php?id=<?= e($p['id']) ?>" target="_blank"><?= ikon('klip') ?><span><?= e($p['lampiran_nama']) ?></span></a>
                                                    <?php else: ?>
                                                        <span class="teks-redup">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-label="Status"><?= badgeStatus((string) $p['status']) ?></td>
                                                <td data-label="Ubah status">
                                                    <form method="post" action="/asisten/index.php" class="form-inline">
                                                        <input type="hidden" name="id" value="<?= e($p['id']) ?>">
                                                        <input type="hidden" name="sesi" value="<?= e($sesiDipilih) ?>">
                                                        <select name="status" aria-label="Status <?= e($p['nama']) ?>">
                                                            <?php foreach ($statusValid as $st): ?>
                                                                <option value="<?= e($st) ?>" <?= $st === $p['status'] ? 'selected' : '' ?>><?= e($st) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-kecil btn-primary">Simpan</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
<?php akhirHalaman();
