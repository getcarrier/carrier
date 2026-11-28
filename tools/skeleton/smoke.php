<?php

declare(strict_types=1);

// Applies for the first account on a fresh board over telnet and logs off again.
[$_, $root, $address] = $argv;
require $root . '/vendor/autoload.php';

use Tests\Support\BbsClient;

$client = new BbsClient($address);
$client->expect('/Press any key/', 10);
$client->clear()->send(' ');
$client->expect('/Hang up/');
$client->clear()->send('A');
$client->expect('/Handle/');
$client->send("FirstCaller\r");
$client->expect('/Password/');
$client->send("secret99\r");
$client->expect('/Again/');
$client->send("secret99\r");
$client->expect('/Real name/');
$client->send("\r");
$client->expect('/Location/');
$client->send("\r");
$client->expect('/Create this account/');
$client->clear()->send('y');
$client->expect('/You are the first user, so you are the sysop/', 5);
echo "== applied over telnet; the first caller became the sysop\n";

for ($i = 0; $i < 12; $i++) {
    [$prompt] = $client->expect('/Read (it|them) now\?|Add a oneliner\?|Press any key|Arrows \+ Enter/', 8);

    if (str_starts_with($prompt, 'Arrows')) {
        break;
    }

    $client->clear()->send(match (true) {
        str_starts_with($prompt, 'Read'), str_starts_with($prompt, 'Add') => 'n',
        default => ' ',
    });
}

echo "== reached the main menu\n";
$client->clear()->send('G');
$client->expect('/Log off now/');
$client->send('y');
$client->expect('/NO CARRIER/', 5);
echo "== logged off\n";
