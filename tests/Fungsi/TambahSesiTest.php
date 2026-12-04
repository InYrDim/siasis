<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Browser;

final class TambahSesiTest extends TestCase
{
    #[TestDox('TF-02: asisten menambah sesi lalu sesi baru muncul di daftar sesi')]
    public function test_asisten_menambah_sesi(): void
    {
        $browser = new Browser();
        $topik = 'Uji SiAsis ' . bin2hex(random_bytes(4));

        $hasil = $browser->post('/asisten/', [
            'aksi' => 'tambah_sesi',
            'mata_kuliah' => 'Cloud Computing',
            'topik' => $topik,
            'tanggal' => '2026-11-27',
            'jam_mulai' => '09:00',
            'kuota' => '2',
        ]);

        $this->assertTrue($hasil->isRedirect(), 'Setelah menyimpan, asisten dialihkan ke daftar sesi');

        $daftar = $browser->get('/');
        $this->assertStringContainsString($topik, $daftar->body);
        $this->assertStringContainsString('27-11-2026', $daftar->body);
    }
}
