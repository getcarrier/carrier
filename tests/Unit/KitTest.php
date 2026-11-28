<?php

declare(strict_types=1);

use Carrier\Install\Kit;
use Carrier\Install\KitInstaller;

beforeEach(function () {
    $this->root = sys_get_temp_dir() . '/carrier-kit-' . bin2hex(random_bytes(4));
    mkdir($this->root);
});

afterEach(function () {
    exec('rm -rf ' . escapeshellarg($this->root));
});

it('ships a marker file in every kit', function (Kit $kit) {
    expect($kit->files())->toContain($kit->marker());
})->with(Kit::cases());

it('copies a kit into the project and marks it installed', function () {
    $installer = new KitInstaller();

    expect($installer->isInstalled(Kit::Board, $this->root))->toBeFalse();

    $result = $installer->install(Kit::Board, root: $this->root);

    expect($result['created'])->toBe(Kit::Board->files())
        ->and($result['kept'])->toBe([])
        ->and($installer->isInstalled(Kit::Board, $this->root))->toBeTrue()
        ->and(file_get_contents($this->root . '/app/Menus.php'))->toBe(file_get_contents(Kit::Board->path() . '/app/Menus.php'));
});

it('keeps files the board has changed unless forced', function () {
    $installer = new KitInstaller();
    $installer->install(Kit::Amber, root: $this->root);
    file_put_contents($this->root . '/resources/themes/amber/theme.php', '<?php return [];');

    $again = $installer->install(Kit::Amber, root: $this->root);

    expect($again['created'])->toBe([])
        ->and($again['kept'])->toContain('resources/themes/amber/theme.php')
        ->and(file_get_contents($this->root . '/resources/themes/amber/theme.php'))->toBe('<?php return [];');

    $forced = $installer->install(Kit::Amber, force: true, root: $this->root);

    expect($forced['replaced'])->toContain('resources/themes/amber/theme.php')
        ->and(file_get_contents($this->root . '/resources/themes/amber/theme.php'))->not->toBe('<?php return [];');
});

it('copies the external door with the games kit', function () {
    (new KitInstaller())->install(Kit::Games, root: $this->root);

    expect(is_file($this->root . '/doors/fortune/fortune.php'))->toBeTrue();
});

it('needs the board kit under every other kit', function (Kit $kit) {
    expect($kit->requires())->toBe($kit === Kit::Board ? [] : [Kit::Board]);
})->with(Kit::cases());

it('keeps kits from shipping the same file twice', function () {
    $seen = [];

    foreach (Kit::cases() as $kit) {
        foreach ($kit->files() as $file) {
            expect($seen)->not->toHaveKey($file);
            $seen[$file] = $kit->value;
        }
    }
});
