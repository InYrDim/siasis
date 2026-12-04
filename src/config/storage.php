<?php declare(strict_types=1);

// AWS SDK dipasang di image php, di luar folder src yang di-bind mount
require_once '/var/www/vendor/autoload.php';

use Aws\S3\S3Client;

/**
 * Mengembalikan klien S3 tunggal ke MinIO.
 */
function s3(): S3Client
{
    static $client = null;

    if ($client instanceof S3Client) {
        return $client;
    }

    $client = new S3Client([
        'version' => 'latest',
        'region' => 'us-east-1',
        'endpoint' => (string) getenv('S3_ENDPOINT'),
        'use_path_style_endpoint' => true,
        'credentials' => [
            'key' => (string) getenv('S3_KEY'),
            'secret' => (string) getenv('S3_SECRET'),
        ],
    ]);

    return $client;
}

/**
 * Nama bucket lampiran; dibuat otomatis bila belum ada.
 */
function bucket(): string
{
    $bucket = (string) getenv('S3_BUCKET');

    if (!s3()->doesBucketExistV2($bucket)) {
        s3()->createBucket(['Bucket' => $bucket]);
    }

    return $bucket;
}
