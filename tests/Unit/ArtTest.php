<?php

declare(strict_types=1);

use Carrier\Art\AnsiInterpreter;
use Carrier\Art\ArtRepository;
use Carrier\Art\CanvasRenderer;
use Carrier\Art\Mci;
use Carrier\Art\Sauce;
use Carrier\Art\ViewExtractor;
use Carrier\Terminal\Attr;

describe('SAUCE', function () {
    it('writes and reads back a record with comments', function () {
        $sauce = new Sauce(title: 'Test', author: 'Me', group: 'Us', date: '20261128', tinfo1: 80, tinfo2: 25, flags: Sauce::FLAG_ICE, comments: ['one', 'two']);
        $file = "\e[0mhello" . $sauce->toBytes();
        $read = Sauce::read($file);

        expect($read->title)->toBe('Test')
            ->and($read->author)->toBe('Me')
            ->and($read->width())->toBe(80)
            ->and($read->tinfo2)->toBe(25)
            ->and($read->iceColors())->toBeTrue()
            ->and($read->comments)->toBe(['one', 'two'])
            ->and(Sauce::strip($file))->toBe("\e[0mhello");
    });

    it('returns null without a record and stops at the EOF marker', function () {
        expect(Sauce::read('plain'))->toBeNull()
            ->and(Sauce::strip("art\x1Ajunk"))->toBe('art');
    });
});

describe('ANSI interpreter', function () {
    it('places text with colours and cursor positioning', function () {
        $canvas = AnsiInterpreter::render("\e[1;31mR\e[3;5HX\e[0m", 80);

        expect($canvas->char(0, 0))->toBe('R')
            ->and(Attr::fromPacked($canvas->attr(0, 0))->fg)->toBe(12)
            ->and($canvas->char(4, 2))->toBe('X');
    });

    it('obeys |CL and |CR in pipe-coded files instead of printing them', function () {
        $canvas = AnsiInterpreter::render("junk|CL|15  House|PA|CRnext", 80);

        expect(rtrim($canvas->text(0)))->toBe('  House')
            ->and(rtrim($canvas->text(1)))->toBe('next')
            ->and(Attr::fromPacked($canvas->attr(2, 0))->fg)->toBe(15);
    });

    it('wraps immediately for .ans art (a CRLF after a full row is a blank line)', function () {
        $canvas = AnsiInterpreter::render(str_repeat('a', 80) . "\r\nb", 80, immediateWrap: true);

        expect($canvas->char(0, 2))->toBe('b');
    });

    it('wraps deferred for text (a full row then CRLF is one row)', function () {
        $canvas = AnsiInterpreter::render(str_repeat('a', 80) . "\r\nb", 80);

        expect($canvas->char(0, 1))->toBe('b');
    });

    it('turns blink into bright backgrounds for iCE art', function () {
        $canvas = AnsiInterpreter::render("\e[5;44mX", 80, iceColors: true);

        expect(Attr::fromPacked($canvas->attr(0, 0))->bg)->toBe(9);
    });

    it('understands pipe colour codes', function () {
        $canvas = AnsiInterpreter::render('|14|17Y', 80);
        $attr = Attr::fromPacked($canvas->attr(0, 0));

        expect([$attr->fg, $attr->bg])->toBe([14, 1]);
    });
});

describe('views and display codes', function () {
    it('finds view markers with their fill width and blanks them', function () {
        $canvas = AnsiInterpreter::render("Name: %ET1______\r\n%VM1", 80);
        $views = ViewExtractor::extract($canvas);

        expect($views['ET1']->col)->toBe(7)
            ->and($views['ET1']->row)->toBe(1)
            ->and($views['ET1']->width)->toBe(10)
            ->and($views['VM1']->row)->toBe(2)
            ->and(trim($canvas->text(0)))->toBe('Name:');
    });

    it('fills fixed fields in place, centres between fills, shifts inline codes', function () {
        $canvas = AnsiInterpreter::render("[%UN......]|\r\n...%BN...|\r\nHi %UN, bye.", 80);
        Mci::fillCanvas($canvas, static fn (string $code) => ['UN' => 'Ghost', 'BN' => 'Neon'][$code] ?? null);

        expect(rtrim($canvas->text(0)))->toBe('[Ghost    ]|')
            ->and(rtrim($canvas->text(1)))->toBe('  Neon   |')
            ->and(rtrim($canvas->text(2)))->toBe('Hi Ghost, bye.');
    });
});

describe('art repository', function () {
    it('loads the stock theme art and renders it without wrapping errors', function () {
        $file = ArtRepository::load(dirname(__DIR__, 2) . '/resources/themes/default/art/matrix.ans');
        $canvas = $file->canvas();

        expect($file->sauce?->title)->toBe('Matrix')
            ->and($canvas->text(0, 0, 4))->toBe('░░▒▒')
            ->and(ViewExtractor::extract($canvas))->toHaveKey('VM1')
            ->and(CanvasRenderer::ansi($canvas, 80))->toStartWith("\e[?7l");
    });
});
