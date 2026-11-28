<?php

declare(strict_types=1);

use Carrier\Terminal\InputDecoder;
use Carrier\Terminal\Key;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Mouse;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Lightbar;
use Carrier\Terminal\Widgets\LightbarItem;

/** A terminal on a fake connection that reports clicks, with $input already typed. */
function mouse_terminal(string $input = ''): Terminal
{
    $connection = fake_connection('web');
    $connection->info()->mouse = true;
    $connection->feed($input);

    return new Terminal($connection);
}

it('decodes SGR mouse reports', function () {
    $events = (new InputDecoder())->feed("a\e[<0;10;5M\e[<0;10;5m\e[<64;3;4M\e[<65;3;4M\e[<16;2;2Mb");

    expect($events[0])->toBeInstanceOf(Key::class)
        ->and($events[1])->toBeInstanceOf(Mouse::class)
        ->and([$events[1]->col, $events[1]->row, $events[1]->isClick()])->toBe([10, 5, true])
        ->and($events[2]->isClick())->toBeFalse() // the release
        ->and($events[3]->isWheelUp())->toBeTrue()
        ->and($events[4]->isWheelDown())->toBeTrue()
        ->and($events[5]->isClick())->toBeTrue() // ctrl-click still clicks
        ->and($events[6])->toBeInstanceOf(Key::class);
});

it('turns mouse tracking on only for terminals that report clicks', function () {
    $terminal = mouse_terminal();
    $terminal->enableMouse();
    $other = new Terminal(fake_connection());
    $other->enableMouse();

    expect($terminal->connection->written)->toContain("\e[?1000h\e[?1006h")
        ->and($terminal->mouseEnabled())->toBeTrue()
        ->and($other->connection->written)->not->toContain("\e[?1000h")
        ->and($other->mouseEnabled())->toBeFalse();
});

it('drops taps in readKey and returns them from readInput', function () {
    expect(mouse_terminal("\e[<0;4;4Mx")->readKey()?->char)->toBe('x');

    $event = mouse_terminal("\e[<0;4;4Mx")->readInput();

    expect($event)->toBeInstanceOf(Mouse::class)
        ->and([$event->col, $event->row])->toBe([4, 4]);
});

it('takes a tap as "press any key"', function () {
    $terminal = mouse_terminal("\e[<0;1;1M\e[<0;1;1m");
    $terminal->pause();

    expect($terminal->connection->written)->toContain('Press any key');
});

it('takes a tap as Enter where Enter is an answer', function () {
    expect(mouse_terminal("\e[<0;7;7M")->hotkey("YN\r"))->toBe("\r");
});

it('picks a lightbar item by tap, and moves the bar with the wheel', function () {
    $items = [
        new LightbarItem(10, 5, 12, 'Log in', 'L'),
        new LightbarItem(10, 6, 12, 'Apply', 'A'),
        new LightbarItem(10, 7, 12, 'Hang up', 'G'),
    ];

    $tapped = new Lightbar(mouse_terminal("\e[<0;3;1M\e[<0;15;6M"), $items); // a miss, then Apply
    $wheeled = new Lightbar(mouse_terminal("\e[<65;1;1M\e[<65;1;1M\r"), $items);

    expect($tapped->run())->toBe(1)
        ->and($wheeled->run())->toBe(2)
        ->and($tapped->itemAt(21, 7))->toBe(2)
        ->and($tapped->itemAt(22, 7))->toBeNull();
});

it('keeps the bar where it is when a tap misses every item', function () {
    $items = [new LightbarItem(10, 5, 12, 'Log in', 'L'), new LightbarItem(10, 6, 12, 'Apply', 'A')];
    $bar = new Lightbar(mouse_terminal("\e[<0;40;20M\r"), $items, selected: 1);

    expect($bar->run())->toBe(1);
});
