<?php

declare(strict_types=1);

use Carrier\Transport\Address;

it('takes the host out of an address', function (string $address, string $host) {
    expect(Address::host($address))->toBe($host);
})->with([
    ['203.0.113.7:51234', '203.0.113.7'],
    ['[2001:db8::1]:51234', '2001:db8::1'],
    ['2001:db8::1', '2001:db8::1'],
    ['localhost', 'localhost'],
    ['', ''],
]);

it('matches exact, prefix and CIDR rules in IPv4 and IPv6', function (string $host, string $rule, bool $matches) {
    expect(Address::matches($host, $rule))->toBe($matches);
})->with([
    ['10.1.2.3:4000', '10.1.2.3', true],
    ['10.1.2.3', '10.1.*', true],
    ['10.2.2.3', '10.1.*', false],
    ['10.1.2.3', '10.0.0.0/8', true],
    ['11.1.2.3', '10.0.0.0/8', false],
    ['192.168.5.9', '192.168.4.0/23', true],
    ['192.168.6.9', '192.168.4.0/23', false],
    ['[2001:db8::42]:22', '2001:db8::/32', true],
    ['2001:db9::42', '2001:db8::/32', false],
    ['::1', '0:0:0:0:0:0:0:1', true],
    ['10.1.2.3', '2001:db8::/32', false],
    ['10.1.2.3', '10.0.0.0/99', false],
    ['10.1.2.3', '', false],
]);

it('ignores forwarded headers it cannot trust', function () {
    $trusted = ['127.0.0.1', '10.0.0.0/8'];

    // The caller wrote the left-most entry; the proxies appended the rest.
    expect(Address::forwardedClient('127.0.0.1:5000', '6.6.6.6, 203.0.113.7', $trusted))->toBe('203.0.113.7')
        ->and(Address::forwardedClient('127.0.0.1:5000', '203.0.113.7, 10.0.0.5', $trusted))->toBe('203.0.113.7')
        ->and(Address::forwardedClient('127.0.0.1:5000', '10.0.0.9, 10.0.0.5', $trusted))->toBe('10.0.0.9')
        ->and(Address::forwardedClient('127.0.0.1:5000', null, $trusted))->toBe('127.0.0.1:5000')
        ->and(Address::forwardedClient('127.0.0.1:5000', ' , ', $trusted))->toBe('127.0.0.1:5000');
});
