<?php

/*
 * Builds the stock themes' ANSI screens as real CP437 .ans files with SAUCE records.
 *
 *   php tools/art/build.php
 *
 * The art uses the same conventions sysops use when drawing in PabloDraw or Moebius:
 * %XX display codes (%UN, %BN ...) and view markers (%VM1 lightbar, %ET1 input field)
 * placed where the BBS should draw. Edit the generated .ans files by hand if you like;
 * this script only exists so the repository ships with art.
 */

declare(strict_types=1);

use Carrier\Art\Canvas;
use Carrier\Art\CanvasRenderer;
use Carrier\Art\Sauce;
use Carrier\Terminal\Attr;
use Carrier\Terminal\ColorMode;
use Carrier\Terminal\Cp437;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** 5x6 pixel font; pairs of pixel rows become half-block characters. */
const FONT = [
    'A' => ['.###.', '#...#', '#...#', '#####', '#...#', '#...#'],
    'B' => ['####.', '#...#', '####.', '#...#', '#...#', '####.'],
    'C' => ['.####', '#....', '#....', '#....', '#....', '.####'],
    'D' => ['####.', '#...#', '#...#', '#...#', '#...#', '####.'],
    'E' => ['#####', '#....', '####.', '#....', '#....', '#####'],
    'G' => ['.####', '#....', '#..##', '#...#', '#...#', '.####'],
    'I' => ['###', '.#.', '.#.', '.#.', '.#.', '###'],
    'L' => ['#....', '#....', '#....', '#....', '#....', '#####'],
    'M' => ['#...#', '##.##', '#.#.#', '#...#', '#...#', '#...#'],
    'N' => ['#...#', '##..#', '#.#.#', '#..##', '#...#', '#...#'],
    'O' => ['.###.', '#...#', '#...#', '#...#', '#...#', '.###.'],
    'R' => ['####.', '#...#', '####.', '#.#..', '#..#.', '#...#'],
    'S' => ['.####', '#....', '.###.', '....#', '....#', '####.'],
    'T' => ['#####', '..#..', '..#..', '..#..', '..#..', '..#..'],
    'U' => ['#...#', '#...#', '#...#', '#...#', '#...#', '.###.'],
    'W' => ['#...#', '#...#', '#...#', '#.#.#', '##.##', '#...#'],
    'Y' => ['#...#', '#...#', '.#.#.', '..#..', '..#..', '..#..'],
    ' ' => ['..', '..', '..', '..', '..', '..'],
];

final class Art
{
    public Canvas $canvas;

    public function __construct(public array $palette)
    {
        $this->canvas = new Canvas(80);
    }

    public function attr(string $role): int
    {
        [$fg, $bg] = $this->palette[$role];

        return (new Attr($fg, $bg))->pack();
    }

    public function text(int $col, int $row, string $text, string|int $role = 'text'): self
    {
        $attr = is_int($role) ? $role : $this->attr($role);

        foreach (mb_str_split($text) as $i => $char) {
            $this->canvas->put($col - 1 + $i, $row - 1, $char, $attr);
        }

        return $this;
    }

    public function center(int $row, string $text, string $role = 'text'): self
    {
        return $this->text(max(1, intdiv(80 - mb_strlen($text), 2) + 1), $row, $text, $role);
    }

    public function fill(int $col, int $row, int $width, string $char, string $role): self
    {
        return $this->text($col, $row, str_repeat($char, $width), $role);
    }

    public function box(int $col, int $row, int $width, int $height, string $role = 'frame', string $title = ''): self
    {
        $this->text($col, $row, '╔' . str_repeat('═', $width - 2) . '╗', $role);

        for ($y = 1; $y < $height - 1; $y++) {
            $this->text($col, $row + $y, '║', $role)->text($col + $width - 1, $row + $y, '║', $role);
        }

        $this->text($col, $row + $height - 1, '╚' . str_repeat('═', $width - 2) . '╝', $role);

        if ($title !== '') {
            $this->text($col + 2, $row, "╡ {$title} ╞", $role)->text($col + 4, $row, $title, 'title');
        }

        return $this;
    }

    /** Big half-block lettering with a top-to-bottom gradient and a drop shadow. */
    public function logo(int $row, string $word, ?int $col = null): self
    {
        $glyphs = array_map(static fn (string $c) => FONT[$c] ?? FONT[' '], mb_str_split(strtoupper($word)));
        $width = array_sum(array_map(static fn (array $g) => strlen($g[0]) + 1, $glyphs)) - 1;
        $x = $col ?? max(1, intdiv(80 - $width, 2) + 1);
        $roles = ['logo1', 'logo2', 'logo3'];

        foreach ($glyphs as $glyph) {
            $w = strlen($glyph[0]);

            for ($line = 0; $line < 3; $line++) {
                for ($i = 0; $i < $w; $i++) {
                    $top = $glyph[$line * 2][$i] === '#';
                    $bottom = $glyph[$line * 2 + 1][$i] === '#';
                    $char = match (true) {
                        $top && $bottom => '█',
                        $top => '▀',
                        $bottom => '▄',
                        default => null,
                    };

                    if ($char !== null) {
                        $this->text($x + $i, $row + $line, $char, $roles[$line]);
                    } elseif ($line === 2 && $glyph[4][$i] === '#') {
                        $this->text($x + $i, $row + $line, ' ', 'logo3');
                    }
                }
            }

            $x += $w + 1;
        }

        return $this;
    }

    public function gradientBar(int $row, string $role1 = 'bar1', string $role2 = 'bar2'): self
    {
        $pattern = '░░▒▒▓▓██▓▓▒▒░░';

        for ($x = 1; $x <= 80; $x++) {
            $this->text($x, $row, mb_substr($pattern, ($x - 1) % mb_strlen($pattern), 1), $x % 20 < 10 ? $role1 : $role2);
        }

        return $this;
    }

    public function save(string $path, string $title, int $height): void
    {
        $lines = CanvasRenderer::lines($this->canvas, 80, ColorMode::CTerm);
        $out = '';

        foreach ($lines as $i => $line) {
            $out .= Cp437::encode($line);

            if ($i < count($lines) - 1) {
                // ANSI.SYS convention: a full 80-column row wraps by itself, no CRLF.
                $out .= $this->canvas->rowLength($i) >= 80 ? '' : "\r\n";
            }
        }

        $out .= "\e[0m";
        $sauce = new Sauce(
            title: $title,
            author: 'Carrier',
            group: 'Carrier BBS',
            date: date('Ymd'),
            fileSize: strlen($out),
            tinfo1: 80,
            tinfo2: $height,
            flags: Sauce::FLAG_ICE,
            font: 'IBM VGA',
            comments: ['Generated by tools/art/build.php. Edit freely.'],
        );

        @mkdir(dirname($path), 0o775, true);
        file_put_contents($path, $out . $sauce->toBytes());
        echo "  wrote {$path}\n";
    }
}

$palettes = [
    'default' => [
        'text' => [7, 0], 'dim' => [8, 0], 'hi' => [15, 0], 'accent' => [11, 0], 'accent2' => [3, 0],
        'frame' => [3, 0], 'title' => [15, 0], 'logo1' => [15, 0], 'logo2' => [11, 0], 'logo3' => [3, 0],
        'bar1' => [3, 0], 'bar2' => [1, 0], 'field' => [15, 1], 'fill' => [9, 1], 'menu' => [7, 0],
        'tag' => [13, 0], 'warn' => [14, 0],
    ],
    'amber' => [
        'text' => [6, 0], 'dim' => [8, 0], 'hi' => [14, 0], 'accent' => [14, 0], 'accent2' => [6, 0],
        'frame' => [6, 0], 'title' => [14, 0], 'logo1' => [15, 0], 'logo2' => [14, 0], 'logo3' => [6, 0],
        'bar1' => [6, 0], 'bar2' => [4, 0], 'field' => [0, 6], 'fill' => [8, 6], 'menu' => [6, 0],
        'tag' => [12, 0], 'warn' => [15, 0],
    ],
];

$root = dirname(__DIR__, 2) . '/resources/themes';

foreach ($palettes as $theme => $palette) {
    echo "{$theme}\n";
    $dir = "{$root}/{$theme}/art";

    // CONNECT: the first thing a caller sees.
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'CARRIER')->gradientBar(7, 'bar2', 'bar1');
    $a->center(9, 'bulletin board software for the modern internet', 'accent');
    $a->center(11, 'telnet · ssh · rlogin · web', 'dim');
    $a->text(1, 13, str_repeat('.', 30) . '%VL' . str_repeat('.', 47), 'dim');
    $a->save("{$dir}/connect.ans", 'Carrier connect', 14);

    // MATRIX: pre-login lightbar.
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'NEON BASEMENT')->gradientBar(7, 'bar2', 'bar1');
    $a->text(1, 8, str_repeat('.', 38) . '%BT' . str_repeat('.', 39), 'tag');
    $a->box(25, 10, 31, 8, 'frame', 'Welcome');
    $a->text(29, 12, '%VM1', 'menu')->text(33, 12, str_repeat(' ', 20), 'menu');
    $a->text(4, 20, 'Node   ', 'dim')->text(11, 20, '%ND', 'hi')->text(15, 20, 'of', 'dim')->text(18, 20, '%MN', 'hi');
    $a->text(4, 21, 'Online ', 'dim')->text(11, 21, '%AN', 'hi')->text(15, 21, 'callers', 'dim');
    $a->text(52, 20, 'Sysop  ', 'dim')->text(59, 20, '%SN' . str_repeat('.', 15), 'accent');
    $a->text(52, 21, 'Uptime ', 'dim')->text(59, 21, '%UP' . str_repeat('.', 15), 'hi');
    $a->center(23, 'New here? Choose Apply. Already a member? SSH in as your handle.', 'dim');
    $a->save("{$dir}/matrix.ans", 'Matrix', 23);

    // LOGIN: fields placed by %ET markers.
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'LOGIN')->gradientBar(7, 'bar2', 'bar1');
    $a->box(16, 9, 49, 9, 'frame', 'Identify yourself');
    $a->text(20, 12, 'Handle', 'accent')->text(29, 12, '%ET1', 'field')->fill(33, 12, 26, '░', 'fill');
    $a->text(20, 14, 'Password', 'accent')->text(29, 14, '%ET2', 'field')->fill(33, 14, 26, '░', 'fill');
    $a->center(16, 'Type NEW as your handle to apply', 'dim');
    $a->save("{$dir}/login.ans", 'Login', 17);

    // LOGON: welcome back, with display codes filled per caller.
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'WELCOME')->gradientBar(7, 'bar2', 'bar1');
    $a->text(5, 9, 'Welcome back, ', 'text')->text(19, 9, '%UN', 'hi')->text(22, 9, '!', 'text')->text(50, 9, 'Level  ', 'dim')->text(57, 9, '%SD' . str_repeat('.', 17), 'accent');
    $a->box(4, 11, 74, 8, 'frame', 'Your call');
    $a->text(7, 13, 'Call number   ', 'dim')->text(21, 13, '%UC' . str_repeat('.', 15), 'hi');
    $a->text(7, 14, 'Last on       ', 'dim')->text(21, 14, '%LD' . str_repeat('.', 15), 'hi');
    $a->text(7, 15, 'New mail      ', 'dim')->text(21, 15, '%NM' . str_repeat('.', 15), 'warn');
    $a->text(7, 16, 'Minutes left  ', 'dim')->text(21, 16, '%TL' . str_repeat('.', 15), 'hi');
    $a->text(42, 13, 'Terminal  ', 'dim')->text(52, 13, '%TE' . str_repeat('.', 21), 'hi');
    $a->text(42, 14, 'Screen    ', 'dim')->text(52, 14, '%SZ' . str_repeat('.', 21), 'hi');
    $a->text(42, 15, 'Charset   ', 'dim')->text(52, 15, '%EN' . str_repeat('.', 21), 'hi');
    $a->text(42, 16, 'Via       ', 'dim')->text(52, 16, '%PR' . str_repeat('.', 21), 'hi');
    $a->text(5, 20, 'Overheard: ', 'dim')->text(16, 20, '%RR', 'tag');
    $a->save("{$dir}/logon.ans", 'Logon', 20);

    // MAIN: lightbar from %VM1, a sidebar of live stats.
    $a = new Art($palette);
    $a->gradientBar(1)->logo(2, 'MAIN MENU', 3)->gradientBar(5, 'bar2', 'bar1');
    $a->text(4, 7, '%VM1', 'menu')->text(8, 7, str_repeat(' ', 24), 'menu');
    $a->box(44, 7, 35, 15, 'frame', '%UN' . str_repeat('.', 13));
    $field = static fn (string $code, int $width = 17) => $code . str_repeat('.', $width - 3);
    $a->text(47, 9, 'Time left  ', 'dim')->text(59, 9, $field('%TL'), 'hi');
    $a->text(47, 10, 'New mail   ', 'dim')->text(59, 10, $field('%NM'), 'warn');
    $a->text(47, 11, 'Calls      ', 'dim')->text(59, 11, $field('%UC'), 'hi');
    $a->text(47, 12, 'Posts      ', 'dim')->text(59, 12, $field('%PS'), 'hi');
    $a->text(47, 14, 'Online now ', 'dim')->text(59, 14, $field('%AN'), 'hi');
    $a->text(47, 15, 'Last caller', 'dim')->text(59, 15, $field('%LC'), 'accent');
    $a->text(47, 16, 'Users      ', 'dim')->text(59, 16, $field('%TU'), 'hi');
    $a->text(47, 17, 'Messages   ', 'dim')->text(59, 17, $field('%TM'), 'hi');
    $a->text(47, 19, 'Node ', 'dim')->text(52, 19, $field('%ND', 5), 'hi')->text(58, 19, 'Time ', 'dim')->text(63, 19, $field('%CT', 6), 'hi');
    $a->text(44, 23, 'Arrows + Enter, or press a hotkey', 'dim');
    $a->save("{$dir}/main.ans", 'Main menu', 23);

    // DOORS
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'DOORS')->gradientBar(7, 'bar2', 'bar1');
    $a->center(9, 'Games run inside the board. High scores are shared by every caller.', 'dim');
    $a->box(20, 11, 41, 10, 'frame', 'Choose your poison');
    $a->text(23, 13, '%VM1', 'menu')->text(27, 13, str_repeat(' ', 32), 'menu');
    $a->save("{$dir}/doors.ans", 'Doors', 21);

    // LOGOFF
    $a = new Art($palette);
    $a->gradientBar(1)->logo(3, 'GOODBYE')->gradientBar(7, 'bar2', 'bar1');
    $a->center(10, 'Thanks for calling %BN, %UN.', 'hi');
    $a->center(12, 'You were online %ON minutes. Call again soon!', 'text');
    $a->center(15, 'NO CARRIER', 'dim');
    $a->save("{$dir}/logoff.ans", 'Logoff', 15);
}
