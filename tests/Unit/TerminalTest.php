<?php

declare(strict_types=1);

use Carrier\Terminal\Attr;
use Carrier\Terminal\ColorMode;
use Carrier\Terminal\Cp437;
use Carrier\Terminal\Encoding;
use Carrier\Terminal\InputDecoder;
use Carrier\Terminal\Key;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\PipeAction;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Report;

describe('CP437', function () {
    it('maps the high half and the control glyphs', function () {
        expect(Cp437::glyph(0xB0))->toBe('░')
            ->and(Cp437::glyph(0xDB))->toBe('█')
            ->and(Cp437::glyph(0x01))->toBe('☺')
            ->and(Cp437::glyph(0x7F))->toBe('⌂')
            ->and(Cp437::glyph(0xFF))->toBe("\u{00A0}");
    });

    it('round-trips every drawable byte', function () {
        foreach (array_merge(range(0x20, 0x7E), range(0x80, 0xFF)) as $byte) {
            expect(Cp437::encode(Cp437::glyph($byte)))->toBe(chr($byte));
        }
    });

    it('never encodes a glyph to a byte the terminal would act on', function () {
        expect(Cp437::encode('←'))->not->toBe("\e")
            ->and(Cp437::encode('◙'))->not->toBe("\n");
    });

    it('keeps escape sequences intact and transliterates the rest', function () {
        expect(Cp437::encode("\e[1;31mé — x"))->toBe("\e[1;31m\x82 - x")
            ->and(Cp437::encode('😀'))->toMatch('/^[\x20-\x7E]+$/');
    });

    it('decodes art with control glyphs but keeps CR, LF and ESC', function () {
        expect(Cp437::decode("\x10\r\n\e[0m\xDB", glyphs: true))->toBe("►\r\n\e[0m█");
    });
});

describe('input decoder', function () {
    $keys = static fn (array $events): array => array_map(static fn ($e) => $e instanceof Key ? (string) $e : 'R' . $e->row() . ',' . $e->col(), $events);

    it('decodes printable keys, arrows, function keys and controls', function () use ($keys) {
        $events = (new InputDecoder())->feed("a\e[A\e[B\eOP\e[3~\e[5~\x03\x7f\t");

        expect($keys($events))->toBe(['a', '<up>', '<down>', '<f1>', '<delete>', '<pageup>', '^C', '<backspace>', '<tab>']);
    });

    it('treats CR LF, CR NUL and bare LF as one Enter each', function () use ($keys) {
        $decoder = new InputDecoder();

        expect($keys($decoder->feed("x\r\ny\r\0z\n")))->toBe(['x', '<enter>', 'y', '<enter>', 'z', '<enter>']);
    });

    it('drops the LF of a CR LF split across reads', function () use ($keys) {
        $decoder = new InputDecoder();

        expect($keys($decoder->feed("\r")))->toBe(['<enter>'])
            ->and($keys($decoder->feed("\nq")))->toBe(['q']);
    });

    it('waits for the rest of a split escape sequence', function () use ($keys) {
        $decoder = new InputDecoder();

        expect($decoder->feed("\e["))->toBe([])
            ->and($decoder->hasPending())->toBeTrue()
            ->and($keys($decoder->feed('C')))->toBe(['<right>']);
    });

    it('turns a lone ESC into Escape when flushed', function () use ($keys) {
        $decoder = new InputDecoder();
        $decoder->feed("\e");

        expect($keys($decoder->flush()))->toBe(['<escape>']);
    });

    it('reports cursor positions and device attributes', function () {
        [$cpr, $da] = (new InputDecoder())->feed("\e[24;80R\e[=67;84;101;114;109;1;332c");

        expect($cpr)->toBeInstanceOf(Report::class)
            ->and($cpr->row())->toBe(24)
            ->and($cpr->col())->toBe(80)
            ->and($da->isCTerm())->toBeTrue();
    });

    it('assembles UTF-8 split across reads', function () use ($keys) {
        $decoder = new InputDecoder();

        expect($decoder->feed("\xC3"))->toBe([])
            ->and($keys($decoder->feed("\xA6")))->toBe(['æ']);
    });

    it('reads high bytes as CP437 on a CP437 terminal', function () use ($keys) {
        expect($keys((new InputDecoder(Encoding::Cp437))->feed("\x91")))->toBe(['æ']);
    });
});

describe('attributes', function () {
    it('applies SGR in CGA colour order', function () {
        $attr = new Attr();
        $attr->applySgr([1, 34, 41]);

        expect($attr->fg)->toBe(9)->and($attr->bg)->toBe(4);
    });

    it('encodes bright backgrounds for modern and CTerm terminals', function () {
        $attr = new Attr(15, 9);

        expect($attr->sgr(ColorMode::Aixterm))->toBe("\e[0;97;104m")
            ->and($attr->sgr(ColorMode::CTerm))->toBe("\e[0;1;37;5;44m")
            ->and($attr->sgr(ColorMode::Bold))->toBe("\e[0;1;37;44m");
    });

    it('sends dark gray as a colour, not as bold black', function () {
        $gray = new Attr(8);

        expect($gray->sgr(ColorMode::Aixterm))->toBe("\e[0;90m")
            ->and($gray->sgr(ColorMode::Xterm256))->toBe("\e[0;38;5;240m")
            ->and($gray->sgr(ColorMode::TrueColor))->toBe("\e[0;38;2;85;85;85m")
            ->and($gray->sgr(ColorMode::CTerm))->toBe("\e[0;1;30m");
    });

    it('sends exact VGA colours in 24-bit mode and leaves black backgrounds to the terminal', function () {
        expect((new Attr(6, 1))->sgr(ColorMode::TrueColor))->toBe("\e[0;38;2;170;85;0;48;2;0;0;170m")
            ->and((new Attr(14, 0))->sgr(ColorMode::Xterm256))->toBe("\e[0;38;5;227m");
    });

    it('keeps SGR 5 for blink except under CTerm iCE mode', function () {
        $attr = new Attr(7, 0, blink: true);

        expect($attr->sgr(ColorMode::Aixterm))->toBe("\e[0;37;5m")
            ->and($attr->sgr(ColorMode::CTerm))->toBe("\e[0;37m");
    });

    it('detects the colour mode from the terminal type', function () {
        expect(ColorMode::detect('xterm-ghostty'))->toBe(ColorMode::TrueColor)
            ->and(ColorMode::detect('xterm-256color'))->toBe(ColorMode::Xterm256)
            ->and(ColorMode::detect('xterm-256color', 'truecolor'))->toBe(ColorMode::TrueColor)
            ->and(ColorMode::detect('ansi'))->toBe(ColorMode::Aixterm);
    });
});

describe('pipe codes', function () {
    it('renders colours relative to the current attribute', function () {
        $attr = new Attr();
        $out = PipeCodes::render('|15Hi|17 there', $attr);

        expect(implode('', $out))->toBe("\e[0;97mHi\e[0;97;44m there")
            ->and($attr->bg)->toBe(1);
    });

    it('handles literal pipes, clear, cursor moves and actions', function () {
        $out = PipeCodes::render('a||b|CL|[X10|PA', new Attr());

        expect($out[0])->toBe("a|b\e[2J\e[H\e[10G")
            ->and($out[1])->toBe(PipeAction::Pause);
    });

    it('resolves and pads MCI codes, leaving unknown codes alone', function () {
        $mci = static fn (string $code): ?string => $code === 'UN' ? 'Ghost' : null;
        $out = implode('', PipeCodes::render('[|$R08|UN] %XX', new Attr(), $mci));

        expect($out)->toBe('[Ghost   ] %XX');
    });

    it('measures and escapes', function () {
        expect(PipeCodes::length('|15ab|08c'))->toBe(3)
            ->and(PipeCodes::escape('a|b'))->toBe('a||b');
    });
});
