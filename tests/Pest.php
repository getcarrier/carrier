<?php

declare(strict_types=1);

use Carrier\Terminal\TerminalInfo;
use Tempest\Container\Container;
use Tempest\Core\Tempest;
use Tempest\Database\Migrations\MigrationManager;
use Carrier\Transport\BufferedConnection;
use Tests\Support\BbsClient;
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

// ---------------------------------------------------------------- telnet flows

/** Answer the connect pause and land on the matrix. */
function matrix(BbsClient $client): BbsClient
{
    $client->expect('/Press any key/', 8);
    $client->clear()->send(' ');
    $client->expect('/Hang up/');

    return $client;
}

function login(BbsClient $client, string $handle, string $password): BbsClient
{
    matrix($client)->clear()->send('L');
    $client->expect('/Password/');
    $client->send("{$handle}\r");
    usleep(150_000);
    $client->clear()->send("{$password}\r");
    $client->expect('/Welcome back/', 8);

    return $client;
}

/**
 * Walk the logon sequence to the main menu, answering whatever comes up:
 * the logon art, new mail, new bulletins, oneliners and last callers.
 */
function toMain(BbsClient $client, bool $readMail = false): BbsClient
{
    $client->clear()->send(' ');

    for ($i = 0; $i < 12; $i++) {
        [$prompt] = $client->expect('/Read (it|them) now\?|Add a oneliner\?|Press any key|Goodbye\s*$/', 8);
        $client->clear();

        match (true) {
            str_starts_with($prompt, 'Read') => $client->send($readMail ? 'y' : 'n'),
            str_starts_with($prompt, 'Add') => $client->send('n'),
            str_starts_with($prompt, 'Press') => $client->send(' '),
            default => null,
        };

        if (str_starts_with($prompt, 'Goodbye')) {
            return $client;
        }
    }

    throw new RuntimeException('Never reached the main menu');
}
