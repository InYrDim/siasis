<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Browser;
use SiAsis\Tests\LangkahPengguna;

final class UbahStatusTest extends TestCase
{
    use LangkahPengguna;

    #[TestDox('TF-07: asisten mengubah status menjadi dibahas lalu selesai')]
    public function test_asisten_mengubah_status(): void
    {
        $browser = new Browser();
        [$sesiId] = $this->buatSesi($browser, kuota: 2);
        $this->daftarAntrean($browser, $sesiId, [
            'nama' => 'Mahasiswa Uji 1',
            'nim' => '230000000011',
            'pertanyaan' => 'Apa itu healthcheck?',
        ]);

        foreach (['dibahas', 'selesai'] as $status) {
            $this->ubahStatus($browser, $sesiId, 'Mahasiswa Uji 1', $status);

            $antrean = $browser->get('/antrean.php?sesi=' . $sesiId);
            $this->assertContains($status, $this->barisTabel($antrean->body, 'Mahasiswa Uji 1'));
        }
    }
}
