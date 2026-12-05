<?php declare(strict_types=1);

namespace SiAsis\Tests;

/**
 * Klien HTTP sederhana yang meniru browser terhadap stack SiAsis.
 */
final class Browser
{
    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) getenv('SIASIS_URL'), '/');
    }

    public function get(string $path): Response
    {
        return $this->kirim($path, []);
    }

    /**
     * Mengirim form seperti browser (application/x-www-form-urlencoded) tanpa mengikuti redirect.
     */
    public function post(string $path, array $isian): Response
    {
        return $this->kirim($path, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($isian),
        ]);
    }

    /**
     * Mengirim form dengan berkas (multipart/form-data) tanpa mengikuti redirect.
     *
     * @param array<string, \CURLStringFile> $berkas
     */
    public function postBerkas(string $path, array $isian, array $berkas): Response
    {
        return $this->kirim($path, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $isian + $berkas,
        ]);
    }

    private function kirim(string $path, array $opsi): Response
    {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, $opsi + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
        ]);
        $mentah = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $panjangHeader = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);

        return new Response($status, substr($mentah, 0, $panjangHeader), substr($mentah, $panjangHeader));
    }
}
