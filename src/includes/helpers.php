<?php declare(strict_types=1);

/**
 * Mengamankan output teks agar terhindar dari serangan XSS saat ditampilkan ke HTML.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
