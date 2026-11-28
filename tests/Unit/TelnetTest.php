<?php

declare(strict_types=1);

use Carrier\Transport\Telnet\Telnet;
use Carrier\Transport\Telnet\TelnetParser;

it('separates data from option commands', function () {
    $parsed = (new TelnetParser())->feed("hi\xFF\xFB\x1Fthere");

    expect($parsed['data'])->toBe('hithere')
        ->and($parsed['commands'])->toBe([[Telnet::WILL, Telnet::NAWS]]);
});

it('unescapes doubled IAC in data', function () {
    expect((new TelnetParser())->feed("a\xFF\xFFb")['data'])->toBe("a\xFFb");
});

it('parses NAWS subnegotiation split across chunks, with an escaped 255', function () {
    $parser = new TelnetParser();
    $first = $parser->feed("\xFF\xFA\x1F\x00");
    $second = $parser->feed("\xFF\xFF\x00\x18\xFF\xF0ok");

    expect($first['subnegotiations'])->toBe([])
        ->and($second['subnegotiations'])->toBe([[Telnet::NAWS, "\x00\xFF\x00\x18"]])
        ->and($second['data'])->toBe('ok');
});

it('escapes outgoing data and subnegotiations', function () {
    expect(Telnet::escape("\xFF"))->toBe("\xFF\xFF")
        ->and(Telnet::subnegotiation(Telnet::TTYPE, "\x01"))->toBe("\xFF\xFA\x18\x01\xFF\xF0");
});

it('notices whether the peer speaks telnet at all', function () {
    $parser = new TelnetParser();
    $parser->feed("plain text\r\n");

    expect($parser->sawTelnet)->toBeFalse();
    $parser->feed("\xFF\xFD\x01");
    expect($parser->sawTelnet)->toBeTrue();
});
