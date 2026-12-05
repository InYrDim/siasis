<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use CURLStringFile;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Berkas;
use SiAsis\Tests\Browser;
use SiAsis\Tests\Compose;
use SiAsis\Tests\LangkahPengguna;

/**
 * Lembar uji fungsi (dokumen rencana bagian 5.3), dijalankan berurutan dengan data uji
 * yang sama seperti pengujian manual. Harus dijalankan pada database baru (volume kosong).
 */
final class LembarUjiFungsiTest extends TestCase
{
    use LangkahPengguna;

    private const SESI_UJI = 'Uji SiAsis';
    private const SESI_CONTOH = 'Docker Compose dan volume';
    private const PERTANYAAN = 'Apa itu healthcheck?';

    private Browser $browser;

    protected function setUp(): void
    {
        $this->browser = new Browser();
    }

    #[TestDox('TF-01: halaman daftar sesi memuat dua sesi contoh dari init.sql')]
    public function test_tf01_daftar_sesi(): void
    {
        $halaman = $this->browser->get('/');

        $this->assertSame(200, $halaman->status);
        $this->assertSame(2, $this->jumlahBarisTabel($halaman->body), 'Lembar uji harus dijalankan pada database baru');
        $this->assertSame(
            ['Cloud Computing', 'Docker Compose dan volume', '25-11-2026', '13.00', '5', '3'],
            $this->barisTabel($halaman->body, 'Docker Compose dan volume')
        );
        $this->assertSame(
            ['Pemrograman Web', 'Form dan validasi PHP', '26-11-2026', '10.00', '3', '3'],
            $this->barisTabel($halaman->body, 'Form dan validasi PHP')
        );
    }

    #[Depends('test_tf01_daftar_sesi')]
    #[TestDox('TF-02: asisten menambah sesi "Uji SiAsis" dan sesi muncul di daftar')]
    public function test_tf02_tambah_sesi(): string
    {
        $hasil = $this->tambahSesi($this->browser, [
            'mata_kuliah' => 'Cloud Computing',
            'topik' => self::SESI_UJI,
            'tanggal' => '2026-11-27',
            'jam_mulai' => '09:00',
            'kuota' => '2',
        ]);

        $this->assertTrue($hasil->isRedirect(), 'Setelah menyimpan, asisten dialihkan ke daftar sesi');
        $this->assertSame(
            ['Cloud Computing', 'Uji SiAsis', '27-11-2026', '09.00', '2', '2'],
            $this->barisTabel($this->browser->get('/')->body, self::SESI_UJI)
        );

        return $this->pilihSesi($this->browser, self::SESI_UJI);
    }

    #[Depends('test_tf02_tambah_sesi')]
    #[TestDox('TF-03: Mahasiswa Uji 1 mendaftar ke sesi TF-02 dan muncul di antrean nomor 1 dengan status menunggu')]
    public function test_tf03_daftar_antrean(string $sesiUji): string
    {
        $hasil = $this->daftarAntrean($this->browser, $sesiUji, [
            'nama' => 'Mahasiswa Uji 1',
            'nim' => '230000000011',
            'pertanyaan' => self::PERTANYAAN,
        ]);

        $this->assertTrue($hasil->isRedirect(), 'Setelah mendaftar, mahasiswa dialihkan ke halaman antrean');
        $antrean = $this->browser->get((string) $hasil->location());
        $this->assertSame(['1', 'Mahasiswa Uji 1', 'menunggu'], $this->barisTabel($antrean->body, 'Mahasiswa Uji 1'));

        return $sesiUji;
    }

    #[Depends('test_tf03_daftar_antrean')]
    #[TestDox('TF-04: pendaftaran dengan nama kosong ditolak dan antrean tidak bertambah')]
    public function test_tf04_nama_kosong(string $sesiUji): void
    {
        $hasil = $this->daftarAntrean($this->browser, $sesiUji, [
            'nama' => '',
            'nim' => '230000000012',
            'pertanyaan' => self::PERTANYAAN,
        ]);

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('Nama wajib diisi', $hasil->body);
        $this->assertSame(1, $this->jumlahAntrean($this->browser, $sesiUji));
    }

    #[Depends('test_tf03_daftar_antrean')]
    #[TestDox('TF-05: pendaftaran dengan NIM "23ABC" ditolak')]
    public function test_tf05_nim_tidak_valid(string $sesiUji): void
    {
        $hasil = $this->daftarAntrean($this->browser, $sesiUji, [
            'nama' => 'Mahasiswa Uji 2',
            'nim' => '23ABC',
            'pertanyaan' => self::PERTANYAAN,
        ]);

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('NIM harus 12 digit angka', $hasil->body);
        $this->assertSame(1, $this->jumlahAntrean($this->browser, $sesiUji));
    }

    #[Depends('test_tf03_daftar_antrean')]
    #[TestDox('TF-06: Mahasiswa Uji 2 memenuhi kuota sesi TF-02, Mahasiswa Uji 3 ditolak dan sisa kuota tampil 0')]
    public function test_tf06_kuota_penuh(string $sesiUji): void
    {
        $kedua = $this->daftarAntrean($this->browser, $sesiUji, [
            'nama' => 'Mahasiswa Uji 2',
            'nim' => '230000000012',
            'pertanyaan' => self::PERTANYAAN,
        ]);
        $this->assertTrue($kedua->isRedirect(), 'Peserta ke-2 seharusnya diterima');

        $ketiga = $this->daftarAntrean($this->browser, $sesiUji, [
            'nama' => 'Mahasiswa Uji 3',
            'nim' => '230000000013',
            'pertanyaan' => self::PERTANYAAN,
        ]);

        $this->assertFalse($ketiga->isRedirect());
        $this->assertMatchesRegularExpression('/kuota.*penuh/i', $ketiga->body);
        $this->assertSame(2, $this->jumlahAntrean($this->browser, $sesiUji));

        $baris = $this->barisTabel($this->browser->get('/')->body, self::SESI_UJI);
        $this->assertSame('0', end($baris), 'Kolom sisa kuota');
    }

    #[Depends('test_tf03_daftar_antrean')]
    #[TestDox('TF-07: asisten mengubah status Mahasiswa Uji 1 menjadi dibahas lalu selesai')]
    public function test_tf07_ubah_status(string $sesiUji): void
    {
        foreach (['dibahas', 'selesai'] as $status) {
            $this->ubahStatus($this->browser, $sesiUji, 'Mahasiswa Uji 1', $status);

            $antrean = $this->browser->get('/antrean.php?sesi=' . $sesiUji);
            $this->assertContains($status, $this->barisTabel($antrean->body, 'Mahasiswa Uji 1'));
        }
    }

    #[Depends('test_tf01_daftar_sesi')]
    #[TestDox('TF-08: pertanyaan berisi tag script dari Mahasiswa Uji 4 tampil apa adanya di halaman asisten')]
    public function test_tf08_pertanyaan_di_escape(): string
    {
        $sesiContoh = $this->pilihSesi($this->browser, self::SESI_CONTOH);

        $hasil = $this->daftarAntrean($this->browser, $sesiContoh, [
            'nama' => 'Mahasiswa Uji 4',
            'nim' => '230000000014',
            'pertanyaan' => '<script>alert(1)</script>',
        ]);
        $this->assertTrue($hasil->isRedirect(), 'Pertanyaan berisi tag tetap diterima');

        $halaman = $this->browser->get('/asisten/index.php?sesi=' . $sesiContoh);
        $this->assertContains('<script>alert(1)</script>', $this->barisTabel($halaman->body, 'Mahasiswa Uji 4'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $halaman->body);

        return $sesiContoh;
    }

    /**
     * @return array{0: string, 1: string} id sesi contoh dan isi berkas yang diunggah
     */
    #[Depends('test_tf08_pertanyaan_di_escape')]
    #[TestDox('TF-09: Mahasiswa Uji 5 mendaftar dengan lampiran error.png 300 KB dan tautannya tampil di halaman asisten')]
    public function test_tf09_lampiran_tersimpan(string $sesiContoh): array
    {
        $png = Berkas::png(300);

        $hasil = $this->daftarDenganLampiran($this->browser, $sesiContoh, [
            'nama' => 'Mahasiswa Uji 5',
            'nim' => '230000000015',
            'pertanyaan' => 'Kenapa container saya exit?',
        ], new CURLStringFile($png, 'error.png', 'image/png'));

        $this->assertTrue($hasil->isRedirect(), 'Pendaftaran dengan lampiran PNG seharusnya diterima');
        $halaman = $this->browser->get('/asisten/index.php?sesi=' . $sesiContoh);
        $this->assertStringContainsString('/lampiran.php?id=', (string) $this->tautanDiBaris($halaman->body, 'Mahasiswa Uji 5'));

        return [$sesiContoh, $png];
    }

    #[Depends('test_tf08_pertanyaan_di_escape')]
    #[TestDox('TF-10: lampiran tugas.exe dan foto 2,5 MB dari Mahasiswa Uji 6 ditolak aplikasi')]
    public function test_tf10_lampiran_ditolak(string $sesiContoh): void
    {
        $isian = [
            'nama' => 'Mahasiswa Uji 6',
            'nim' => '230000000016',
            'pertanyaan' => 'Kenapa program saya error?',
        ];
        $jumlahAwal = $this->jumlahAntrean($this->browser, $sesiContoh);

        $exe = $this->daftarDenganLampiran($this->browser, $sesiContoh, $isian,
            new CURLStringFile("MZ\x90\x00" . random_bytes(2048), 'tugas.exe', 'application/octet-stream'));
        $this->assertFalse($exe->isRedirect());
        $this->assertStringContainsString('tipe tidak didukung', $exe->body);

        // 2,5 MB masih di bawah batas Nginx (3 MB) sehingga ditolak oleh aplikasi
        $foto = $this->daftarDenganLampiran($this->browser, $sesiContoh, $isian,
            new CURLStringFile(Berkas::png(2500), 'foto.png', 'image/png'));
        $this->assertFalse($foto->isRedirect());
        $this->assertStringContainsString('melebihi 2 MB', $foto->body);

        $this->assertSame($jumlahAwal, $this->jumlahAntrean($this->browser, $sesiContoh));
    }

    /**
     * @param array{0: string, 1: string} $tf09
     */
    #[Depends('test_tf09_lampiran_tersimpan')]
    #[TestDox('TF-11: asisten membuka lampiran TF-09 dengan isi utuh; permintaan tanpa lampiran tidak punya tautan')]
    public function test_tf11_buka_lampiran(array $tf09): void
    {
        [$sesiContoh, $png] = $tf09;
        $halaman = $this->browser->get('/asisten/index.php?sesi=' . $sesiContoh)->body;

        $this->assertNull($this->tautanDiBaris($halaman, 'Mahasiswa Contoh A'));
        $this->assertNull($this->tautanDiBaris($halaman, 'Mahasiswa Uji 4'));

        $unduhan = $this->browser->get((string) $this->tautanDiBaris($halaman, 'Mahasiswa Uji 5'));
        $this->assertSame(200, $unduhan->status);
        $this->assertSame(md5($png), md5($unduhan->body), 'Isi lampiran yang dibuka harus identik dengan yang diunggah');
    }

    #[Depends('test_tf08_pertanyaan_di_escape')]
    #[TestDox('TF-12: foto 4 MB dari Mahasiswa Uji 6 ditolak Nginx dengan 413 sebelum sampai ke PHP')]
    public function test_tf12_ditolak_nginx(string $sesiContoh): void
    {
        $jumlahAwal = $this->jumlahAntrean($this->browser, $sesiContoh);

        $hasil = $this->daftarDenganLampiran($this->browser, $sesiContoh, [
            'nama' => 'Mahasiswa Uji 6',
            'nim' => '230000000016',
            'pertanyaan' => 'Kenapa program saya error?',
        ], new CURLStringFile(Berkas::png(4096), 'foto.png', 'image/png'));

        $this->assertSame(413, $hasil->status);
        $this->assertStringContainsString('413 Request Entity Too Large', $hasil->body);
        $this->assertSame($jumlahAwal, $this->jumlahAntrean($this->browser, $sesiContoh));
    }

    #[Depends('test_tf08_pertanyaan_di_escape')]
    #[TestDox('TF-13: saat minio mati pendaftaran Mahasiswa Uji 7 dengan lampiran gagal dengan pesan, lalu berhasil setelah minio menyala')]
    public function test_tf13_minio_mati(string $sesiContoh): void
    {
        $isian = [
            'nama' => 'Mahasiswa Uji 7',
            'nim' => '230000000017',
            'pertanyaan' => 'Kenapa container saya exit?',
        ];
        if (!Compose::stackLokal()) {
            $this->markTestSkipped('TF-13 mematikan minio lewat docker compose, jalankan test di host Docker yang sama');
        }
        $jumlahAwal = $this->jumlahAntrean($this->browser, $sesiContoh);

        Compose::jalankan(['stop', 'minio']);
        try {
            $gagal = $this->daftarDenganLampiran($this->browser, $sesiContoh, $isian,
                new CURLStringFile(Berkas::png(300), 'error.png', 'image/png'));
        } finally {
            Compose::jalankan(['start', 'minio']);
        }

        $this->assertFalse($gagal->isRedirect());
        $this->assertStringContainsString('gagal mengunggah lampiran', strtolower($gagal->body));
        $this->assertSame($jumlahAwal, $this->jumlahAntrean($this->browser, $sesiContoh));

        // MinIO butuh beberapa detik sampai siap; mahasiswa mencoba lagi seperti di browser
        $png = Berkas::png(300);
        for ($percobaan = 0; $percobaan < 15; $percobaan++) {
            $berhasil = $this->daftarDenganLampiran($this->browser, $sesiContoh, $isian,
                new CURLStringFile($png, 'error.png', 'image/png'));
            if ($berhasil->isRedirect()) {
                break;
            }
            sleep(1);
        }
        $this->assertTrue($berhasil->isRedirect(), 'Setelah minio menyala, pendaftaran dengan lampiran berhasil lagi');
        $this->assertSame($jumlahAwal + 1, $this->jumlahAntrean($this->browser, $sesiContoh));
    }
}
