<?php declare(strict_types=1);

namespace SiAsis\Tests;

/**
 * Pembuat berkas uji lampiran.
 */
final class Berkas
{
    /**
     * PNG asli berisi piksel acak; piksel acak hampir tidak bisa dikompresi
     * sehingga ukuran berkas mendekati $kb.
     */
    public static function png(int $kb): string
    {
        $sisi = (int) sqrt($kb * 1024 / 3);
        $gambar = imagecreatetruecolor($sisi, $sisi);
        for ($x = 0; $x < $sisi; $x++) {
            for ($y = 0; $y < $sisi; $y++) {
                imagesetpixel($gambar, $x, $y, random_int(0, 0xFFFFFF));
            }
        }

        ob_start();
        imagepng($gambar);

        return (string) ob_get_clean();
    }
}
