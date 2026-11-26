<?php declare(strict_types=1);

/**
 * Mengembalikan koneksi PDO tunggal (disimpan dalam variabel statis) ke database MySQL.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Ambil konfigurasi koneksi dari environment variable container
    $host = (string) getenv('DB_HOST');
    $dbname = (string) getenv('DB_NAME');
    $user = (string) getenv('DB_USER');
    $password = (string) getenv('DB_PASSWORD');

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $host, $dbname);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $password, $options);

    return $pdo;
}
