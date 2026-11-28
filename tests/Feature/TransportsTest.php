<?php

declare(strict_types=1);

use phpseclib3\Net\SSH2;

use function Amp\Websocket\Client\connect;

it('serves SSH with password auth straight to the logon screen', function () {
    $ssh = new SSH2('127.0.0.1', server()->ssh);
    $ssh->setTimeout(8);

    expect($ssh->login('Sysop', 'sysop123'))->toBeTrue();

    $ssh->enablePTY();
    $ssh->setWindowSize(80, 25);
    $output = $ssh->read('/Welcome back/', SSH2::READ_REGEX);

    expect($output)->toContain('Welcome back')
        ->and($ssh->getServerIdentification())->toBe('SSH-2.0-Carrier_BBS')
        ->and($ssh->getAlgorithmsNegotiated()['kex'])->toStartWith('curve25519');
    $ssh->disconnect();
});

it('refuses SSH logins with the wrong password', function () {
    $ssh = new SSH2('127.0.0.1', server()->ssh);
    $ssh->setTimeout(5);

    expect($ssh->login('Sysop', 'nope'))->toBeFalse();
});

it('lets guests in over SSH to apply', function () {
    $ssh = new SSH2('127.0.0.1', server()->ssh);
    $ssh->setTimeout(10);

    expect($ssh->login('new', 'anything'))->toBeTrue();

    $ssh->enablePTY();
    $output = $ssh->read('/Press any key/', SSH2::READ_REGEX);

    expect($output)->toContain('CONNECT 115200/SSH');
    $ssh->disconnect();
});

it('logs rlogin callers in with the handle and password they send', function () {
    $socket = stream_socket_client('tcp://127.0.0.1:' . server()->rlogin, $errno, $error, 5);
    fwrite($socket, "\0sysop123\0Sysop\0ansi-bbs/38400\0");
    stream_set_timeout($socket, 8);

    expect(fread($socket, 1))->toBe("\0");

    $output = '';
    $deadline = microtime(true) + 10;

    while (! str_contains($output, 'Welcome back') && microtime(true) < $deadline) {
        $chunk = fread($socket, 8192);

        if ($chunk === false || $chunk === '') {
            usleep(50_000);
            continue;
        }

        $output .= $chunk;

        if (str_contains($chunk, "\e[6n")) {
            fwrite($socket, str_contains($output, "\e[255B") && substr_count($output, "\e[6n") === 1 ? "\e[25;80R" : "\e[1;1R");
        }
    }

    fclose($socket);
    expect($output)->toContain('Welcome back');
});

it('serves the web terminal over a websocket and the status API over HTTP', function () {
    $html = file_get_contents('http://127.0.0.1:' . server()->web . '/');
    $status = json_decode((string) file_get_contents('http://127.0.0.1:' . server()->web . '/api/status'), true);

    expect($html)->toContain('<div id="terminal">')
        ->and($status['name'])->toBe('The Neon Basement')
        ->and($status)->toHaveKeys(['online', 'stats', 'uptime']);

    $connection = connect('ws://127.0.0.1:' . server()->web . '/ws');
    $connection->sendText(json_encode(['type' => 'hello', 'cols' => 100, 'rows' => 30]));
    $output = '';

    while (! str_contains($output, 'CONNECT 115200/WEB') && ($message = $connection->receive()) !== null) {
        $output .= $message->buffer();

        if (str_contains($output, "\e[6n")) {
            $connection->sendBinary("\e[30;100R");
            $output = str_replace("\e[6n", '', $output);
        }
    }

    expect($output)->toContain('CONNECT 115200/WEB/UTF-8');
    $connection->close();
});

it('lets a web caller tap through the connect screen and tap a menu item', function () {
    $connection = connect('ws://127.0.0.1:' . server()->web . '/ws');
    $connection->sendText(json_encode(['type' => 'hello', 'cols' => 80, 'rows' => 25]));
    $output = '';
    $until = static function (string $needle) use ($connection, &$output): void {
        while (! str_contains($output, $needle) && ($message = $connection->receive()) !== null) {
            $output .= $message->buffer();

            if (str_contains($output, "\e[6n")) {
                $connection->sendBinary("\e[25;80R");
                $output = str_replace("\e[6n", '', $output);
            }
        }
    };

    $until('Press any key');
    expect($output)->toContain("\e[?1000h\e[?1006h"); // the board asked for clicks and taps

    $connection->sendBinary("\e[<0;40;20M\e[<0;40;20m"); // tap anywhere
    $until('Hang up');

    $output = '';
    $connection->sendBinary("\e[<0;31;13M\e[<0;31;13m"); // tap "Apply for an account" in the matrix lightbar
    $until('Handle');

    expect($output)->toContain('Pick a handle');
    $connection->close();
});
