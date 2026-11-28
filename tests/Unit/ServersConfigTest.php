<?php

declare(strict_types=1);

use Carrier\Config\ServersConfig;

/** Load the board's servers.config.php with the given environment. */
function serversConfig(array $env): ServersConfig
{
    $keys = ['TELNET_ADDRESS', 'SSH_ADDRESS', 'RLOGIN_ADDRESS', 'WEB_ADDRESS'];
    $saved = array_map(getenv(...), $keys);

    foreach ($keys as $key) {
        putenv(isset($env[$key]) ? "{$key}={$env[$key]}" : $key);
    }

    try {
        return require dirname(__DIR__, 2) . '/packages/framework/kits/board/app/Config/servers.config.php';
    } finally {
        foreach ($keys as $i => $key) {
            putenv($saved[$i] === false ? $key : "{$key}={$saved[$i]}");
        }
    }
}

it('listens on every transport by default', function () {
    $config = serversConfig([]);

    expect($config->telnet)->toBe('0.0.0.0:2323')
        ->and($config->ssh)->toBe('0.0.0.0:2222')
        ->and($config->rlogin)->toBe('0.0.0.0:2513')
        ->and($config->web)->toBe('0.0.0.0:8080');
});

it('turns a listener off', function (string $value) {
    $config = serversConfig(['TELNET_ADDRESS' => $value, 'RLOGIN_ADDRESS' => $value]);

    expect($config->telnet)->toBeNull()
        ->and($config->rlogin)->toBeNull()
        ->and($config->ssh)->toBe('0.0.0.0:2222');
})->with(['off', 'OFF', 'no', 'false', '0']);

it('takes an address from the environment', function () {
    expect(serversConfig(['SSH_ADDRESS' => '127.0.0.1:22'])->ssh)->toBe('127.0.0.1:22');
});
