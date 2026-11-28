<?php

declare(strict_types=1);

use phpseclib3\Net\SSH2;

/** Milliseconds the web listener takes to answer /api/status, or null when it doesn't within 2 s. */
function status_latency(): ?float
{
    $start = microtime(true);
    $context = stream_context_create(['http' => ['timeout' => 2]]);
    $body = @file_get_contents('http://127.0.0.1:' . server()->web . '/api/status', false, $context);

    return $body === false ? null : (microtime(true) - $start) * 1000;
}

it('backs a telnet flood up into the caller instead of the server', function () {
    $before = server()->rssMegabytes();
    $socket = stream_socket_client('tcp://127.0.0.1:' . server()->telnet, $errno, $error, 5);
    stream_set_blocking($socket, false);
    $chunk = str_repeat('z', 65536); // no menu binds Z, so the call stays up while it floods
    $sent = 0;
    $worst = 0.0;
    $deadline = microtime(true) + 3;
    $nextCheck = microtime(true) + 0.5;

    while (microtime(true) < $deadline) {
        $written = @fwrite($socket, $chunk);
        $sent += $written === false ? 0 : $written;
        fread($socket, 65536); // drain what the board writes back

        if (microtime(true) >= $nextCheck) {
            $nextCheck += 0.5;
            $latency = status_latency();
            expect($latency)->not->toBeNull();
            $worst = max($worst, $latency);
        }
    }

    $stillConnected = ! feof($socket);
    fclose($socket);

    // The board stops reading once its 64 KiB buffer is full, so only socket buffers' worth gets in.
    expect($stillConnected)->toBeTrue()
        ->and($sent)->toBeLessThan(16 * 1024 * 1024)
        ->and($worst)->toBeLessThan(1000)
        ->and(server()->rssMegabytes() - $before)->toBeLessThan(40);
});

/** An SSH session logged in as the test sysop, past the logon screen's first prompt. */
function sysop_ssh(): SSH2
{
    $ssh = new SSH2('127.0.0.1', server()->ssh);
    $ssh->setTimeout(2);
    expect($ssh->login('Sysop', 'sysop123'))->toBeTrue();
    $ssh->enablePTY();
    $ssh->read('/Welcome back/', SSH2::READ_REGEX);

    return $ssh;
}

it('holds an SSH flood back with the channel window and keeps serving others', function () {
    // The first SSH session loads the key exchange, the ORM and the menus; measure after it.
    sysop_ssh()->disconnect();
    usleep(300_000);
    $before = server()->rssMegabytes();
    $ssh = sysop_ssh();

    $chunk = str_repeat('x', 32 * 1024);
    $deadline = microtime(true) + 3;

    while (microtime(true) < $deadline) {
        $ssh->write($chunk); // waits for window credit, which the board grants only as it reads
    }

    $latency = status_latency();
    $other = server()->telnet();
    $other->expect('/Press any key/', 5);
    $ssh->disconnect();

    expect($latency)->not->toBeNull()
        ->and($latency)->toBeLessThan(1000)
        ->and(server()->rssMegabytes() - $before)->toBeLessThan(40);
});

it('recovers once the flooding caller hangs up', function () {
    usleep(500_000);

    expect(status_latency())->toBeLessThan(500);
});

it('caps the connections one address can hold open', function () {
    usleep(500_000); // let sessions from earlier tests end
    $sockets = [];
    $refused = false;

    for ($i = 0; $i < 6 && ! $refused; $i++) {
        $socket = stream_socket_client('tcp://127.0.0.1:' . server()->telnet, $errno, $error, 5);
        stream_set_timeout($socket, 2);
        $sockets[] = $socket;
        $greeting = '';
        $until = microtime(true) + 1.5;

        while (microtime(true) < $until && ! str_contains($greeting, 'Too many connections') && ! str_contains($greeting, "\xFF")) {
            $greeting .= (string) fread($socket, 4096);
        }

        $refused = str_contains($greeting, 'Too many connections');
    }

    foreach ($sockets as $socket) {
        fclose($socket);
    }

    expect($refused)->toBeTrue()
        ->and(count($sockets))->toBeLessThanOrEqual(5);

    // Slots come back as the server notices each hang-up.
    $connected = false;
    $until = microtime(true) + 5;

    while (! $connected && microtime(true) < $until) {
        try {
            server()->telnet()->expect('/Press any key/', 2);
            $connected = true;
        } catch (RuntimeException) {
            usleep(250_000);
        }
    }

    expect($connected)->toBeTrue();
});
