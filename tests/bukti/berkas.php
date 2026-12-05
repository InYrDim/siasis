<?php declare(strict_types=1);

// Membuat berkas lampiran untuk skenario bukti: php berkas.php <folder-tujuan>

require __DIR__ . '/../Berkas.php';

use SiAsis\Tests\Berkas;

$tujuan = $argv[1] ?? __DIR__ . '/berkas';
if (!is_dir($tujuan)) {
    mkdir($tujuan, 0777, true);
}

file_put_contents("$tujuan/error.png", Berkas::png(300));
file_put_contents("$tujuan/foto-2,5mb.png", Berkas::png(2560));
file_put_contents("$tujuan/foto-4mb.png", Berkas::png(4096));
file_put_contents("$tujuan/tugas.exe", 'MZ' . random_bytes(20000));
