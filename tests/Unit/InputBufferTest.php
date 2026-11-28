<?php

declare(strict_types=1);

use Carrier\Transport\InputBuffer;

use function Amp\async;
use function Amp\delay;

it('hands input out in bounded chunks', function () {
    $buffer = new InputBuffer();
    $buffer->push(str_repeat('x', InputBuffer::CHUNK * 2 + 10));

    expect(strlen((string) $buffer->read()))->toBe(InputBuffer::CHUNK)
        ->and(strlen((string) $buffer->read()))->toBe(InputBuffer::CHUNK)
        ->and(strlen((string) $buffer->read()))->toBe(10);
});

it('holds a reader back until the session has read the buffer below capacity', function () {
    $buffer = new InputBuffer();
    $buffer->push(str_repeat('x', InputBuffer::CAPACITY));
    $released = false;

    $reader = async(function () use ($buffer, &$released): void {
        $buffer->waitForSpace();
        $released = true;
    });

    delay(0.01);
    expect($released)->toBeFalse();

    $buffer->read();
    $reader->await();
    expect($released)->toBeTrue();
});

it('releases a waiting reader when it closes', function () {
    $buffer = new InputBuffer();
    $buffer->push(str_repeat('x', InputBuffer::CAPACITY));
    $reader = async(fn () => $buffer->waitForSpace());

    $buffer->close();
    $reader->await();

    expect($buffer->isClosed())->toBeTrue();
});

it('reports what the session consumed', function () {
    $buffer = new InputBuffer();
    $consumed = 0;
    $buffer->onConsumed(function (int $bytes) use (&$consumed): void {
        $consumed += $bytes;
    });
    $buffer->push(str_repeat('x', 5000));

    $buffer->read();
    $buffer->read();

    expect($consumed)->toBe(5000);
});
