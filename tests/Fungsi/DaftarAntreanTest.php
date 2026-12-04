<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Browser;
use SiAsis\Tests\LangkahPengguna;

final class DaftarAntreanTest extends TestCase
{
    use LangkahPengguna;

    #[TestDox('TF-03: mahasiswa mendaftar lalu muncul di antrean nomor 1 dengan status menunggu')]
    public function test_mahasiswa_mendaftar_antrean(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Mahasiswa Uji 1',
            'nim' => '230000000011',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        $this->assertTrue($hasil->isRedirect(), 'Setelah mendaftar, mahasiswa dialihkan ke halaman antrean');

        $antrean = $browser->get((string) $hasil->location());
        $baris = $this->barisTabel($antrean->body, 'Mahasiswa Uji 1');
        $this->assertSame('1', $baris[0] ?? null, 'Nomor urut');
        $this->assertContains('menunggu', $baris);
    }

    #[TestDox('TF-04: pendaftaran dengan nama kosong ditolak dan antrean tidak bertambah')]
    public function test_nama_kosong_ditolak(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarAntrean($browser, $sesiId, [
            'nama' => '',
            'nim' => '230000000012',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('Nama wajib diisi', $hasil->body);
        $this->assertSame(0, $this->jumlahAntrean($browser, $sesiId));
    }

    #[TestDox('TF-05: pendaftaran dengan NIM bukan 12 digit angka ditolak')]
    public function test_nim_tidak_valid_ditolak(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Mahasiswa Uji 2',
            'nim' => '23ABC',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('NIM harus 12 digit angka', $hasil->body);
        $this->assertSame(0, $this->jumlahAntrean($browser, $sesiId));
    }

    #[TestDox('TF-08: pertanyaan berisi tag script tampil apa adanya di halaman asisten')]
    public function test_pertanyaan_berisi_script_di_escape(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Mahasiswa Uji XSS',
            'nim' => '230000000031',
            'pertanyaan' => '<script>alert(1)</script>',
        ]);
        $this->assertTrue($hasil->isRedirect(), 'Pertanyaan berisi tag tetap diterima');

        $halaman = $browser->get('/asisten/index.php?sesi=' . $sesiId);
        $this->assertContains('<script>alert(1)</script>', $this->barisTabel($halaman->body, 'Mahasiswa Uji XSS'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $halaman->body);
    }

    #[TestDox('TF-06: peserta ke-3 ditolak saat kuota 2 sudah penuh dan sisa kuota tampil 0')]
    public function test_pendaftaran_ditolak_saat_kuota_penuh(): void
    {
        $browser = new Browser();
        [$sesiId, $topik] = $this->buatSesi($browser, kuota: 2);

        foreach (['230000000021', '230000000022'] as $i => $nim) {
            $hasil = $this->daftarAntrean($browser, $sesiId, [
                'nama' => 'Peserta ' . ($i + 1),
                'nim' => $nim,
                'pertanyaan' => 'Apa itu healthcheck?',
            ]);
            $this->assertTrue($hasil->isRedirect(), "Peserta ke-" . ($i + 1) . " seharusnya diterima");
        }

        $ketiga = $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Peserta 3',
            'nim' => '230000000023',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        $this->assertFalse($ketiga->isRedirect());
        $this->assertMatchesRegularExpression('/kuota.*penuh/i', $ketiga->body);
        $this->assertSame(2, $this->jumlahAntrean($browser, $sesiId));

        $baris = $this->barisTabel($browser->get('/')->body, $topik);
        $this->assertSame('0', end($baris), 'Kolom sisa kuota');
    }
}
