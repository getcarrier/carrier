<?php

declare(strict_types=1);

use Carrier\Terminal\TerminalInfo;
use Tempest\Container\Container;
use Tempest\Core\Tempest;
use Tempest\Database\Migrations\MigrationManager;
use Carrier\Transport\BufferedConnection;
use Tests\Support\TestServer;

/*
| Unit tests boot the Tempest container against a scratch database; feature tests start a
| real server process once and call in over the network.
*/

function container(): Container
{
    static $container = null;

    return $container ??= (static function (): Container {
        $db = dirname(__DIR__) . '/storage/testing.sqlite';
        is_file($db) && unlink($db);
        $container = Tempest::boot(dirname(__DIR__), internalStorage: dirname(__DIR__) . '/.carrier');
        restore_error_handler(); // leave PHPUnit's handlers in charge
        restore_exception_handler();
        $container->get(MigrationManager::class)->up();

        return $container;
    })();
}

function server(): TestServer
{
    return TestServer::shared();
}

/** A connection that records output and lets a test feed input. */
function fake_connection(string $protocol = 'telnet', bool $secure = false): BufferedConnection
{
    return new class ($protocol, $secure) extends BufferedConnection {
        public string $written = '';

        private bool $closed = false;

        public function __construct(private readonly string $proto, private readonly bool $secure)
        {
            parent::__construct('127.0.0.1:5555');
        }

        public function feed(string $bytes): void
        {
            $this->input->push($bytes);
        }

        public function write(string $bytes): void
        {
            $this->written .= $bytes;
        }

        public function close(): void
        {
            $this->closed = true;
            $this->input->close();
        }

        public function isClosed(): bool
        {
            return $this->closed;
        }

        public function protocol(): string
        {
            return $this->proto;
        }

        public function isSecure(): bool
        {
            return $this->secure;
        }

        public function terminalInfo(): TerminalInfo
        {
            return $this->info;
        }
    };
}
