<?php

declare(strict_types=1);

use Carrier\Files\Storage\SigV4;

// The examples in the S3 Signature Version 4 documentation.
function aws_example_signer(): SigV4
{
    return new SigV4('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1');
}

it('signs a GET object request like the AWS example', function () {
    $headers = aws_example_signer()->sign(
        'GET',
        '/test.txt',
        [],
        ['host' => 'examplebucket.s3.amazonaws.com', 'range' => 'bytes=0-9'],
        hash('sha256', ''),
        new DateTimeImmutable('2013-05-24T00:00:00Z'),
    );

    expect($headers['authorization'])->toBe(
        'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, '
        . 'SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, '
        . 'Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
    );
});

it('presigns a URL like the AWS example', function () {
    $query = aws_example_signer()->presign('examplebucket.s3.amazonaws.com', '/test.txt', 86400, now: new DateTimeImmutable('2013-05-24T00:00:00Z'));

    expect($query)->toEndWith('X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404')
        ->and($query)->toContain('X-Amz-Credential=AKIAIOSFODNN7EXAMPLE%2F20130524%2Fus-east-1%2Fs3%2Faws4_request');
});

it('encodes each path segment once', function () {
    expect(SigV4::encodePath('art/my file+1.zip'))->toBe('art/my%20file%2B1.zip');
});
