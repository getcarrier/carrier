<?php

declare(strict_types=1);

use Tests\Support\BbsClient;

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

it('applies for an account, posts a message and logs off', function () {
    $client = server()->telnet();
    matrix($client)->clear()->send('A');
    $client->expect('/Handle/');
    $handle = 'Newbie' . random_int(100, 999);
    $client->send("{$handle}\r");
    $client->expect('/Password/');
    $client->send("secret99\r");
    $client->expect('/Again/');
    $client->send("secret99\r");
    $client->expect('/Real name/');
    $client->send("Test Caller\r");
    $client->expect('/Location/');
    $client->send("Bergen\r");
    $client->expect('/Create this account/');
    $client->clear()->send('y');
    $client->expect('/Account created/', 5);
    $client->expect('/Welcome back/', 5);
    expect($client->plain())->toContain('Welcome back, ' . $handle);

    toMain($client);

    $client->clear()->send('M');
    $client->expect('/Post a message/');
    $client->clear()->send('P');
    $client->expect('/To/');
    $client->send("\r");
    $client->expect('/Subject/');
    $client->send("Hello from a test\r");
    $client->expect('/Ctrl-Z/');
    $client->send("This was written by the feature test suite.");
    $client->clear()->send("\x1a");
    $client->expect('/Posted to The Lobby/', 5);

    $client->clear()->send('Q');
    $client->expect('/Goodbye/', 5);
    $client->clear()->send('G');
    $client->expect('/Log off now/');
    $client->send('y');
    $client->expect('/NO CARRIER/', 5);
    expect($client->isClosed())->toBeTrue();
    $client->close();

    // The post is in the database, written by the new user.
    $db = new PDO('sqlite:' . dirname(__DIR__, 2) . '/storage/testing-feature.sqlite');
    $row = $db->query("select fromName, subject from messages where subject = 'Hello from a test'")->fetch(PDO::FETCH_ASSOC);
    expect($row)->toBe(['fromName' => $handle, 'subject' => 'Hello from a test']);
});

it('rejects a wrong password', function () {
    $client = matrix(server()->telnet());
    $client->clear()->send('L');
    $client->expect('/Password/');
    $client->send("Sysop\r");
    usleep(150_000);
    $client->send("not-it\r");
    [$message] = $client->expect('/Unknown handle or wrong password/', 5);
    expect($message)->toBe('Unknown handle or wrong password');
    $client->close();
});

it('delivers node messages and teleconference lines between callers', function () {
    $alice = toMain(login(server()->telnet(), 'Sysop', 'sysop123'));

    // A second caller, applying fresh.
    $bob = matrix(server()->telnet());
    $bob->clear()->send('A');
    $bob->expect('/Handle/');
    $bob->send("Bob" . random_int(100, 999) . "\r");
    $bob->expect('/Password/');
    $bob->send("secret99\r");
    $bob->expect('/Again/');
    $bob->send("secret99\r");
    $bob->expect('/Real name/');
    $bob->send("\r");
    $bob->expect('/Location/');
    $bob->send("\r");
    $bob->expect('/Create this account/');
    $bob->send('y');
    $bob->expect('/Welcome back/', 8);

    // Alice hears about the login as a node message at her menu.
    $alice->expect('/just logged in on node/', 5);
    $alice->clear()->send(' ');

    // Both enter the teleconference.
    $alice->expect('/Goodbye\s*$/', 5);
    $alice->clear()->send('C');
    $alice->expect('/Teleconference/', 5);

    toMain($bob);
    $bob->clear()->send('C');
    $bob->expect('/Teleconference/', 5);

    $alice->expect('/joined the teleconference/', 5);
    $bob->clear()->send("hello alice\r");
    $alice->expect('/hello alice/', 5);
    $alice->clear()->send("/me waves\r");
    $bob->expect('/\* Sysop waves/', 5);

    $alice->send("/quit\r");
    [$left] = $bob->expect('/Sysop left the teleconference/', 5);
    expect($left)->toBe('Sysop left the teleconference');
    $alice->close();
    $bob->close();
});

it('returns to the matrix when Escape cancels an application', function () {
    $client = server()->telnet();
    matrix($client)->clear()->send('A');
    $client->expect('/Handle/');
    $client->clear()->key('escape');

    // Back at the matrix, still connected: the caller can choose again.
    $client->expect('/Hang up/', 5);
    expect($client->plain())->not->toContain('NO CARRIER');
});
