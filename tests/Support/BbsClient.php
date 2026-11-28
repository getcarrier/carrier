<?php

declare(strict_types=1);

namespace Tests\Support;

use Carrier\Art\AnsiInterpreter;
use Carrier\Art\Canvas;

/**
 * A scripted telnet caller for tests: negotiates like a real client (NAWS, TTYPE),
 * answers cursor-position probes, and keeps a virtual screen of what the BBS drew.
 */
final class BbsClient
{
    /** @var resource */
    private $socket;

    public string $output = '';

    private int $cursorReplies = 0;

    public function __construct(
        string $address = '127.0.0.1:2323',
        private readonly int $cols = 80,
        private readonly int $rows = 25,
        private readonly bool $utf8 = true,
        private readonly bool $telnet = true,
    ) {
        $socket = @stream_socket_client("tcp://{$address}", $errno, $error, 5);

        if ($socket === false) {
            throw new \RuntimeException("Cannot connect to {$address}: {$error}");
        }

        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    public function send(string $text): self
    {
        fwrite($this->socket, $text);
        usleep(30_000);

        return $this;
    }

    public function line(string $text): self
    {
        return $this->send($text . "\r");
    }

    public function key(string $name): self
    {
        return $this->send(match ($name) {
            'up' => "\e[A", 'down' => "\e[B", 'right' => "\e[C", 'left' => "\e[D",
            'enter' => "\r", 'escape' => "\e", 'backspace' => "\x7f",
            default => $name,
        });
    }

    /** Wait until the plain text output matches $pattern; returns the match. */
    public function expect(string $pattern, float $timeout = 5.0): array
    {
        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {
            $this->pump(0.05);

            if (preg_match($pattern, $this->plain(), $m)) {
                return $m;
            }
        }

        throw new \RuntimeException("Timed out waiting for {$pattern}. Screen:\n" . $this->screenText() . "\n--- tail of output ---\n" . substr($this->plain(), -800));
    }

    /** Forget output seen so far (so expect() only looks at what comes next). */
    public function clear(): self
    {
        $this->pump(0.15);
        $this->output = '';

        return $this;
    }

    public function plain(): string
    {
        return (string) preg_replace('/\e\[[0-9;?=<> ]*[@-~]|\e./', '', $this->output);
    }

    /** The screen as a terminal would show it now (approximate). */
    public function screen(): Canvas
    {
        $last = strrpos($this->output, "\e[2J");

        return AnsiInterpreter::render($last === false ? $this->output : substr($this->output, $last), $this->cols, pipes: false);
    }

    public function screenText(): string
    {
        $canvas = $this->screen();
        $lines = [];

        for ($y = 0; $y < $canvas->height(); $y++) {
            $lines[] = rtrim($canvas->text($y));
        }

        return implode("\n", $lines);
    }

    public function pump(float $seconds = 0.1): void
    {
        $deadline = microtime(true) + $seconds;

        do {
            $read = [$this->socket];
            $write = $except = null;

            if (@stream_select($read, $write, $except, 0, 20_000) > 0) {
                $chunk = fread($this->socket, 65536);

                if ($chunk === '' || $chunk === false) {
                    if (feof($this->socket)) {
                        return;
                    }

                    continue;
                }

                $this->receive($chunk);
            }
        } while (microtime(true) < $deadline);
    }

    public function isClosed(): bool
    {
        $this->pump(0.05);

        return feof($this->socket);
    }

    public function close(): void
    {
        @fclose($this->socket);
    }

    private function receive(string $chunk): void
    {
        $data = '';
        $length = strlen($chunk);

        for ($i = 0; $i < $length; $i++) {
            $byte = $chunk[$i];

            if ($byte === "\xFF" && $this->telnet && $i + 1 < $length) {
                $command = ord($chunk[$i + 1]);

                if ($command === 0xFF) {
                    $data .= "\xFF";
                    $i++;
                    continue;
                }

                if ($command >= 251 && $command <= 254 && $i + 2 < $length) {
                    $this->negotiate($command, ord($chunk[$i + 2]));
                    $i += 2;
                    continue;
                }

                if ($command === 250) { // SB ... IAC SE
                    $end = strpos($chunk, "\xFF\xF0", $i);
                    $payload = substr($chunk, $i + 2, ($end === false ? $length : $end) - $i - 2);

                    if ($payload === "\x18\x01") { // TTYPE SEND
                        fwrite($this->socket, "\xFF\xFA\x18\x00xterm-256color\xFF\xF0");
                    }

                    $i = $end === false ? $length : $end + 1;
                    continue;
                }
            }

            $data .= $byte;
        }

        $this->output .= $data;

        // Answer cursor position probes like a real terminal.
        $probes = substr_count($data, "\e[6n");

        for ($p = 0; $p < $probes; $p++) {
            $this->cursorReplies++;
            $reply = match ($this->cursorReplies) {
                1 => "\e[{$this->rows};{$this->cols}R",
                2 => $this->utf8 ? "\e[1;1R" : "\e[1;4R",
                default => "\e[1;1R",
            };
            fwrite($this->socket, $reply);
        }
    }

    private function negotiate(int $command, int $option): void
    {
        if ($command === 253 && $option === 31) { // DO NAWS
            fwrite($this->socket, "\xFF\xFB\x1F\xFF\xFA\x1F" . pack('nn', $this->cols, $this->rows) . "\xFF\xF0");
        } elseif ($command === 253 && $option === 24) { // DO TTYPE
            fwrite($this->socket, "\xFF\xFB\x18");
        } elseif ($command === 253) {
            fwrite($this->socket, "\xFF" . chr(in_array($option, [0, 3], true) ? 251 : 252) . chr($option));
        } elseif ($command === 251) {
            fwrite($this->socket, "\xFF" . chr(in_array($option, [0, 1, 3], true) ? 253 : 254) . chr($option));
        }
    }
}
