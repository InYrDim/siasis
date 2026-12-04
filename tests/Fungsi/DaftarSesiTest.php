<?php declare(strict_types=1);

namespace SiAsis\Tests\Fungsi;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SiAsis\Tests\Browser;

final class DaftarSesiTest extends TestCase
{
    #[TestDox('TF-01: halaman daftar sesi memuat dua sesi contoh dari init.sql')]
    public function test_halaman_utama_menampilkan_sesi_contoh(): void
    {
        $halaman = (new Browser())->get('/');

        $this->assertSame(200, $halaman->status);
        $this->assertStringContainsString('Docker Compose dan volume', $halaman->body);
        $this->assertStringContainsString('25-11-2026', $halaman->body);
        $this->assertStringContainsString('Form dan validasi PHP', $halaman->body);
        $this->assertStringContainsString('26-11-2026', $halaman->body);
    }
}
