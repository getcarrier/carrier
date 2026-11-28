<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Runs `php carrier serve` on free ports against a fresh test database, once per test run.
 */
final class TestServer
{
    private static ?self $shared = null;

    /** @var resource */
    private $process;

    public readonly int $telnet;
    public readonly int $ssh;
    public readonly int $rlogin;
    public readonly int $web;

    private function __construct()
    {
        $root = dirname(__DIR__, 2);
        [$this->telnet, $this->ssh, $this->rlogin, $this->web] = [self::port(), self::port(), self::port(), self::port()];
        $env = [...getenv(), 'DB_DATABASE' => 'storage/testing-feature.sqlite', 'FILES_ROOT' => 'storage/testing-files', 'LOG_LEVEL' => 'warning', 'BBS_NODES' => '8', 'MAX_CONNECTIONS_PER_ADDRESS' => '4'];

        is_file("{$root}/storage/testing-feature.sqlite") && unlink("{$root}/storage/testing-feature.sqlite");
        exec('rm -rf ' . escapeshellarg("{$root}/storage/testing-files"));
        exec(sprintf('cd %s && DB_DATABASE=storage/testing-feature.sqlite FILES_ROOT=storage/testing-files php carrier migrate --fresh --seed 2>&1', escapeshellarg($root)), $out, $code);

        if ($code !== 0) {
            throw new \RuntimeException("migrate failed:\n" . implode("\n", $out));
        }

        exec(sprintf('cd %s && DB_DATABASE=storage/testing-feature.sqlite php carrier user:create Sysop --sysop --password=sysop123 2>&1', escapeshellarg($root)));

        $command = [PHP_BINARY, 'carrier', 'serve', '--quiet',
            '--telnet=127.0.0.1:' . $this->telnet, '--ssh=127.0.0.1:' . $this->ssh,
            '--rlogin=127.0.0.1:' . $this->rlogin, '--web=127.0.0.1:' . $this->web];
        $this->process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', "{$root}/storage/logs/test-server.log", 'w']], $pipes, $root, $env);

        $deadline = microtime(true) + 10;
        set_error_handler(static fn (): bool => true); // connection refused until it is up

        try {
            while (microtime(true) < $deadline) {
                if (fsockopen('127.0.0.1', $this->web, $errno, $error, 0.2)) {
                    usleep(200_000);
                    register_shutdown_function($this->stop(...));

                    return;
                }

                usleep(100_000);
            }
        } finally {
            restore_error_handler();
        }

        throw new \RuntimeException('Test server did not start; see storage/logs/test-server.log');
    }

    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    public function telnet(int $cols = 80, int $rows = 25, bool $utf8 = true): BbsClient
    {
        return new BbsClient('127.0.0.1:' . $this->telnet, $cols, $rows, $utf8);
    }

    /** The server process id, for measuring its memory. */
    public function pid(): int
    {
        return (int) proc_get_status($this->process)['pid'];
    }

    /** The server's resident memory in megabytes (from ps). */
    public function rssMegabytes(): float
    {
        return (int) trim((string) shell_exec('ps -o rss= -p ' . $this->pid())) / 1024;
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, SIGTERM);
            proc_close($this->process);
        }
    }

    private static function port(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr((string) $name, ':'), 1);
    }
}
