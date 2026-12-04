<?php declare(strict_types=1);

namespace SiAsis\Tests;

use RuntimeException;

/**
 * Menjalankan docker compose pada proyek ini, untuk uji yang perlu mematikan service.
 * Hanya berlaku bila test dijalankan di host Docker yang sama dengan SIASIS_URL.
 */
final class Compose
{
    public static function jalankan(string $argumen): void
    {
        $folderProyek = dirname(__DIR__);
        exec(sprintf('docker compose --project-directory %s %s 2>&1', escapeshellarg($folderProyek), $argumen), $keluaran, $kode);

        if ($kode !== 0) {
            throw new RuntimeException("docker compose $argumen gagal:\n" . implode("\n", $keluaran));
        }
    }

    public static function stackLokal(): bool
    {
        $host = parse_url((string) getenv('SIASIS_URL'), PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1'], true);
    }
}
