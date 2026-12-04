<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use CURLStringFile;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Berkas;
use SiAsis\Tests\Browser;
use SiAsis\Tests\LangkahPengguna;

final class LampiranTest extends TestCase
{
    use LangkahPengguna;

    #[TestDox('TF-09: pendaftaran dengan lampiran PNG 300 KB tersimpan dan tautannya tampil di halaman asisten')]
    public function test_lampiran_png_tersimpan(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarDenganLampiran($browser, $sesiId, [
            'nama' => 'Mahasiswa Lampiran',
            'nim' => '230000000041',
            'pertanyaan' => 'Kenapa container saya exit?',
        ], new CURLStringFile(Berkas::png(300), 'error.png', 'image/png'));

        $this->assertTrue($hasil->isRedirect(), 'Pendaftaran dengan lampiran PNG seharusnya diterima');

        $halaman = $browser->get('/asisten/index.php?sesi=' . $sesiId);
        $this->assertStringContainsString('/lampiran.php?id=', (string) $this->tautanDiBaris($halaman->body, 'Mahasiswa Lampiran'));
    }

    #[TestDox('TF-11: asisten membuka lampiran dengan isi utuh; permintaan tanpa lampiran tidak punya tautan')]
    public function test_asisten_membuka_lampiran(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);
        $png = Berkas::png(300);

        $this->daftarDenganLampiran($browser, $sesiId, [
            'nama' => 'Mahasiswa Dengan Lampiran',
            'nim' => '230000000051',
            'pertanyaan' => 'Kenapa container saya exit?',
        ], new CURLStringFile($png, 'error.png', 'image/png'));
        $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Mahasiswa Tanpa Lampiran',
            'nim' => '230000000052',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        $halaman = $browser->get('/asisten/index.php?sesi=' . $sesiId)->body;
        $this->assertNull($this->tautanDiBaris($halaman, 'Mahasiswa Tanpa Lampiran'));

        $unduhan = $browser->get((string) $this->tautanDiBaris($halaman, 'Mahasiswa Dengan Lampiran'));
        $this->assertSame(200, $unduhan->status);
        $this->assertSame(md5($png), md5($unduhan->body), 'Isi lampiran yang dibuka harus identik dengan yang diunggah');
    }

    #[TestDox('TF-10: lampiran tugas.exe ditolak karena tipe tidak didukung')]
    public function test_lampiran_exe_ditolak(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarDenganLampiran($browser, $sesiId, [
            'nama' => 'Mahasiswa Exe',
            'nim' => '230000000042',
            'pertanyaan' => 'Kenapa program saya error?',
        ], new CURLStringFile("MZ\x90\x00" . random_bytes(2048), 'tugas.exe', 'application/octet-stream'));

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('tipe tidak didukung', $hasil->body);
        $this->assertSame(0, $this->jumlahAntrean($browser, $sesiId));
    }

    #[TestDox('TF-10: lampiran foto lebih dari 2 MB ditolak ($kb KB)')]
    #[TestWith([2500])]
    #[TestWith([5120])]
    public function test_lampiran_lebih_dari_2mb_ditolak(int $kb): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);

        $hasil = $this->daftarDenganLampiran($browser, $sesiId, [
            'nama' => 'Mahasiswa Foto Besar',
            'nim' => '230000000043',
            'pertanyaan' => 'Kenapa container saya exit?',
        ], new CURLStringFile(Berkas::png($kb), 'foto.png', 'image/png'));

        $this->assertFalse($hasil->isRedirect());
        $this->assertStringContainsString('melebihi 2 MB', $hasil->body);
        $this->assertSame(0, $this->jumlahAntrean($browser, $sesiId));
    }
}
