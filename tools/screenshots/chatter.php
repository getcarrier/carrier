<?php

/**
 * Logs a demo caller in over telnet, joins the teleconference, says its lines and stays
 * until killed, so the screenshots have company. Usage: chatter.php <address> <handle> <line>...
 */

declare(strict_types=1);

use Tests\Support\BbsClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $address, $handle] = $argv;
$lines = array_slice($argv, 3);
$client = new BbsClient($address);

$client->expect('/Press any key/', 10);
$client->clear()->send(' ');
$client->expect('/Hang up/');
$client->clear()->send('L');
$client->expect('/Password/');
$client->send("{$handle}\r");
usleep(150_000);
$client->clear()->send('demo-' . strtolower($handle) . "\r");
$client->expect('/Welcome back/', 8);
$client->clear()->send(' ');

for ($i = 0; $i < 12; $i++) {
    [$prompt] = $client->expect('/Read (it|them) now\?|Add a oneliner\?|Press any key|Goodbye\s*$/', 8);
    $client->clear();

    if (str_starts_with($prompt, 'Goodbye')) {
        break;
    }

    $client->send(str_starts_with($prompt, 'Press') ? ' ' : 'n');
}

// A node message ("X just logged in") can be waiting for a key; retry until the chat header shows.
for ($try = 0; ; $try++) {
    $client->clear()->send('C');

    try {
        $client->expect('#/who /me#', 3);
        break;
    } catch (\Throwable $e) {
        if ($try === 4) {
            throw $e;
        }

        $client->send(' ');
        usleep(800_000);
    }
}

foreach ($lines as $line) {
    usleep(900_000);
    $client->send($line . "\r");
}

while (! $client->isClosed()) {
    $client->pump(1.0);
}
