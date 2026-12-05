<?php declare(strict_types=1);

namespace SiAsis\Tests;

use RuntimeException;

/**
 * Menjalankan docker compose pada proyek ini, untuk uji yang perlu mengatur container.
 * Hanya berlaku bila test dijalankan di host Docker yang sama dengan SIASIS_URL.
 */
final class Compose
{
    /**
     * @param list<string> $argumen misalnya ['stop', 'minio']
     * @return list<string> baris keluaran perintah
     */
    public static function jalankan(array $argumen, string $masukan = ''): array
    {
        return self::exec(['docker', 'compose', '--project-directory', dirname(__DIR__), ...$argumen], $masukan);
    }

    /**
     * Menjalankan query di service db seperti `docker compose exec db mysql -u app_user -p siasis`.
     *
     * @return list<array<string, string>> baris hasil query, kolom sesuai SELECT
     */
    public static function sql(string $query): array
    {
        $keluaran = self::jalankan(
            ['exec', '-T', 'db', 'sh', '-c', 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -B 2>/dev/null'],
            $query
        );
        if ($keluaran === []) {
            return [];
        }

        $kolom = explode("\t", array_shift($keluaran));

        return array_map(fn (string $baris) => array_combine($kolom, explode("\t", $baris)), $keluaran);
    }

    /**
     * Menjalankan perintah tanpa shell sehingga argumen tidak perlu di-escape.
     *
     * @param list<string> $perintah
     * @return list<string>
     */
    public static function exec(array $perintah, string $masukan = ''): array
    {
        // stderr ditulis ke berkas: pull/build menulis banyak progres ke stderr, dan pipe yang
        // tidak dibaca akan penuh sehingga proses berhenti menunggu (deadlock)
        $berkasGalat = tempnam(sys_get_temp_dir(), 'siasis-stderr');
        $proses = proc_open($perintah, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $berkasGalat, 'w']], $pipa);
        fwrite($pipa[0], $masukan);
        fclose($pipa[0]);
        $keluaran = (string) stream_get_contents($pipa[1]);
        $kode = proc_close($proses);
        $galat = (string) file_get_contents($berkasGalat);
        unlink($berkasGalat);

        if ($kode !== 0) {
            throw new RuntimeException(implode(' ', $perintah) . " gagal:\n" . $galat . $keluaran);
        }

        $baris = preg_split('/\R/', rtrim($keluaran));

        return $baris === [''] ? [] : $baris;
    }

    public static function stackLokal(): bool
    {
        $host = parse_url((string) getenv('SIASIS_URL'), PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1'], true);
    }
}
