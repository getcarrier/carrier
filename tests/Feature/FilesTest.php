<?php

declare(strict_types=1);

use Tests\Support\BbsClient;

/** Log in as the sysop and open the ANSI Art file area's list. */
function art_area(BbsClient $client): BbsClient
{
    toMain(login($client, 'Sysop', 'sysop123'));
    $client->clear()->send('T');
    $client->expect('/List files/');
    $client->clear()->send('A');
    $client->expect('/ANSI Art/');
    $client->clear()->key('down')->key('enter');
    $client->expect('/Change area/');
    $client->clear()->send('L');
    $client->expect('/Enter details/');

    return $client;
}

/** The link the board printed, pointed at the test server's own address. */
function printed_link(BbsClient $client, string $kind): string
{
    [, $path] = $client->expect('#https?://[^/\s]+(/files/' . $kind . '/[A-Za-z0-9_-]{32})#');

    return 'http://127.0.0.1:' . server()->web . $path;
}

/** @return array{int, string} status and body */
function http_post(string $url, string $body): array
{
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/octet-stream\r\nContent-Length: " . strlen($body),
        'content' => $body,
        'ignore_errors' => true,
    ]]);
    $reply = (string) file_get_contents($url, false, $context);
    preg_match('#HTTP/\S+ (\d+)#', http_get_last_response_headers()[0] ?? '', $status);

    return [(int) ($status[1] ?? 0), $reply];
}

function http_status(string $url): int
{
    file_get_contents($url, false, stream_context_create(['http' => ['ignore_errors' => true]]));
    preg_match('#HTTP/\S+ (\d+)#', http_get_last_response_headers()[0] ?? '', $status);

    return (int) ($status[1] ?? 0);
}

function feature_db(): PDO
{
    return new PDO('sqlite:' . dirname(__DIR__, 2) . '/storage/testing-feature.sqlite');
}

it('lists a file area and downloads a file through a link', function () {
    $client = art_area(server()->telnet());
    expect($client->plain())->toContain('screen of the');

    $client->clear()->send('D');
    $url = printed_link($client, 'd');
    $bytes = file_get_contents($url);
    $headers = implode("\n", http_get_last_response_headers() ?? []);

    expect($bytes)->not->toBeFalse()
        ->and(strlen($bytes))->toBeGreaterThan(100)
        ->and($headers)->toContain('attachment; filename=')
        ->and($headers)->toContain('application/octet-stream');

    usleep(200_000);
    $downloads = feature_db()->query('SELECT SUM(downloads) FROM file_entries')->fetchColumn();
    $logged = feature_db()->query('SELECT COUNT(*) FROM file_downloads')->fetchColumn();
    expect((int) $downloads)->toBeGreaterThanOrEqual(1)->and((int) $logged)->toBeGreaterThanOrEqual(1);

    expect(http_status('http://127.0.0.1:' . server()->web . '/files/d/not-a-token'))->toBe(404);
    $client->close();
});

it('uploads a file through a link, and refuses what the area does not take', function () {
    $client = art_area(server()->telnet());
    $client->clear()->send('U');
    $url = printed_link($client, 'u');

    expect(file_get_contents($url))->toContain('Upload to ANSI Art');

    [$refused, $reply] = http_post($url . '?name=tool.exe', 'MZ');
    expect($refused)->toBe(415)->and($reply)->toContain('.exe files are not accepted here');
    $client->expect('/not accepted here/');
    $client->clear()->send(' ');
    $client->expect('/Enter details/');

    $client->clear()->send('U');
    $url = printed_link($client, 'u');
    $art = "\e[1;36mHello from the upload test\e[0m\r\n";
    [$status, $reply] = http_post($url . '?name=' . rawurlencode('../My Upload!.ans'), $art);
    expect($status)->toBe(200)->and($reply)->toContain('Received');
    [$again] = http_post($url . '?name=again.ans', $art);
    expect($again)->toBeIn([404, 409]);

    $client->expect('/Describe it in one line/');
    $client->send("A test upload\r");
    $client->expect('/Thanks!/');

    $row = feature_db()->query("SELECT name, size, approved, description FROM file_entries WHERE name = 'My_Upload.ans'")->fetch(PDO::FETCH_ASSOC);
    expect($row)->toMatchArray(['name' => 'My_Upload.ans', 'size' => strlen($art), 'approved' => 1, 'description' => 'A test upload'])
        ->and(file_get_contents(dirname(__DIR__, 2) . '/storage/testing-files/art/My_Upload.ans'))->toBe($art);
    $client->close();
});

it('stops waiting for an upload when the caller presses Escape', function () {
    $client = art_area(server()->telnet());
    $client->clear()->send('U');
    $url = printed_link($client, 'u');
    $client->clear()->key('escape');
    $client->expect('/Upload cancelled/');

    expect(http_status($url))->toBe(404);
    $client->close();
});

it('asks the web terminal page to download and to upload', function () {
    $connection = Amp\Websocket\Client\connect('ws://127.0.0.1:' . server()->web . '/ws');
    $connection->sendText(json_encode(['type' => 'hello', 'cols' => 80, 'rows' => 25]));
    $output = '';
    $controls = [];
    $until = static function (string $pattern) use ($connection, &$output, &$controls): string {
        while (! preg_match($pattern, (string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $output), $match)) {
            $message = $connection->receive() ?? throw new RuntimeException("Closed before {$pattern}");

            if (! $message->isBinary()) {
                $controls[] = json_decode($message->buffer(), true);
                continue;
            }

            $output .= $message->buffer();

            if (str_contains($output, "\e[6n")) {
                $connection->sendBinary("\e[25;80R");
                $output = str_replace("\e[6n", '', $output);
            }
        }

        $output = '';

        return $match[0];
    };

    $until('/Press any key/');
    $connection->sendBinary(' ');
    $until('/Hang up/');
    $connection->sendBinary('L');
    $until('/Password/');
    $connection->sendBinary("Sysop\r");
    usleep(150_000);
    $connection->sendBinary("sysop123\r");
    $until('/Welcome back/');
    $connection->sendBinary(' ');

    for ($i = 0; $i < 12; $i++) {
        $prompt = $until('/Read (it|them) now\?|Add a oneliner\?|Press any key|File areas/');

        if ($prompt === 'File areas') {
            break;
        }

        $connection->sendBinary(str_starts_with($prompt, 'Press') ? ' ' : 'n');
    }

    $connection->sendBinary('T');
    $until('/Change area/');
    $connection->sendBinary('A');
    $until('/ANSI Art/');
    $connection->sendBinary("\e[B\r");
    $until('/Change area/');
    $connection->sendBinary('L');
    $until('/Enter details/');
    $connection->sendBinary('D');
    $until('/in your browser/');

    $download = $controls[0];
    expect($download)->toMatchArray(['type' => 'download'])
        ->and($download['url'])->toMatch('#^/files/d/[A-Za-z0-9_-]{32}$#')
        ->and(strlen((string) file_get_contents('http://127.0.0.1:' . server()->web . $download['url'])))->toBe($download['size']);

    $connection->sendBinary(' ');
    $until('/Enter details/');
    $connection->sendBinary('U');
    $until('/Waiting for the file/');

    $upload = $controls[1];
    expect($upload)->toMatchArray(['type' => 'upload', 'label' => 'ANSI Art', 'maxBytes' => 10 * 1024 * 1024])
        ->and($upload['accept'])->toContain('.ans');

    $connection->sendBinary("\e");
    $until('/Upload cancelled/');

    while (count($controls) < 3 && ($message = $connection->receive()) !== null) {
        if (! $message->isBinary()) {
            $controls[] = json_decode($message->buffer(), true);
        }
    }

    expect($controls[2])->toBe(['type' => 'transfer-cancel']);
    $connection->close();
});
