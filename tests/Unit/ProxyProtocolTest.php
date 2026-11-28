<?php

declare(strict_types=1);

use Carrier\Transport\ProxyProtocol;
use Carrier\Transport\ProxyProtocolException;

it('reads a v1 header', function (string $header, ?string $address) {
    expect(ProxyProtocol::parse($header . 'rest'))->toBe(['address' => $address, 'length' => strlen($header)]);
})->with([
    ["PROXY TCP4 203.0.113.9 10.0.0.1 51234 2323\r\n", '203.0.113.9:51234'],
    ["PROXY TCP6 2001:db8::9 fdaa::1 51234 22\r\n", '[2001:db8::9]:51234'],
    ["PROXY UNKNOWN\r\n", null],
]);

it('reads a v2 header', function () {
    $signature = "\r\n\r\n\x00\r\nQUIT\n";
    $ipv4 = $signature . "\x21\x11" . pack('n', 12) . inet_pton('203.0.113.9') . inet_pton('10.0.0.1') . pack('nn', 51234, 2323);
    $ipv6 = $signature . "\x21\x21" . pack('n', 36) . inet_pton('2001:db8::9') . inet_pton('fdaa::1') . pack('nn', 40000, 22);
    $local = $signature . "\x20\x00" . pack('n', 0);

    expect(ProxyProtocol::parse($ipv4 . 'x'))->toBe(['address' => '203.0.113.9:51234', 'length' => strlen($ipv4)])
        ->and(ProxyProtocol::parse($ipv6))->toBe(['address' => '[2001:db8::9]:40000', 'length' => strlen($ipv6)])
        ->and(ProxyProtocol::parse($local))->toBe(['address' => null, 'length' => 16]);
});

it('waits for the rest of a partial header', function (string $partial) {
    expect(ProxyProtocol::parse($partial))->toBeNull();
})->with([
    'PROX',
    'PROXY TCP4 203.0.113.9 10.0',
    "\r\n\r\n\x00\r\nQU",
    "\r\n\r\n\x00\r\nQUIT\n\x21\x11\x00\x0c" . "\xcb\x00",
]);

it('refuses what is not a PROXY header', function (string $bytes) {
    ProxyProtocol::parse($bytes);
})->with([
    'SSH-2.0-OpenSSH_9.9',
    "\xff\xfb\x01",
    "PROXY TCP4 not-an-ip 10.0.0.1 1 2\r\n",
    "PROXY TCP4 203.0.113.9 10.0.0.1 99999 2\r\n",
    "PROXY TCP9 203.0.113.9 10.0.0.1 1 2\r\n",
    'PROXY ' . str_repeat('x', 200),
])->throws(ProxyProtocolException::class);
