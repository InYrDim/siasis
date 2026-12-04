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
    /**
     * Asisten membuat sesi baru dengan topik unik, lalu mengembalikan id sesi
     * (seperti yang dipilih mahasiswa pada dropdown form daftar antrean) dan topiknya.
     *
     * @return array{0: string, 1: string}
     */
    private function buatSesi(Browser $browser, int $kuota): array
    {
        $topik = 'Uji SiAsis ' . bin2hex(random_bytes(4));
        $browser->post('/asisten/', [
            'aksi' => 'tambah_sesi',
            'mata_kuliah' => 'Cloud Computing',
            'topik' => $topik,
            'tanggal' => '2026-11-27',
            'jam_mulai' => '09:00',
            'kuota' => (string) $kuota,
        ]);

        $id = $this->pilihanSesi($browser->get('/')->body, $topik);
        $this->assertNotNull($id, "Sesi \"$topik\" tidak tersedia di form daftar antrean");

        return [$id, $topik];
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

    /**
     * Mengambil value <option> pada dropdown sesi yang labelnya memuat $label.
     */
    private function pilihanSesi(string $html, string $label): ?string
    {
        foreach ($this->xpath($html)->query('//select[@name="sesi_id"]/option') as $opsi) {
            if (str_contains($opsi->textContent, $label)) {
                return $opsi->getAttribute('value');
            }
        }

        return null;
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

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($dom);
    }
}
