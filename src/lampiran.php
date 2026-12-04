<?php declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/storage.php';

// Lampiran disajikan lewat PHP agar MinIO tidak perlu dibuka ke luar host
$id = (int) ($_GET['id'] ?? 0);

$stmt = db()->prepare('SELECT lampiran_key, lampiran_nama FROM permintaan WHERE id = :id');
$stmt->execute([':id' => $id]);
$permintaan = $stmt->fetch();

if (!$permintaan || $permintaan['lampiran_key'] === null) {
    http_response_code(404);
    exit('Lampiran tidak ditemukan.');
}

try {
    $objek = s3()->getObject(['Bucket' => bucket(), 'Key' => $permintaan['lampiran_key']]);
} catch (Aws\Exception\AwsException $exception) {
    error_log('Gagal mengambil lampiran: ' . $exception->getMessage());
    http_response_code(502);
    exit('Lampiran tidak dapat diambil dari penyimpanan.');
}

// Nama berkas asli hanya dipakai untuk tampilan; karakter selain aman diganti
$namaAman = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $permintaan['lampiran_nama']);

header('Content-Type: ' . $objek['ContentType']);
header('Content-Length: ' . $objek['ContentLength']);
header('Content-Disposition: inline; filename="' . $namaAman . '"');
header('X-Content-Type-Options: nosniff');
echo $objek['Body'];
