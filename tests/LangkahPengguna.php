<?php declare(strict_types=1);

namespace SiAsis\Tests;

use CURLStringFile;
use DOMDocument;
use DOMXPath;

/**
 * Langkah-langkah yang dilakukan asisten dan mahasiswa lewat browser.
 */
trait LangkahPengguna
{
    private function tambahSesi(Browser $browser, array $isian): Response
    {
        return $browser->post('/asisten/', ['aksi' => 'tambah_sesi'] + $isian);
    }

    private function daftarAntrean(Browser $browser, string $sesiId, array $isian): Response
    {
        return $browser->post('/', ['aksi' => 'daftar_antrean', 'sesi_id' => $sesiId] + $isian);
    }

    private function daftarDenganLampiran(Browser $browser, string $sesiId, array $isian, CURLStringFile $lampiran): Response
    {
        return $browser->postBerkas('/', ['aksi' => 'daftar_antrean', 'sesi_id' => $sesiId] + $isian, ['lampiran' => $lampiran]);
    }

    /**
     * Mahasiswa memilih sesi pada dropdown form daftar antrean berdasarkan topiknya.
     */
    private function pilihSesi(Browser $browser, string $topik): string
    {
        foreach ($this->xpath($browser->get('/')->body)->query('//select[@name="sesi_id"]/option') as $opsi) {
            if (str_contains($opsi->textContent, $topik)) {
                return $opsi->getAttribute('value');
            }
        }

        $this->fail("Sesi \"$topik\" tidak tersedia di form daftar antrean");
    }

    /**
     * Asisten membuka antrean sesi lalu menyimpan status baru pada baris milik $nama.
     */
    private function ubahStatus(Browser $browser, string $sesiId, string $nama, string $status): Response
    {
        $halaman = $browser->get('/asisten/index.php?sesi=' . $sesiId);
        $isian = [];
        foreach ($this->xpath($halaman->body)->query('//tr') as $baris) {
            if (str_contains($baris->textContent, $nama)) {
                foreach ($baris->getElementsByTagName('input') as $input) {
                    $isian[$input->getAttribute('name')] = $input->getAttribute('value');
                }
            }
        }
        $this->assertNotEmpty($isian, "Form ubah status untuk \"$nama\" tidak ditemukan");

        return $browser->post('/asisten/index.php', ['status' => $status] + $isian);
    }

    private function jumlahAntrean(Browser $browser, string $sesiId): int
    {
        $halaman = $browser->get('/antrean.php?sesi=' . $sesiId);

        return $this->xpath($halaman->body)->query('//tbody/tr')->length;
    }

    private function jumlahBarisTabel(string $html): int
    {
        return $this->xpath($html)->query('//tbody/tr')->length;
    }

    /**
     * Mengembalikan teks setiap sel pada baris tabel yang memuat $teks.
     *
     * @return list<string>
     */
    private function barisTabel(string $html, string $teks): array
    {
        foreach ($this->xpath($html)->query('//tr') as $baris) {
            if (str_contains($baris->textContent, $teks)) {
                $sel = [];
                foreach ($baris->getElementsByTagName('td') as $td) {
                    $sel[] = trim($td->textContent);
                }

                return $sel;
            }
        }

        return [];
    }

    /**
     * Mengembalikan href tautan pada baris tabel yang memuat $teks, atau null bila tidak ada tautan.
     */
    private function tautanDiBaris(string $html, string $teks): ?string
    {
        foreach ($this->xpath($html)->query('//tr') as $baris) {
            if (str_contains($baris->textContent, $teks)) {
                $tautan = $baris->getElementsByTagName('a')->item(0);

                return $tautan?->getAttribute('href');
            }
        }

        return null;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($dom);
    }
}
