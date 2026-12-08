<?php

declare(strict_types=1);

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function versionedS3Client(): ?S3Client
{
    $endpoint = (string) config('filesystems.disks.s3.endpoint');
    $bucket = (string) config('filesystems.disks.s3.bucket');

    if ($endpoint === '' || $bucket === '') {
        return null;
    }

    $parts = parse_url($endpoint);
    $socket = @fsockopen((string) ($parts['host'] ?? ''), (int) ($parts['port'] ?? 80), $errno, $error, 1.0);

    if ($socket === false) {
        return null;
    }

    fclose($socket);

    return Storage::build(config('filesystems.disks.s3'))->getClient();
}

it('reemplazar un archivo conserva la versión anterior', function (string $bucketKey) {
    $client = versionedS3Client();

    if ($client === null) {
        $this->markTestSkipped('El disco de pruebas no es un S3 alcanzable (sin RustFS o MinIO local).');
    }

    $bucket = $bucketKey === 'private' ? (string) config('filesystems.disks.s3.bucket') : (string) env('AWS_PUBLIC_BUCKET', 'kipucontrol-public');
    $key = 'pruebas/versionado-'.Str::lower(Str::random(10)).'.txt';

    expect($client->getBucketVersioning(['Bucket' => $bucket])->get('Status'))->toBe('Enabled');

    try {
        $client->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => 'primera']);
        $client->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => 'segunda']);
        $client->deleteObject(['Bucket' => $bucket, 'Key' => $key]);

        $versions = collect($client->listObjectVersions(['Bucket' => $bucket, 'Prefix' => $key])->get('Versions') ?? [])->where('Key', $key);

        expect($versions)->toHaveCount(2);

        $bodies = $versions->map(fn (array $version): string => (string) $client->getObject(['Bucket' => $bucket, 'Key' => $key, 'VersionId' => $version['VersionId']])->get('Body'))->sort()->values()->all();

        expect($bodies)->toBe(['primera', 'segunda']);

        $rules = collect($client->getBucketLifecycleConfiguration(['Bucket' => $bucket])->get('Rules') ?? []);

        expect($rules->contains(fn (array $rule): bool => ($rule['Status'] ?? '') === 'Enabled'
            && (int) ($rule['NoncurrentVersionExpiration']['NoncurrentDays'] ?? 0) === 30))->toBeTrue();
    } finally {
        $listing = $client->listObjectVersions(['Bucket' => $bucket, 'Prefix' => $key]);
        foreach ([...($listing->get('Versions') ?? []), ...($listing->get('DeleteMarkers') ?? [])] as $version) {
            $client->deleteObject(['Bucket' => $bucket, 'Key' => $version['Key'], 'VersionId' => $version['VersionId']]);
        }
    }
})->with(['private', 'public']);
