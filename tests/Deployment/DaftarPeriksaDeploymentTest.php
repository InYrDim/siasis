<?php declare(strict_types=1);

namespace SiAsis\Tests\Deployment;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SiAsis\Tests\Browser;
use SiAsis\Tests\Compose;

/**
 * Daftar periksa deployment (dokumen rencana bagian 5.5). Hanya membaca keadaan stack
 * sehingga boleh diulang; D-11 butuh lampiran dari lembar uji fungsi (TF-09).
 */
final class DaftarPeriksaDeploymentTest extends TestCase
{
    protected function setUp(): void
    {
        if (!Compose::stackLokal()) {
            $this->markTestSkipped('Daftar periksa menjalankan docker compose, jalankan test di host Docker yang sama');
        }
    }

    #[TestDox('D-01: file compose valid (docker compose config -q tanpa error)')]
    public function test_d01_compose_valid(): void
    {
        $this->assertSame([], Compose::jalankan(['config', '-q']));
    }

    #[TestDox('D-02: port nginx terpublikasi 0.0.0.0:8080->80/tcp')]
    public function test_d02_port_nginx(): void
    {
        $this->assertStringContainsString('0.0.0.0:8080->80/tcp', $this->port('nginx'));
    }

    #[TestDox('D-03: port database hanya 3306/tcp tanpa pemetaan ke host')]
    public function test_d03_port_db_tertutup(): void
    {
        $this->assertStringContainsString('3306/tcp', $this->port('db'));
        $this->assertStringNotContainsString('->', $this->port('db'));
    }

    #[TestDox('D-04: php memakai nama service DB_HOST=db dan S3_ENDPOINT=http://minio:9000')]
    public function test_d04_nama_service(): void
    {
        $env = Compose::jalankan(['exec', '-T', 'php', 'env']);

        $this->assertContains('DB_HOST=db', $env);
        $this->assertContains('S3_ENDPOINT=http://minio:9000', $env);
    }

    #[TestDox('D-05: volume db_data, minio_data, dan portainer_data ada dan terpasang ke direktori data')]
    public function test_d05_volume_terpasang(): void
    {
        $volume = Compose::exec(['docker', 'volume', 'ls', '--format', '{{.Name}}']);
        $direktori = [
            'db' => ['siasis_db_data', '/var/lib/mysql'],
            'minio' => ['siasis_minio_data', '/data'],
            'portainer' => ['siasis_portainer_data', '/data'],
        ];

        foreach ($direktori as $service => [$nama, $tujuan]) {
            $this->assertContains($nama, $volume);
            Compose::exec(['docker', 'volume', 'inspect', $nama]);

            $mount = Compose::exec(['docker', 'inspect', "siasis-$service-1", '--format', '{{range .Mounts}}{{.Name}}={{.Destination}} {{end}}']);
            $this->assertContains("$nama=$tujuan", explode(' ', trim($mount[0])), "Volume $nama terpasang di $tujuan milik $service");
        }
    }

    #[TestDox('D-06: .env tidak ada di repositori, hanya .env.example')]
    public function test_d06_password_tidak_di_repo(): void
    {
        $berkas = Compose::exec(['git', '-C', dirname(__DIR__, 2), 'ls-files']);

        $this->assertNotContains('.env', $berkas);
        $this->assertContains('.env.example', $berkas);
    }

    #[TestDox('D-07: Nginx meneruskan PHP ke PHP-FPM (halaman .php tampil, nginx -t berhasil)')]
    public function test_d07_nginx_ke_php_fpm(): void
    {
        $halaman = (new Browser())->get('/index.php');

        $this->assertSame(200, $halaman->status);
        $this->assertMatchesRegularExpression('/^Content-Type:\s*text\/html/mi', $halaman->headers);
        $this->assertStringNotContainsString('<?php', $halaman->body, 'Kode PHP terkirim mentah, bukan dijalankan PHP-FPM');

        Compose::jalankan(['exec', '-T', 'nginx', 'nginx', '-t']);
    }

    #[TestDox('D-08: port 9000 milik php tidak terbuka ke host')]
    public function test_d08_port_php_tertutup(): void
    {
        $this->assertStringContainsString('9000/tcp', $this->port('php'));
        $this->assertStringNotContainsString('->', $this->port('php'));
    }

    #[TestDox('D-09: image MinIO dapat ditarik (docker compose pull minio)')]
    public function test_d09_pull_minio(): void
    {
        Compose::jalankan(['pull', 'minio']);
        $this->addToAssertionCount(1);
    }

    #[TestDox('D-10: MinIO tidak terbuka ke host')]
    public function test_d10_minio_tertutup(): void
    {
        $this->assertStringNotContainsString('->', $this->port('minio'));
    }

    #[TestDox('D-11: objek lampiran tersimpan di volume minio_data (folder permintaan/)')]
    public function test_d11_objek_di_volume(): void
    {
        $isi = Compose::exec(['docker', 'run', '--rm', '-v', 'siasis_minio_data:/data', 'alpine', 'ls', '/data/siasis']);

        $this->assertContains('permintaan', $isi);
    }

    #[TestDox('D-12: asistensi_net berisi nginx, php, db, dan minio (tanpa portainer)')]
    public function test_d12_jaringan_aplikasi(): void
    {
        $this->assertSame(['siasis-db-1', 'siasis-minio-1', 'siasis-nginx-1', 'siasis-php-1'], $this->anggotaJaringan('asistensi_net'));
    }

    #[TestDox('D-13: Portainer dapat diakses, login admin berhasil, environment local menampilkan kelima container')]
    public function test_d13_portainer(): void
    {
        $this->assertSame(200, $this->portainer('GET', '/')['status'], 'Halaman Portainer terbuka');

        $user = (string) getenv('PORTAINER_USER');
        $password = (string) getenv('PORTAINER_PASSWORD');
        if ($user === '' || $password === '') {
            $this->markTestIncomplete('Isi PORTAINER_USER dan PORTAINER_PASSWORD untuk menguji login; tanpa itu periksa login secara manual');
        }

        $login = $this->portainer('POST', '/api/auth', null, ['Username' => $user, 'Password' => $password]);
        $this->assertSame(200, $login['status'], 'Login admin Portainer');
        $token = $login['json']['jwt'];

        $environment = $this->portainer('GET', '/api/endpoints', $token)['json'];
        $local = array_values(array_filter($environment, fn (array $e) => $e['Name'] === 'local'));
        $this->assertNotEmpty($local, 'Environment local tidak ditemukan');

        $container = $this->portainer('GET', '/api/endpoints/' . $local[0]['Id'] . '/docker/containers/json', $token)['json'];
        $nama = array_map(fn (array $c) => ltrim($c['Names'][0], '/'), $container);
        foreach (['siasis-nginx-1', 'siasis-php-1', 'siasis-db-1', 'siasis-minio-1', 'siasis-portainer-1'] as $harus) {
            $this->assertContains($harus, $nama);
        }
    }

    #[TestDox('D-14: admin_net hanya berisi portainer dan asistensi_net tidak berisi portainer')]
    public function test_d14_jaringan_portainer_terpisah(): void
    {
        $this->assertSame(['siasis-portainer-1'], $this->anggotaJaringan('admin_net'));
        $this->assertNotContains('siasis-portainer-1', $this->anggotaJaringan('asistensi_net'));
    }

    #[TestDox('D-15: clone bersih lengkap (config valid dan image php dapat dibangun dari .env.example)')]
    public function test_d15_clone_bersih(): void
    {
        $folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siasis-clone-' . bin2hex(random_bytes(4));
        // Nama project terpisah agar tidak menyentuh stack yang sedang berjalan
        $compose = ['docker', 'compose', '--project-directory', $folder, '-p', 'siasis-clone'];

        try {
            Compose::exec(['git', 'clone', '--quiet', dirname(__DIR__, 2), $folder]);
            copy("$folder/.env.example", "$folder/.env");

            $this->assertSame([], Compose::exec([...$compose, 'config', '-q']));
            Compose::exec([...$compose, 'build', 'php']);
        } finally {
            try {
                Compose::exec(['docker', 'image', 'rm', 'siasis-clone-php']);
            } catch (RuntimeException) {
                // Image belum terbentuk bila build gagal
            }
            $this->hapusFolder($folder);
        }
    }

    private function port(string $service): string
    {
        return implode(' ', Compose::jalankan(['ps', $service, '--format', '{{.Ports}}']));
    }

    /**
     * @return list<string> nama container, terurut
     */
    private function anggotaJaringan(string $jaringan): array
    {
        $keluaran = Compose::exec(['docker', 'network', 'inspect', $jaringan, '--format', '{{range .Containers}}{{.Name}} {{end}}']);
        $nama = array_values(array_filter(explode(' ', trim($keluaran[0] ?? ''))));
        sort($nama);

        return $nama;
    }

    /**
     * @return array{status: int, json: mixed}
     */
    private function portainer(string $metode, string $path, ?string $token = null, ?array $isian = null): array
    {
        $host = (string) parse_url((string) getenv('SIASIS_URL'), PHP_URL_HOST);
        $ch = curl_init("https://$host:9443$path");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $metode,
            // Portainer memakai sertifikat self-signed
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => array_filter([
                'Content-Type: application/json',
                $token !== null ? "Authorization: Bearer $token" : null,
            ]),
        ]);
        if ($isian !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($isian));
        }
        $body = (string) curl_exec($ch);

        return ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'json' => json_decode($body, true)];
    }

    private function hapusFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }
        $isi = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($isi as $berkas) {
            // Objek git bersifat read-only di Windows
            chmod($berkas->getPathname(), 0777);
            $berkas->isDir() ? rmdir($berkas->getPathname()) : unlink($berkas->getPathname());
        }
        rmdir($folder);
    }
}
