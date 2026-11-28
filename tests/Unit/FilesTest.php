<?php

declare(strict_types=1);

use Carrier\Files\FileId;
use Carrier\Files\FileName;
use Carrier\Files\FilesConfig;
use Carrier\Files\Storage\InvalidStorePath;
use Carrier\Files\Storage\LocalStore;
use Carrier\Files\Storage\StorePath;
use Carrier\Files\UploadRules;

use function Amp\ByteStream\buffer;

beforeEach(function () {
    $this->dir = sys_get_temp_dir() . '/carrier-files-' . bin2hex(random_bytes(4));
    mkdir($this->dir);
    $this->source = $this->dir . '/source.bin';
    file_put_contents($this->source, 'hello');
});

afterEach(function () {
    exec('rm -rf ' . escapeshellarg($this->dir));
});

it('normalises store paths and refuses ones that leave the root', function (string $path, ?string $expected) {
    if ($expected === null) {
        expect(fn () => StorePath::normalize($path))->toThrow(InvalidStorePath::class);
    } else {
        expect(StorePath::normalize($path))->toBe($expected);
    }
})->with([
    ['art/logo.zip', 'art/logo.zip'],
    ['/art//./logo.zip', 'art/logo.zip'],
    ['../etc/passwd', null],
    ['art/../../x', null],
    ["art/a\0b", null],
    ['art\\..\\x', null],
    ['', null],
    ['/', null],
]);

it('keeps a local store inside its root', function () {
    $store = new LocalStore($this->dir . '/files');
    $store->put('art/hello.txt', $this->source);

    expect($store->exists('art/hello.txt'))->toBeTrue()
        ->and($store->size('art/hello.txt'))->toBe(5)
        ->and(buffer($store->read('art/hello.txt')))->toBe('hello')
        ->and($store->temporaryUrl('art/hello.txt', 'hello.txt', 60))->toBeNull()
        ->and(fn () => $store->put('../escape.txt', $this->source))->toThrow(InvalidStorePath::class);

    $store->delete('art/hello.txt');
    expect($store->exists('art/hello.txt'))->toBeFalse()->and($store->size('art/hello.txt'))->toBeNull();
});

it('refuses symlinks that point out of a local store', function () {
    mkdir($this->dir . '/files');
    mkdir($this->dir . '/outside');
    file_put_contents($this->dir . '/outside/secret.txt', 'secret');
    symlink($this->dir . '/outside', $this->dir . '/files/link');
    $store = new LocalStore($this->dir . '/files');

    expect($store->exists('link/secret.txt'))->toBeFalse()
        ->and(fn () => $store->put('link/new.txt', $this->source))->toThrow(InvalidStorePath::class)
        ->and(is_file($this->dir . '/outside/new.txt'))->toBeFalse();
});

it('cleans up the names browsers send', function (string $name, ?string $expected) {
    expect(FileName::sanitize($name))->toBe($expected);
})->with([
    ['demo.zip', 'demo.zip'],
    ['../../My Demo!.ZIP', 'My_Demo.ZIP'],
    ['C:\\Users\\me\\art pack.zip', 'art_pack.zip'],
    ['.htaccess', 'htaccess'],
    ['...', null],
    ['ÆØÅ.txt', 'file.txt'],
    ['readme', 'readme'],
    [str_repeat('a', 100) . '.zip', str_repeat('a', 60) . '.zip'],
]);

it('formats sizes and extensions', function () {
    expect(FileName::size(512))->toBe('512B')
        ->and(FileName::size(1536))->toBe('1.5K')
        ->and(FileName::size(3 * 1024 * 1024))->toBe('3.0M')
        ->and(FileName::extension('PACK.ZIP'))->toBe('zip')
        ->and(FileName::extension('README'))->toBe('');
});

it('checks uploads against the extensions an area takes', function () {
    $rules = UploadRules::from(new FilesConfig(), extensions: ['zip', 'ans'], label: 'Art');

    expect($rules->allows('pack.ZIP'))->toBeTrue()
        ->and($rules->allows('tool.exe'))->toBeFalse()
        ->and($rules->accept())->toBe('.zip,.ans')
        ->and($rules->maxBytes)->toBe(10 * 1024 * 1024)
        ->and(new UploadRules(100)->allows('anything.bin'))->toBeTrue();
});

it('reads FILE_ID.DIZ from a zip, in CP437', function () {
    $zip = new ZipArchive();
    $zip->open($this->dir . '/pack.zip', ZipArchive::CREATE);
    $zip->addFromString('README.TXT', 'not this');
    $zip->addFromString('file_id.diz', "\r\n  \xC9\xCD\xCD ACiD PACK \xCD\xCD\xBB\r\n  November 1996\r\n\r\n");
    $zip->close();

    expect(FileId::fromZip($this->dir . '/pack.zip'))->toBe("  ╔══ ACiD PACK ══╗\n  November 1996")
        ->and(FileId::fromZip($this->source))->toBeNull();
});

it('cuts a DIZ to ten lines of 45 columns and drops ANSI colour', function () {
    $diz = "\e[1;36m" . str_repeat('x', 60) . "\e[0m\n" . implode("\n", range(2, 14));

    $lines = explode("\n", (string) FileId::clean($diz));

    expect($lines)->toHaveCount(10)
        ->and($lines[0])->toBe(str_repeat('x', 45));
});
