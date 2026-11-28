<?php

declare(strict_types=1);

use Carrier\Transport\Ssh\HostKeys;
use Carrier\Transport\Ssh\PacketCipher;
use Carrier\Transport\Ssh\Wire;

it('encodes mpints with a sign byte when needed', function () {
    expect(Wire::mpint("\x00\x00\x7f"))->toBe("\x00\x00\x00\x01\x7f")
        ->and(Wire::mpint("\x80"))->toBe("\x00\x00\x00\x02\x00\x80")
        ->and(Wire::mpint("\x00"))->toBe("\x00\x00\x00\x00");
});

it('reads what it writes', function () {
    $wire = new Wire(Wire::byte(5) . Wire::string('ssh-userauth') . Wire::bool(true) . Wire::uint32(70000) . Wire::nameList(['a', 'b']));

    expect($wire->readByte())->toBe(5)
        ->and($wire->readString())->toBe('ssh-userauth')
        ->and($wire->readBool())->toBeTrue()
        ->and($wire->readUint32())->toBe(70000)
        ->and($wire->readNameList())->toBe(['a', 'b']);
});

it('seals and opens packets in both cipher families across many packets', function (string $cipher, ?string $mac) {
    $derive = static fn (string $letter, int $length): string => substr(str_repeat(hash('sha256', $letter, true), 4), 0, $length);
    $sender = PacketCipher::create($cipher, $mac, $derive, 'A', 'C', 'E');
    $receiver = PacketCipher::create($cipher, $mac, $derive, 'A', 'C', 'E');

    foreach (range(0, 20) as $sequence) {
        $payload = random_bytes(random_int(1, 300));
        $wire = $sender->seal($payload, $sequence);
        $length = $receiver->packetLength(substr($wire, 0, $receiver->headerSize()), $header);

        expect(strlen($wire))->toBe($receiver->wireLength($length))
            ->and($receiver->open($wire, $header, $sequence))->toBe($payload);
    }
})->with([
    ['aes256-gcm@openssh.com', null],
    ['aes128-gcm@openssh.com', null],
    ['aes128-ctr', 'hmac-sha2-256'],
    ['aes256-ctr', 'hmac-sha2-512'],
    ['aes192-ctr', 'hmac-sha1'],
]);

it('rejects tampered packets', function () {
    $derive = static fn (string $letter, int $length): string => str_repeat('k', $length);
    $sender = PacketCipher::create('aes256-gcm@openssh.com', null, $derive, 'A', 'C', 'E');
    $receiver = PacketCipher::create('aes256-gcm@openssh.com', null, $derive, 'A', 'C', 'E');
    $wire = $sender->seal('hello', 0);
    $wire[10] = chr(ord($wire[10]) ^ 1);
    $receiver->packetLength(substr($wire, 0, 4), $header);

    $receiver->open($wire, $header, 0);
})->throws(Carrier\Transport\Ssh\SshException::class);

it('generates host keys that sign verifiably', function () {
    $dir = sys_get_temp_dir() . '/carrier-keys-' . bin2hex(random_bytes(4));
    $keys = HostKeys::load($dir);
    $signature = new Wire($keys->sign('ssh-ed25519', 'exchange hash'));
    $blob = new Wire($keys->publicBlob('ssh-ed25519'));

    expect($signature->readString())->toBe('ssh-ed25519')
        ->and($blob->readString())->toBe('ssh-ed25519');

    expect(sodium_crypto_sign_verify_detached($signature->readString(), 'exchange hash', $blob->readString()))->toBeTrue()
        ->and($keys->algorithms())->toBe(['ssh-ed25519', 'rsa-sha2-512', 'rsa-sha2-256'])
        ->and($keys->fingerprints()['ED25519'])->toStartWith('SHA256:');
});
