<?php

declare(strict_types=1);

use Carrier\Auth\Authenticator;

beforeEach(function () {
    container();
    $this->auth = new Authenticator();
    $this->auth->failureDelay = 0;
});

it('throttles an address on its host, whatever port each connection uses', function () {
    for ($port = 40000; $port < 40010; $port++) {
        $this->auth->attempt("nobody{$port}", 'wrong-password', "198.51.100.7:{$port}");
    }

    expect($this->auth->isThrottled('198.51.100.7:50000'))->toBeTrue()
        ->and($this->auth->isThrottled('198.51.100.8:50000'))->toBeFalse()
        ->and($this->auth->attempt('anyone', 'anything', '198.51.100.7:50001'))->toBeNull();
});

it('slows down guesses on one account from many addresses', function () {
    expect($this->auth->accountDelay('Target'))->toBe(0);

    for ($i = 1; $i <= 3; $i++) {
        $this->auth->attempt('target', 'wrong', "203.0.113.{$i}:1000");
    }

    expect($this->auth->accountDelay('TARGET'))->toBe(1);
});

it('caps the account delay', function () {
    $failures = new ReflectionProperty(Authenticator::class, 'accountFailures');
    $failures->setValue($this->auth, ['target' => array_fill(0, 40, microtime(true))]);

    expect($this->auth->accountDelay('target'))->toBe(30);
});

it('forgets addresses with no recent failures', function () {
    $failures = new ReflectionProperty(Authenticator::class, 'failures');
    $failures->setValue($this->auth, ['192.0.2.1' => [microtime(true) - 3600]]);

    $this->auth->isThrottled('192.0.2.1:1234');

    expect($failures->getValue($this->auth))->toBe([]);
});
