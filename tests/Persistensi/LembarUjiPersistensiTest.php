<?php declare(strict_types=1);

namespace SiAsis\Tests\Persistensi;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Browser;
use SiAsis\Tests\Compose;
use SiAsis\Tests\LangkahPengguna;

/**
 * Lembar uji persistensi data (dokumen rencana bagian 5.4). Dijalankan setelah lembar uji
 * fungsi tanpa mengosongkan database, karena memakai data dari TF-03, TF-06, dan TF-09.
 */
final class LembarUjiPersistensiTest extends TestCase
{
    use LangkahPengguna;

    private const SESI_CONTOH = 'Docker Compose dan volume';
    private const DATA_AWAL = 'SELECT id, nama, status, lampiran_key FROM permintaan ORDER BY id';

    private Browser $browser;

    protected function setUp(): void
    {
        if (!Compose::stackLokal()) {
            $this->markTestSkipped('Uji persistensi menjalankan docker compose, jalankan test di host Docker yang sama');
        }
        $this->browser = new Browser();
    }

    /**
     * @return array{baris: list<array<string, string>>, lampiran: string, md5: string}
     */
    #[TestDox('TP-01: data awal memuat baris dari TF-03, TF-06, dan TF-09')]
    public function test_tp01_catat_data_awal(): array
    {
        $baris = Compose::sql(self::DATA_AWAL);
        $perNama = array_column($baris, null, 'nama');

        $this->assertSame('selesai', $perNama['Mahasiswa Uji 1']['status'] ?? null, 'Baris TF-03 (status dari TF-07)');
        $this->assertArrayHasKey('Mahasiswa Uji 2', $perNama, 'Baris TF-06');
        $this->assertStringStartsWith('permintaan/', $perNama['Mahasiswa Uji 5']['lampiran_key'] ?? '', 'Baris TF-09 dengan lampiran');

        $lampiran = $this->tautanLampiranTf09();
        $unduhan = $this->browser->get($lampiran);
        $this->assertSame(200, $unduhan->status);

        return ['baris' => $baris, 'lampiran' => $lampiran, 'md5' => md5($unduhan->body)];
    }

    #[Depends('test_tp01_catat_data_awal')]
    #[TestDox('TP-02: docker compose down (tanpa -v) menghapus container, volume db_data, minio_data, dan portainer_data tetap ada')]
    public function test_tp02_down_tanpa_hapus_volume(): void
    {
        Compose::jalankan(['down']);

        $this->assertSame([], Compose::jalankan(['ps', '--all', '--quiet']), 'Container proyek seharusnya terhapus');
        $volume = Compose::exec(['docker', 'volume', 'ls', '--format', '{{.Name}}']);
        foreach (['siasis_db_data', 'siasis_minio_data', 'siasis_portainer_data'] as $nama) {
            $this->assertContains($nama, $volume);
        }
    }

    #[Depends('test_tp02_down_tanpa_hapus_volume')]
    #[TestDox('TP-03: docker compose up -d --force-recreate menjalankan kelima service (db healthy) dan akun admin Portainer masih ada')]
    public function test_tp03_up_force_recreate(): void
    {
        Compose::jalankan(['up', '-d', '--force-recreate', '--wait']);

        $status = [];
        foreach (Compose::jalankan(['ps', '--format', '{{.Service}}|{{.State}}|{{.Health}}']) as $baris) {
            [$service, $state, $health] = explode('|', $baris);
            $status[$service] = [$state, $health];
        }
        ksort($status);

        $this->assertSame(['db', 'minio', 'nginx', 'php', 'portainer'], array_keys($status));
        foreach ($status as $service => [$state]) {
            $this->assertSame('running', $state, "Service $service seharusnya Up");
        }
        $this->assertSame('healthy', $status['db'][1]);

        // 204 = akun admin sudah ada, 404 = Portainer meminta penyiapan akun baru
        $this->assertSame(204, $this->statusPortainer('/api/users/admin/check'), 'Akun admin Portainer seharusnya masih ada');
    }

    /**
     * @param array{baris: list<array<string, string>>, lampiran: string, md5: string} $awal
     */
    #[Depends('test_tp01_catat_data_awal')]
    #[Depends('test_tp03_up_force_recreate')]
    #[TestDox('TP-04: setelah recreate, data permintaan sama persis dengan TP-01 dan lampiran TF-09 tetap utuh')]
    public function test_tp04_data_tetap_ada(array $awal): void
    {
        $this->assertSame($awal['baris'], Compose::sql(self::DATA_AWAL));

        $sesiUji = $this->pilihSesi($this->browser, 'Uji SiAsis');
        $antrean = $this->browser->get('/antrean.php?sesi=' . $sesiUji);
        $this->assertSame(['1', 'Mahasiswa Uji 1', 'selesai'], $this->barisTabel($antrean->body, 'Mahasiswa Uji 1'));

        $this->assertSame($awal['lampiran'], $this->tautanLampiranTf09());
        $unduhan = $this->browser->get($awal['lampiran']);
        $this->assertSame(200, $unduhan->status);
        $this->assertSame($awal['md5'], md5($unduhan->body), 'Isi lampiran TF-09 harus sama dengan sebelum recreate');
    }

    /**
     * @param array{baris: list<array<string, string>>, lampiran: string, md5: string} $awal
     */
    #[Depends('test_tp01_catat_data_awal')]
    #[Depends('test_tp04_data_tetap_ada')]
    #[TestDox('TP-05: setelah docker compose restart db minio, daftar sesi tampil lagi dan lampiran TF-09 tetap terbuka')]
    public function test_tp05_restart_db_minio(array $awal): void
    {
        Compose::jalankan(['restart', 'db', 'minio']);

        // db dan minio butuh beberapa detik sampai siap; pengguna memuat ulang halaman seperti di browser
        for ($percobaan = 0; $percobaan < 30; $percobaan++) {
            $halaman = $this->browser->get('/');
            $unduhan = $this->browser->get($awal['lampiran']);
            if (str_contains($halaman->body, self::SESI_CONTOH) && $unduhan->status === 200) {
                break;
            }
            sleep(1);
        }

        $this->assertSame(
            ['Cloud Computing', 'Docker Compose dan volume', '25-11-2026', '13.00', '5', '0'],
            $this->barisTabel($halaman->body, self::SESI_CONTOH)
        );
        $this->assertSame(
            ['Pemrograman Web', 'Form dan validasi PHP', '26-11-2026', '10.00', '3', '3'],
            $this->barisTabel($halaman->body, 'Form dan validasi PHP')
        );
        $this->assertSame(200, $unduhan->status);
        $this->assertSame($awal['md5'], md5($unduhan->body), 'Lampiran TF-09 tetap terbuka utuh');
    }

    private function statusPortainer(string $path): int
    {
        $host = (string) parse_url((string) getenv('SIASIS_URL'), PHP_URL_HOST);
        $ch = curl_init("https://$host:9443$path");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            // Portainer memakai sertifikat self-signed
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        curl_exec($ch);

        return (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    }

    private function tautanLampiranTf09(): string
    {
        $sesiContoh = $this->pilihSesi($this->browser, self::SESI_CONTOH);
        $halaman = $this->browser->get('/asisten/index.php?sesi=' . $sesiContoh)->body;
        $tautan = $this->tautanDiBaris($halaman, 'Mahasiswa Uji 5');
        $this->assertNotNull($tautan, 'Tautan lampiran TF-09 tidak ditemukan');

        return $tautan;
    }
}
