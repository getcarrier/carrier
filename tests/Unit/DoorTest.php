<?php

declare(strict_types=1);

use Carrier\Auth\User;
use Tempest\Database\PrimaryKey;
use Carrier\Door\DropFile\DropFileWriter;
use Carrier\Session\NodeManager;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

it('writes drop files with the standard number of lines', function (string $type, string $file, int $lines, int $handleLine) {
    $connection = fake_connection();
    $session = new Session(2, new Terminal($connection), $connection, container()->get(NodeManager::class));
    $user = new User();
    $user->id = new PrimaryKey(7);
    $user->handle = 'Ghost';
    $user->realName = 'Casper Ghost';
    $user->securityLevel = 30;
    $user->calls = 3;
    $user->location = 'Oslo';
    $session->user = $user;
    $dir = sys_get_temp_dir() . '/carrier-drop-' . bin2hex(random_bytes(4));

    $path = new DropFileWriter()->write($type, $session, $dir);
    $content = explode("\r\n", rtrim((string) file_get_contents($path), "\r\n"));

    expect(basename($path))->toBe($file)
        ->and($content)->toHaveCount($lines)
        ->and($content[$handleLine - 1])->toContain('Ghost');
})->with([
    ['door32', 'DOOR32.SYS', 11, 7],
    ['door', 'DOOR.SYS', 52, 36],
    ['dorinfo', 'DORINFO2.DEF', 13, 7],
    ['chain', 'CHAIN.TXT', 31, 2],
]);
