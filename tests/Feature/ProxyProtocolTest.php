<?php

declare(strict_types=1);

/**
 * A second server with PROXY_PROTOCOL on telnet and SSH and room for one connection per address,
 * so the address the board counts shows which address it believed.
 *
 * @return array{telnet: int, ssh: int, stop: \Closure(): void}
 */
function proxied_server(): array
{
    static $server = null;

    if ($server !== null) {
        return $server;
    }

    $root = dirname(__DIR__, 2);
    $port = static function (): int {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr($name, ':'), 1);
    };
    [$telnet, $ssh] = [$port(), $port()];
    server(); // makes sure the feature database exists
    $env = [
        ...getenv(),
        'DB_DATABASE' => 'storage/testing-feature.sqlite',
        'LOG_LEVEL' => 'warning',
        'PROXY_PROTOCOL' => 'telnet,ssh',
        'MAX_CONNECTIONS_PER_ADDRESS' => '1',
    ];
    $process = proc_open(
        [PHP_BINARY, 'carrier', 'serve', '--quiet', "--telnet=127.0.0.1:{$telnet}", "--ssh=127.0.0.1:{$ssh}", '--rlogin=off', '--web=off'],
        [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', "{$root}/storage/logs/test-proxied-server.log", 'w']],
        $pipes,
        $root,
        $env,
    );

    $deadline = microtime(true) + 10;
    set_error_handler(static fn (): bool => true); // connection refused until it is up

    try {
        while (microtime(true) < $deadline) {
            if ($probe = fsockopen('127.0.0.1', $telnet, $errno, $error, 0.2)) {
                fclose($probe);
                break;
            }

            usleep(100_000);
        }
    } finally {
        restore_error_handler();
    }

    $stop = static function () use ($process): void {
        if (is_resource($process)) {
            proc_terminate($process, SIGTERM);
            proc_close($process);
        }
    };
    register_shutdown_function($stop);

    return $server = ['telnet' => $telnet, 'ssh' => $ssh, 'stop' => $stop];
}

/** @return resource a socket that has sent $header, or false-y when the server closed it */
function proxied_call(int $port, string $header)
{
    $socket = stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 5);
    stream_set_timeout($socket, 2);
    fwrite($socket, $header);

    return $socket;
}

/** Everything the server sends within $seconds, or until it hangs up. */
function proxied_read($socket, float $seconds = 1.5): string
{
    stream_set_blocking($socket, false);
    $out = '';
    $until = microtime(true) + $seconds;

    while (microtime(true) < $until) {
        $chunk = fread($socket, 8192);

        if ($chunk === false || ($chunk === '' && feof($socket))) {
            break;
        }

        $out .= $chunk;
        usleep(20_000);
    }

    return $out;
}

it('takes the telnet caller address from the PROXY header', function () {
    $telnet = proxied_server()['telnet'];

    $first = proxied_call($telnet, "PROXY TCP4 203.0.113.1 127.0.0.1 40001 2323\r\n");
    $second = proxied_call($telnet, "PROXY TCP4 203.0.113.2 127.0.0.1 40002 2323\r\n");
    $same = proxied_call($telnet, "PROXY TCP4 203.0.113.1 127.0.0.1 40003 2323\r\n");

    // One connection per address: two different callers get in, a second call from the first is refused.
    expect(proxied_read($first))->toContain("\xFF")
        ->and(proxied_read($second))->toContain("\xFF")
        ->and(proxied_read($same))->toContain('Too many connections');

    array_map(fclose(...), [$first, $second, $same]);
});

it('refuses a telnet connection without a PROXY header', function () {
    $socket = proxied_call(proxied_server()['telnet'], "hello\r\n");

    expect(proxied_read($socket))->toBe('')
        ->and(feof($socket))->toBeTrue();
});

it('reads the PROXY header before the SSH version exchange', function () {
    $ssh = proxied_server()['ssh'];
    $socket = stream_socket_client("tcp://127.0.0.1:{$ssh}", $errno, $error, 5);

    expect(proxied_read($socket, 0.5))->toBe(''); // nothing until the header arrives

    fwrite($socket, "PROXY TCP6 2001:db8::5 ::1 40004 22\r\n");

    expect(proxied_read($socket))->toStartWith('SSH-2.0-Carrier_BBS');
    fclose($socket);
});
