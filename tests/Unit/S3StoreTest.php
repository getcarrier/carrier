<?php

declare(strict_types=1);

use Carrier\Files\Storage\S3Store;
use Carrier\Files\Storage\StoreException;

use function Amp\ByteStream\buffer;

/*
| Runs against a real S3-compatible server when S3_TEST_ENDPOINT is set, e.g.
|   docker run --rm -p 9100:8080 rclone/rclone serve s3 --addr 0.0.0.0:8080 --auth-key key,secret /data
|   S3_TEST_ENDPOINT=http://127.0.0.1:9100 S3_TEST_KEY=key S3_TEST_SECRET=secret S3_TEST_BUCKET=bbs-files vendor/bin/pest tests/Unit/S3StoreTest.php
*/

function s3_test_store(?string $secret = null): S3Store
{
    return new S3Store(
        bucket: (string) getenv('S3_TEST_BUCKET'),
        region: getenv('S3_TEST_REGION') ?: 'us-east-1',
        accessKey: (string) getenv('S3_TEST_KEY'),
        secretKey: $secret ?? (string) getenv('S3_TEST_SECRET'),
        endpoint: (string) getenv('S3_TEST_ENDPOINT'),
        prefix: 'carrier-test',
    );
}

it('puts, reads, sizes, presigns and deletes a file', function () {
    $file = tempnam(sys_get_temp_dir(), 's3');
    $bytes = random_bytes(200_000);
    file_put_contents($file, $bytes);
    $store = s3_test_store();

    $store->put('art/My Pack.zip', $file);
    $url = $store->temporaryUrl('art/My Pack.zip', 'My Pack.zip', 60);

    expect($store->exists('art/My Pack.zip'))->toBeTrue()
        ->and($store->size('art/My Pack.zip'))->toBe(200_000)
        ->and(buffer($store->read('art/My Pack.zip')))->toBe($bytes)
        ->and(file_get_contents($url))->toBe($bytes);

    $store->delete('art/My Pack.zip');
    unlink($file);

    expect($store->exists('art/My Pack.zip'))->toBeFalse();
})->skip(! getenv('S3_TEST_ENDPOINT'), 'set S3_TEST_ENDPOINT to run against an S3-compatible server');

it('fails loudly with the wrong secret', function () {
    expect(fn () => s3_test_store('wrong')->size('anything'))->toThrow(StoreException::class);
})->skip(! getenv('S3_TEST_ENDPOINT'), 'set S3_TEST_ENDPOINT to run against an S3-compatible server');
